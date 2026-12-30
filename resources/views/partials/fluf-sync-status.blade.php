{{-- Last successful Fluf sync + health alerts for one channel. Usage: @include('partials.fluf-sync-status', ['channel' => 'depop']) --}}
{{-- Optional compact mode for a one-row toolbar: 'compact' => true, 'note' => '...', 'alertsTarget' => 'element-id'. --}}
<div id="fluf-sync-status" class="mt-2 small" data-channel="{{ $channel }}"@if (!empty($compact)) data-compact="1" data-note="{{ $note ?? '' }}" data-alerts="{{ $alertsTarget ?? '' }}"@endif>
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
            var alerts = '';
            (c.alerts || []).forEach(function (a) {
                alerts += '<div class="alert alert-' + (a.severity === 'critical' ? 'danger' : 'warning') + ' py-1 px-2 mt-1 mb-0">' + esc(a.message) + '</div>';
            });
            if (box.getAttribute('data-compact')) {
                var last = c.last_successful_sync || 'never';
                box.innerHTML = '<span class="text-muted"><i class="fa fa-circle-info"></i> Synced: ' + esc(String(last).replace(/^\d{4}-(\d\d-\d\d)[ T](\d\d:\d\d).*$/, '$1 $2')) + '</span>';
                box.title = ['Last successful sync: ' + last,
                    'Newest Shopify ' + ch + ' order: ' + (c.newest_shopify_order || 'none'),
                    'Newest sheet sale: ' + (c.newest_sheet_sale || 'none'),
                    box.getAttribute('data-note')].filter(Boolean).join('\n');
                var target = document.getElementById(box.getAttribute('data-alerts'));
                if (target) target.innerHTML = alerts;
                return;
            }
            box.innerHTML = html + alerts;
        })
        .catch(function () { box.innerHTML = '<span class="text-muted">Sync status unavailable.</span>'; });
})();
</script>
