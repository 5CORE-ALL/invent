@php
    $channel = $channel ?? 'depop';
    $label = $label ?? 'Depop';
@endphp
@extends('layouts.vertical', ['title' => 'Listing '.$label, 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
    <link rel="stylesheet" href="{{ asset('css/listing-page-tools.css') }}?v=20261028-attach">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        #sheet-listing-wrap .tabulator { border: 1px solid #dee2e6; border-radius: 8px; font-size: 13px; }
        #sheet-listing-wrap .tabulator .tabulator-header { background: #00d5d5; }
        #sheet-listing-wrap .tabulator-header-filter input,
        #sheet-listing-wrap .tabulator-header-filter select {
            height: 24px;
            font-size: 12px;
            padding: 0 6px;
            min-width: 0;
        }
        #sheet-listing-wrap .sheet-row-select { height: 26px; padding: 0 14px 0 4px; font-size: 11px; font-weight: 600; min-width: 0; width: 100%; max-width: 130px; background-position: right 3px center; background-size: 10px; }
        #sheet-listing-wrap .sheet-row-select.sheet-listed-listed { color: #0a58ca; background-color: #e7f1ff; }
        #sheet-listing-wrap .sheet-row-select.sheet-listed-pending { color: #b02a37; background-color: #fdecea; }
        #sheet-listing-wrap .sheet-row-select.sheet-nr_req-req { color: #146c43; background-color: #e8f5ee; }
        #sheet-listing-wrap .sheet-row-select.sheet-nr_req-nr { color: #b02a37; background-color: #fdecea; }
        #sheet-listing-wrap .sheet-head-count {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: #084298;
            line-height: 1.1;
        }
        /* Title, counts and actions share one row, with little side padding. */
        .content-page { padding-left: 4px !important; padding-right: 4px !important; }
        .content-page .container-fluid { padding-left: 4px !important; padding-right: 4px !important; }
        .sheet-page { margin-left: 0; margin-right: 0; }
        .sheet-page > .col-12 { padding-left: 0; padding-right: 0; }
        .sheet-page .card-body { padding: 8px 6px !important; }
        #sheet-listing-toolbar #listing-refresh-btn { margin: 0 !important; padding: 0 7px !important; }
        #sheet-listing-toolbar { gap: 4px; }
        #sheet-listing-toolbar > * { flex: 0 0 auto; margin: 0; white-space: nowrap; }
        #sheet-listing-toolbar h4 { font-size: 15px; margin-right: 2px; cursor: help; }
        #sheet-listing-toolbar .sheet-stat,
        #sheet-listing-toolbar .btn,
        #sheet-listing-toolbar .mlf-btn {
            display: inline-flex;
            align-items: center;
            height: 30px;
            padding: 0 7px;
            font-size: 12px;
        }
        #sheet-listing-toolbar #sheet-search { flex: 1 1 90px; min-width: 90px; max-width: 220px; height: 30px; padding: 0 6px; }
    </style>
@endsection

@section('content')
<div class="row sheet-page">
    <div class="col-12">
        <div class="card">
            <div class="card-body">
                <div id="sheet-listing-toolbar" data-tcb-toolbar class="d-flex flex-wrap align-items-center mb-2">
                    <h4 title="No API yet. Upload current {{ $label }} listings as CSV; they are matched to CP Master. Missing = CP Master REQ with INV &gt; 0 that are not on the sheet.">Listing {{ $label }}</h4>
                    <span class="badge bg-success sheet-stat">REQ:&nbsp;<span id="sheet-req">{{ number_format((int) ($counts['REQ'] ?? 0)) }}</span></span>
                    <span class="badge bg-danger sheet-stat">NRL:&nbsp;<span id="sheet-nrl">{{ number_format((int) ($counts['NRL'] ?? 0)) }}</span></span>
                    <span class="badge bg-primary sheet-stat">Listed:&nbsp;<span id="sheet-listed">{{ number_format((int) ($counts['Listed'] ?? 0)) }}</span></span>
                    @php($missingBadgeClass = $channel === 'depop' ? 'bg-danger text-white' : 'bg-warning text-dark')
                    <span class="badge {{ $missingBadgeClass }} sheet-stat" title="Every missing SKU, including the ones with 0 inventory">Missing L = 0:&nbsp;<span id="sheet-missing">{{ number_format((int) ($counts['Pending'] ?? 0)) }}</span></span>
                    <span class="badge {{ $missingBadgeClass }} sheet-stat" title="Missing SKUs that have inventory (INV above 0)">Missing L > 0:&nbsp;<span id="sheet-missing-inv">{{ number_format((int) ($counts['PendingInv'] ?? 0)) }}</span></span>
                    <input type="search" id="sheet-search" class="form-control form-control-sm" placeholder="Search SKU">
                    <span class="badge bg-secondary sheet-stat" title="Rows ticked in the first column">Selected:&nbsp;<span id="sheet-selected">0</span></span>
                    <button type="button" class="btn btn-sm btn-outline-primary js-sheet-bulk" data-field="listed" data-value="Listed" title="Mark every selected row as Listed">Mark Listed</button>
                    <button type="button" class="btn btn-sm btn-outline-danger js-sheet-bulk" data-field="listed" data-value="Pending" title="Mark every selected row as Not Listed">Mark Not Listed</button>
                    <select id="sheet-listed-filter" class="form-select form-select-sm" style="width:auto;height:30px;" title="Filter rows by Listed status">
                        <option value="">Listed: All</option>
                        <option value="listed">Listed</option>
                        <option value="pending">Not Listed</option>
                    </select>
                    <select id="sheet-dil-filter" class="form-select form-select-sm" style="width:auto;height:30px;" title="Filter rows by DIL% (L30 / INV)">
                        <option value="">DIL: All</option>
                        <option value="gt100">DIL &gt; 100%</option>
                    </select>
                    <select id="sheet-inv-filter" class="form-select form-select-sm" style="width:auto;height:30px;" title="Filter rows by inventory">
                        <option value="">INV: All</option>
                        <option value="zero">INV = 0</option>
                        <option value="pos">INV &gt; 0</option>
                    </select>
                    <a href="{{ url('listing_'.$channel.'/template') }}" class="btn btn-sm btn-outline-primary" title="Download template">Template</a>
                    <a href="{{ url('listing_'.$channel.'/export') }}" class="btn btn-sm btn-outline-success" title="Export current sheet">Export</a>
                </div>
                <div id="sheet-listing-wrap">
                    <div id="sheet-listing-table"></div>
                </div>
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
    const csrf = '{{ csrf_token() }}';
    const importUrl = @json(url('listing_'.$channel.'/import'));
    const dataUrl = @json(url('listing_'.$channel.'/view-data'));
    const saveUrl = @json(url('listing_'.$channel.'/save-status'));
    const docUrl = @json(url('listing_'.$channel.'/doc'));
    const bulkUrl = @json(url('listing_'.$channel.'/save-status-bulk'));
    let table = null;
    // ?missing=1 / ?missing=inv (links from Missing Listing) keep showing only missing rows.
    const missingParam = new URLSearchParams(location.search).get('missing');
    const missingOnly = missingParam === 'inv' || missingParam === '1';
    let invMode = missingParam === 'inv' ? 'pos' : '';   // '' = All, 'zero' = INV = 0, 'pos' = INV > 0
    let searchQ = '';
    let dilMode = '';      // '' = All, 'gt100' = DIL above 100%
    let listedMode = '';   // '' = All, 'listed' = Listed, 'pending' = Not Listed

    function shortFilter() {
        return { headerFilter: 'input' };
    }

    function applyCounts(counts) {
        if (!counts) return;
        const set = function (id, value) {
            const el = document.getElementById(id);
            if (el && value !== undefined && value !== null) {
                el.textContent = Number(value).toLocaleString('en-US');
            }
        };
        set('sheet-req', counts.REQ);
        set('sheet-nrl', counts.NRL);
        set('sheet-listed', counts.Listed);
        set('sheet-missing', counts.Pending);
        set('sheet-missing-inv', counts.PendingInv);
    }

    function isParentRow(data) {
        return String((data && data.sku) || '').toUpperCase().indexOf('PARENT') !== -1;
    }

    // One dropdown per row. Saves {sku, <field>: value}; on failure the old value is put back.
    function dropdownFormatter(field, options) {
        return function (cell) {
            const data = cell.getRow().getData() || {};
            if (isParentRow(data)) return '';
            const current = field === 'listed'
                ? (String(data.listed || '') === 'Listed' ? 'Listed' : 'Pending')
                : (String(data.nr_req || 'REQ').toUpperCase() === 'REQ' ? 'REQ' : 'NR');
            const select = document.createElement('select');
            select.className = 'form-select form-select-sm sheet-row-select sheet-' + field + '-' + current.toLowerCase();
            options.forEach(function (opt) {
                const o = document.createElement('option');
                o.value = opt[0];
                o.textContent = opt[1];
                if (opt[0] === current) o.selected = true;
                select.appendChild(o);
            });
            ['mousedown', 'click', 'dblclick'].forEach(function (ev) {
                select.addEventListener(ev, function (e) { e.stopPropagation(); });
            });
            select.addEventListener('change', function () {
                const next = select.value;
                const row = cell.getRow();
                select.disabled = true;
                const selected = table ? table.getSelectedRows() : [];
                const revert = function () { select.value = current; select.disabled = false; };
                if (selected.length > 1 && selected.indexOf(row) !== -1) {
                    saveBulk(selected, field, next, revert);
                } else {
                    saveRowField(row, field, next, revert);
                }
            });
            return select;
        };
    }

    // Re-applying the filter redraws the table and Tabulator jumps back to the first row: put the view back where it was
    // so an edit never loses the place you were working at.
    function refreshFilterKeepScroll() {
        if (!table) return;
        const holder = table.element ? table.element.querySelector('.tabulator-tableholder') : null;
        const top = holder ? holder.scrollTop : 0;
        const left = holder ? holder.scrollLeft : 0;
        table.refreshFilter();
        if (!holder) return;
        const restore = function () { holder.scrollTop = top; holder.scrollLeft = left; };
        restore();
        requestAnimationFrame(restore);
        setTimeout(restore, 60);
    }

    // Same value for every selected row, one request, one recount.
    function saveBulk(rows, field, value, revert) {
        const skus = rows.map(function (r) { return String((r.getData() || {}).sku || ''); }).filter(Boolean);
        if (!skus.length) { if (revert) revert(); return; }
        const payload = { skus: skus };
        payload[field] = value;
        fetch(bulkUrl, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        })
        .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }, function () { return { ok: r.ok, data: {} }; }); })
        .then(function (res) {
            if (!res.ok) {
                if (revert) revert();
                const errs = res.data && res.data.errors ? Object.values(res.data.errors).join(' ') : '';
                alert(errs || (res.data && (res.data.message || res.data.error)) || 'Could not save the selected rows.');
                return;
            }
            const patch = {};
            patch[field] = value;
            rows.forEach(function (r) { r.update(patch); });
            applyCounts(res.data && res.data.counts);
            if (table) {
                refreshFilterKeepScroll();
                paintSheetHeadCounts();
            }
        })
        .catch(function () {
            if (revert) revert();
            alert('Could not save the selected rows.');
        });
    }

    function updateSelectedCount() {
        const el = document.getElementById('sheet-selected');
        if (el && table) el.textContent = String(table.getSelectedRows().length);
    }

    const PEN_SVG = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>';
    const FILE_SVG = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>';

    const LINK_SVG = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>';
    let docPop = null;
    function closeDocPop() { if (docPop) { docPop.remove(); docPop = null; } }
    // Capture phase: Tabulator and the pen buttons stop clicks from bubbling, so a plain listener never saw them.
    document.addEventListener('mousedown', function (e) { if (docPop && !docPop.contains(e.target)) closeDocPop(); }, true);
    document.addEventListener('click', function (e) { if (docPop && !docPop.contains(e.target)) closeDocPop(); }, true);
    window.addEventListener('scroll', function (e) { if (docPop && !docPop.contains(e.target)) closeDocPop(); }, true);
    window.addEventListener('resize', closeDocPop);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeDocPop(); });

    function docRequest(form) {
        return fetch(docUrl, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: form,
        }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }, function () { return { ok: r.ok, data: {} }; }); });
    }
    function docError(res, fallback) {
        const errs = res.data && res.data.errors ? Object.values(res.data.errors).join(' ') : '';
        return errs || (res.data && (res.data.error || res.data.message)) || fallback;
    }

    // Pen menu of the Doc column: upload a file, paste a link, or remove either.
    function openDocPop(anchor, row) {
        closeDocPop();
        const data = row.getData() || {};
        const pop = document.createElement('div');
        pop.style.cssText = 'position:fixed;z-index:99999;width:300px;background:#fff;border:1px solid #ced4da;border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.18);padding:12px;font-size:13px;';
        const rect = anchor.getBoundingClientRect();
        pop.style.top = Math.min(rect.bottom + 6, window.innerHeight - 220) + 'px';
        pop.style.left = Math.max(8, Math.min(rect.left - 240, window.innerWidth - 316)) + 'px';
        pop.addEventListener('click', function (e) { e.stopPropagation(); });

        const title = document.createElement('div');
        title.style.cssText = 'font-weight:600;margin-bottom:8px;';
        title.textContent = 'Doc for ' + String(data.sku || '');
        title.style.cssText += 'display:flex;justify-content:space-between;align-items:center;';
        const x = document.createElement('button');
        x.type = 'button';
        x.setAttribute('aria-label', 'Close');
        x.style.cssText = 'border:0;background:transparent;font-size:18px;line-height:1;color:#6c757d;cursor:pointer;padding:0 2px;';
        x.innerHTML = '&times;';
        x.addEventListener('click', closeDocPop);
        title.appendChild(x);
        pop.appendChild(title);

        const status = document.createElement('div');
        status.style.cssText = 'color:#b02a37;margin-top:6px;min-height:0;';
        const busy = function (on) { pop.style.opacity = on ? '.6' : ''; pop.style.pointerEvents = on ? 'none' : ''; };
        const finish = function (res, patch) {
            busy(false);
            if (!res.ok) { status.textContent = docError(res, 'Could not save.'); return; }
            row.update(patch(res.data));
            row.reformat();
            closeDocPop();
        };

        // File
        const fileBtn = document.createElement('button');
        fileBtn.type = 'button';
        fileBtn.className = 'btn btn-sm btn-outline-secondary';
        fileBtn.style.cssText = 'width:100%;margin-bottom:10px;';
        fileBtn.textContent = data.doc_url ? 'Replace file' : 'Upload file';
        const input = document.createElement('input');
        input.type = 'file';
        input.hidden = true;
        input.accept = '.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.png,.jpg,.jpeg,.webp,.zip';
        fileBtn.addEventListener('click', function () { input.click(); });
        input.addEventListener('change', function () {
            const file = input.files && input.files[0];
            if (!file) return;
            const body = new FormData();
            body.append('sku', String(data.sku || ''));
            body.append('file', file);
            busy(true);
            docRequest(body).then(function (res) {
                finish(res, function (d) { return { doc_url: d.doc_url, doc_name: d.doc_name }; });
            }, function () { busy(false); status.textContent = 'Could not upload the doc.'; });
        });
        pop.appendChild(fileBtn);
        pop.appendChild(input);
        if (data.doc_url) {
            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'btn btn-sm btn-link text-danger p-0';
            rm.style.cssText = 'margin:-4px 0 10px;display:block;';
            rm.textContent = 'Remove file (' + String(data.doc_name || 'file') + ')';
            rm.addEventListener('click', function () {
                const body = new FormData();
                body.append('sku', String(data.sku || ''));
                body.append('remove', '1');
                busy(true);
                docRequest(body).then(function (res) {
                    finish(res, function () { return { doc_url: null, doc_name: null }; });
                }, function () { busy(false); status.textContent = 'Could not remove the file.'; });
            });
            pop.appendChild(rm);
        }

        // Link
        const label = document.createElement('div');
        label.style.cssText = 'color:#6c757d;margin-bottom:4px;';
        label.textContent = 'or paste a link';
        pop.appendChild(label);
        const linkInput = document.createElement('input');
        linkInput.type = 'url';
        linkInput.className = 'form-control form-control-sm';
        linkInput.placeholder = 'https://drive.google.com/...';
        linkInput.value = data.doc_link || '';
        pop.appendChild(linkInput);
        const row2 = document.createElement('div');
        row2.style.cssText = 'display:flex;gap:6px;margin-top:8px;';
        const saveLink = function (value) {
            const body = new FormData();
            body.append('sku', String(data.sku || ''));
            body.append('link', value);
            busy(true);
            docRequest(body).then(function (res) {
                finish(res, function (d) { return { doc_link: d.doc_link || null }; });
            }, function () { busy(false); status.textContent = 'Could not save the link.'; });
        };
        const save = document.createElement('button');
        save.type = 'button';
        save.className = 'btn btn-sm btn-primary';
        save.style.flex = '1';
        save.textContent = 'Save link';
        save.addEventListener('click', function () {
            const v = linkInput.value.trim();
            if (v === '') { status.textContent = 'Paste a link first.'; return; }
            if (!/^https?:\/\//i.test(v)) { status.textContent = 'The link must start with http:// or https://'; return; }
            saveLink(v);
        });
        row2.appendChild(save);
        if (data.doc_link) {
            const clear = document.createElement('button');
            clear.type = 'button';
            clear.className = 'btn btn-sm btn-outline-danger';
            clear.textContent = 'Remove link';
            clear.addEventListener('click', function () { saveLink(''); });
            row2.appendChild(clear);
        }
        pop.appendChild(row2);
        linkInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); save.click(); } });
        pop.appendChild(status);

        document.body.appendChild(pop);
        linkInput.focus({ preventScroll: true });
    }

    function docFormatter(cell) {
        const row = cell.getRow();
        const data = row.getData() || {};
        if (isParentRow(data)) return '';
        const wrap = document.createElement('div');
        wrap.style.cssText = 'display:flex;align-items:center;justify-content:center;gap:6px;';
        const open = function (href, icon, title) {
            const a = document.createElement('a');
            a.href = href;
            a.target = '_blank';
            a.rel = 'noopener';
            a.title = title;
            a.style.cssText = 'color:#0a58ca;display:inline-flex;';
            a.innerHTML = icon;
            a.addEventListener('click', function (e) { e.stopPropagation(); });
            wrap.appendChild(a);
        };
        if (data.doc_url) open(data.doc_url, FILE_SVG, data.doc_name || 'Open doc');
        if (data.doc_link) open(data.doc_link, LINK_SVG, data.doc_link);
        const pen = document.createElement('button');
        pen.type = 'button';
        pen.title = (data.doc_url || data.doc_link) ? 'Replace or remove doc / link' : 'Add doc or link';
        pen.style.cssText = 'border:0;background:transparent;color:#495057;padding:2px;display:inline-flex;cursor:pointer;';
        pen.innerHTML = PEN_SVG;
        pen.addEventListener('click', function (e) { e.stopPropagation(); openDocPop(pen, row); });
        wrap.appendChild(pen);
        return wrap;
    }
    function saveRowField(row, field, value, revert) {
        const sku = String((row.getData() || {}).sku || '');
        const payload = { sku: sku };
        payload[field] = value;
        fetch(saveUrl, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        })
        .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }, function () { return { ok: r.ok, data: {} }; }); })
        .then(function (res) {
            if (!res.ok) {
                revert();
                alert((res.data && (res.data.message || res.data.error)) || 'Could not save.');
                return;
            }
            const patch = {};
            patch[field] = value;
            row.update(patch);
            applyCounts(res.data && res.data.counts);
            if (table) {
                refreshFilterKeepScroll();
                paintSheetHeadCounts();
            }
        })
        .catch(function () {
            revert();
            alert('Could not save.');
        });
    }

    function setSheetHeadCount(field, count) {
        const column = table && table.getColumn ? table.getColumn(field) : null;
        const header = column && column.getElement ? column.getElement() : null;
        const title = header ? header.querySelector('.tabulator-col-title') : null;
        if (!title) return;
        let badge = title.querySelector('.sheet-head-count');
        if (!badge) {
            badge = document.createElement('div');
            badge.className = 'sheet-head-count';
            title.appendChild(badge);
        }
        badge.textContent = Number(count || 0).toLocaleString('en-US');
    }

    function paintSheetHeadCounts() {
        if (!table) return;
        const rows = table.getData() || [];
        let sku = 0;
        let listed = 0;
        rows.forEach(function (row) {
            const name = String(row.sku || '').trim();
            if (!name || name.toUpperCase().indexOf('PARENT') !== -1) return;
            sku += 1;
            if (String(row.listed || '') === 'Listed' && Number(row.INV || 0) > 0) {
                listed += 1;
            }
        });
        setSheetHeadCount('sku', sku);
        setSheetHeadCount('listed', listed);
    }

    function applyMissingFilter() {
        if (!table) return;
        table.setFilter(function (data) {
            if (isParentRow(data)) return false;   // PARENT rows are not listed
            const inv = Number(data.INV || 0);
            if (invMode === 'zero' && inv > 0) return false;
            if (invMode === 'pos' && inv <= 0) return false;
            const isListed = String(data.listed || '') === 'Listed';
            if (listedMode === 'listed' && !isListed) return false;
            if (listedMode === 'pending' && isListed) return false;
            if (dilMode === 'gt100') {
                const dilInv = Number(data.INV || 0);
                if (!(dilInv > 0 && Number(data.L30 || 0) / dilInv > 1)) return false;
            }
            if (searchQ && String(data.sku || '').toLowerCase().indexOf(searchQ) === -1) return false;
            if (missingOnly) {
                return String(data.nr_req || 'REQ').toUpperCase() === 'REQ'
                    && String(data.listed || '') !== 'Listed';
            }
            return true;
        });
    }

    fetch(dataUrl, { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (res) {
            table = new Tabulator('#sheet-listing-table', {
                data: res.data || [],
                layout: 'fitColumns',
                height: 'calc(100vh - 280px)',
                placeholder: 'No CP Master SKUs',
                dataProcessed: function () {
                    paintSheetHeadCounts();
                },
                columns: [
                    {
                        formatter: 'rowSelection',
                        titleFormatter: 'rowSelection',
                        hozAlign: 'center',
                        vertAlign: 'middle',
                        headerSort: false,
                        width: 40,
                    },
                    {
                        title: 'Image',
                        field: 'image_path',
                        width: 64,
                        hozAlign: 'center',
                        vertAlign: 'middle',
                        headerSort: false,
                        formatter: function (cell) {
                            const src = String(cell.getValue() || '');
                            if (!src) return '';
                            const img = document.createElement('img');
                            img.src = src;
                            img.loading = 'lazy';
                            img.alt = '';
                            img.style.cssText = 'width:36px;height:36px;object-fit:cover;border-radius:4px;cursor:zoom-in;';
                            img.onerror = function () { img.style.display = 'none'; };
                            img.addEventListener('click', function (e) { e.stopPropagation(); window.open(src, '_blank'); });
                            return img;
                        },
                    },
                    Object.assign({ title: 'Parent', field: 'parent', minWidth: 90, widthGrow: 1 }, shortFilter()),
                    Object.assign({ title: 'SKU', field: 'sku', minWidth: 150, widthGrow: 3 }, shortFilter()),
                    {
                        title: 'Listed',
                        field: 'listed',
                        minWidth: 120,
                        widthGrow: 1,
                        hozAlign: 'center',
                        headerSort: true,
                        headerTooltip: 'Choose Listed or Not Listed for each row',
                        formatter: dropdownFormatter('listed', [['Listed', 'Listed'], ['Pending', 'Not Listed']]),
                        headerFilter: 'list',
                        headerFilterParams: { values: { Listed: 'Listed', Pending: 'Not Listed' }, clearable: true },
                        headerFilterFunc: '=',
                    },
                    {
                        title: 'Inv History',
                        field: 'inv_7d',
                        minWidth: 80,
                        widthGrow: 1,
                        hozAlign: 'center',
                        sorter: 'number',
                        headerTooltip: 'INV of this SKU 7 days ago (Shopify daily snapshot)',
                        formatter: function (cell) {
                            const value = cell.getValue();
                            if (value === null || value === undefined || value === '') return '<span style="color:#adb5bd;" title="No snapshot 7 days ago">-</span>';
                            const date = (cell.getRow().getData() || {}).inv_7d_date;
                            return '<span title="' + (date ? 'Snapshot ' + date : '') + '">' + Number(value).toLocaleString('en-US') + '</span>';
                        },
                        headerFilter: 'input',
                    },
                    Object.assign({ title: 'INV', field: 'INV', minWidth: 70, widthGrow: 1, hozAlign: 'center' }, shortFilter()),
                    Object.assign({ title: 'L30', field: 'L30', minWidth: 70, widthGrow: 1, hozAlign: 'center', sorter: 'number', headerTooltip: 'OV L30 (same as CP Master)' }, shortFilter()),
                    Object.assign({
                        title: 'DIL%',
                        field: 'dil',
                        minWidth: 80,
                        widthGrow: 1,
                        hozAlign: 'center',
                        sorter: 'number',
                        headerTooltip: 'L30 / INV (same as CP Master)',
                        mutator: function (value, data) {
                            const inv = Number(data.INV || 0);
                            return inv > 0 ? Number(data.L30 || 0) / inv : null;
                        },
                        formatter: function (cell) {
                            const ratio = cell.getValue();
                            if (ratio === null || ratio === undefined || isNaN(ratio)) return '-';
                            const percent = ratio * 100;
                            const color = percent < 25 ? '#dc3545' : (percent < 50 ? '#1b5e20' : '#ad1457');
                            return '<span style="font-weight:700;color:' + color + ';">' + Math.round(percent) + '%</span>';
                        },
                        headerFilter: 'input',
                        headerFilterFunc: function (term, value) {
                            const t = String(term || '').replace('%', '').trim();
                            if (t === '') return true;
                            if (value === null || value === undefined) return false;
                            return String(Math.round(value * 100)).indexOf(t) !== -1;
                        },
                    }),
                    {
                        title: 'NR / REQ',
                        field: 'nr_req',
                        minWidth: 100,
                        widthGrow: 1,
                        hozAlign: 'center',
                        headerTooltip: 'Choose REQ or NR for each row',
                        formatter: dropdownFormatter('nr_req', [['REQ', 'REQ'], ['NR', 'NR']]),
                        headerFilter: 'list',
                        headerFilterParams: { values: { REQ: 'REQ', NR: 'NR' }, clearable: true },
                        headerFilterFunc: '=',
                    },
                    {
                        title: 'View',
                        field: '_view',
                        minWidth: 60,
                        widthGrow: 1,
                        hozAlign: 'center',
                        headerSort: false,
                        headerTooltip: 'Open the Listing Manager data of this SKU in a readable view with copy buttons',
                        formatter: function (cell) {
                            if (isParentRow(cell.getRow().getData())) return '';
                            return '<button type="button" class="btn btn-link btn-sm p-0" title="View listing data" style="color:#0a58ca;line-height:1;">'
                                + '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg></button>';
                        },
                        cellClick: function (e, cell) {
                            e.stopPropagation();
                            if (window.openSheetProductViewer) window.openSheetProductViewer((cell.getRow().getData() || {}).sku);
                        },
                    },
                    {
                        title: 'Doc',
                        field: 'doc_url',
                        minWidth: 70,
                        widthGrow: 1,
                        hozAlign: 'center',
                        headerSort: false,
                        headerTooltip: 'Click the pen to add a doc file or a link',
                        formatter: docFormatter,
                    },
                ],
            });
            table.on('rowSelectionChanged', updateSelectedCount);
            const invSelect = document.getElementById('sheet-inv-filter');
            if (invSelect) invSelect.value = invMode;
            applyMissingFilter();
        });

    document.getElementById('sheet-search').addEventListener('input', function () {
        searchQ = this.value.trim().toLowerCase();
        applyMissingFilter();
    });

    Array.prototype.forEach.call(document.querySelectorAll('.js-sheet-bulk'), function (btn) {
        btn.addEventListener('click', function () {
            if (!table) return;
            const rows = table.getSelectedRows();
            if (!rows.length) { alert('Tick the rows first (first column).'); return; }
            const label = btn.getAttribute('data-value') === 'Listed' ? 'Listed' : 'Not Listed';
            if (!confirm('Mark ' + rows.length + ' selected row(s) as ' + label + '?')) return;
            btn.disabled = true;
            saveBulk(rows, btn.getAttribute('data-field'), btn.getAttribute('data-value'), null);
            setTimeout(function () { btn.disabled = false; }, 1500);
        });
    });

    document.getElementById('sheet-listed-filter').addEventListener('change', function () {
        listedMode = this.value;
        applyMissingFilter();
    });

    document.getElementById('sheet-dil-filter').addEventListener('change', function () {
        dilMode = this.value;
        applyMissingFilter();
    });

    document.getElementById('sheet-inv-filter').addEventListener('change', function () {
        invMode = this.value;
        applyMissingFilter();
    });


});
</script>
@include('partials.listing-sku-search')
@include('partials.sheet-listing-product-viewer')
@include('partials.master-listing-form', ['channel' => $channel, 'label' => $label])
@endsection
