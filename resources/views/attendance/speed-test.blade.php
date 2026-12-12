@extends('layouts.vertical', ['title' => 'Speed Test'])

@section('css')
<link rel="stylesheet" href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css">
<style>
    #speed-tests { border: 1px solid var(--bs-border-color); border-radius: .5rem; background: white; }
    #speed-tests .tabulator-header, #speed-tests .tabulator-col, #speed-tests .tabulator-footer { background: #f4f7fb; color: #344663; }
    #speed-tests .tabulator-cell, #speed-tests .tabulator-col-content { padding: .7rem; font-variant-numeric: tabular-nums; }
    #speed-tests .tabulator-row-even { background: #f8fafc; }
</style>
@endsection

@section('content')
<div class="card mt-3">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h4 class="mb-0"><i class="ri-speed-up-line me-1"></i> Speed Test</h4>
            <form class="d-flex gap-2" id="speed-search" role="search">
                <input type="search" class="form-control" placeholder="Name or email" aria-label="Name or email" maxlength="100">
                <button class="btn btn-primary" type="submit">Search</button>
            </form>
        </div>
        <p class="text-muted">Speed to the attendance server, measured from the desktop app at a random working time every 15 days. A nearby Google test can read higher. Times shown in {{ $timezone }}.</p>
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
        form.addEventListener('submit', event => {
            event.preventDefault();
            table.setPage(1);
        });
        input.addEventListener('input', () => { if (!input.value) table.setPage(1); });
    })();
</script>
@endsection
