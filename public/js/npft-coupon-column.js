/**
 * NPFT C column: NPFT% after the coupon discount, shown only on rows that have a coupon running.
 *
 *   price after coupon  P' = P × (1 − coupon% / 100)
 *   GPFT C%             = (P' × margin − ship − LP) / P' × 100        (the same GPFT formula, on the lower price)
 *   NPFT C%             = GPFT C% − Ads%                              (the same Ads% the NPFT% column takes off)
 *
 * The marketplace fee is charged on what the buyer pays, so it shrinks with the coupon; LP and shipping do not.
 * Rows with no coupon (and parent summary rows) show nothing.
 *
 * SNPFT C is the same column fed with the S PRC instead of the live price (title 'SNPFT C', field '_snpft_c').
 *
 * Usage on a page:  window.npftCouponColumn({ pct(row), price(row), margin(row), ads(row) })
 *   pct     coupon % running on the row (0 / null = none)
 *   price   the price the buyer sees before the coupon
 *   margin  take-home factor (e.g. 0.86), the same one GPFT uses
 *   ads     Ads% the page's NPFT% takes off
 * Ship and LP come from the product master fields every pricing page already has.
 */
(function () {
    function num(v) {
        var n = parseFloat(v);
        return isFinite(n) ? n : null;
    }

    function compute(row, o) {
        if (!row || row.is_parent_summary) return null;
        var pct = num(o.pct(row));
        if (!(pct > 0) || pct >= 100) return null;
        var price = num(o.price(row));
        if (!(price > 0)) return null;
        var lp = num(row.LP_productmaster);
        if (!(lp > 0)) return null;
        var ship = num(row.Ship_productmaster) || 0;
        var margin = num(o.margin(row));
        if (!(margin > 0)) return null;
        var ads = num(o.ads(row)) || 0;
        var net = price * (1 - pct / 100);
        var gpftC = ((net * margin) - ship - lp) / net * 100;
        var v = gpftC - ads;
        return isFinite(v) ? v : null;
    }

    window.npftCouponValue = compute;

    window.npftCouponColumn = function (o) {
        return {
            title: o.title || 'NPFT C',
            field: o.field || '_npft_c',
            hozAlign: 'center',
            width: 62,
            sorter: function (a, b, aRow, bRow) {
                var va = compute(aRow.getData(), o);
                var vb = compute(bRow.getData(), o);
                if (va === null && vb === null) return 0;
                if (va === null) return -1;
                if (vb === null) return 1;
                return va - vb;
            },
            headerTooltip: o.tooltip || ('NPFT% after the coupon discount: (price × (1 − coupon%) × margin − Ship − LP) ÷ (price × (1 − coupon%)) − Ads%. ' +
                'Only rows with a coupon running show a value.'),
            formatter: function (cell) {
                var row = cell.getRow().getData();
                var v = compute(row, o);
                if (v === null) return '';
                var pct = num(o.pct(row));
                var st = (window.MetricPctColors && window.MetricPctColors.styleFor('npft', v)) || '';
                var tip = (o.tipLabel || 'NPFT') + ' after the ' + (Math.round(pct * 100) / 100) + '% coupon';
                var text = v.toFixed(0) + '%';
                return st ? '<span style="' + st + '" title="' + tip + '">' + text + '</span>' : '<span title="' + tip + '">' + text + '</span>';
            },
            bottomCalc: function (values, data) {
                var sum = 0, n = 0;
                data.forEach(function (r) {
                    var v = compute(r, o);
                    if (v !== null) { sum += v; n++; }
                });
                return n ? sum / n : null;
            },
            bottomCalcFormatter: function (cell) {
                var v = cell.getValue();
                return v === null || v === undefined ? '' : '<strong>' + parseFloat(v).toFixed(2) + '%</strong>';
            }
        };
    };
})();
