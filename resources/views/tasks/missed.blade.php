@extends('layouts.vertical', ['title' => 'Missed Tasks', 'sidenav' => 'condensed'])

@section('css')
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
@endsection

@section('content')
    <div class="container-fluid">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 my-3">
            <h4 class="mb-0">Missed Tasks <span class="badge bg-danger" id="missed-count">0</span></h4>
            <a href="{{ route('tasks.index') }}" class="btn btn-sm btn-outline-secondary">Back to Task Manager</a>
        </div>
        <p class="text-muted mb-2">Tasks that were auto-deleted because they were not done in time (last 30 days).</p>

        <div class="card">
            <div class="card-body">
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <input type="text" id="filter-title" class="form-control form-control-sm" placeholder="Search task">
                    </div>
                    <div class="col-md-4">
                        <input type="text" id="filter-assignor" class="form-control form-control-sm" placeholder="Assignor">
                    </div>
                    <div class="col-md-4">
                        <input type="text" id="filter-assignee" class="form-control form-control-sm" placeholder="Assignee">
                    </div>
                </div>
                <div id="missed-table"></div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var fields = ['title', 'assignor', 'assignee'];
            var preset = new URLSearchParams(window.location.search);
            fields.forEach(function (key) {
                document.getElementById('filter-' + key).value = preset.get(key) || '';
            });

            function formatDate(cell) {
                var value = String(cell.getValue() || '');
                var date = new Date(value.replace(' ', 'T'));
                return isNaN(date) ? '-' : date.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
            }

            var table = new Tabulator('#missed-table', {
                ajaxURL: "{{ route('tasks.missedData') }}",
                layout: 'fitColumns',
                responsiveLayout: 'collapse',
                pagination: true,
                paginationSize: 50,
                paginationSizeSelector: [25, 50, 100, 200],
                placeholder: 'No missed tasks',
                initialSort: [{ column: 'start_date', dir: 'desc' }],
                columns: [
                    { title: 'Date', field: 'start_date', width: 120, formatter: formatDate },
                    { title: 'Task', field: 'title', minWidth: 260, widthGrow: 3, formatter: 'plaintext', tooltip: true },
                    { title: 'Group', field: 'group', formatter: 'plaintext' },
                    { title: 'Assignor', field: 'assignor_name', formatter: 'plaintext' },
                    { title: 'Assignee', field: 'assignee_name', formatter: 'plaintext' },
                    { title: 'Schedule', field: 'schedule_type', width: 110, formatter: 'plaintext' },
                    {
                        title: '', width: 60, headerSort: false, hozAlign: 'center',
                        formatter: function () {
                            return '<button type="button" class="btn btn-sm btn-outline-danger" title="Delete permanently"><i class="mdi mdi-delete"></i></button>';
                        },
                        cellClick: function (e, cell) {
                            deleteRow(cell.getRow());
                        }
                    }
                ]
            });

            function deleteRow(row) {
                if (!confirm('Permanently delete this missed task record?')) return;

                fetch('/tasks/missed/' + Math.abs(row.getData().id), {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
                }).then(function (response) {
                    return response.json().then(function (body) {
                        if (!response.ok) throw new Error(body.message || 'Failed to delete task.');
                        row.delete().then(updateCount);
                    });
                }).catch(function (error) {
                    alert(error.message);
                });
            }

            function updateCount() {
                document.getElementById('missed-count').textContent = table.getDataCount('active');
            }

            function applyFilters() {
                var wanted = fields.map(function (key) {
                    return document.getElementById('filter-' + key).value.trim().toLowerCase();
                });
                var columns = ['title', 'assignor_name', 'assignee_name'];
                table.setFilter(function (data) {
                    return columns.every(function (column, i) {
                        return String(data[column] || '').toLowerCase().indexOf(wanted[i]) !== -1;
                    });
                });
                updateCount();
            }

            fields.forEach(function (key) {
                document.getElementById('filter-' + key).addEventListener('input', applyFilters);
            });
            table.on('dataProcessed', applyFilters);
            table.on('dataFiltered', function (filters, rows) {
                document.getElementById('missed-count').textContent = rows.length;
            });
        });
    </script>
@endsection
