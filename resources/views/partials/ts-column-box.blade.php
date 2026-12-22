{{--
    Task Summary "Columns" box: the shared box from the marketplace pages (public/js/tabulator-column-box.js),
    driving this plain HTML table through a small stand-in for the Tabulator column API.

    Columns come from the <th data-col data-col-group data-col-title> headers, so a new column only needs those.
    Shown / hidden columns, their order and your own headers are remembered in this browser.
--}}
@include('partials.tabulator-column-box-css')
<style>
    .task-summary-table .ts-col-off { display: none !important; }
    /* Font Awesome is not loaded on this page. */
    #column-dropdown-menu .fa-pen::before { content: '\270E'; font-style: normal; }
    #column-dropdown-menu .fa-trash-alt::before { content: '\2715'; font-style: normal; font-weight: 700; }
</style>
{{-- Inlined, not <script src>: the CDN keeps old copies of /js files. --}}
<script>{!! file_get_contents(public_path('js/tabulator-column-box.js')) !!}</script>
<script>
    (function () {
        var table = document.querySelector('.task-summary-table');
        var menu = document.getElementById('column-dropdown-menu');
        if (!table || !menu || !table.tHead) return;

        var HIDDEN_KEY = 'taskSummaryHiddenColumns';
        var ORDER_KEY = 'taskSummaryColumnOrder';
        var headRow = table.tHead.rows[0];
        var rows = Array.prototype.slice.call(table.querySelectorAll('tbody > tr.task-summary-row'));

        // Tag every cell with its column, while cells are still in the order the server sent them.
        Array.prototype.forEach.call(headRow.cells, function (th, i) {
            rows.forEach(function (tr) {
                if (tr.cells[i]) tr.cells[i].setAttribute('data-col', th.getAttribute('data-col'));
            });
        });

        function read(key) {
            try { return JSON.parse(localStorage.getItem(key)); } catch (e) { return null; }
        }
        function write(key, value) {
            try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* storage blocked */ }
        }
        function cellsOf(field) {
            return table.querySelectorAll('tr > [data-col="' + field + '"]');
        }
        function headers() {
            return Array.prototype.slice.call(headRow.cells);
        }
        function setVisible(field, on) {
            cellsOf(field).forEach(function (cell) { cell.classList.toggle('ts-col-off', !on); });
        }
        function column(th) {
            var field = th.getAttribute('data-col');
            return {
                getField: function () { return field; },
                getDefinition: function () {
                    return {
                        field: field,
                        title: th.getAttribute('data-col-title'),
                        menuTitle: th.getAttribute('title') || '',
                        frozen: field === 'actions' || field === 'minimize'
                    };
                },
                getSubColumns: function () { return []; },
                isVisible: function () { return !th.classList.contains('ts-col-off'); },
                show: function () { setVisible(field, true); },
                hide: function () { setVisible(field, false); }
            };
        }
        function move(field, toField, after) {
            var moving = cellsOf(field);
            moving.forEach(function (cell) {
                var ref = cell.parentNode.querySelector(':scope > [data-col="' + toField + '"]');
                if (ref) cell.parentNode.insertBefore(cell, after ? ref.nextSibling : ref);
            });
        }
        var tableApi = {
            getColumns: function () { return headers().map(column); },
            getColumn: function (field) {
                var th = headRow.querySelector('[data-col="' + field + '"]');
                return th ? column(th) : false;
            },
            moveColumn: move
        };

        function hiddenFields() {
            return headers().filter(function (th) { return th.classList.contains('ts-col-off'); })
                .map(function (th) { return th.getAttribute('data-col'); });
        }
        function updateCount() {
            var count = document.getElementById('ts-colgroups-count');
            if (count) count.textContent = (headRow.cells.length - hiddenFields().length) + '/' + headRow.cells.length;
        }
        function saveVisibility() {
            write(HIDDEN_KEY, hiddenFields());
            updateCount();
        }

        // Restore the saved order, then what was hidden.
        var order = read(ORDER_KEY);
        if (Array.isArray(order)) {
            var previous = null;
            order.forEach(function (field) {
                if (!headRow.querySelector('[data-col="' + field + '"]')) return;
                if (field === 'actions' || field === 'minimize') return;
                if (previous) move(field, previous, true);
                else {
                    // The first one goes right after the fixed Actions column, when there is one.
                    var first = headRow.cells[headRow.cells[0].getAttribute('data-col') === 'actions' ? 1 : 0].getAttribute('data-col');
                    if (first !== field) move(field, first, false);
                }
                previous = field;
            });
        }
        var hidden = read(HIDDEN_KEY);
        if (!Array.isArray(hidden)) {
            // First visit since the old five-group picker: keep the groups that were switched off hidden.
            var groups = read('taskSummaryColumnGroups') || {};
            hidden = headers().filter(function (th) { return groups[th.getAttribute('data-col-group')] === false; })
                .map(function (th) { return th.getAttribute('data-col'); });
        }
        hidden.forEach(function (field) { setVisible(field, false); });
        updateCount();

        var box = createTabulatorColumnBox({
            getTable: function () { return tableApi; },
            menuId: 'column-dropdown-menu',
            toggleId: 'columnVisibilityDropdown',
            channel: 'task_summary',
            storageKey: 'task_summary',
            baseGroups: [
                { key: 'basics', label: 'Basics' },
                { key: 'attendance', label: 'Attendance' },
                { key: 'rrcl', label: 'R&R and CL' },
                { key: 'tasks', label: 'Tasks' },
                { key: 'other', label: 'Others' }
            ],
            classify: function (field) {
                var th = headRow.querySelector('[data-col="' + field + '"]');
                return th ? th.getAttribute('data-col-group') : 'other';
            },
            showAll: true,
            onVisibilityChange: saveVisibility,
            storeOrder: function (fields) { write(ORDER_KEY, fields); }
        });
        box.build();
        document.getElementById('columnVisibilityDropdown').addEventListener('show.bs.dropdown', box.build);
    })();
</script>
