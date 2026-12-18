@extends('layouts.vertical', ['title' => $title ?? 'Shift Timings'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .tabulator { border: 1px solid #dee2e6; border-radius: 8px; font-size: 13px; }
        .tabulator .tabulator-header { background: #f8f9fa; border-bottom: 1px solid #dee2e6; }
        .tabulator-col .tabulator-col-sorter { display: none !important; }
        .tabulator .tabulator-cell.shift-cell { background: #f8fbff; }
        .tabulator .tabulator-cell.shift-cell input { width: 100%; border: 1px solid #93c5fd; border-radius: 4px; padding: 2px 4px; }
        .shift-saved { color: #16a34a; font-weight: 600; }
        .shift-error { color: #dc2626; font-weight: 600; }
    </style>
@endsection

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <a href="{{ route('attendance.monitor') }}" class="small text-muted">← Monitor</a>
            <h4 class="mb-0">Shift Timings</h4>
            <div class="small text-muted">
                Set when each person must join. Times are in <strong>{{ $shift_timezone }}</strong> (24-hour).
                On the employee Activity page a <span style="color:#ea580c;font-weight:700">&#9650;</span> triangle appears on a day when the first login is later than
                <strong>shift start + {{ $grace_minutes }} min</strong>. People with no shift set are not checked.
                Click a Start / End cell to edit; it saves automatically.
            </div>
        </div>
        <input type="search" id="shiftSearch" class="form-control form-control-sm" style="width:220px" placeholder="Search name or email">
    </div>

    @if(! $ready)
    <div class="alert alert-warning py-2">Shift columns are missing on the server. Run <code>php artisan migrate</code>.</div>
    @endif
    <div id="shiftAlert" class="alert alert-danger py-2 d-none"></div>

    <div id="bulkBar" class="card card-body py-2 mb-2 d-flex flex-row align-items-center flex-wrap gap-2">
        <span class="fw-semibold"><span id="bulkCount">0</span> selected</span>
        <label class="small text-muted mb-0 ms-2" for="bulkStart">Start</label>
        <input type="time" id="bulkStart" class="form-control form-control-sm" style="width:120px">
        <label class="small text-muted mb-0" for="bulkEnd">End</label>
        <input type="time" id="bulkEnd" class="form-control form-control-sm" style="width:120px">
        <button type="button" id="bulkApply" class="btn btn-sm btn-primary" disabled>Apply to selected</button>
        <button type="button" id="bulkClear" class="btn btn-sm btn-outline-danger" disabled>Clear shift of selected</button>
        <button type="button" id="bulkDeselect" class="btn btn-sm btn-link" disabled>Deselect all</button>
        <span id="bulkMsg" class="small ms-auto"></span>
    </div>

    <div id="shift-table"></div>
</div>

<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const base = @json(url('/attendance/shifts'));
    const alertBox = document.getElementById('shiftAlert');
    const data = @json($rows);
    const selected = new Set();
    const fallbackAvatar = @json(asset('images/users/avatar-2.jpg'));

    function hours(start, end) {
        if (!start || !end) return '';
        const [sh, sm] = start.split(':').map(Number);
        const [eh, em] = end.split(':').map(Number);
        let mins = (eh * 60 + em) - (sh * 60 + sm);
        if (mins <= 0) mins += 24 * 60;
        return Math.floor(mins / 60) + 'h' + (mins % 60 ? ' ' + (mins % 60) + 'm' : '');
    }

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
    // Country of each person (their salary region): india / china / usa.
    const flags = {
        india: { code: 'in', label: 'India' },
        china: { code: 'cn', label: 'China' },
        usa: { code: 'us', label: 'USA' },
    };

    const timeEditor = { elementAttributes: { type: 'time' } };
    const timeFormatter = (cell) => cell.getValue() || '<span class="text-muted">— set —</span>';

    const table = new Tabulator('#shift-table', {
        data: data,
        layout: 'fitColumns',
        height: 'calc(100vh - 230px)',
        placeholder: 'No employees',
        initialSort: [{ column: 'name', dir: 'asc' }],
        columns: [
            { title: '<input type="checkbox" id="selAll" title="Select all shown">', titleFormatter: 'html', hozAlign: 'center', headerHozAlign: 'center', headerSort: false, width: 44,
              formatter: (c) => '<input type="checkbox" class="sel-box" data-id="' + c.getRow().getData().id + '"' + (selected.has(c.getRow().getData().id) ? ' checked' : '') + '>' },
            { title: 'Photo', field: 'avatar_url', width: 64, hozAlign: 'center', headerSort: false, formatter: (c) => {
                const r = c.getRow().getData();
                return '<img src="' + esc(c.getValue()) + '" alt="' + esc(r.name) + '" width="32" height="32" class="rounded-circle" style="object-fit:cover" loading="lazy" onerror="this.onerror=null;this.src=&quot;' + esc(fallbackAvatar) + '&quot;">';
            } },
            { title: 'Flag', field: 'region', width: 70, hozAlign: 'center', formatter: (c) => {
                const f = flags[c.getValue()] || flags.india;
                return '<img src="https://flagcdn.com/w40/' + f.code + '.png" alt="' + f.label + '" title="' + f.label + '" width="24" height="16" style="border:1px solid #e2e8f0;border-radius:2px;vertical-align:middle"> <span class="small text-muted">' + f.code.toUpperCase() + '</span>';
            } },
            { title: 'Employee', field: 'name', minWidth: 200, formatter: (c) => {
                const r = c.getRow().getData();
                return '<div class="fw-semibold">' + esc(r.name) + '</div><div class="small text-muted">' + esc(r.email) + '</div>';
            }, variableHeight: true },
            { title: 'Designation', field: 'designation', minWidth: 160 },
            { title: 'Shift start', field: 'shift_start', width: 130, hozAlign: 'center', editor: 'input', editorParams: timeEditor, formatter: timeFormatter, cssClass: 'shift-cell' },
            { title: 'Shift end', field: 'shift_end', width: 130, hozAlign: 'center', editor: 'input', editorParams: timeEditor, formatter: timeFormatter, cssClass: 'shift-cell' },
            { title: 'Length', field: 'length', width: 100, hozAlign: 'center', formatter: (c) => {
                const r = c.getRow().getData();
                return hours(r.shift_start, r.shift_end) || '—';
            } },
            { title: 'Status', field: 'status', width: 150, formatter: (c) => c.getValue() || '' },
            { title: '', width: 80, hozAlign: 'center', headerSort: false, formatter: () => '<button type="button" class="btn btn-sm btn-outline-secondary py-0">Clear</button>', cellClick: (e, cell) => {
                const row = cell.getRow();
                save(row, '', '');
            } },
        ],
    });

    async function save(row, start, end) {
        const d = row.getData();
        alertBox.classList.add('d-none');
        if ((start === '') !== (end === '')) {
            row.update({ status: '<span class="text-muted">Set both start and end</span>' });
            return;
        }
        try {
            const res = await fetch(base + '/' + d.id, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body: JSON.stringify({ shift_start: start || null, shift_end: end || null }),
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok || !json.ok) throw new Error(json.message || ('Could not save (' + res.status + ')'));
            row.update({ shift_start: json.shift_start || '', shift_end: json.shift_end || '', status: '<span class="shift-saved">Saved</span>' });
        } catch (err) {
            row.update({ status: '<span class="shift-error">Not saved</span>' });
            alertBox.textContent = err.message || 'Could not save.';
            alertBox.classList.remove('d-none');
        }
    }

    table.on('cellEdited', (cell) => {
        const f = cell.getField();
        if (f !== 'shift_start' && f !== 'shift_end') return;
        const d = cell.getRow().getData();
        save(cell.getRow(), d.shift_start || '', d.shift_end || '');
    });

    document.getElementById('shiftSearch').addEventListener('input', (e) => {
        const q = e.target.value.trim().toLowerCase();
        if (!q) { table.clearFilter(); return; }
        table.setFilter((r) => ((r.name || '') + ' ' + (r.email || '') + ' ' + (r.designation || '')).toLowerCase().includes(q));
    });

    // ---- Bulk edit: tick people, set one start/end, apply to all ticked ----
    const bulkCount = document.getElementById('bulkCount');
    const bulkStart = document.getElementById('bulkStart');
    const bulkEnd = document.getElementById('bulkEnd');
    const bulkApply = document.getElementById('bulkApply');
    const bulkClear = document.getElementById('bulkClear');
    const bulkDeselect = document.getElementById('bulkDeselect');
    const bulkMsg = document.getElementById('bulkMsg');

    function syncBulkUi() {
        const n = selected.size;
        bulkCount.textContent = n;
        bulkApply.disabled = n === 0;
        bulkClear.disabled = n === 0;
        bulkDeselect.disabled = n === 0;
        document.querySelectorAll('.sel-box').forEach((b) => { b.checked = selected.has(Number(b.dataset.id)); });
        const all = document.getElementById('selAll');
        if (all) {
            const active = table.getRows('active');
            const ticked = active.filter((r) => selected.has(r.getData().id)).length;
            all.checked = active.length > 0 && ticked === active.length;
            all.indeterminate = ticked > 0 && ticked < active.length;
        }
    }

    document.addEventListener('change', (e) => {
        if (e.target.classList.contains('sel-box')) {
            const id = Number(e.target.dataset.id);
            e.target.checked ? selected.add(id) : selected.delete(id);
            syncBulkUi();
        } else if (e.target.id === 'selAll') {
            table.getRows('active').forEach((r) => {
                const id = r.getData().id;
                e.target.checked ? selected.add(id) : selected.delete(id);
            });
            syncBulkUi();
        }
    });
    table.on('renderComplete', syncBulkUi);
    table.on('dataFiltered', () => setTimeout(syncBulkUi, 0));
    bulkDeselect.addEventListener('click', () => { selected.clear(); syncBulkUi(); });

    async function bulkSave(start, end) {
        bulkMsg.textContent = '';
        alertBox.classList.add('d-none');
        if ((start === '') !== (end === '')) {
            bulkMsg.innerHTML = '<span class="shift-error">Set both start and end</span>';
            return;
        }
        const ids = [...selected];
        const label = start ? ('Set ' + start + ' – ' + end + ' for ' + ids.length + ' people?') : ('Clear the shift of ' + ids.length + ' people?');
        if (!confirm(label)) return;
        bulkApply.disabled = bulkClear.disabled = true;
        try {
            const res = await fetch(base + '/bulk', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body: JSON.stringify({ user_ids: ids, shift_start: start || null, shift_end: end || null }),
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok || !json.ok) throw new Error(json.message || ('Could not save (' + res.status + ')'));
            (json.user_ids || ids).forEach((id) => {
                const row = table.getRow(id);
                if (row) row.update({ shift_start: json.shift_start || '', shift_end: json.shift_end || '', status: '<span class="shift-saved">Saved</span>' });
            });
            bulkMsg.innerHTML = '<span class="shift-saved">Updated ' + json.updated + ' people</span>';
        } catch (err) {
            bulkMsg.innerHTML = '<span class="shift-error">Not saved</span>';
            alertBox.textContent = err.message || 'Could not save.';
            alertBox.classList.remove('d-none');
        } finally {
            syncBulkUi();
        }
    }
    bulkApply.addEventListener('click', () => bulkSave(bulkStart.value, bulkEnd.value));
    bulkClear.addEventListener('click', () => bulkSave('', ''));
    syncBulkUi();
})();
</script>
@endsection
