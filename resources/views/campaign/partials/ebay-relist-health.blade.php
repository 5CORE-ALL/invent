{{--
    "Relist health" for /ebay/campaign-ads: what the relist reconciler found and did not change on its own
    (ghost rows, missing SKUs, old RUNNING campaigns on inactive listings, relisted listings without a campaign)
    and when it last ran successfully. Read only, except "Run now" which queues a reconcile (never writes to eBay).

    Parts: 'button' (toolbar) and 'modal' (end of the page content, with its script).
--}}
@if (($part ?? 'button') === 'button')
    <button class="btn btn-sm btn-outline-warning" id="ecaRelistBtn" type="button" title="Relist health: ghost rows, missing SKUs, old running campaigns, relists without a campaign" aria-label="Relist health">
        <i class="fas fa-heartbeat"></i> <span id="ecaRelistCount">…</span>
    </button>
@else
<div class="modal fade" id="ecaRelistModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title mb-0"><i class="fas fa-heartbeat"></i> Relist health — {{ ($account ?? 'ebay1') === 'ebay2' ? 'eBay 2' : 'eBay' }} campaign ads</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="ecaRelistWarnings"></div>
                <div class="d-flex flex-wrap gap-3 small mb-2" id="ecaRelistRuns"></div>
                <ul class="nav nav-tabs" id="ecaRelistTabs"></ul>
                <div class="small text-muted my-2" id="ecaRelistHelp"></div>
                <div class="table-responsive">
                    <table class="table table-sm table-striped align-middle mb-0" id="ecaRelistTable">
                        <thead><tr><th>Listing</th><th>New listing</th><th>SKU</th><th>Campaign</th><th>Reason</th><th>Since</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
                <div class="small text-muted mt-1" id="ecaRelistMore"></div>
            </div>
            <div class="modal-footer py-2">
                <span class="me-auto small text-muted">The reconciler never changes eBay. A RUNNING campaign is only ever flagged here.</span>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="ecaRelistRunInc">Run now (incremental)</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="ecaRelistRunFull">Run now (full)</button>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    const URL_HEALTH = @json(route(($account ?? 'ebay1') === 'ebay2' ? 'ebay2.campaign.ads.relist.health' : 'ebay.campaign.ads.relist.health'));
    const URL_RUN = @json(route(($account ?? 'ebay1') === 'ebay2' ? 'ebay2.campaign.ads.relist.health.run' : 'ebay.campaign.ads.relist.health.run'));
    const HELP = {
        OLD_RUNNING_ON_INACTIVE: 'A campaign is still RUNNING for a listing that is no longer live. Check it on eBay; move or end the ad yourself.',
        NEW_LISTING_NO_CAMPAIGN: 'This SKU was relisted and the new listing is in no campaign. Enroll it (the old ad did not move to the new listing on eBay).',
        GHOST_ROW: 'Rows for listings that are not live that the reconciler could not safely resolve (no live listing for the SKU, several, or eBay could not confirm).',
        MISSING_SKU: 'Ad rows whose SKU could not be determined from metrics, id history, order history or the campaign name.',
    };
    let summary = null, active = null;
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    // Times are shown as the server stored them (app timezone), not converted.
    const ago = s => s ? String(s).replace('T', ' ').slice(0, 19) : '—';

    async function getJson(url) { const r = await fetch(url, {headers: {'Accept': 'application/json'}}); return r.json(); }

    async function loadSummary() {
        try { summary = await getJson(URL_HEALTH); } catch (e) { return; }
        const btn = document.getElementById('ecaRelistBtn'), cnt = document.getElementById('ecaRelistCount');
        if (!btn || !summary) return;
        if (!summary.ready) { cnt.textContent = 'n/a'; return; }
        cnt.textContent = summary.open_total;
        btn.className = 'btn btn-sm ' + (summary.warnings.length ? 'btn-danger' : (summary.open_total ? 'btn-outline-warning' : 'btn-outline-success'));
    }

    function renderSummary() {
        if (!summary || !summary.ready) { document.getElementById('ecaRelistWarnings').innerHTML = '<div class="alert alert-warning py-1">' + esc(summary && summary.message) + '</div>'; return; }
        document.getElementById('ecaRelistWarnings').innerHTML = summary.warnings.map(w => '<div class="alert alert-danger py-1 mb-1">' + esc(w) + '</div>').join('');
        const ls = summary.last_success, lf = summary.last_full_success;
        document.getElementById('ecaRelistRuns').innerHTML =
            '<span><b>Last successful reconciliation:</b> ' + (ls ? ago(ls.finished_at) + ' (' + esc(ls.mode) + ')' : 'never') + '</span>' +
            '<span><b>Last full:</b> ' + (lf ? ago(lf.finished_at) : 'never') + '</span>' +
            '<span><b>Changes in last 24 h:</b> ' + (Object.entries(summary.changes_last_24h || {}).map(([k, v]) => esc(k) + ': ' + v).join(', ') || 'none') + '</span>';
        document.getElementById('ecaRelistTabs').innerHTML = summary.types.map(t =>
            '<li class="nav-item"><a class="nav-link' + (t.type === active ? ' active' : '') + '" href="#" data-type="' + t.type + '">' + esc(t.label) + ' <span class="badge bg-' + (t.total ? 'warning text-dark' : 'success') + '">' + t.total + '</span>' + (t.automated ? ' <span class="badge bg-secondary" title="Handled by the approved automation (auto-enrollment, sync, restock): no action needed">+' + t.automated + ' auto</span>' : '') + '</a></li>').join('');
        document.querySelectorAll('#ecaRelistTabs a').forEach(a => a.addEventListener('click', e => { e.preventDefault(); openType(a.dataset.type); }));
    }

    async function openType(type) {
        active = type; renderSummary();
        document.getElementById('ecaRelistHelp').textContent = HELP[type] || '';
        const tb = document.querySelector('#ecaRelistTable tbody');
        tb.innerHTML = '<tr><td colspan="6">Loading…</td></tr>';
        const d = await getJson(URL_HEALTH + '?type=' + encodeURIComponent(type) + '&limit=500');
        tb.innerHTML = d.items.length ? d.items.map(i => '<tr><td>' + esc(i.listing_id) + '</td><td>' + esc(i.new_listing_id || '') + '</td><td>' + esc(i.sku || '—') +
            '</td><td>' + esc(i.campaign_name || '') + (i.campaign_id ? ' <span class="text-muted">#' + esc(i.campaign_id) + '</span>' : '') +
            '</td><td>' + esc(i.reason) + '</td><td>' + esc(i.first_detected_at || '') + '</td></tr>').join('') : '<tr><td colspan="6" class="text-success">Nothing to review.</td></tr>';
        document.getElementById('ecaRelistMore').textContent = d.total > d.items.length ? 'Showing ' + d.items.length + ' of ' + d.total + '.' : '';
    }

    async function runNow(mode) {
        const token = document.querySelector('meta[name="csrf-token"]');
        await fetch(URL_RUN, {method: 'POST', headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token ? token.content : ''}, body: JSON.stringify({mode})});
        document.getElementById('ecaRelistMore').textContent = 'Queued a ' + mode + ' reconciliation. Reopen this panel in a minute.';
    }

    document.addEventListener('DOMContentLoaded', function () {
        loadSummary();
        const btn = document.getElementById('ecaRelistBtn');
        if (btn) btn.addEventListener('click', async function () {
            await loadSummary();
            renderSummary();
            if (window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(document.getElementById('ecaRelistModal')).show();
            if (summary && summary.ready) { const first = summary.types.find(t => t.total) || summary.types[0]; openType(active || first.type); }
        });
        document.getElementById('ecaRelistRunInc').addEventListener('click', () => runNow('incremental'));
        document.getElementById('ecaRelistRunFull').addEventListener('click', () => runNow('full'));
    });
})();
</script>
@endif
