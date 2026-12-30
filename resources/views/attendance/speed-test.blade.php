@extends('layouts.vertical', ['title' => 'Speed Test'])

@section('css')
<link rel="stylesheet" href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css">
<style>
    #speed-tests { border: 1px solid var(--bs-border-color); border-radius: .5rem; background: white; }
    #speed-tests .tabulator-header, #speed-tests .tabulator-col, #speed-tests .tabulator-footer { background: #f4f7fb; color: #344663; }
    #speed-tests .tabulator-cell, #speed-tests .tabulator-col-content { padding: .7rem; font-variant-numeric: tabular-nums; }
    #speed-tests .tabulator-row-even { background: #f8fafc; }
    #speed-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin-bottom: 8px; }
    #speed-toolbar > * { flex-shrink: 0; }
    #speed-toolbar h4 { font-size: 15px; white-space: nowrap; }
    #speed-note { flex: 1 1 0 !important; min-width: 0; font-size: 11.5px; line-height: 15px; }
    #speed-search { display: flex; gap: 5px; }
    #speed-search .form-control, #speed-search .btn { height: 30px; min-height: 30px; padding: 0 10px; font-size: 12px; }
    #speed-search .form-control { width: 160px; }
    @media (max-width: 767.98px) {
        #speed-note { flex: 1 0 100% !important; order: 1; }
        #speed-toolbar h4 { flex-basis: 100%; }
        #speed-search { flex: 1 1 0; min-width: 0; }
        #speed-search .form-control { width: auto; flex: 1; min-width: 0; }
    }
</style>
@endsection

@section('content')
<div class="card mt-2 mb-0">
    <div class="card-body p-2">
        <div id="speed-toolbar" data-tcb-toolbar>
            <h4 class="mb-0"><i class="ri-speed-up-line me-1"></i> Speed Test</h4>
            <p class="text-muted mb-0" id="speed-note">Speed to the attendance server, measured from the desktop app at a random working time every 15 days. A nearby Google test can read higher. Times shown in {{ $timezone }}.</p>
            <form id="speed-search" role="search">
                <input type="search" class="form-control form-control-sm" placeholder="Name or email" aria-label="Name or email" maxlength="100">
                <button class="btn btn-sm btn-primary" type="submit">Search</button>
            </form>
        </div>
        <div id="speed-tests"></div>
    </div>
</div>
@endsection

@section('script-bottom')
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
    (() => {
        const form = document.getElementById('speed-search');
        const input = form.querySelector('input');
        const number = cell => {
            const value = cell.getValue();
            return value === null || value === '' ? '' : Number(value).toFixed(2);
        };
        const table = new Tabulator('#speed-tests', {
            ajaxURL: @json(route('attendance.speed-test')),
            ajaxConfig: {headers: {Accept: 'application/json'}},
            ajaxParams: () => ({search: input.value.trim()}),
            layout: 'fitColumns',
            height: '65vh',
            pagination: true, paginationMode: 'remote', paginationSize: 50,
            sortMode: 'remote', columnHeaderSortMulti: false,
            placeholder: 'No speed tests found.',
            columnDefaults: {formatter: 'plaintext'},
            columns: [
                {title: 'Time', field: 'tested_at', minWidth: 210},
                {title: 'Status', field: 'status', headerSort: false, minWidth: 120},
                {title: 'Employee', field: 'name', minWidth: 155},
                {title: 'Email', field: 'email', minWidth: 205, widthGrow: 1.4},
                {title: 'Download (Mbps)', field: 'download_mbps', formatter: number, hozAlign: 'right', minWidth: 165},
                {title: 'Upload (Mbps)', field: 'upload_mbps', formatter: number, hozAlign: 'right', minWidth: 150},
                {title: 'Latency (ms)', field: 'latency_ms', formatter: number, hozAlign: 'right', minWidth: 140},
                {title: 'Email alert', field: 'alert', headerSort: false, minWidth: 105},
            ],
        });
        const fitTable = () => {
            const top = table.element.getBoundingClientRect().top + window.scrollY;
            table.setHeight(Math.max(320, Math.floor(window.innerHeight - top - 80)) + 'px');
        };
        table.on('tableBuilt', fitTable);
        window.addEventListener('resize', fitTable);
        form.addEventListener('submit', event => {
            event.preventDefault();
            table.setPage(1);
        });
        input.addEventListener('input', () => { if (!input.value) table.setPage(1); });
    })();
</script>
@endsection
