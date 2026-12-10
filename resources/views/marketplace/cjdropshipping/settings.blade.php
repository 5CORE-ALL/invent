@extends('layouts.vertical', ['title' => $title ?? 'CJ Dropshipping — Settings', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('content')
<div class="row">
    <div class="col-12">
        @include('marketplace.cjdropshipping._nav', ['active' => 'settings', 'heading' => 'CJ Dropshipping — Settings'])

        <form id="cj-settings-form" style="max-width:760px">
            @csrf
            <div class="card mb-3">
                <div class="card-header"><h5 class="card-title mb-0">Inventory</h5></div>
                <div class="card-body">
                    <label class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" name="inventory[stock_pull]" value="1" {{ ($settings['inventory']['stock_pull'] ?? true) ? 'checked' : '' }}>
                        <span class="form-check-label">Read CJ products and warehouse stock every hour</span>
                    </label>
                    <div class="form-text ms-4">Read-only. Our stock is never pushed to CJ (CJ has no API for it).</div>
                </div>
            </div>
            <div class="card mb-3">
                <div class="card-header"><h5 class="card-title mb-0">Orders</h5></div>
                <div class="card-body">
                    <label class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" name="order[fetch_orders]" value="1" {{ ($settings['order']['fetch_orders'] ?? true) ? 'checked' : '' }}>
                        <span class="form-check-label">Fetch CJdropshipping orders every 30 minutes</span>
                    </label>
                    <div class="form-text ms-4">Only orders that Shopify marks as CJ Dropshipping are kept. Orders are never imported to Shopify.</div>
                </div>
            </div>
            <button type="submit" class="btn btn-primary" id="cj-save-btn">Save settings</button>
            <span id="cj-save-status" class="ms-2 small"></span>
        </form>
    </div>
</div>
<script>
document.getElementById('cj-settings-form')?.addEventListener('submit', function (e) {
    e.preventDefault();
    var status = document.getElementById('cj-save-status'), btn = document.getElementById('cj-save-btn');
    btn.disabled = true;
    status.className = 'ms-2 small text-muted';
    status.textContent = 'Saving…';
    fetch('{{ route('marketplace.manager.cjdropshipping.settings.save') }}', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
        body: new FormData(this),
    })
    .then(function (r) { return r.json(); })
    .then(function (d) {
        status.textContent = d.message || (d.success ? 'Saved.' : 'Error');
        status.className = 'ms-2 small ' + (d.success ? 'text-success' : 'text-danger');
    })
    .catch(function () { status.textContent = 'Request failed.'; status.className = 'ms-2 small text-danger'; })
    .finally(function () { btn.disabled = false; });
});
</script>
@endsection
