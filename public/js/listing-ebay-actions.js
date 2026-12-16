/**
 * /listing-ebaytwo and /listing-ebaythree: the eBay L30 / L90 / All sales columns, their show/hide button,
 * and the Relist / Delete listing buttons. (/listing-ebay has the same code inline.)
 *
 * The page calls EbayAccountListing.init({ table: function () { return tabulatorTable; }, base: '/listing_ebaytwo' })
 * once the table exists, and puts salesColumns() / actionsColumn() in its column list.
 * The page provides showNotification, showLoader, hideLoader, applyListingFilters and calculateTotals.
 */
(function () {
    'use strict';

    var SALES_FIELDS = ['ebay_l30', 'ebay_l90', 'ebay_all_sales'];
    var settings = { table: null, base: '', rows: null, prefKey: 'listingEbayAccountSalesVisible' };

    function esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function skuKey(sku) {
        return String(sku || '').replace(/\u00a0/g, ' ').trim().toUpperCase();
    }

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function tableObj() {
        return settings.table ? settings.table() : null;
    }

    function allRows() {
        if (settings.rows) return settings.rows() || [];
        var t = tableObj();
        return t ? (t.getData() || []) : [];
    }

    function call(name) {
        var fn = window[name];
        if (typeof fn === 'function') {
            return fn.apply(window, Array.prototype.slice.call(arguments, 1));
        }
        return undefined;
    }

    function salesColumn(title, field, tooltip) {
        return {
            title: title,
            field: field,
            hozAlign: 'center',
            headerHozAlign: 'center',
            sorter: 'number',
            width: 100,
            headerTooltip: tooltip,
            formatter: function (cell) {
                var data = cell.getRow().getData();
                if (data.is_parent) return '';
                var v = parseInt(cell.getValue(), 10);
                if (!isFinite(v)) return '<span class="text-muted">\u2014</span>';
                return v > 0 ? '<span style="font-weight:600;">' + v.toLocaleString() + '</span>' : '<span class="text-muted">0</span>';
            }
        };
    }

    function salesColumns() {
        return [
            salesColumn('eBay L30', 'ebay_l30', 'Units sold on this eBay account in the last 30 days.'),
            salesColumn('eBay L90', 'ebay_l90', 'Units sold on this eBay account in the last 90 days (from the eBay orders, refreshed daily).'),
            salesColumn('All sales', 'ebay_all_sales', 'Units sold on this eBay account over all the orders eBay still returns (up to about 2 years back, refreshed daily).')
        ];
    }

    function actionsFormatter(cell) {
        var data = cell.getRow().getData();
        if (data.is_parent) return '';
        if (data.listed !== 'Listed' || !String(data.eBay_item_id || '').trim()) {
            return '<span class="text-muted" title="Only a listed SKU can be relisted or deleted">\u2014</span>';
        }
        var sku = esc(data.sku);
        return '<button type="button" class="btn btn-sm btn-outline-primary ebay-relist-btn me-1" data-sku="' + sku + '" ' +
            'style="padding:1px 6px;" title="Relist: end the live eBay listing, then publish it again"><i class="fas fa-redo"></i></button>' +
            '<button type="button" class="btn btn-sm btn-outline-danger ebay-delete-btn" data-sku="' + sku + '" ' +
            'style="padding:1px 6px;" title="Delete the live eBay listing"><i class="fas fa-trash"></i></button>';
    }

    function actionsColumn() {
        return {
            title: 'Actions',
            field: 'listing_actions',
            hozAlign: 'center',
            headerHozAlign: 'center',
            headerSort: false,
            width: 96,
            headerTooltip: 'Relist = end the live eBay listing, then publish it again. Delete = end the live eBay listing.',
            formatter: actionsFormatter
        };
    }

    // Export: what the sheet shows for the columns whose cells are buttons, links or badges.
    function exportValue(field, row) {
        switch (field) {
            case 'nr_req': return row.nr_req === 'NR' ? 'NRL' : (row.nr_req || '');
            case 'listed': return row.listed === 'Pending' ? 'Missing L' : (row.listed || '');
            case 'eBay_item_id': {
                var id = String(row.eBay_item_id || '').trim();
                return id ? 'https://www.ebay.com/itm/' + id : '';
            }
            case 'seller_item_link': {
                var sid = String(row.eBay_item_id || '').trim();
                return sid ? 'https://www.ebay.com/sh/lst/active?keyword=' + sid + '&source=filterbar&action=search' : '';
            }
            case 'std_price': {
                var v = parseFloat(row.std_price);
                return isFinite(v) && v > 0 ? v.toFixed(2) : '';
            }
        }
        return undefined;
    }

    function salesColumnsVisible() {
        var t = tableObj();
        if (!t) return true;
        return SALES_FIELDS.some(function (f) {
            var col = t.getColumn(f);
            return col && col.isVisible();
        });
    }

    function setSalesVisible(show) {
        var t = tableObj();
        if (!t) return;
        SALES_FIELDS.forEach(function (f) {
            var col = t.getColumn(f);
            if (col) {
                if (show) col.show(); else col.hide();
            }
        });
        var btn = $('#sales-toggle-btn');
        btn.find('i').attr('class', show ? 'fas fa-eye' : 'fas fa-eye-slash');
        btn.attr('title', show ? 'Hide the eBay L30, L90 and All sales columns' : 'Show the eBay L30, L90 and All sales columns');
    }

    // After Delete / Relist: the ended SKUs go to Missing L, the relisted SKU gets its new item id.
    function applyResult(res, sku) {
        var t = tableObj();
        if (!res || !t) return;
        var endedKeys = {};
        (res.skus || []).forEach(function (s) { endedKeys[skuKey(s)] = true; });
        var own = skuKey(sku);
        var patchFor = function (rowSku) {
            var k = skuKey(rowSku);
            if (!endedKeys[k]) return null;
            if (k === own && res.published && res.item_id) {
                return { eBay_item_id: String(res.item_id), listed: 'Listed' };
            }
            return { eBay_item_id: null, listed: 'Pending', buyer_link: '', seller_link: '' };
        };
        allRows().forEach(function (r) {
            var p = patchFor(r.sku);
            if (p) Object.assign(r, p);
        });
        t.getRows().forEach(function (r) {
            var p = patchFor(r.getData().sku);
            if (p) r.update(p);
        });
        call('applyListingFilters');
        call('calculateTotals');
    }

    function runAction(kind, sku) {
        sku = String(sku || '').trim();
        if (!sku || !tableObj()) return;
        var key = skuKey(sku);
        var rows = allRows();
        var row = rows.filter(function (r) { return skuKey(r.sku) === key; })[0];
        var itemId = row ? String(row.eBay_item_id || '').trim() : '';
        if (!itemId) {
            call('showNotification', 'danger', sku + ' has no live eBay listing.');
            return;
        }
        var shared = rows.filter(function (r) {
            return !r.is_parent && String(r.eBay_item_id || '').trim() === itemId && skuKey(r.sku) !== key;
        }).map(function (r) { return r.sku; });
        var msg = kind === 'relist'
            ? 'RELIST ' + sku + '?\n\nThe live eBay listing (item ' + itemId + ') will be ENDED on eBay first, then ' + sku + ' is published again as a new listing.'
            : 'DELETE the live eBay listing of ' + sku + '?\n\nThe listing (item ' + itemId + ') will be ENDED on eBay. It will show as Missing L here.';
        if (shared.length) {
            msg += '\n\nWARNING: this eBay listing is shared with ' + shared.length + ' other SKU' + (shared.length === 1 ? '' : 's') + ' (' +
                shared.slice(0, 8).join(', ') + (shared.length > 8 ? ', ...' : '') + '). Ending it ends ALL of them on eBay.';
        }
        if (!window.confirm(msg)) return;

        var buttons = $('.ebay-relist-btn, .ebay-delete-btn').prop('disabled', true);
        call('showLoader');
        $.ajax({
            url: settings.base + (kind === 'relist' ? '/relist' : '/delete-listing'),
            type: 'POST',
            data: { sku: sku },
            timeout: 330000,
            headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' }
        }).done(function (res) {
            applyResult(res, sku);
            if (res && res.success) {
                call('showNotification', 'success', res.message || 'Done.');
            } else {
                window.alert((res && res.message) || 'Something went wrong.');
            }
        }).fail(function (xhr) {
            var res = xhr.responseJSON || {};
            window.alert(res.message || (xhr.status === 0 || xhr.statusText === 'timeout'
                ? 'No answer from the server. Check eBay before trying again.'
                : 'Failed (' + xhr.status + ').'));
        }).always(function () {
            buttons.prop('disabled', false);
            call('hideLoader');
        });
    }

    function init(opts) {
        settings.table = opts.table;
        settings.base = opts.base;
        settings.rows = opts.rows || null;
        settings.prefKey = 'listingEbaySalesVisible:' + opts.base;

        var t = tableObj();
        if (t && localStorage.getItem(settings.prefKey) === '0') {
            // After the column box has applied its own saved layout.
            t.on('tableBuilt', function () {
                setTimeout(function () { setSalesVisible(false); }, 1500);
            });
        }
        $('#sales-toggle-btn').off('click.ebayAcct').on('click.ebayAcct', function () {
            var show = !salesColumnsVisible();
            setSalesVisible(show);
            localStorage.setItem(settings.prefKey, show ? '1' : '0');
        });
        $(document).off('click.ebayAcctRelist').on('click.ebayAcctRelist', '.ebay-relist-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();
            runAction('relist', String($(this).attr('data-sku') || ''));
        });
        $(document).off('click.ebayAcctDelete').on('click.ebayAcctDelete', '.ebay-delete-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();
            runAction('delete', String($(this).attr('data-sku') || ''));
        });
    }

    window.EbayAccountListing = {
        init: init,
        salesColumns: salesColumns,
        actionsColumn: actionsColumn,
        exportValue: exportValue,
        exportSkipFields: ['listing_actions', 'publish_to_marketplace', 'publish_draft']
    };
})();
