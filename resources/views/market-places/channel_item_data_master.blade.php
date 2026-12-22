@extends('layouts.vertical', ['title' => 'Channel Item Data Masters', 'sidenav' => 'condensed'])

@section('css')
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        #cidm-table .tabulator-header .tabulator-col { font-size: 12px; font-weight: 600; }
        #cidm-table .tabulator-row .tabulator-cell { padding: 6px 8px; font-size: 13px; }
        .cidm-miss { color: #b42318; font-weight: 700; text-decoration: none; cursor: pointer; }
        .cidm-miss:hover { text-decoration: underline; }
        .cidm-ok { color: #198754; font-weight: 700; }
        .cidm-filter .btn.active { background: #0d6efd; color: #fff; border-color: #0d6efd; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Channel Item Data Masters',
        'sub_title' => 'Missing specifics of every marketplace',
    ])

    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-3">
                <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
                    <span class="badge bg-danger fs-6 p-2" id="cidm-b-total" title="Missing specifics of all marketplaces added up">Missing specifics: 0</span>
                    <span class="badge bg-primary fs-6 p-2" id="cidm-b-channels" title="Marketplaces that have a saved figure">Marketplaces: 0</span>
                    <div class="btn-group cidm-filter ms-2" role="group" aria-label="Filter">
                        <button type="button" class="btn btn-sm btn-outline-primary active" data-mode="all">All</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-mode="missing">With missing</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-mode="clean">No missing</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-mode="nodata">Not opened yet</button>
                    </div>
                    <input type="text" id="cidm-search" class="form-control form-control-sm" style="max-width: 260px;" placeholder="Search marketplace" autocomplete="off">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="cidm-reload" title="Reload"><i class="mdi mdi-refresh"></i></button>
                    <button type="button" class="btn btn-sm btn-success ms-auto" id="cidm-export"><i class="mdi mdi-download"></i> Export CSV</button>
                </div>
                <div class="small text-muted mb-2">
                    Each marketplace's Item Data page saves its "Missing specifics" figure when it is opened. A marketplace shown as "Not opened yet" has no figure until its page is opened once.
                    Click a number to see the missing specifics per category.
                </div>
                <div class="alert alert-warning py-2 d-none" id="cidm-msg"></div>
                <div id="cidm-table"></div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="cidm-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="cidm-modal-title">Missing specifics</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <table class="table table-sm table-hover mb-0">
                        <thead><tr><th>Category</th><th class="text-end">Missing specifics</th><th class="text-end">Cells</th><th class="text-end">%</th></tr></thead>
                        <tbody id="cidm-modal-body"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-bottom')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
(function () {
    var DATA_URL = @json(route('channel.item.data.master.data'));
    var table = null;
    var mode = 'all';

    function esc(s) {
        return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function fmt(n) { return Number(n || 0).toLocaleString('en-US'); }

    function spark(values) {
        if (!values || values.length < 2) return '';
        var w = 90, h = 22, max = Math.max.apply(null, values), min = Math.min.apply(null, values), span = (max - min) || 1;
        var pts = values.map(function (v, i) {
            return (i * (w / (values.length - 1))).toFixed(1) + ',' + (h - 2 - ((v - min) / span) * (h - 4)).toFixed(1);
        }).join(' ');
        var down = values[values.length - 1] <= values[0];
        return '<svg width="' + w + '" height="' + h + '"><polyline fill="none" stroke="' + (down ? '#198754' : '#dc3545') + '" stroke-width="1.6" points="' + pts + '"/></svg>';
    }

    function applyFilters() {
        if (!table) return;
        var q = String($('#cidm-search').val() || '').toLowerCase().trim();
        table.setFilter(function (d) {
            if (mode === 'missing' && !(d.missing > 0)) return false;
            if (mode === 'clean' && !(d.missing === 0)) return false;
            if (mode === 'nodata' && d.missing !== null) return false;
            return !q || (String(d.channel) + ' ' + String(d.group)).toLowerCase().indexOf(q) !== -1;
        });
    }

    function openDetail(d) {
        $('#cidm-modal-title').text(d.channel + ' - missing specifics by category');
        var html = '';
        (d.categories || []).slice().sort(function (a, b) { return (b.missing || 0) - (a.missing || 0); }).forEach(function (c) {
            var cells = Number(c.cells || 0), miss = Number(c.missing || 0);
            html += '<tr><td>' + esc(c.name) + '</td><td class="text-end text-danger fw-bold">' + fmt(miss) + '</td><td class="text-end">' + fmt(cells)
                + '</td><td class="text-end">' + (cells > 0 ? (miss * 100 / cells).toFixed(1) + '%' : '') + '</td></tr>';
        });
        $('#cidm-modal-body').html(html || '<tr><td colspan="4" class="text-center text-muted py-3">No category breakdown saved.</td></tr>');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('cidm-modal')).show();
    }

    function load() {
        $('#cidm-msg').addClass('d-none');
        $.getJSON(DATA_URL).done(function (res) {
            var rows = (res && res.rows) || [];
            $('#cidm-b-total').text('Missing specifics: ' + fmt(res.total_missing));
            $('#cidm-b-channels').text('Marketplaces: ' + fmt(res.with_data) + ' of ' + fmt(rows.length) + ' have a figure');
            table.setData(rows).then(applyFilters);
        }).fail(function () {
            $('#cidm-msg').removeClass('d-none').text('Could not load the marketplaces. Reload the page.');
        });
    }

    $(function () {
        table = new Tabulator('#cidm-table', {
            layout: 'fitDataStretch',
            height: Math.max(380, window.innerHeight - 330) + 'px',
            placeholder: 'Loading marketplaces...',
            initialSort: [{ column: 'missing', dir: 'desc' }],
            columns: [
                {
                    title: 'Marketplace', field: 'channel', minWidth: 190, sorter: 'string',
                    formatter: function (cell) {
                        var d = cell.getRow().getData();
                        var name = esc(d.channel);
                        return d.url ? '<a href="' + esc(d.url) + '" class="fw-semibold" title="Open the Item Data page">' + name + '</a>' : name;
                    },
                },
                { title: 'Type', field: 'group', width: 120, sorter: 'string' },
                {
                    title: 'Missing specifics', field: 'missing', width: 150, hozAlign: 'center',
                    sorter: function (a, b) { return (a === null ? -1 : a) - (b === null ? -1 : b); },
                    formatter: function (cell) {
                        var v = cell.getValue();
                        if (v === null) return '<span class="text-muted" title="Open this marketplace\'s Item Data page once to record it">Not opened yet</span>';
                        if (v === 0) return '<span class="cidm-ok">0</span>';
                        return '<a class="cidm-miss" title="Missing specifics per category">' + fmt(v) + '</a>';
                    },
                    cellClick: function (e, cell) {
                        var d = cell.getRow().getData();
                        if (d.missing) openDetail(d);
                    },
                    bottomCalc: function (values) { return values.reduce(function (s, v) { return s + (v || 0); }, 0); },
                    bottomCalcFormatter: function (cell) { return fmt(cell.getValue()); },
                },
                {
                    title: 'Cells', field: 'cells', width: 110, hozAlign: 'center',
                    sorter: function (a, b) { return (a === null ? -1 : a) - (b === null ? -1 : b); },
                    formatter: function (cell) { var v = cell.getValue(); return v === null ? '' : fmt(v); },
                },
                {
                    title: 'Missing %', field: 'pct', width: 110, hozAlign: 'center',
                    sorter: function (a, b) { return (a === null ? -1 : a) - (b === null ? -1 : b); },
                    formatter: function (cell) { var v = cell.getValue(); return v === null ? '' : v.toFixed(1) + '%'; },
                },
                {
                    title: 'Categories', field: 'categories_count', width: 110, hozAlign: 'center',
                    sorter: function (a, b) { return (a === null ? -1 : a) - (b === null ? -1 : b); },
                    formatter: function (cell) { var v = cell.getValue(); return v === null ? '' : fmt(v); },
                },
                {
                    title: 'Change', field: 'change', width: 110, hozAlign: 'center',
                    headerTooltip: 'Missing specifics now minus the figure of the snapshot before (fewer is better)',
                    sorter: function (a, b) { return (a === null ? 0 : a) - (b === null ? 0 : b); },
                    formatter: function (cell) {
                        var v = cell.getValue();
                        if (v === null) return '';
                        if (v === 0) return '<span class="text-muted">0</span>';
                        return '<span style="color:' + (v < 0 ? '#198754' : '#dc3545') + ';font-weight:600;">' + (v > 0 ? '+' : '') + fmt(v) + '</span>';
                    },
                },
                { title: 'Trend', field: 'trend', width: 120, headerSort: false, hozAlign: 'center', formatter: function (cell) { return spark(cell.getValue()); } },
                {
                    title: 'Last snapshot', field: 'date', width: 130, hozAlign: 'center',
                    formatter: function (cell) { return cell.getValue() || ''; },
                },
            ],
        });
        table.on('tableBuilt', load);

        $('.cidm-filter').on('click', 'button', function () {
            mode = $(this).attr('data-mode');
            $('.cidm-filter button').removeClass('active');
            $(this).addClass('active');
            applyFilters();
        });
        $('#cidm-search').on('input', applyFilters);
        $('#cidm-reload').on('click', load);
        $('#cidm-export').on('click', function () {
            table.download('csv', 'channel_item_data_masters_' + new Date().toISOString().slice(0, 10) + '.csv', { bom: true });
        });
    });
})();
</script>
@endsection