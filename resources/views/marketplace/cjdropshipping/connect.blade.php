@extends('layouts.vertical', ['title' => $title ?? 'CJ Dropshipping — Connect', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('content')
<div class="row">
    <div class="col-12">
        @include('marketplace.cjdropshipping._nav', ['active' => 'connect', 'heading' => 'CJ Dropshipping — Connect'])

        @if($connected)
            <div class="alert alert-success py-2"><strong>API key found in .env</strong> (<code>CJDROPSHIPPING_API_KEY</code>). Click <strong>Test connection</strong> to check it against CJ.</div>
        @else
            <div class="alert alert-warning py-2"><strong>Setup required</strong> — add <code>CJDROPSHIPPING_API_KEY=CJxxxxxxx@api@xxxxxxxx</code> to <code>.env</code>, then run <code>php artisan config:clear</code>.</div>
        @endif

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">CJ Dropshipping Open API</h5>
                <button type="button" class="btn btn-sm btn-primary" id="cj-test-btn" @disabled(!$connected)>Test connection</button>
            </div>
            <div class="card-body">
                <p class="text-muted">Base URL <code>developers.cjdropshipping.com/api2.0/v1</code>. The key is exchanged for an access token that is cached and refreshed automatically.</p>
                <div id="cj-test-result" class="small text-muted">Not tested yet.</div>
            </div>
        </div>
    </div>
</div>
<script>
document.getElementById('cj-test-btn')?.addEventListener('click', function () {
    var btn = this, out = document.getElementById('cj-test-result');
    btn.disabled = true;
    out.className = 'small text-muted';
    out.textContent = 'Testing…';
    fetch('{{ route('marketplace.manager.cjdropshipping.connect.test') }}', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
    })
    .then(function (r) { return r.json(); })
    .then(function (d) {
        if (!d.success) { out.className = 'small text-danger'; out.textContent = d.message || 'Failed.'; return; }
        var esc = function (s) { var el = document.createElement('div'); el.textContent = s == null ? '' : String(s); return el.innerHTML; };
        var html = '<div class="text-success fw-semibold mb-2">Connected.</div>' +
            '<div>Account: <strong>' + esc(d.account.name) + '</strong> (' + esc(d.account.user) + ', ' + esc(d.account.email) + ')</div>' +
            '<div>Rate limit: ' + esc(d.account.qps || '?') + ' requests / second</div>' +
            '<div>CJ wallet balance: <strong>$' + (d.balance === null ? '?' : Number(d.balance).toFixed(2)) + '</strong></div>' +
            '<div class="mt-2">Connected shops:</div><ul class="mb-0">';
        (d.shops || []).forEach(function (s) {
            html += '<li>' + esc(s.name) + ' <span class="text-muted">(' + esc(s.type) + (s.sync_inventory ? ', stock sync ' + esc(s.sync_rate || '') + '%' : '') + ')</span></li>';
        });
        out.className = 'small';
        out.innerHTML = html + '</ul>';
    })
    .catch(function () { out.className = 'small text-danger'; out.textContent = 'Request failed.'; })
    .finally(function () { btn.disabled = false; });
});
</script>
@endsection
