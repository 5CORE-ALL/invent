{{--
    Temu 1 PRMT ⚡ Lightning (new-temuone).
    Button + modal: Dil% slabs -> PRMT% rules for Temu 1 ('temu'). Saving the slabs starts the Lightning Deal enrollment
    (temu:dil-prmt-apply temu --lightning, see ChannelPromoPricingController::saveDilPrmtRules). Same slabs as /promotions.
    Parts: 'button' (toolbar), 'modal' (before the scripts), 'script' (inside <script>, after jQuery).
--}}
@php $tlPart = $tlPart ?? 'button'; @endphp

@if ($tlPart === 'button')
    <button type="button" class="btn btn-sm btn-warning" id="tl-open-btn"
        title="Set the Dil% slab rules that decide which Temu 1 SKUs are put in Lightning deals, and create the deals">
        <i class="fas fa-bolt me-1"></i> Temu 1 PRMT Lightning
    </button>
@endif

@if ($tlPart === 'modal')
    @include('partials.dil-prmt-modal-style')
    <div class="modal fade dpm" id="tl-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6">
                        <i class="fas fa-bolt text-warning me-1"></i> Temu 1 PRMT &mdash; Lightning deals by Dil slab
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <p class="small text-muted mb-2">
                        Set the <strong>Dil% &rarr; PRMT%</strong> slabs for Temu 1. A SKU is put in a Lightning deal when it is
                        <strong>in stock (INV &gt; 0)</strong> and its Dil falls in a slab with <strong>PRMT% above 0</strong>.
                        Changing the first row sets the following slabs to &minus;1 each (minimum 0).
                        Set a slab to <strong>0</strong> to keep its SKUs out of Lightning deals.
                    </p>
                    <div class="alert alert-info small py-2 mb-2" role="alert">
                        Temu has no &ldquo;create deal&rdquo; API: <strong>Create Lightning deals</strong> joins the SKUs to the Lightning
                        deals Temu has published that have <em>not started yet</em> (earliest first), at Temu&rsquo;s recommended deal
                        price and quantity (quantity capped by our INV). Goods where a deal price would be below cost (LP + ship) are skipped.
                        SKUs that later lose stock or their slab are flagged, because Temu has no withdraw API (remove them in Seller Center).
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:52%;">Dil%</th>
                                    <th style="width:18%;" class="text-center" title="SKUs currently in this slab">Count</th>
                                    <th style="width:30%;" class="text-end">PRMT %</th>
                                </tr>
                            </thead>
                            <tbody id="tl-tbody"></tbody>
                        </table>
                    </div>
                    <div class="mt-2 d-flex align-items-center gap-2 flex-wrap">
                        <button type="button" class="btn btn-sm btn-outline-success" id="tl-add-row"><i class="fas fa-plus me-1"></i>Add more row</button>
                        <span class="badge bg-secondary" id="tl-row-count">0 rows</span>
                        <span class="small text-muted" id="tl-count-total"></span>
                        <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="tl-restore">
                            <i class="fas fa-undo me-1"></i>Restore <span id="tl-deleted-count">0</span> deleted
                        </button>
                    </div>
                    <hr class="my-2">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <strong class="small"><i class="fas fa-bolt text-warning me-1"></i>Open Lightning deals</strong>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="tl-load-deals"><i class="fas fa-sync-alt me-1"></i>Load</button>
                    </div>
                    <div class="small mt-1" id="tl-deals"></div>
                    <div class="small text-muted mt-2" id="tl-status"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-sm btn-success" id="tl-sheet"
                        title="Save the slabs and download the Excel sheet (Goods ID, SKU, Discount %) to upload to Temu">
                        <i class="fas fa-file-excel me-1"></i>Download Excel
                    </button>
                    <button type="button" class="btn btn-sm btn-primary" id="tl-save-apply"
                        title="Save the slabs, then enroll the eligible SKUs in the Lightning deals that have not started">
                        <i class="fas fa-bolt me-1"></i>Save &amp; create Lightning deals
                    </button>
                </div>
            </div>
        </div>
    </div>
@endif

@if ($tlPart === 'script')
<script>
(function () {
    'use strict';
    const TL_CHANNEL = 'temu';
    const TL_RULES_URL = '/channel-promo-pricing/' + TL_CHANNEL + '/dil-prmt';
    const TL_DILS_URL = '{{ route("promotions.prmt.dils") }}';
    const TL_APPLY_URL = '{{ route("promotions.prmt.apply") }}';
    const TL_SHEET_URL = '{{ route("promotions.temu.slab.sheet") }}';
    const TL_DEALS_URL = '{{ route("promotions.temu.activities") }}';
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '{{ csrf_token() }}';

    let tlRules = [];
    let tlDils = null;
    let tlModal = null;

    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fmt = (n) => String(Math.round(Number(n) * 100) / 100);
    const isZeroSold = (k) => String(k || '').indexOf('0-sold-') === 0;
    const status = (t) => $('#tl-status').text(t || '');

    function builtinRange(r) {
        const key = String(r.key || '');
        if (key.indexOf('custom-') === 0 || r.deleted) return null;
        const m = /^(\d+(?:\.\d+)?)-(\d+(?:\.\d+)?)$/.exec(key);
        if (!m || isZeroSold(key)) return null;
        let lo = parseFloat(m[1]);
        let hi = parseFloat(m[2]);
        if (r.min != null && r.min !== '' && isFinite(Number(r.min))) lo = Number(r.min);
        if (key === '0-3' && Math.abs(lo - 0.01) < 0.0001) lo = 0;
        if (r.max != null && r.max !== '' && isFinite(Number(r.max))) hi = Number(r.max);
        return hi >= lo ? { min: lo, max: hi } : null;
    }

    function defaultRules() {
        const rules = [];
        let prmt = 12;
        for (let min = 0; min < 24; min += 3) {
            rules.push({ key: min + '-' + (min + 3), label: min + '–' + (min + 3) + '%', prmt: prmt });
            prmt -= 1;
        }
        rules.push({ key: '24-25', label: '24–25%', prmt: 1 });
        return rules;
    }

    function render() {
        const $tb = $('#tl-tbody').empty();
        let rowNo = 0;
        let deleted = 0;
        let firstShown = true;
        tlRules.forEach(function (r, idx) {
            if (isZeroSold(r.key) || r.key === 'eq-0') return;
            if (r.deleted) { deleted++; return; }
            rowNo++;
            const prmt = isFinite(Number(r.prmt)) ? Number(r.prmt) : 0;
            const custom = String(r.key).indexOf('custom-') === 0;
            const range = custom ? { min: r.min, max: r.max } : (builtinRange(r) || { min: '', max: '' });
            const lo = (range.min != null && range.min !== '' && isFinite(Number(range.min))) ? Number(range.min) : '';
            const hi = (range.max != null && range.max !== '' && isFinite(Number(range.max))) ? Number(range.max) : '';
            $tb.append(
                '<tr data-key="' + esc(r.key) + '"' + (custom ? ' class="tl-custom"' : '') + '>'
                + '<td><div class="d-flex align-items-center gap-1">'
                + '<span class="text-muted small" style="min-width:20px;">' + rowNo + '.</span>'
                + '<input type="number" class="form-control form-control-sm tl-range" data-bound="min" min="0" step="0.1" style="width:78px;" value="' + lo + '" title="Dil% from (inclusive)">'
                + '<span>–</span>'
                + '<input type="number" class="form-control form-control-sm tl-range" data-bound="max" min="0" step="0.1" style="width:78px;" value="' + hi + '" title="Dil% to (exclusive)">'
                + '<span>%</span>'
                + '<button type="button" class="btn btn-sm btn-outline-danger ms-auto tl-remove" title="Delete this row"><i class="fas fa-trash"></i></button>'
                + '</div></td>'
                + '<td class="text-center"><span class="badge ch-promo-dil-prmt-count tl-count">…</span></td>'
                + '<td class="text-end"><input type="number" class="form-control form-control-sm tl-input" min="0" step="0.1" value="' + prmt + '"'
                + ((!custom && firstShown) ? ' title="Changing this sets following slabs to −1 each, minimum 0"' : '') + '></td></tr>'
            );
            if (!custom) firstShown = false;
        });
        $('#tl-row-count').text(rowNo + (rowNo === 1 ? ' row' : ' rows'));
        $('#tl-restore').toggleClass('d-none', deleted === 0);
        $('#tl-deleted-count').text(deleted);
        refreshCounts();
    }

    function slabKey(dil, list) {
        if (!isFinite(dil)) return 'none';
        for (let i = 0; i < list.length; i++) {
            const c = list[i];
            if (String(c.key).indexOf('custom-') !== 0) continue;
            const lo = Number(c.min), hi = Number(c.max);
            if (c.min != null && c.max != null && isFinite(lo) && isFinite(hi) && dil >= lo && (hi === lo ? dil <= hi : dil < hi)) return c.key;
        }
        for (let i = 0; i < list.length; i++) {
            const c = list[i];
            if (String(c.key).indexOf('custom-') === 0 || c.deleted || isZeroSold(c.key)) continue;
            const range = builtinRange(c);
            if (!range) continue;
            const inclusiveMax = c.key === '24-25' || range.max === range.min;
            if (dil >= range.min && (dil < range.max || (inclusiveMax && dil <= range.max))) return c.key;
        }
        return 'none';
    }

    function refreshCounts() {
        const $rows = $('#tl-tbody tr');
        if (!$rows.length) return;
        if (!Array.isArray(tlDils)) {
            $rows.find('.tl-count').text('…');
            $('#tl-count-total').text('');
            return;
        }
        const list = readRules();
        const counts = { none: 0 };
        tlDils.forEach(function (d) {
            const k = slabKey(Number(d), list);
            counts[k] = (counts[k] || 0) + 1;
        });
        $rows.each(function () { $(this).find('.tl-count').text(counts[String($(this).attr('data-key') || '')] || 0); });
        const total = tlDils.length;
        $('#tl-count-total').text('Applied SKUs: ' + (total - counts.none) + ' of ' + total + (counts.none ? ' (' + counts.none + ' outside all ranges)' : ''));
    }

    function loadDils(force) {
        if (!force && Array.isArray(tlDils)) { refreshCounts(); return; }
        tlDils = null;
        refreshCounts();
        $.getJSON(TL_DILS_URL, { channel: TL_CHANNEL, refresh: force ? 1 : 0 }).done(function (res) {
            if (res && res.success && Array.isArray(res.dils)) tlDils = res.dils;
        }).fail(function () {
            $('#tl-count-total').text('Could not load SKU counts.');
        }).always(refreshCounts);
    }

    function readRules() {
        $('#tl-tbody tr').each(function () {
            const key = String($(this).attr('data-key') || '');
            const rule = tlRules.find((r) => r.key === key);
            if (!rule) return;
            const val = parseFloat($(this).find('.tl-input').val());
            rule.prmt = (isFinite(val) && val >= 0) ? val : 0;
            const lo = parseFloat($(this).find('.tl-range[data-bound="min"]').val());
            const hi = parseFloat($(this).find('.tl-range[data-bound="max"]').val());
            rule.min = isFinite(lo) ? Math.max(0, lo) : null;
            rule.max = isFinite(hi) ? hi : null;
            if (isFinite(rule.min) && isFinite(rule.max) && rule.max >= rule.min) {
                rule.label = fmt(rule.min) + '–' + fmt(rule.max) + '%';
            }
        });
        return tlRules.map(function (r) {
            const out = { key: r.key, label: r.label, prmt: Number(r.prmt) || 0 };
            if (String(r.key).indexOf('custom-') === 0) {
                out.min = r.min;
                out.max = r.max;
            } else {
                const range = builtinRange(r);
                if (range) { out.min = range.min; out.max = range.max; }
                out.deleted = !!r.deleted;
            }
            return out;
        });
    }

    function cascadeFromFirst() {
        const $rows = $('#tl-tbody tr').not('.tl-custom');
        const first = parseFloat($rows.eq(0).find('.tl-input').val());
        if (!isFinite(first)) return;
        $rows.each(function (i) { if (i > 0) $(this).find('.tl-input').val(Math.max(0, first - i)); });
    }

    function busy(b) { $('#tl-save-apply, #tl-sheet').prop('disabled', b); }

    // Validate, then POST the slabs. Saving a Temu channel's slabs also starts the Lightning enrollment job on the server.
    function save() {
        const dfd = $.Deferred();
        const rules = readRules();
        let bad = false;
        $('#tl-tbody tr').each(function () {
            const lo = parseFloat($(this).find('.tl-range[data-bound="min"]').val());
            const hi = parseFloat($(this).find('.tl-range[data-bound="max"]').val());
            if (!isFinite(lo) || !isFinite(hi) || lo < 0 || hi < lo) bad = true;
        });
        if (bad) {
            status('Each row needs a valid Dil% range (From ≥ 0 and To ≥ From).');
            return dfd.reject().promise();
        }
        $.ajax({
            url: TL_RULES_URL,
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            contentType: 'application/json',
            data: JSON.stringify({ rules: rules, _token: csrf() }),
        }).done(function (res) {
            if (res && Array.isArray(res.rules)) {
                tlRules = res.rules.map((r) => Object.assign({}, r));
                render();
            }
            dfd.resolve(res);
        }).fail(function (xhr) {
            status((xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save.');
            dfd.reject();
        });
        return dfd.promise();
    }

    function loadDeals() {
        const $d = $('#tl-deals').text('Loading Lightning deals from Temu…');
        $.getJSON(TL_DEALS_URL, { channel: TL_CHANNEL, activity_type: 2 }).done(function (res) {
            const list = (res && res.activities) || [];
            if (!list.length) { $d.html('<span class="text-warning">No ongoing or upcoming Lightning deals on Temu 1 right now.</span>'); return; }
            const day = (ts) => ts ? new Date(Number(ts) * 1000).toLocaleDateString() : '?';
            $d.html(list.map(function (a) {
                return '<div>#' + esc(a.activityId) + ' &mdash; ' + esc(a.activityName || '') + ' <span class="text-muted">('
                    + day(a.activityStartTime) + ' → ' + day(a.activityEndTime) + ')</span> '
                    + '<span class="badge ' + (a._status === 'Ongoing' ? 'bg-success' : 'bg-secondary') + '">' + esc(a._status) + '</span></div>';
            }).join('') + '<div class="text-muted mt-1">SKUs are enrolled only in deals that have not started.</div>');
        }).fail(function (xhr) {
            $d.html('<span class="text-danger">Could not load deals: ' + esc((xhr.responseJSON && xhr.responseJSON.message) || xhr.statusText) + '</span>');
        });
    }

    function open() {
        if (!tlModal) tlModal = new bootstrap.Modal(document.getElementById('tl-modal'));
        status('Loading…');
        tlRules = defaultRules();
        render();
        tlModal.show();
        loadDils(false);
        $.getJSON(TL_RULES_URL).done(function (res) {
            if (res && Array.isArray(res.rules) && res.rules.length) tlRules = res.rules.map((r) => Object.assign({}, r));
            render();
            status(res && res.is_default
                ? 'Using first-time defaults (0–3 … 21–24, 24–25). Save to store them.'
                : 'Loaded the Dil vs PRMT slabs of Temu 1 (same slabs as the Promotions page).');
        }).fail(function () { status('Could not load saved rules — showing defaults.'); });
    }

    $(document).on('click', '#tl-open-btn', open);
    $(document).on('input change', '#tl-tbody .tl-input', function () {
        if (this === $('#tl-tbody .tl-input').get(0)) cascadeFromFirst();
    });
    $(document).on('change', '#tl-tbody .tl-range', refreshCounts);
    $(document).on('click', '#tl-tbody .tl-remove', function (e) {
        e.preventDefault();
        readRules();
        const key = String($(this).closest('tr').attr('data-key') || '');
        const rule = tlRules.find((r) => r.key === key);
        if (!rule || !window.confirm('Delete the ' + String(rule.label || rule.key) + ' row?')) return;
        if (key.indexOf('custom-') === 0) tlRules = tlRules.filter((r) => r.key !== key); else rule.deleted = true;
        render();
        status('Row deleted. Save to store.');
    });
    $(document).on('click', '#tl-restore', function (e) {
        e.preventDefault();
        readRules();
        tlRules.forEach((r) => { if (r.deleted) r.deleted = false; });
        render();
        status('Deleted rows restored. Save to store.');
    });
    $(document).on('click', '#tl-add-row', function (e) {
        e.preventDefault();
        readRules();
        let customCount = 0;
        let start = 25;
        tlRules.forEach(function (r) {
            if (String(r.key).indexOf('custom-') !== 0) return;
            customCount++;
            if (isFinite(Number(r.max))) start = Math.max(start, Number(r.max));
        });
        if (customCount >= 30) { status('Maximum 30 extra rows.'); return; }
        tlRules.push({
            key: 'custom-' + Date.now().toString(36) + Math.floor(Math.random() * 1296).toString(36),
            label: fmt(start) + '–' + fmt(start + 5) + '%', min: start, max: start + 5, prmt: 0,
        });
        render();
        $('#tl-tbody tr.tl-custom').last().find('.tl-range[data-bound="min"]').trigger('focus').trigger('select');
        status('Row added — set Dil% range and PRMT %, then Save.');
    });
    $(document).on('click', '#tl-load-deals', loadDeals);

    $(document).on('click', '#tl-sheet', function () {
        busy(true);
        save().done(function () {
            window.location.href = TL_SHEET_URL + '?channel=' + encodeURIComponent(TL_CHANNEL);
            status('Slabs saved. Excel sheet (Goods ID, SKU, Discount %) downloading — upload it to Temu.');
        }).always(function () { busy(false); });
    });

    // Saving the slabs already starts the Lightning job (server side); the apply call only matters when that job could not start,
    // and is a no-op while one is running (it probes the same lock).
    $(document).on('click', '#tl-save-apply', function () {
        if (!window.confirm('Save the Dil slabs and enroll every eligible Temu 1 SKU (in stock, slab above 0%) in the Lightning deals that have not started yet?\n\nThe price and quantity are Temu\'s recommended deal values. Temu has no withdraw API, so enrolled goods can only be removed in Seller Center.')) return;
        busy(true);
        status('Saving slabs…');
        save().done(function (res) {
            if (res && res.lightning) {
                status('Saved. ' + res.lightning + ' Eligible = in stock, slab above 0%, deal price not below cost. Check the Promotions page Progress column for the result.');
                busy(false);
                return;
            }
            status('Saved. Starting Lightning enrollment…');
            $.ajax({
                url: TL_APPLY_URL, method: 'POST', dataType: 'json',
                headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                data: { channel: TL_CHANNEL, _token: csrf() },
            }).done(function (r) {
                status((r && r.message) || 'Started.');
            }).fail(function (xhr) {
                status((xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.lightning_error)) || (res && res.lightning_error) || 'Could not start the Lightning job.');
            }).always(function () { busy(false); });
        }).fail(function () { busy(false); });
    });
})();
</script>
@endif
