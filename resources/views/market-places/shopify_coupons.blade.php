@extends('layouts.vertical', ['title' => 'Shopify Coupons', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .sc-badge-real { background: #198754; color: #fff; }
        .sc-badge-price { background: #6c757d; color: #fff; }
        .sc-table td, .sc-table th { vertical-align: middle; font-size: 13px; }
        .sc-skus { max-width: 260px; white-space: normal; word-break: break-word; }
        #sc-result pre { white-space: pre-wrap; margin: 0; font-size: 12px; }
        .sc-auto td { font-size: 12.5px; padding: 2px 6px; }
        .sc-chip { font-size: 12px; }
    </style>
@endsection

@section('content')
<div class="container-fluid">
    <div class="d-flex align-items-center flex-wrap gap-2 mb-2 mt-2">
        <h4 class="mb-0"><i class="fab fa-shopify me-1"></i> Shopify Coupons</h4>
        <span class="badge sc-badge-real" title="A discount CODE the customer types at checkout">Real Shopify Coupon</span>
    </div>

    <div class="alert alert-info py-2 small mb-2">
        <strong>Real coupon = a discount code</strong> (for example <code>SAVE05OFF</code>) that the customer enters at checkout.
        A <span class="badge sc-badge-price">Price Reduction</span> (lowered listing price with the old price crossed out) is
        <strong>not</strong> a coupon. Those are managed on <a href="{{ route('promotions') }}">Promotions</a> and never appear here.
        Nothing on this page changes a price, inventory or listing status.
    </div>

    @if (! $liveWrites)
        <div class="alert alert-warning py-2 small mb-2">
            <i class="fas fa-shield-alt me-1"></i> <strong>DRY RUN MODE.</strong> Live Shopify writes are switched off
            (<code>SHOPIFY_COUPONS_LIVE_WRITES=false</code>). Create / update / add / remove / activate / deactivate only
            check and show what <em>would</em> be sent. Nothing is created on Shopify and nothing is reported as created.
        </div>
    @else
        <div class="alert alert-danger py-2 small mb-2"><i class="fas fa-bolt me-1"></i> <strong>LIVE WRITES ARE ON.</strong> Changes go to the real Shopify store.</div>
    @endif

    <ul class="nav nav-tabs mb-2" id="sc-tabs">
        @foreach ($accounts as $key => $label)
            <li class="nav-item"><a href="#" class="nav-link {{ $loop->first ? 'active' : '' }}" data-account="{{ $key }}">{{ $label }}</a></li>
        @endforeach
    </ul>

    <div class="card mb-3" id="sc-auto-card"><div class="card-body py-2">
        <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
            <h6 class="mb-0"><i class="fas fa-robot me-1"></i> L30 automation <span class="text-muted small" id="sc-auto-label"></span></h6>
            <span class="badge sc-chip" id="sc-auto-chip">...</span>
            <button class="btn btn-sm btn-outline-dark ms-auto" id="sc-auto-toggle">...</button>
        </div>
        <div class="small text-muted mb-2">
            Every 10 minutes, per account on its own: refresh this account's sales, <strong>remove SKUs that sold (L30 &ge; 1)</strong>, <strong>enrol SKUs that are L30 = 0 again</strong>,
            hold anything whose sales data is unknown or stale. Eligibility is checked on the server on every change; no button here can bypass it.
        </div>
        <div class="row g-2">
            <div class="col-lg-6"><table class="table table-sm table-bordered sc-auto mb-0"><tbody id="sc-auto-times"></tbody></table></div>
            <div class="col-lg-6"><table class="table table-sm table-bordered sc-auto mb-0"><tbody id="sc-auto-counts"></tbody></table></div>
        </div>
        <div class="small mt-2" id="sc-auto-notes"></div>
    </div></div>

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card"><div class="card-body">
                <h6 class="mb-2">Permissions <span class="text-muted small" id="sc-shop"></span></h6>
                <button class="btn btn-sm btn-outline-primary mb-2" id="sc-scopes"><i class="fas fa-key me-1"></i>Check permissions (read-only)</button>
                <div class="small" id="sc-scope-out">Not checked yet.</div>
            </div></div>

            <div class="card mt-3"><div class="card-body">
                <h6 class="mb-2">Create a real coupon</h6>
                <div class="mb-2"><label class="form-label small mb-0">Coupon code</label>
                    <input id="sc-code" class="form-control form-control-sm" maxlength="64" placeholder="SAVE05OFF"></div>
                <div class="row g-2 mb-2">
                    <div class="col-5"><label class="form-label small mb-0">Discount %</label>
                        <input id="sc-pct" type="number" class="form-control form-control-sm" min="1" max="90" step="0.5" value="5"></div>
                    <div class="col-7"><label class="form-label small mb-0">Name (optional)</label>
                        <input id="sc-title" class="form-control form-control-sm" maxlength="100" placeholder="5C Coupon SAVE05OFF"></div>
                </div>
                <div class="mb-2"><label class="form-label small mb-0">SKUs (one per line, max 100)</label>
                    <textarea id="sc-skus" class="form-control form-control-sm" rows="4"></textarea></div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label small mb-0">Start (local, optional)</label>
                        <input id="sc-start" type="datetime-local" class="form-control form-control-sm"></div>
                    <div class="col-6"><label class="form-label small mb-0">End (optional)</label>
                        <input id="sc-end" type="datetime-local" class="form-control form-control-sm"></div>
                </div>
                <button class="btn btn-sm btn-success" id="sc-create"><i class="fas fa-ticket-alt me-1"></i>{{ $liveWrites ? 'Create coupon' : 'Check create (dry run)' }}</button>
            </div></div>
        </div>

        <div class="col-lg-8">
            <div class="card"><div class="card-body">
                <div class="d-flex align-items-center mb-2">
                    <h6 class="mb-0">Coupons <span class="text-muted small" id="sc-count"></span></h6>
                    <button class="btn btn-sm btn-outline-secondary ms-auto" id="sc-reload"><i class="fas fa-sync-alt"></i></button>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered sc-table mb-0">
                        <thead class="table-light"><tr>
                            <th>Type</th><th>Code</th><th class="text-end">%</th><th>SKUs</th><th>Dates</th><th>Shopify</th><th>Sync</th><th class="text-end">Used</th><th style="width:230px;">Actions</th>
                        </tr></thead>
                        <tbody id="sc-body"><tr><td colspan="9" class="text-muted">Loading...</td></tr></tbody>
                    </table>
                </div>
            </div></div>
            <div class="mt-2" id="sc-result"></div>
        </div>
    </div>
</div>
@endsection

@section('script-bottom')
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const routes = {
        list: '{{ url('/shopify-coupons') }}',
    };
    let account = document.querySelector('#sc-tabs .nav-link.active').dataset.account;

    const $ = (s) => document.querySelector(s);
    const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const base = () => routes.list + '/' + account;

    async function api(method, url, body) {
        const res = await fetch(url, {
            method, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: body ? JSON.stringify(body) : undefined,
        });
        let json = {};
        try { json = await res.json(); } catch (e) { json = { ok: false, message: 'HTTP ' + res.status }; }
        return json;
    }

    function show(r) {
        // A failure, an unverified result or a dry run is NEVER shown as success.
        let cls = 'alert-danger', head = 'FAILED';
        if (r.ok && r.dry_run) { cls = 'alert-warning'; head = 'DRY RUN (nothing sent to Shopify)'; }
        else if (r.ok) { cls = 'alert-success'; head = 'DONE (confirmed by Shopify and read back)'; }
        let extra = '';
        if (r.kind) extra += ' [' + esc(r.kind) + ']';
        let more = '';
        if (r.invalid && r.invalid.length) more += '\n' + r.invalid.map(i => ' - ' + esc(i.sku) + ': ' + esc(i.reason)).join('\n');
        if (r.missing_scopes && r.missing_scopes.length) more += '\nMissing permissions: ' + esc(r.missing_scopes.join(', '));
        if (r.planned) more += '\nWould send: ' + esc(JSON.stringify(r.planned));
        if (r.ineligible && r.ineligible.length) more += '\nNot L30 = 0:\n' + r.ineligible.map(i => ' - ' + esc(i.sku) + ' [' + esc(i.state) + ']: ' + esc(i.reason || '')).join('\n');
        if (r.removed && r.removed.length) more += '\nRemoved (sold): ' + esc(r.removed.join(', '));
        if (r.added && r.added.length) more += '\nAdded (L30 = 0 again): ' + esc(r.added.join(', '));
        if (r.held && r.held.length) more += '\nLeft untouched (L30 unknown): ' + esc(r.held.map(h => h.sku).join(', '));
        if (r.coupon_state) more += '\nCoupon state: ' + esc(r.coupon_state);
        $('#sc-result').innerHTML = '<div class="alert ' + cls + ' py-2 mb-0"><strong>' + head + extra + '</strong><pre>' + esc(r.message || '') + more + '</pre></div>';
    }

    function badge(c) {
        if (c.confirmed) return '<span class="badge bg-success">Verified</span>';
        const t = { pending: 'Not confirmed', drift: 'Differs from Shopify', failed: 'Failed' }[c.sync_status] || c.sync_status;
        return '<span class="badge bg-danger" title="' + esc(c.last_error || '') + '">' + esc(t) + '</span>';
    }

    async function load() {
        const r = await api('GET', base());
        const body = $('#sc-body'); body.innerHTML = '';
        const list = r.coupons || [];
        $('#sc-count').textContent = '(' + list.length + ')';
        if (!list.length) { body.innerHTML = '<tr><td colspan="9" class="text-muted">No coupons recorded for this account.</td></tr>'; return; }
        list.forEach(c => {
            const tr = document.createElement('tr');
            const dates = esc((c.starts_at || '').slice(0, 16).replace('T', ' ')) + ' &rarr; ' + (c.ends_at ? esc(c.ends_at.slice(0, 16).replace('T', ' ')) : 'no end');
            tr.innerHTML = '<td><span class="badge sc-badge-real">Real coupon</span></td><td><code>' + esc(c.code) + '</code></td>'
                + '<td class="text-end">' + esc(c.percentage) + '</td><td class="sc-skus">' + esc((c.skus || []).join(', ')) + '</td><td>' + dates + '</td>'
                + '<td>' + esc(c.shopify_status || '—') + '</td><td>' + badge(c) + '</td><td class="text-end">' + esc(c.usage_count ?? '—') + '</td>'
                + '<td><div class="btn-group btn-group-sm">'
                + '<button class="btn btn-outline-secondary" data-act="refresh" title="Read from Shopify">Refresh</button>'
                + '<button class="btn btn-outline-warning" data-act="l30" title="Remove SKUs that sold in the last 30 days (L30 &ge; 1)">L30</button>'
                + '<button class="btn btn-outline-primary" data-act="pct" title="Change the %">%</button>'
                + '<button class="btn btn-outline-primary" data-act="add">+SKU</button>'
                + '<button class="btn btn-outline-primary" data-act="rem">&minus;SKU</button>'
                + '<button class="btn btn-outline-success" data-act="on">On</button>'
                + '<button class="btn btn-outline-danger" data-act="off">Off</button></div></td>';
            tr.querySelectorAll('button').forEach(b => b.addEventListener('click', () => act(c, b.dataset.act)));
            body.appendChild(tr);
        });
    }

    async function act(c, a) {
        const u = base() + '/' + c.id;
        let r;
        if (a === 'refresh') r = await api('POST', u + '/refresh');
        else if (a === 'l30') {
            const rep = await api('GET', u + '/eligibility');
            if (!rep.ok) { show(rep); return; }
            const sold = (rep.members || []).filter(m => m.state === 'sold').map(m => m.sku + ' (L30 ' + m.l30 + ')');
            const other = (rep.members || []).filter(m => m.state !== 'sold' && m.state !== 'zero').length;
            const health = rep.data_health && !rep.data_health.healthy ? '\n\nSales data is NOT trustworthy: ' + rep.data_health.problems.join('; ') : '';
            if (!sold.length) { show({ ok: true, message: c.code + ': no SKU has sold (L30 = 0 for all that can be proven)' + (other ? '; ' + other + ' have unknown L30 and are left alone' : '') + '.' + health }); return; }
            if (!confirm('Remove these SKUs that SOLD in the last 30 days from ' + c.code + ' on ' + account + '? (SKUs that are L30 = 0 again are enrolled back.)\n\n' + sold.join('\n') + health)) return;
            r = await api('POST', u + '/sync-eligibility', { confirm: 1, reenroll: 1 });
        } else if (a === 'pct') {
            const v = prompt('New discount % for ' + c.code, c.percentage); if (v === null) return;
            if (!confirm('Change ' + c.code + ' to ' + v + '% on ' + account + '?')) return;
            r = await api('POST', u + '/update', { confirm: 1, percentage: v });
        } else if (a === 'add' || a === 'rem') {
            const v = prompt('SKUs to ' + (a === 'add' ? 'ADD to' : 'REMOVE from') + ' ' + c.code + ' (one per line or comma separated)'); if (!v) return;
            if (!confirm((a === 'add' ? 'Add' : 'Remove') + ' these SKUs on coupon ' + c.code + '?')) return;
            r = await api('POST', u + (a === 'add' ? '/add-items' : '/remove-items'), { confirm: 1, skus: v });
        } else if (a === 'on' || a === 'off') {
            if (!confirm((a === 'on' ? 'Activate ' : 'Deactivate ') + c.code + '? ' + (a === 'off' ? 'Shopify sets the end date to now.' : ''))) return;
            r = await api('POST', u + (a === 'on' ? '/activate' : '/deactivate'), { confirm: 1 });
        }
        show(r); load();
    }

    function iso(v) { return v ? new Date(v).toISOString() : ''; }

    $('#sc-create').addEventListener('click', async () => {
        if (!confirm('Create coupon ' + $('#sc-code').value + ' on ' + account + '?')) return;
        const r = await api('POST', base(), {
            confirm: 1, code: $('#sc-code').value, percentage: $('#sc-pct').value, title: $('#sc-title').value,
            skus: $('#sc-skus').value, starts_at: iso($('#sc-start').value), ends_at: iso($('#sc-end').value),
        });
        show(r); load();
    });

    $('#sc-scopes').addEventListener('click', async () => {
        const r = await api('GET', base() + '/scopes');
        $('#sc-shop').textContent = r.shop ? '(' + r.shop + ' · API ' + r.api_version + ')' : '';
        const rows = (r.required || []).map(s => '<div>' + esc(s) + ': ' + ((r.granted || []).includes(s) ? '<span class="text-success">GRANTED</span>' : '<span class="text-danger">MISSING</span>') + '</div>').join('');
        $('#sc-scope-out').innerHTML = rows + '<div class="mt-1 ' + (r.ok ? 'text-success' : 'text-danger') + '">' + esc(r.message) + '</div>';
    });
    $('#sc-reload').addEventListener('click', load);

    document.querySelectorAll('#sc-tabs .nav-link').forEach(t => t.addEventListener('click', (e) => {
        e.preventDefault();
        document.querySelectorAll('#sc-tabs .nav-link').forEach(x => x.classList.remove('active'));
        t.classList.add('active'); account = t.dataset.account;
        $('#sc-scope-out').textContent = 'Not checked yet.'; $('#sc-shop').textContent = ''; $('#sc-result').innerHTML = '';
        load(); loadAuto();
    }));

    // ---- automation panel (read-only status, local data) -------------------------------------------------------
    let autoState = null;
    const ago = (v) => { if (!v) return 'never'; const m = Math.round((Date.now() - new Date(v).getTime()) / 60000); const t = new Date(v).toLocaleString();
        return t + ' (' + (m < 1 ? 'just now' : m < 120 ? m + ' min ago' : m < 2880 ? Math.round(m / 60) + ' h ago' : Math.round(m / 1440) + ' d ago') + ')'; };
    const row = (k, v) => '<tr><th class="fw-normal text-muted" style="width:46%">' + k + '</th><td>' + v + '</td></tr>';

    async function loadAuto() {
        const s = await api('GET', base() + '/automation');
        autoState = s;
        if (!s.ok) { $('#sc-auto-chip').textContent = 'unavailable'; $('#sc-auto-chip').className = 'badge bg-secondary sc-chip'; return; }
        $('#sc-auto-label').textContent = '(' + s.label + ')';
        const chip = { off: ['bg-secondary', 'AUTOMATION OFF'], blocked: ['bg-dark', 'BLOCKED (see reasons below)'], dry_run: ['bg-warning text-dark', 'ON · DRY RUN (nothing is sent to Shopify)'], live: ['bg-danger', 'ON · LIVE (changes go to Shopify)'] }[s.effective];
        $('#sc-auto-chip').className = 'badge sc-chip ' + chip[0]; $('#sc-auto-chip').textContent = chip[1];
        $('#sc-auto-toggle').textContent = s.automation_enabled ? 'Turn automation OFF' : 'Turn automation ON';
        $('#sc-auto-toggle').disabled = !s.installed || (s.blocked && !s.automation_enabled);
        const fresh = s.ledger.fresh ? '<span class="badge bg-success">fresh</span>' : '<span class="badge bg-danger" title="' + esc((s.ledger.problems || []).join('; ')) + '">NOT trustworthy: coupons are not changed on it</span>';
        $('#sc-auto-times').innerHTML =
            row('Last successful sales refresh', esc(ago(s.sales_refreshed_at)) + ' ' + fresh)
          + row('Last sales refresh attempt', esc(ago(s.sales_refresh_attempted_at)) + (s.sales_refresh_ok === false ? ' <span class="badge bg-danger">failed</span>' : ''))
          + row('Last successful reconciliation', esc(ago(s.reconcile_ok_at)) + (s.reconcile_ok_at && s.reconcile_mode ? ' <span class="badge bg-light text-dark border">' + (s.reconcile_mode === 'live' ? 'live' : 'dry run') + '</span>' : ''))
          + row('Next scheduled run', s.next_run_at ? esc(new Date(s.next_run_at).toLocaleString()) + ' <span class="text-muted">(every 10 min)</span>' : '<span class="text-danger">not scheduled</span>')
          + row('Sales source', esc(s.ledger.source) + '<br><span class="text-muted">newest order in it: ' + esc(s.ledger.latest_order_at ? new Date(s.ledger.latest_order_at).toLocaleString() : '—') + '</span>');
        const c = s.counts;
        $('#sc-auto-counts').innerHTML =
            row('Eligible L30 = 0 SKUs', '<strong>' + c.eligible_zero + '</strong>')
          + row('Sold SKUs pending removal', '<strong class="' + (c.sold_pending_removal ? 'text-danger' : '') + '">' + c.sold_pending_removal + '</strong>' + (c.sold_pending_removal ? ' <span class="text-muted">' + esc(s.sold_pending_removal.slice(0, 6).join(', ')) + '</span>' : ''))
          + row('Zero-sold SKUs pending enrolment', '<strong>' + c.zero_pending_enrollment + '</strong>' + (c.zero_pending_enrollment ? ' <span class="text-muted">' + esc(s.zero_pending_enrollment.slice(0, 6).join(', ')) + '</span>' : ''))
          + row('Held (unknown / stale sales data)', '<strong class="' + (c.held ? 'text-warning' : '') + '">' + c.held + '</strong>')
          + row('Failed operations (24 h)', '<strong class="' + (c.failed_operations_24h ? 'text-danger' : '') + '">' + c.failed_operations_24h + '</strong>');
        let notes = '';
        (s.blockers || []).forEach(b => { notes += '<div class="text-danger fw-bold">Blocked: ' + esc(b) + '</div>'; });
        if (s.overdue) notes += '<div class="text-danger">Overdue: switched ON but no run finished in the last ' + s.overdue_minutes + ' min. The scheduler is not firing this job; nothing is being changed.</div>';
        if (!s.installed) notes += '<div class="text-danger">The automation tables are not installed (migration pending).</div>';
        if (s.reconcile_error) notes += '<div class="text-danger">Last run problem: ' + esc(s.reconcile_error) + '</div>';
        if (s.sales_refresh_ok === false && s.sales_refresh_error) notes += '<div class="text-danger">Sales refresh problem: ' + esc(s.sales_refresh_error) + '</div>';
        (s.recent_failures || []).forEach(f => { notes += '<div class="text-danger">' + esc(f.action) + (f.kind ? ' [' + esc(f.kind) + ']' : '') + ': ' + esc(f.message) + '</div>'; });
        (s.held_skus || []).slice(0, 5).forEach(h => { notes += '<div class="text-muted">held: ' + esc(h.sku) + ' (' + esc(h.state) + '): ' + esc(h.reason || '') + '</div>'; });
        $('#sc-auto-notes').innerHTML = notes;
    }

    $('#sc-auto-toggle').addEventListener('click', async () => {
        if (!autoState) return;
        const on = !autoState.automation_enabled;
        const txt = on
            ? 'Turn the L30 automation ON for ' + autoState.label + '?\n\nEvery 10 minutes it will remove sold SKUs from and enrol L30 = 0 SKUs into this account\'s managed coupons.\n' + (autoState.live_writes ? 'LIVE WRITES ARE ON: this changes real Shopify coupons.' : 'Live writes are OFF on the server: it will only log what it WOULD do (dry run).')
            : 'Turn the L30 automation OFF for ' + autoState.label + '? Its coupons stay exactly as they are.';
        if (!confirm(txt)) return;
        const r = await api('POST', base() + '/automation', { confirm: 1, enabled: on });
        if (!r.ok) show(r);
        loadAuto();
    });
    load(); loadAuto();
})();
</script>
@endsection
