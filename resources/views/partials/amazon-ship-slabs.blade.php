{{-- Ship: weight-slab shipping cost for OV L30, A L30, and total INV. Parts: css, buttons, modals, script. --}}
@php $amazonShipPart = $amazonShipPart ?? 'all'; @endphp

@if($amazonShipPart === 'css' || $amazonShipPart === 'all')
        #amzShipSlabModal { --w: 1320px; }
        #amzShipSlabModal .amz-ship-cols { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--gap); align-items: start; }
        #amzShipSlabModal .amz-ship-pie { display: flex; gap: 14px; align-items: center; margin-bottom: var(--gap); }
        #amzShipSlabModal .amz-ship-pie-canvas { --s: clamp(64px, 11vh, 104px); position: relative; width: var(--s); height: var(--s); flex: 0 0 var(--s); }
        #amzShipSlabModal .amz-ship-name { font-size: 11px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--mute); }
        #amzShipSlabModal .amz-ship-total { font-size: 24px; font-weight: 800; letter-spacing: -.5px; line-height: 1.2; color: var(--acc); }
        #amzShipSlabModal .amz-ship-units { font-size: 12.5px; font-weight: 600; color: var(--mute); }
        #amzShipSlabModal .ng-table { font-size: 12px; line-height: 1.25; }
        #amzShipSlabModal .ng-table td { padding: clamp(2px, .45vh, 6px) 3px; }
        #amzShipSlabModal .ng-table th { padding: 0 3px 5px; letter-spacing: .02em; }
        #amzShipSlabModal .ng-table tbody tr:last-child td { font-weight: 800; background: var(--soft); }
        #amzShipSlabModal .ng-table tr.text-muted td { opacity: .6; }
        #amzShipSlabModal .amz-ship-swatch { display: inline-block; width: 8px; height: 8px; margin-right: 7px; border-radius: 50%; background: #e5e7eb; }
        #amzShipSlabModal .amz-ship-share { color: var(--mute); }
        @media (max-width: 1000px) {
            #amzShipSlabModal .amz-ship-cols { grid-template-columns: 1fr; }
        }
@endif

@if($amazonShipPart === 'buttons' || $amazonShipPart === 'all')
                    <button type="button" class="btn btn-sm amz-ng-btn amz-ng-ship" id="amz-ship-slab-btn"
                        title="Shipping cost by weight slab. OV L30, A L30, and total INV, with ship dollars.">
                        <i class="fas fa-truck"></i> Ship
                    </button>
@endif

@if($amazonShipPart === 'modals' || $amazonShipPart === 'all')
    <div class="modal fade amz-ng amz-ng-ship" id="amzShipSlabModal" tabindex="-1" aria-labelledby="amzShipSlabModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="ng-head">
                    <span class="ng-logo"><i class="fas fa-truck"></i></span>
                    <div class="ng-titles">
                        <h5 class="ng-title" id="amzShipSlabModalLabel">Ship</h5>
                        <div class="ng-sub">Weight slabs match Shipping Master. Ship $ is each SKU’s Product Master ship rate. Totals are that rate times OV L30, A L30, or INV units.</div>
                    </div>
                    <button type="button" class="ng-close" data-bs-dismiss="modal" aria-label="Close"><i class="fas fa-times"></i></button>
                </div>
                <div class="modal-body">
                    <div class="amz-ship-cols">
                        @foreach([['ov', 'OV L30 sales', 'OV L30'], ['al', 'A L30 sales', 'A L30'], ['inv', 'Total INV', 'INV']] as [$shipKey, $shipName, $shipCol])
                        <div class="ng-card amz-ship-col">
                            <div class="amz-ship-pie">
                                <div class="amz-ship-pie-canvas"><canvas id="amz-ship-pie-{{ $shipKey }}"></canvas></div>
                                <div>
                                    <div class="amz-ship-name">{{ $shipName }}</div>
                                    <div class="amz-ship-total" id="amz-ship-{{ $shipKey }}-total">—</div>
                                    <div class="amz-ship-units" id="amz-ship-{{ $shipKey }}-units"></div>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="ng-table">
                                    <thead>
                                        <tr>
                                            <th>Weight slab</th>
                                            <th class="text-end">Ship</th>
                                            <th class="text-end">{{ $shipCol }}</th>
                                            <th class="text-end">Ship total</th>
                                            <th class="text-end" title="Share of the chart">Share</th>
                                        </tr>
                                    </thead>
                                    <tbody id="amz-ship-{{ $shipKey }}-tbody"></tbody>
                                </table>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
@endif

@if($amazonShipPart === 'script' || $amazonShipPart === 'all')
        const AMZ_SHIP_SLABS = @json($shipSlabs ?? []);
        const AMZ_SHIP_PIE_COLORS = ['#0f766e', '#6f42c1', '#3b82f6', '#14b8a6', '#22c55e', '#84cc16', '#eab308', '#f59e0b', '#ea580c', '#dc3545', '#e83e8c', '#0ea5e9', '#64748b', '#1d4ed8', '#a16207'];
        const amzShipPieCharts = {};
        let amzShipPieGen = 0;

        function amzShipMoney(n) {
            const v = Number(n) || 0;
            const sign = v < 0 ? '-' : '';
            return sign + '$' + Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
        }
        function amzShipMoney2(n) {
            const v = Number(n) || 0;
            return '$' + v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
        function amzShipCount(n) {
            return Math.round(Number(n) || 0).toLocaleString('en-US');
        }
        function amzShipEachChild(fn) {
            const rows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData)) ? allTableData : [];
            rows.forEach(function(d) {
                if (typeof amzPefIsChildRow === 'function' && amzPefIsChildRow(d)) fn(d);
            });
        }
        function amzShipRateText(dollars, units, rates) {
            if (units > 0) return amzShipMoney2(dollars / units);
            const keys = Object.keys(rates || {});
            if (keys.length === 1) return amzShipMoney2(parseFloat(keys[0]));
            if (keys.length > 1) return 'mix';
            return '—';
        }
        function amzShipBuckets() {
            const slabs = (Array.isArray(AMZ_SHIP_SLABS) && AMZ_SHIP_SLABS.length)
                ? AMZ_SHIP_SLABS
                : [{ key: 'lb_0', label: '0 lb' }];
            const buckets = {};
            slabs.forEach(function(slab) {
                buckets[slab.key] = { key: slab.key, label: slab.label, ovUnits: 0, ovShip: 0, alUnits: 0, alShip: 0, invUnits: 0, invShip: 0, rates: {} };
            });
            amzShipEachChild(function(d) {
                const key = buckets[d.ship_slab] ? d.ship_slab : 'lb_0';
                if (!buckets[key]) {
                    buckets[key] = { key: key, label: key, ovUnits: 0, ovShip: 0, alUnits: 0, alShip: 0, invUnits: 0, invShip: 0, rates: {} };
                }
                const ship = parseFloat(d.Ship_productmaster) || 0;
                const ov = (typeof amzPefOvL30 === 'function') ? amzPefOvL30(d) : (Number(d.ov_l30) || 0);
                const al = (typeof amzPefAL30 === 'function') ? amzPefAL30(d) : (Number(d.A_L30) || 0);
                const inv = (typeof amzPefInv === 'function') ? amzPefInv(d) : (Number(d.INV) || 0);
                const b = buckets[key];
                b.ovUnits += ov;
                b.ovShip += ship * ov;
                b.alUnits += al;
                b.alShip += ship * al;
                b.invUnits += inv;
                b.invShip += ship * inv;
                if (ship > 0 || ov > 0 || al > 0 || inv > 0) {
                    const rateKey = ship.toFixed(2);
                    b.rates[rateKey] = (b.rates[rateKey] || 0) + 1;
                }
            });
            return slabs.map(function(slab) { return buckets[slab.key]; }).concat(
                Object.keys(buckets).filter(function(key) {
                    return !slabs.some(function(slab) { return slab.key === key; });
                }).map(function(key) { return buckets[key]; })
            );
        }
        function amzShipSectionHtml(rows, unitsKey, shipKey) {
            let units = 0;
            let dollars = 0;
            const colors = {};
            amzShipActiveSlices(rows, unitsKey, shipKey).forEach(function(s) { colors[s.key] = s.color; });
            rows.forEach(function(row) {
                units += row[unitsKey];
                dollars += row[shipKey];
            });
            const body = rows.map(function(row) {
                const quiet = row[unitsKey] <= 0 && row[shipKey] <= 0;
                const base = dollars > 0 ? row[shipKey] / dollars : (units > 0 ? row[unitsKey] / units : 0);
                return '<tr' + (quiet ? ' class="text-muted"' : '') + '>'
                    + '<td><span class="amz-ship-swatch"' + (colors[row.key] ? ' style="background:' + colors[row.key] + '"' : '') + '></span>' + row.label + '</td>'
                    + '<td class="text-end">' + amzShipRateText(row[shipKey], row[unitsKey], row.rates) + '</td>'
                    + '<td class="text-end">' + amzShipCount(row[unitsKey]) + '</td>'
                    + '<td class="text-end">' + amzShipMoney(row[shipKey]) + '</td>'
                    + '<td class="text-end amz-ship-share">' + (quiet ? '—' : Math.round(base * 100) + '%') + '</td>'
                    + '</tr>';
            });
            body.push('<tr class="fw-semibold"><td>Total</td><td class="text-end"></td>'
                + '<td class="text-end">' + amzShipCount(units) + '</td>'
                + '<td class="text-end">' + amzShipMoney(dollars) + '</td><td></td></tr>');
            return { html: body.join(''), units: units, dollars: dollars };
        }
        function amzShipDrawPieNow(id, slices, values) {
            const canvas = document.getElementById(id);
            if (!canvas || typeof Chart === 'undefined') return;
            const bound = (typeof Chart.getChart === 'function') ? Chart.getChart(canvas) : amzShipPieCharts[id];
            if (bound) bound.destroy();
            amzShipPieCharts[id] = null;
            const raw = slices.map(function(s) { return values[s.key] || 0; });
            const total = raw.reduce(function(sum, n) { return sum + n; }, 0);
            amzShipPieCharts[id] = new Chart(canvas.getContext('2d'), {
                type: 'doughnut',
                data: {
                    labels: slices.map(function(s) { return s.label; }),
                    datasets: [{
                        data: total > 0 ? raw : slices.map(function() { return 1; }),
                        backgroundColor: total > 0
                            ? slices.map(function(s) { return s.color; })
                            : slices.map(function() { return '#e2e8f0'; }),
                        borderColor: '#fff',
                        borderWidth: 1,
                    }],
                },
                options: {
                    responsive: true,
                    cutout: '62%',
                    maintainAspectRatio: false,
                    animation: false,
                    plugins: { legend: { display: false } },
                },
            });
        }
        function amzShipDrawPies(jobs) {
            const gen = ++amzShipPieGen;
            const draw = function() {
                if (gen !== amzShipPieGen) return;
                jobs.forEach(function(job) { amzShipDrawPieNow(job.id, job.slices, job.values); });
            };
            if (typeof window.loadChartJs === 'function') {
                window.loadChartJs().then(draw).catch(function() {});
                return;
            }
            draw();
        }
        function amzShipPieValues(slices, counts, dollars) {
            let dollarTotal = 0;
            slices.forEach(function(s) { dollarTotal += dollars[s.key] || 0; });
            const values = {};
            slices.forEach(function(s) {
                values[s.key] = dollarTotal > 0 ? (dollars[s.key] || 0) : (counts[s.key] || 0);
            });
            return { values: values, dollars: dollars };
        }
        function amzShipActiveSlices(rows, unitsKey, shipKey) {
            return rows.filter(function(row) { return row[unitsKey] > 0 || row[shipKey] > 0; }).map(function(row, i) {
                return { key: row.key, label: row.label, color: AMZ_SHIP_PIE_COLORS[i % AMZ_SHIP_PIE_COLORS.length] };
            });
        }
        function amzShipRefresh() {
            const rows = amzShipBuckets();
            const ov = amzShipSectionHtml(rows, 'ovUnits', 'ovShip');
            const al = amzShipSectionHtml(rows, 'alUnits', 'alShip');
            const inv = amzShipSectionHtml(rows, 'invUnits', 'invShip');
            $('#amz-ship-ov-tbody').html(ov.html);
            $('#amz-ship-al-tbody').html(al.html);
            $('#amz-ship-inv-tbody').html(inv.html);
            $('#amz-ship-ov-total').text(amzShipMoney(ov.dollars));
            $('#amz-ship-ov-units').text('ship for ' + amzShipCount(ov.units) + ' units');
            $('#amz-ship-al-total').text(amzShipMoney(al.dollars));
            $('#amz-ship-al-units').text('ship for ' + amzShipCount(al.units) + ' units');
            $('#amz-ship-inv-total').text(amzShipMoney(inv.dollars));
            $('#amz-ship-inv-units').text('ship for ' + amzShipCount(inv.units) + ' units');
            const ovSlices = amzShipActiveSlices(rows, 'ovUnits', 'ovShip');
            const alSlices = amzShipActiveSlices(rows, 'alUnits', 'alShip');
            const invSlices = amzShipActiveSlices(rows, 'invUnits', 'invShip');
            const ovCounts = {};
            const ovDollars = {};
            const alCounts = {};
            const alDollars = {};
            const invCounts = {};
            const invDollars = {};
            rows.forEach(function(row) {
                ovCounts[row.key] = row.ovUnits;
                ovDollars[row.key] = row.ovShip;
                alCounts[row.key] = row.alUnits;
                alDollars[row.key] = row.alShip;
                invCounts[row.key] = row.invUnits;
                invDollars[row.key] = row.invShip;
            });
            const ovPie = amzShipPieValues(ovSlices, ovCounts, ovDollars);
            const alPie = amzShipPieValues(alSlices, alCounts, alDollars);
            const invPie = amzShipPieValues(invSlices, invCounts, invDollars);
            const emptyPie = [{ key: 'none', label: 'None', color: '#e2e8f0' }];
            amzShipDrawPies([
                { id: 'amz-ship-pie-ov', slices: ovSlices.length ? ovSlices : emptyPie, values: ovSlices.length ? ovPie.values : { none: 0 } },
                { id: 'amz-ship-pie-al', slices: alSlices.length ? alSlices : emptyPie, values: alSlices.length ? alPie.values : { none: 0 } },
                { id: 'amz-ship-pie-inv', slices: invSlices.length ? invSlices : emptyPie, values: invSlices.length ? invPie.values : { none: 0 } },
            ]);
        }
        function bindAmzShipSlabUi() {
            $('#amz-ship-slab-btn').off('click.amzship').on('click.amzship', function(e) {
                e.preventDefault();
                const el = document.getElementById('amzShipSlabModal');
                if (el && window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(el).show();
            });
            $('#amzShipSlabModal').off('shown.bs.modal.amzship').on('shown.bs.modal.amzship', function() {
                amzShipRefresh();
            });
            $('#amzShipSlabModal').off('hidden.bs.modal.amzship').on('hidden.bs.modal.amzship', function() {
                amzShipPieGen++;
                Object.keys(amzShipPieCharts).forEach(function(id) {
                    if (amzShipPieCharts[id]) { amzShipPieCharts[id].destroy(); amzShipPieCharts[id] = null; }
                });
            });
        }
        $(function() { bindAmzShipSlabUi(); });
@endif
