@extends('layouts.vertical', ['title' => $title ?? 'CJ Dropshipping — Inventory', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('content')
<div class="row">
    <div class="col-12">
        @include('marketplace.cjdropshipping._nav', ['active' => 'inventory', 'heading' => 'CJ Dropshipping — Inventory'])

        @if(!$ready)
            <div class="alert alert-warning py-2">The <code>cj_variants</code> table is missing. Run <code>php artisan migrate --force</code>.</div>
        @endif

        <div class="alert alert-info py-2">
            CJ stock is <strong>read into the app</strong> every hour. CJ has no API to set stock on its side, so nothing is pushed to CJ.
            Map each CJ variant to our SKU on the <a href="{{ route('marketplace.manager.cjdropshipping.products') }}">Products</a> tab to compare it with our inventory.
        </div>

        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <div class="text-muted small">
                {{ number_format($rows->count()) }} mapped · {{ number_format($unmapped) }} CJ variant(s) not mapped to an SKU
                · {{ $syncedAt ? 'CJ stock read '.\Illuminate\Support\Carbon::parse($syncedAt)->diffForHumans() : 'CJ stock not read yet' }}
            </div>
            @if($connected && $ready)
                <form method="post" action="{{ route('marketplace.manager.cjdropshipping.inventory.sync') }}">
                    @csrf
                    <button type="submit" class="btn btn-success btn-sm"><i class="ri-refresh-line me-1"></i> Read CJ stock now</button>
                </form>
            @endif
        </div>

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Our SKU</th>
                                <th>CJ variant SKU</th>
                                <th>Product</th>
                                <th class="text-end">Our INV</th>
                                <th class="text-end">CJ total</th>
                                <th class="text-end">CJ US</th>
                                <th class="text-end">CJ CN</th>
                                <th>Read</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $v)
                                <tr>
                                    <td><code>{{ $v->our_sku }}</code></td>
                                    <td><code>{{ $v->variant_sku }}</code></td>
                                    <td>{{ $v->product_name }}</td>
                                    <td class="text-end">{{ $v->our_inv !== null ? number_format($v->our_inv) : '—' }}</td>
                                    <td class="text-end fw-semibold {{ ($v->stock_total ?? 0) > 0 ? 'text-success' : 'text-muted' }}">{{ $v->stock_total !== null ? number_format($v->stock_total) : '—' }}</td>
                                    <td class="text-end">{{ $v->stock_us !== null ? number_format($v->stock_us) : '—' }}</td>
                                    <td class="text-end">{{ $v->stock_cn !== null ? number_format($v->stock_cn) : '—' }}</td>
                                    <td class="text-muted small">{{ $v->stock_synced_at ? $v->stock_synced_at->diffForHumans() : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted py-4">No mapped CJ variants yet. Map them on the Products tab.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
