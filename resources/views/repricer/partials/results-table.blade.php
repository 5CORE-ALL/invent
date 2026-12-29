{{-- Shared Tabulator table for repricer competitor search results (renders into #resultsContent). --}}
<link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet" />
<style>
    #resultsContent .tabulator-row .tabulator-cell { white-space: normal; vertical-align: middle; overflow-wrap: anywhere; }
    #resultsContent .result-thumb { width: 56px; height: 56px; object-fit: contain; cursor: pointer; }
    #resultsContent a { color: #0066c0; }
</style>
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
window.RepricerTable = (function () {
    let table = null;

    function esc(value) {
        return String(value ?? '').replace(/[&<>"']/g, function (ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }

    function destroy() {
        if (table) {
            table.destroy();
            table = null;
        }
    }

    function link(url, text) {
        return `<a href="${esc(url)}" target="_blank" rel="noopener">${esc(text)}</a>`;
    }

    // Column builders
    const col = {
        image: function (linkOf) {
            return {
                title: 'Image', field: 'image', width: 80, hozAlign: 'center', headerSort: false,
                formatter: function (cell) {
                    const url = cell.getValue();
                    return url ? `<img class="result-thumb" src="${esc(url)}" alt="" loading="lazy">` : '—';
                },
                cellClick: function (e, cell) {
                    e.stopPropagation();
                    window.open(linkOf(cell.getData()), '_blank');
                }
            };
        },
        link: function (field, title, linkOf, options) {
            return Object.assign({
                title: title, field: field,
                formatter: function (cell) {
                    return link(linkOf(cell.getData()), cell.getValue() || (field === 'title' ? 'No title' : ''));
                }
            }, options);
        },
        money: function (field, title) {
            return {
                title: title, field: field, width: 105, hozAlign: 'right', sorter: 'number',
                formatter: function (cell) {
                    const value = parseFloat(cell.getValue());
                    return value ? `<strong>$${value.toFixed(2)}</strong>` : 'N/A';
                }
            };
        },
        shipping: function () {
            return {
                title: 'Shipping', field: 'shipping_cost', width: 105, hozAlign: 'right', sorter: 'number',
                formatter: function (cell) {
                    const raw = cell.getValue();
                    if (raw === null || raw === undefined) return '—';
                    const value = parseFloat(raw);
                    return value === 0 ? 'FREE' : `$${value.toFixed(2)}`;
                }
            };
        },
        rating: function () {
            return {
                title: 'Rating', field: 'rating', width: 100, hozAlign: 'center', sorter: 'number',
                formatter: function (cell) {
                    const value = parseFloat(cell.getValue());
                    return value ? `${value.toFixed(1)} ★` : '—';
                }
            };
        },
        count: function (field, title) {
            return {
                title: title, field: field, width: 105, hozAlign: 'right', sorter: 'number',
                formatter: function (cell) {
                    const value = cell.getValue();
                    return value === null || value === undefined || value === '' ? '—' : Number(value).toLocaleString();
                }
            };
        },
        text: function (field, title, options, fallback) {
            return Object.assign({
                title: title, field: field,
                formatter: function (cell) {
                    return esc(cell.getValue() || fallback || '—');
                }
            }, options);
        }
    };

    function render(rows, columns) {
        destroy();
        const holder = document.createElement('div');
        $('#resultsContent').empty().append(holder);

        table = new Tabulator(holder, {
            data: rows,
            layout: 'fitColumns',
            maxHeight: '75vh',
            selectableRows: true,
            columns: [{
                formatter: 'rowSelection',
                titleFormatter: 'rowSelection',
                hozAlign: 'center',
                headerHozAlign: 'center',
                headerSort: false,
                width: 50
            }].concat(columns)
        });

        table.on('rowSelectionChanged', function (data) {
            $('#selectAllCheckbox').prop('checked', data.length > 0 && data.length === rows.length);
        });
    }

    return {
        esc: esc,
        col: col,
        render: render,
        destroy: destroy,
        selected: function () { return table ? table.getSelectedData() : []; },
        selectAll: function (checked) {
            if (!table) return;
            if (checked) table.selectRow(); else table.deselectRow();
        }
    };
})();
</script>
