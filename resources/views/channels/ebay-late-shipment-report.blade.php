@extends('layouts.vertical', ['title' => 'Late Shipment Report ('.$label.')'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .lsr-stat { border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 18px; min-width: 120px; text-align: center; background: #fff; }
        .lsr-stat small { display: block; color: #6b7280; font-weight: 600; }
        .lsr-stat strong { font-size: 1.4rem; }
        .lsr-carrier[aria-pressed="true"] { background: #e7f1ff; border-color: #0d6efd; }
        .lsr-id { position: relative; display: inline-flex; }
        .lsr-dot { width: 12px; height: 12px; border-radius: 50%; background: #198754; }
        .lsr-pop { display: none; position: absolute; left: 100%; top: 50%; transform: translateY(-50%); z-index: 50;
            align-items: center; gap: 8px; white-space: nowrap; padding: 4px 6px 4px 10px; background: #fff;
            border: 1px solid #cbd5e1; border-radius: 6px; box-shadow: 0 6px 18px rgba(15, 23, 42, 0.12); }
        .lsr-id:hover .lsr-pop { display: flex; }
        #lsr-table .tabulator-cell[tabulator-field="order_number"],
        #lsr-table .tabulator-cell[tabulator-field="tracking_number"] { overflow: visible; z-index: 12; }
        #lsr-table .tabulator-cell[tabulator-field="tracking_number"] .lsr-pop { left: auto; right: 100%; }
        #lsr-table .tabulator-row:has(.lsr-id:hover) { z-index: 12; }
        .lsr-yes { color: #991b1b; font-weight: 700; }
        /* Compact cells so every column fits the screen width. */
        #lsr-table { font-size: 12px; }
        #lsr-table .tabulator-cell { padding: 4px 6px; }
        #lsr-table .tabulator-col .tabulator-col-content { padding: 4px 6px; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Late Shipment Report ('.$label.')',
        'sub_title' => 'Account Health Master',
    ])

    <div class="card shadow-sm">
        <div class="card-body">
            <div class="mb-3">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <h5 class="mb-0">Official eBay rate</h5>
                    <button type="button" id="lsrRefreshRate" class="btn btn-sm btn-outline-secondary" title="Ask eBay again">
                        <i class="fas fa-rotate"></i>
                    </button>
                    <span class="text-muted small">From eBay's Analytics API (seller standards)</span>
                </div>
                <div id="lsrRate" class="text-muted small">Loading from eBay…</div>
            </div>
            <hr>
            <h5 class="mb-2">Late shipments (uploaded report)</h5>
            <p class="text-muted small mb-2">
                eBay's API gives the rate only, not the late transactions. Download the report in Seller Hub
                (Performance &rarr; Seller dashboard &rarr; Shipping &rarr; Late shipment &rarr; Download) and upload it here as CSV or Excel.
                Uploading again adds new transactions and updates the ones already here.
            </p>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div class="d-flex flex-wrap gap-2" id="lsrStats">
                    <div class="lsr-stat"><small>Late transactions</small><strong id="lsrRows" data-ace-label="Late transactions" class="text-danger">0</strong></div>
                    <div class="lsr-stat"><small>Counted in rate</small><strong id="lsrCounted" data-ace-label="Counted in rate">0</strong></div>
                    <div class="lsr-stat"><small>Handling time missed</small><strong id="lsrMissed" data-ace-label="Handling time missed">0</strong></div>
                    <div class="lsr-stat"><small>Avg hours missed</small><strong id="lsrAvg" data-ace-label="Avg hours missed">0</strong></div>
                    <div class="lsr-stat"><small>Tracking says late</small><strong id="lsrTracking" data-ace-label="Tracking says late">0</strong></div>
                    <div class="lsr-stat"><small>Buyer says late</small><strong id="lsrBuyer" data-ace-label="Buyer says late">0</strong></div>
                    <div class="lsr-stat"><small>Shipped late</small><strong id="lsrShippedRed" data-ace-label="Shipped late" class="text-danger">0</strong><span id="lsrShippedRedPct" class="text-danger fw-semibold"></span></div>
                    <div class="lsr-stat"><small>Scan late</small><strong id="lsrScanRed" data-ace-label="Scan late" class="text-danger">0</strong><span id="lsrScanRedPct" class="text-danger fw-semibold"></span></div>
                    <div class="lsr-stat" title="Average of the Scan days column (rows with both dates)"><small>Avg scan days</small><strong id="lsrAvgScan" data-ace-label="Avg scan days">0</strong></div>
                    <span id="lsrCarriers" class="d-flex flex-wrap gap-2"></span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <input type="search" id="lsrSearch" class="form-control" placeholder="Search order, SKU, item, tracking" style="width: 260px;">
                    <input type="file" id="lsrFile" class="d-none" accept=".csv,.tsv,.txt,.xlsx,.xls">
                    <button type="button" id="lsrUpload" class="btn btn-primary text-nowrap"><i class="fas fa-upload me-1"></i> Upload</button>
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
            <div id="lsrMessage" class="alert d-none" role="alert"></div>
            <div id="lsr-table"></div>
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
            const message = document.getElementById('lsrMessage');
            const say = (type, content) => { message.className = 'alert alert-' + type; message.textContent = content; };
            const escapeHtml = value => { const s = document.createElement('span'); s.textContent = value ?? ''; return s.innerHTML; };

            // ── Official rate from eBay's API ─────────────────────────────────────────
            const rateBox = document.getElementById('lsrRate');
            const percent = (value, numerator, denominator) => {
                if (denominator !== null && denominator !== undefined && Number(denominator) > 0 && numerator !== null && numerator !== undefined) {
                    return (Number(numerator) * 100 / Number(denominator)).toFixed(2) + '%';
                }
                if (value === null || value === undefined || value === '' || isNaN(Number(value))) return '—';
                const number = Number(value);
                return (number <= 1 ? number * 100 : number).toFixed(2) + '%';
            };
            const thresholdText = value => (value === null || value === undefined || isNaN(Number(value)))
                ? '—' : (Number(value) <= 1 ? (Number(value) * 100).toFixed(2) : Number(value)) + '%';
            const nice = key => String(key || '').toLowerCase().replace(/_/g, ' ').replace(/^./, c => c.toUpperCase());
            const levelClass = level => ({ TOP_RATED: 'text-success', ABOVE_STANDARD: 'text-success', BELOW_STANDARD: 'text-danger', STANDARD: 'text-success' }[level] || '');

            function showRate(result) {
                if (!result.success) {
                    rateBox.innerHTML = '<span class="text-danger">Could not get the rate from eBay: ' + escapeHtml(result.message || 'unknown error') + '</span>';
                    return;
                }
                const profiles = result.profiles || [];
                if (!profiles.length) { rateBox.textContent = 'eBay returned no seller standards profile.'; return; }
                let html = '<div class="d-flex flex-wrap gap-2">';
                profiles.forEach(profile => {
                    const late = (profile.metrics || []).find(m => /LATE_SHIPMENT|SHIPPING_MISS/.test(m.key));
                    const title = [profile.program && nice(profile.program.replace(/^PROGRAM_/, '')), profile.cycle && nice(profile.cycle)].filter(Boolean).join(' · ');
                    html += '<div class="lsr-stat text-start"><small>' + escapeHtml(title || 'Profile') + '</small>';
                    if (late) {
                        html += '<strong class="' + levelClass(profile.standards_level) + '">' + percent(late.value, late.numerator, late.denominator) + '</strong>'
                            + '<div class="small text-muted">' + (late.numerator ?? '—') + ' late of ' + (late.denominator ?? '—') + ' transactions'
                            + (late.threshold_upper !== null || late.threshold_lower !== null ? '<br>Limit ' + thresholdText(late.threshold_upper ?? late.threshold_lower) : '') + '</div>';
                    } else {
                        html += '<strong>—</strong><div class="small text-muted">No late shipment metric in this profile</div>';
                    }
                    html += '<div class="small">Level: <b class="' + levelClass(profile.standards_level) + '">' + escapeHtml(nice(profile.standards_level)) + '</b></div>';
                    html += '</div>';
                });
                html += '</div>';
                html += '<details class="mt-2"><summary class="small">All seller standard metrics</summary>';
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
                    const response = await fetch(@json(route('ebay'.$channel.'.late.shipment.report.rate')) + (refresh ? '?refresh=1' : ''), { headers: { 'Accept': 'application/json' } });
                    showRate(await response.json());
                } catch (error) {
                    showRate({ success: false, message: error.message });
                }
            }
            document.getElementById('lsrRefreshRate').addEventListener('click', () => loadRate(true));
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
            // Same colours as the On Time Delivery Rate page. Tracking uploaded is late after the Handle by time;
            // First scan is late more than 24 hours after the tracking was uploaded.
            const hours = value => Date.parse(value.replace(' ', 'T') + 'Z') / 3600000;
            const lateRules = {
                tracking_upload_date: ['handle_by_date', (uploaded, handleBy) => uploaded > handleBy],
                first_scan_date: ['tracking_upload_date', (scan, uploaded) => hours(scan) - hours(uploaded) > 24],
            };
            // true = red, false = green, null = no colour because a date is missing.
            const isLate = (row, field) => {
                const [against, rule] = lateRules[field];
                return row[field] && row[against] ? rule(row[field], row[against]) : null;
            };
            const judged = (title, field, extra) => Object.assign(date(title, field), {
                formatter: cell => {
                    const late = isLate(cell.getData(), field);
                    if (late !== null) cell.getElement().style.backgroundColor = late ? '#f8d7da' : '#d1e7dd';
                    return shortDate(cell.getValue());
                },
            }, extra);
            const list = (title, field, extra) => Object.assign({
                title, field, headerFilter: 'list', headerFilterParams: { valuesLookup: true, clearable: true }, headerFilterFunc: '=',
            }, extra);
            const yesNo = (title, field, extra) => list(title, field, Object.assign({
                hozAlign: 'center', formatter: cell => cell.getValue() === 'Yes' ? '<span class="lsr-yes">Yes</span>' : escapeHtml(cell.getValue()),
            }, extra));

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
            const trackingUrl = (number, carrier) => {
                const id = encodeURIComponent(number);
                const name = String(carrier || '').toUpperCase();
                if (/^(GFUS|CIUS)/i.test(number) || name.startsWith('GOFO')) return 'https://www.gofo.com/us/track?searchID=' + id;
                if (/^1Z/i.test(number) || name.startsWith('UPS')) return 'https://www.ups.com/track?tracknum=' + id;
                if (name.startsWith('FEDEX')) return 'https://www.fedex.com/fedextrack/?trknbr=' + id;
                if (name.startsWith('USPS') || /^9[1-5]\d{18,20}$/.test(number)) return 'https://tools.usps.com/go/TrackConfirmAction?tLabels=' + id;
                return 'https://t.17track.net/en#nums=' + id; // carrier not recognised: a tracker that finds it
            };
            const idDot = (label, urlFor) => cell => {
                const id = String(cell.getValue() || '');
                const wrap = document.createElement('span');
                if (!id) return wrap;
                wrap.className = 'lsr-id';
                wrap.innerHTML = '<span class="lsr-dot"></span><span class="lsr-pop"><strong></strong></span>';
                const url = urlFor?.(id, cell.getData());
                const shown = document.createElement(url ? 'a' : 'span');
                shown.textContent = id;
                if (url) {
                    Object.assign(shown, { href: url, target: '_blank', rel: 'noopener noreferrer', title: 'Open' });
                    shown.className = 'text-decoration-underline';
                }
                // Clicking the dot opens the link in a new tab too (for tracking: the carrier's page with this number).
                if (url) {
                    const dot = wrap.querySelector('.lsr-dot');
                    const open = document.createElement('a');
                    Object.assign(open, { href: url, target: '_blank', rel: 'noopener noreferrer', title: 'Open ' + label + ' in a new tab' });
                    open.style.cssText = 'display:inline-flex;padding:4px;cursor:pointer;';
                    dot.replaceWith(open);
                    open.append(dot);
                }
                wrap.querySelector('strong').append(shown);
                wrap.querySelector('.lsr-pop').append(copyButton(id, label));
                return wrap;
            };
            function plainTooltip(event, cell) { return escapeHtml(cell.getValue()); }
            function invTooltip(event, cell) {
                const info = cell.getData().inv_info;
                if (!info) return 'No inventory found for this row.';
                if (info.reason) return escapeHtml(info.reason);
                const sold = shortDate(info.sold_at);
                const day = shortDate(info.snapshot_date);
                const exact = info.snapshot_date === String(info.sold_at).slice(0, 10);
                return '<b>Inv ' + escapeHtml(info.closing) + '</b> on ' + escapeHtml(sold) + ' (sold, Pacific time)'
                    + '<br>Daily snapshot of ' + escapeHtml(day) + (exact ? '' : ' (latest before the sale)') + ':'
                    + '<br>Opening ' + escapeHtml(info.opening) + ' &rarr; Closing ' + escapeHtml(info.closing)
                    + '<br>Sold ' + escapeHtml(info.sold) + ', restocked ' + escapeHtml(info.restocked)
                    + '<br><span style="opacity:.7">Snapshots are daily, so this is the day\'s figure, not the exact minute.</span>';
            }

            async function saveRemark(cell) {
                const remark = String(cell.getValue() ?? '').trim();
                try {
                    const response = await fetch(@json(url('/late-shipment-report-ebay'.$channel)) + '/' + cell.getData().id + '/remark', {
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

            const table = new Tabulator('#lsr-table', {
                ajaxURL: @json(route('ebay'.$channel.'.late.shipment.report.data')),
                layout: 'fitColumns',
                columnDefaults: { hozAlign: 'center', headerHozAlign: 'center', minWidth: 56 },
                height: '68vh',
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [50, 100, 250, 500],
                paginationCounter: 'rows',
                placeholder: 'No data. Upload the late shipment report to begin.',
                columns: [
                    text('Order', 'order_number', { minWidth: 100, hozAlign: 'center', formatter: idDot('order number') }),
                    text('Item ID', 'item_id', {
                        minWidth: 100, hozAlign: 'center',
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
                    Object.assign(date('Sold', 'transaction_date'), { visible: false }),
                    date('Paid', 'payment_cleared_date'),
                    date('Handle by', 'handle_by_date'),
                    judged('Shipped', 'tracking_upload_date', { headerTooltip: 'Tracking uploaded. Red: after the Handle by time' }),
                    judged('Scan', 'first_scan_date', { headerTooltip: 'Red: more than 24 hours after the tracking was uploaded' }),
                    // Days from Shipped to Scan: the first 24 hours count as 0, then 1 for each further started day.
                    {
                        title: 'Scan days', field: 'scan_days',
                        headerTooltip: 'Days from Shipped to Scan. Up to 24 hours = 0, then 1 for each further 24 hours (or part of it)',
                        headerFilter: 'input', headerFilterFunc: '=',
                        sorter: 'number', sorterParams: { alignEmptyValues: 'bottom' },
                        mutator: (value, row) => {
                            if (!row.tracking_upload_date || !row.first_scan_date) return '';
                            const waited = hours(row.first_scan_date) - hours(row.tracking_upload_date);
                            return waited <= 24 ? 0 : Math.ceil(waited / 24) - 1;
                        },
                    },
                    Object.assign(date('Est Dlvy', 'max_estimated_delivery_date'), { headerTooltip: 'Max estimated delivery date' }),
                    Object.assign(date('Dlvd', 'delivery_scan_date'), { headerTooltip: 'Delivered (delivery scan date)' }),
                    yesNo('Counted', 'counted', { headerTooltip: 'Transaction counted in the late shipment rate' }),
                    yesNo('Tracking late', 'tracking_late'),
                    yesNo('Buyer late', 'buyer_late', { visible: false }),
                    { title: 'Handling days', field: 'stated_handling_time', visible: false, hozAlign: 'center', sorter: 'number', headerFilter: 'input', headerFilterFunc: '=' },
                    yesNo('Missed', 'handling_missed', { headerTooltip: 'Handling time missed' }),
                    {
                        title: 'Missed days', field: 'missed_days',
                        headerTooltip: 'Handling time missed by, in days. Up to 24 hours = 0, then 1 for each further 24 hours (or part of it)',
                        sorter: 'number', headerFilter: 'input', headerFilterFunc: '>=',
                        sorterParams: { alignEmptyValues: 'bottom' },
                        mutator: (value, row) => {
                            if (row.missed_hours === null || row.missed_hours === undefined || row.missed_hours === '') return '';
                            const missed = Number(row.missed_hours);
                            return missed <= 24 ? 0 : Math.ceil(missed / 24) - 1;
                        },
                    },
                    text('Tracking', 'tracking_number', { minWidth: 80, hozAlign: 'center', formatter: idDot('tracking number', (number, row) => trackingUrl(number, row.carrier)) }),
                    list('Type', 'transaction_type'),
                    list('Carrier', 'carrier'),
                    list('Service', 'carrier_service', { visible: false }),
                    list('Category', 'category', { visible: false }),
                    text('Buyer', 'buyer_id', { visible: false }),
                    text('Transaction ID', 'transaction_id', { visible: false }),
                    text('Remarks', 'remark', {
                        minWidth: 120, widthGrow: 2, editor: 'input', editorParams: { elementAttributes: { maxlength: '1000' } },
                        tooltip: plainTooltip, formatter: 'plaintext', cellEdited: saveRemark,
                    }),
                    {
                        title: 'History', field: 'remark_history', hozAlign: 'center', headerSort: false,
                        formatter: cell => (cell.getValue() || []).length
                            ? '<i class="fas fa-clock-rotate-left text-primary" title="Show history"></i> ' + cell.getValue().length : '',
                        clickPopup: (event, cell) => remarkHistory(cell.getValue() || []),
                        accessorDownload: history => (history || []).map(h => `${h.at} ${h.user || ''}: ${h.remark || '(cleared)'}`).join(' | '),
                    },
                    list('Evaluation', 'evaluation_period', { visible: false }),
                    date('Last uploaded', 'last_uploaded'),
                ],
            });

            // Totals follow the search box and the column filters.
            function summarise(rows) {
                const count = test => rows.filter(test).length;
                const missed = rows.filter(row => row.missed_hours !== null && row.missed_hours !== '');
                document.getElementById('lsrRows').textContent = rows.length;
                document.getElementById('lsrCounted').textContent = count(row => row.counted === 'Yes');
                document.getElementById('lsrMissed').textContent = count(row => row.handling_missed === 'Yes');
                document.getElementById('lsrAvg').textContent = missed.length
                    ? Math.round(missed.reduce((sum, row) => sum + Number(row.missed_hours), 0) / missed.length) : '0';
                document.getElementById('lsrTracking').textContent = count(row => row.tracking_late === 'Yes');
                document.getElementById('lsrBuyer').textContent = count(row => row.buyer_late === 'Yes');
                const scanDays = rows.map(row => row.scan_days).filter(days => days !== '' && days !== null && days !== undefined && !isNaN(Number(days)));
                document.getElementById('lsrAvgScan').textContent = scanDays.length
                    ? Math.round(scanDays.reduce((sum, days) => sum + Number(days), 0) / scanDays.length) : '0';
                // Red cells and their share of the coloured cells.
                [['lsrShippedRed', 'tracking_upload_date'], ['lsrScanRed', 'first_scan_date']].forEach(([id, field]) => {
                    const coloured = rows.map(row => isLate(row, field)).filter(late => late !== null);
                    const red = coloured.filter(Boolean).length;
                    // The count alone sits in the badge (so Auto Task Events can read it); the share follows it.
                    document.getElementById(id).textContent = coloured.length ? red : '0';
                    document.getElementById(id + 'Pct').textContent = coloured.length ? ` (${(red * 100 / coloured.length).toFixed(0)}%)` : '';
                });
            }

            // Carrier badges count every uploaded row and filter the table when clicked.
            let selectedCarrier = null;
            function countCarriers(rows) {
                const totals = {};
                rows.forEach(row => { const name = String(row.carrier || '').trim(); if (name) totals[name] = (totals[name] || 0) + 1; });
                const holder = document.getElementById('lsrCarriers');
                holder.innerHTML = '';
                Object.entries(totals).sort((a, b) => b[1] - a[1]).slice(0, 4).forEach(([name, total]) => {
                    const badge = document.createElement('button');
                    badge.type = 'button';
                    badge.className = 'lsr-stat lsr-carrier';
                    badge.setAttribute('aria-pressed', name === selectedCarrier);
                    badge.title = 'Click to show only ' + name + '; click again to show all';
                    badge.innerHTML = '<small>' + escapeHtml(name) + ' <i class="fas fa-filter"></i></small><strong>' + total + ' (' + (total * 100 / rows.length).toFixed(0) + '%)</strong>';
                    badge.addEventListener('click', () => { selectedCarrier = selectedCarrier === name ? null : name; applyFilters(); countCarriers(table.getData()); });
                    holder.append(badge);
                });
            }

            const search = document.getElementById('lsrSearch');
            function applyFilters() {
                const term = search.value.trim().toLowerCase();
                if (!term && !selectedCarrier) { table.clearFilter(); return; }
                table.setFilter(row => (!selectedCarrier || String(row.carrier || '') === selectedCarrier)
                    && (!term || [row.order_number, row.sku, row.item_id, row.item_title, row.tracking_number, row.buyer_id]
                        .some(value => String(value || '').toLowerCase().includes(term))));
            }
            search.addEventListener('input', applyFilters);

            table.on('dataProcessed', () => { summarise(table.getData('active')); countCarriers(table.getData()); });
            table.on('dataFiltered', (filters, rows) => summarise(rows.map(row => row.getData())));

            // Excel rather than CSV, so long tracking numbers keep every digit.
            document.querySelectorAll('[data-download]').forEach(item => item.addEventListener('click', () => {
                const range = item.dataset.download;
                table.download('xlsx', 'ebay{{ $channel }}-late-shipments-' + (range === 'all' ? 'all' : 'filtered') + '.xlsx', { sheetName: 'Late shipments' }, range);
            }));

            const fileInput = document.getElementById('lsrFile');
            const button = document.getElementById('lsrUpload');
            button.addEventListener('click', () => fileInput.click());
            fileInput.addEventListener('change', async function () {
                const file = fileInput.files[0];
                if (!file) return;
                const body = new FormData();
                body.append('file', file);
                button.disabled = true;
                say('info', 'Uploading ' + file.name + '…');
                try {
                    const response = await fetch(@json(route('ebay'.$channel.'.late.shipment.report.upload')), {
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