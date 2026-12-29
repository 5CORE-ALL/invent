@extends('layouts.vertical', ['title' => 'Missed Tasks', 'sidenav' => 'condensed'])

@section('css')
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        /* Same colours as Task Manager (tasks/index) */
        #missed-table.tabulator .tabulator-header,
        #missed-table.tabulator .tabulator-header .tabulator-col {
            background-color: #f8f9fa;
            color: #495057;
            text-transform: uppercase;
        }
        #missed-table .tabulator-row { background: #fff; border-bottom: 1px solid #e9ecef; }
        #missed-table .tabulator-row.automated-task,
        #missed-table .tabulator-row.automated-task .tabulator-cell { background-color: #fffbea; }
        #missed-table .tabulator-row.automated-task.tabulator-row-even,
        #missed-table .tabulator-row.automated-task.tabulator-row-even .tabulator-cell { background-color: #fff7cc; }
        #missed-table .tabulator-row.automated-task:hover,
        #missed-table .tabulator-row.automated-task:hover .tabulator-cell { background-color: #fef3c7; }
        /* Event (ATE) tasks - light pink */
        #missed-table .tabulator-row.ate-task,
        #missed-table .tabulator-row.ate-task .tabulator-cell { background-color: #ffe4ef; }
        #missed-table .tabulator-row.ate-task.tabulator-row-even,
        #missed-table .tabulator-row.ate-task.tabulator-row-even .tabulator-cell { background-color: #ffd9e8; }
        #missed-table .tabulator-row.ate-task:hover,
        #missed-table .tabulator-row.ate-task:hover .tabulator-cell { background-color: #ffc9de; }
    </style>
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

            // Red warning + round D / W / M badge, as in the Task Manager TASK column.
            var scheduleBadges = { daily: ['D', 'Daily', '#0d6efd'], weekly: ['W', 'Weekly', '#6f42c1'], monthly: ['M', 'Monthly', '#0f766e'] };

            function formatTask(cell) {
                var data = cell.getData();
                var html = '<i class="mdi mdi-alert" title="Missed" style="color:#dc3545;font-size:16px;margin-right:4px;vertical-align:middle;"></i>';
                var badge = Number(data.is_ate_task) === 1
                    ? ['ATE', 'Auto Task Event', '#ec4899']
                    : Number(data.is_automate_task) === 1 && scheduleBadges[String(data.schedule_type || '').toLowerCase()];
                if (badge) {
                    html += '<span title="' + badge[1] + '" style="display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:50%;background:' + badge[2] + ';color:#fff;font-weight:700;font-size:' + (badge[0].length > 1 ? '8px' : '11px') + ';margin-right:6px;vertical-align:middle;">' + badge[0] + '</span>';
                }
                var title = document.createElement('strong');
                title.textContent = String(data.title || '').replace(/\s*\[Auto:\s*\d{1,2}-[A-Za-z]{3}-\d{2}\]\s*$/i, '');
                return html + title.outerHTML;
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
                rowFormatter: function (row) {
                    var ate = Number(row.getData().is_ate_task) === 1;
                    var automated = !ate && Number(row.getData().is_automate_task) === 1;
                    row.getElement().classList.toggle('ate-task', ate);
                    row.getElement().classList.toggle('automated-task', automated);
                    row.getElement().style.borderLeft = ate ? '4px solid #ec4899' : (automated ? '4px solid #ffc107' : '');
                },
                columns: [
                    { title: 'Date', field: 'start_date', width: 120, formatter: formatDate },
                    { title: 'Task', field: 'title', minWidth: 260, widthGrow: 3, formatter: formatTask, tooltip: function (e, cell) { return cell.getElement().textContent; } },
                    { title: 'Group', field: 'group', formatter: 'plaintext' },
                    { title: 'Assignor', field: 'assignor_name', formatter: 'plaintext' },
                    { title: 'Assignee', field: 'assignee_name', formatter: 'plaintext' },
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
