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

    <div id="shift-table"></div>
</div>

<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const base = @json(url('/attendance/shifts'));
    const alertBox = document.getElementById('shiftAlert');
    const data = @json($rows);

    function hours(start, end) {
        if (!start || !end) return '';
        const [sh, sm] = start.split(':').map(Number);
        const [eh, em] = end.split(':').map(Number);
        let mins = (eh * 60 + em) - (sh * 60 + sm);
        if (mins <= 0) mins += 24 * 60;
        return Math.floor(mins / 60) + 'h' + (mins % 60 ? ' ' + (mins % 60) + 'm' : '');
    }

    const timeEditor = { elementAttributes: { type: 'time' } };
    const timeFormatter = (cell) => cell.getValue() || '<span class="text-muted">— set —</span>';

    const table = new Tabulator('#shift-table', {
        data: data,
        layout: 'fitColumns',
        height: 'calc(100vh - 230px)',
        placeholder: 'No employees',
        initialSort: [{ column: 'name', dir: 'asc' }],
        columns: [
            { title: 'Employee', field: 'name', minWidth: 200, formatter: (c) => {
                const r = c.getRow().getData();
                return '<div class="fw-semibold">' + (r.name || '') + '</div><div class="small text-muted">' + (r.email || '') + '</div>';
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
})();
</script>
@endsection
