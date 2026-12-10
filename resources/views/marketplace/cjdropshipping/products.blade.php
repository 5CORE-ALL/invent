@extends('layouts.vertical', ['title' => $title ?? 'CJ Dropshipping — Products', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('content')
<div class="row">
    <div class="col-12">
        @include('marketplace.cjdropshipping._nav', ['active' => 'products', 'heading' => 'CJ Dropshipping — Products'])

        @if(!$ready)
            <div class="alert alert-warning py-2">The <code>cj_variants</code> table is missing. Run <code>php artisan migrate --force</code>.</div>
        @endif

        <div class="card mb-3">
            <div class="card-body py-2 d-flex flex-wrap gap-2 align-items-center">
                <form method="get" class="d-flex gap-2 flex-grow-1">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" style="max-width:420px" placeholder="Search product, CJ SKU, our SKU…">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    @if($search !== '')<a href="{{ route('marketplace.manager.cjdropshipping.products') }}" class="btn btn-light">Clear</a>@endif
                </form>
                @if($connected && $ready)
                    <form method="post" action="{{ route('marketplace.manager.cjdropshipping.products.sync') }}">
                        @csrf
                        <button type="submit" class="btn btn-success"><i class="ri-refresh-line me-1"></i> Read from CJ</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th></th>
                                <th>Product</th>
                                <th>CJ variant SKU</th>
                                <th>Variant</th>
                                <th class="text-end">CJ price</th>
                                <th class="text-end">CJ stock</th>
                                <th style="min-width:230px">Our SKU</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $v)
                                <tr>
                                    <td style="width:56px">@if($v->image)<img src="{{ $v->image }}" alt="" style="width:44px;height:44px;object-fit:cover;border-radius:4px">@endif</td>
                                    <td>{{ $v->product_name }}<div class="text-muted small">{{ $v->product_sku }}</div></td>
                                    <td><code>{{ $v->variant_sku }}</code></td>
                                    <td>{{ $v->variant_key ?: '—' }}</td>
                                    <td class="text-end">{{ $v->sell_price !== null ? '$'.number_format($v->sell_price, 2) : '—' }}</td>
                                    <td class="text-end">{{ $v->stock_total !== null ? number_format($v->stock_total) : '—' }}</td>
                                    <td>
                                        <div class="input-group input-group-sm">
                                            <input type="text" class="form-control cj-map-input" value="{{ $v->our_sku }}" data-id="{{ $v->id }}" placeholder="Our SKU">
                                            <button type="button" class="btn btn-outline-primary cj-map-save" data-id="{{ $v->id }}">Save</button>
                                        </div>
                                        <div class="small cj-map-msg" data-id="{{ $v->id }}"></div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">No CJ products yet. Click <strong>Read from CJ</strong>.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if(method_exists($rows, 'links') && $rows->total() > 0)
                <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="text-muted small">Showing {{ number_format($rows->firstItem()) }}–{{ number_format($rows->lastItem()) }} of {{ number_format($rows->total()) }}</div>
                    <div>{{ $rows->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
                </div>
            @endif
        </div>
    </div>
</div>
<script>
document.querySelectorAll('.cj-map-save').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var id = btn.dataset.id;
        var input = document.querySelector('.cj-map-input[data-id="' + id + '"]');
        var msg = document.querySelector('.cj-map-msg[data-id="' + id + '"]');
        btn.disabled = true;
        msg.className = 'small cj-map-msg text-muted';
        msg.textContent = 'Saving…';
        var body = new FormData();
        body.append('our_sku', input.value);
        fetch('{{ url('/marketplace-manager/cjdropshipping/products') }}/' + id + '/map', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
            body: body,
        })
        .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
        .then(function (res) {
            msg.textContent = res.d.message || (res.ok ? 'Saved.' : 'Error');
            msg.className = 'small cj-map-msg ' + (res.ok && res.d.success ? 'text-success' : 'text-danger');
        })
        .catch(function () { msg.textContent = 'Request failed.'; msg.className = 'small cj-map-msg text-danger'; })
        .finally(function () { btn.disabled = false; });
    });
});
</script>
@endsection
