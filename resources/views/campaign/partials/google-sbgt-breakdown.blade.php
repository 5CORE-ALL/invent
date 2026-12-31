{{-- SBGT breakdown: opens when the SBGT number in a grid row is clicked. Same layout as /amazon-ads/all.
     Needs $breakdownUrl. The cell formatter marks the number with .gac-sbgt-click[data-sbgt-cid]. --}}
<div class="modal fade" id="gacSbgtBreakdownModal" tabindex="-1" aria-labelledby="gacSbgtBreakdownTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered modal-fullscreen-lg-down">
        <div class="modal-content">
            <div class="modal-header py-2">
                <div class="min-w-0">
                    <h5 class="modal-title mb-0" id="gacSbgtBreakdownTitle">SBGT breakdown</h5>
                    <div class="small text-muted text-truncate" id="gacSbgtBreakdownCampaign"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="gacSbgtBreakdownBody"></div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<style>
    #gacSbgtBreakdownModal .sb-total { font-size: 2.4rem; font-weight: 800; line-height: 1; }
    #gacSbgtBreakdownModal .sb-banner { border-radius: .5rem; padding: .75rem 1rem; font-size: 1rem; font-weight: 600; }
    #gacSbgtBreakdownModal .sb-banner--bad { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    #gacSbgtBreakdownModal .sb-banner--ok { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
    #gacSbgtBreakdownModal .sb-banner--push { background: #dbeafe; color: #1e40af; border: 1px solid #93c5fd; }
    #gacSbgtBreakdownModal table.sb-table th { font-size: .78rem; text-transform: uppercase; letter-spacing: .03em; color: #475569; white-space: nowrap; }
    #gacSbgtBreakdownModal table.sb-table td { vertical-align: middle; font-size: .95rem; }
    #gacSbgtBreakdownModal .sb-amt { font-weight: 800; font-size: 1.15rem; text-align: right; white-space: nowrap; }
    #gacSbgtBreakdownModal .sb-amt--pos { color: #15803d; }
    #gacSbgtBreakdownModal .sb-amt--neg { color: #dc2626; }
    #gacSbgtBreakdownModal .sb-amt--zero { color: #64748b; }
    #gacSbgtBreakdownModal .sb-amt--none { color: #94a3b8; font-weight: 600; }
    #gacSbgtBreakdownModal .sb-formula { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.05rem; background: #f1f5f9; border-radius: .5rem; padding: .6rem .9rem; overflow-x: auto; white-space: nowrap; }
    .gac-sbgt-click { cursor: pointer; text-decoration: underline dotted; text-underline-offset: 3px; }
</style>
<script>
    (function () {
        var url = @json($breakdownUrl);
        var requested = '';

        function esc(s) {
            return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
        }
        function money(n) {
            if (n === null || n === undefined) return '—';
            var v = Math.round(Math.abs(n) * 100) / 100;
            return (n < 0 ? '−$' : '$') + v;
        }
        function render(d) {
            var total = d.sbgt;
            var totalColor = (total === null || total <= 0) ? '#dc2626' : '#0f766e';
            var status = total === null ? 'No budget' : (total <= 0 ? 'Will be paused ($0)' : 'Valid budget');

            var rows = d.parts.map(function (p) {
                var v = p.value;
                var cls = v === null ? 'sb-amt--none' : (v > 0 ? 'sb-amt--pos' : (v < 0 ? 'sb-amt--neg' : 'sb-amt--zero'));
                var amt = v === null ? 'no amount' : (v > 0 ? '+' + money(v) : money(v));
                return '<tr>'
                    + '<td class="fw-semibold">' + esc(p.name) + '</td>'
                    + '<td>' + esc(p.based) + '</td>'
                    + '<td>' + (p.band ? esc(p.band) : '<span class="text-muted">—</span>')
                    + (v < 0 ? '<div class="small text-danger">Reduces the budget</div>' : '') + '</td>'
                    + '<td class="sb-amt ' + cls + '">' + amt + '</td>'
                    + '</tr>';
            }).join('');

            var formula = d.parts.map(function (p) {
                var v = p.value === null ? 0 : p.value;
                return v < 0 ? '(' + v + ')' : String(v);
            }).join(' + ') + ' = ' + d.sum
                + (total !== null && total !== d.sum ? '  →  SBGT ' + total : '');

            var adjustments = d.adjustments.length
                ? '<div class="alert alert-warning py-2 mb-3"><div class="fw-bold">Rules that changed the total</div><ul class="mb-0">'
                    + d.adjustments.map(function (a) { return '<li>' + esc(a) + '</li>'; }).join('')
                    + '</ul></div>'
                : '';

            return '<div class="row g-3 align-items-center mb-3">'
                + '<div class="col-md-4"><div class="text-muted small text-uppercase">SBGT (suggested daily budget)</div><div class="sb-total" style="color:' + totalColor + ';">' + money(total) + '</div></div>'
                + '<div class="col-md-4"><div class="text-muted small text-uppercase">' + esc(d.current_label) + '</div><div class="sb-total" style="color:#334155;">' + money(d.current) + '</div></div>'
                + '<div class="col-md-4"><div class="text-muted small text-uppercase">Status</div><div class="fw-bold fs-5" style="color:' + totalColor + ';">' + status + '</div></div>'
                + '</div>'
                + '<div class="sb-banner sb-banner--' + esc(d.banner.type) + ' mb-3">' + esc(d.banner.message) + '</div>'
                + '<h6 class="fw-bold mb-2">How this total is made</h6>'
                + '<div class="table-responsive"><table class="table table-sm table-hover sb-table mb-3"><thead><tr><th>Part</th><th>Based on</th><th>Rule band</th><th class="text-end">Adds</th></tr></thead><tbody>'
                + rows
                + '<tr class="table-light"><td colspan="3" class="fw-bold text-end">Sum of all parts</td><td class="sb-amt">' + money(d.sum) + '</td></tr>'
                + '</tbody></table></div>'
                + adjustments
                + '<div class="sb-formula mb-3">' + esc(formula) + '</div>'
                + '<div class="small text-muted"><b>How SBGT works:</b> ' + esc(d.how) + '</div>';
        }

        function open(cid) {
            var modalEl = document.getElementById('gacSbgtBreakdownModal');
            var body = document.getElementById('gacSbgtBreakdownBody');
            var name = document.getElementById('gacSbgtBreakdownCampaign');
            if (!cid || !modalEl || typeof bootstrap === 'undefined') return;
            requested = cid;
            name.textContent = '';
            body.innerHTML = '<p class="text-muted small mb-0">Loading…</p>';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();

            fetch(url + '?campaign_id=' + encodeURIComponent(cid), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) { return r.json(); }).then(function (resp) {
                if (requested !== cid) return; // another row was clicked while this one was loading
                if (!resp || !resp.ok) throw new Error((resp && resp.message) || '');
                name.textContent = resp.data.campaign_name;
                body.innerHTML = render(resp.data);
            }).catch(function (e) {
                if (requested !== cid) return;
                body.innerHTML = '<p class="text-danger small mb-0">Failed to load the breakdown. ' + esc(e && e.message) + '</p>';
            });
        }

        function onActivate(e) {
            var el = e.target.closest ? e.target.closest('.gac-sbgt-click') : null;
            if (!el) return;
            e.stopPropagation();
            e.preventDefault();
            open(el.getAttribute('data-sbgt-cid'));
        }
        // Capture phase: Tabulator cell handlers can swallow bubbled clicks.
        document.addEventListener('click', onActivate, true);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') onActivate(e);
        }, true);
    })();
</script>
