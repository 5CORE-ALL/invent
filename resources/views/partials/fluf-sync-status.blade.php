{{-- Last successful Fluf sync + health alerts for one channel. Usage: @include('partials.fluf-sync-status', ['channel' => 'depop']) --}}
<div id="fluf-sync-status" class="mt-2 small" data-channel="{{ $channel }}">
    <span class="text-muted">Checking sync status…</span>
</div>
<script>
(function () {
    var box = document.getElementById('fluf-sync-status');
    if (!box) return;
    var ch = box.getAttribute('data-channel');
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
    fetch('{{ url('/fluf/sync-status') }}', {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
        .then(function (r) { return r.json(); })
        .then(function (d) {
            var c = (d.channels || {})[ch] || {};
            var html = '<span class="me-3"><b>Last successful sync:</b> ' + esc(c.last_successful_sync || 'never') + '</span>'
                + '<span class="me-3"><b>Newest Shopify ' + esc(ch) + ' order:</b> ' + esc(c.newest_shopify_order || 'none') + '</span>'
                + '<span class="me-3"><b>Newest sheet sale:</b> ' + esc(c.newest_sheet_sale || 'none') + '</span>';
            (c.alerts || []).forEach(function (a) {
                html += '<div class="alert alert-' + (a.severity === 'critical' ? 'danger' : 'warning') + ' py-1 px-2 mt-1 mb-0">' + esc(a.message) + '</div>';
            });
            box.innerHTML = html;
        })
        .catch(function () { box.innerHTML = '<span class="text-muted">Sync status unavailable.</span>'; });
})();
</script>
