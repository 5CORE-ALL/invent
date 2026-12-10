@extends('layouts.vertical', ['title' => $title ?? 'CJ Dropshipping', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('content')
<div class="row">
    <div class="col-12">
        @include('marketplace.cjdropshipping._nav', ['active' => 'overview', 'heading' => 'CJ Dropshipping'])

        @if(!($ready ?? true))
            <div class="alert alert-warning py-2">Tables are missing. Run <code>php artisan migrate --force</code>.</div>
        @endif

        <p class="text-muted">
            CJ Dropshipping is a supplier. This manager reads from CJ only: products, CJ warehouse stock and the CJ orders account.
            Nothing is pushed to CJ, and CJ orders are not imported to Shopify.
        </p>

        <div class="row g-3">
            <div class="col-md-3">
                <div class="card"><div class="card-body">
                    <p class="text-muted mb-1 small">CJ variants tracked</p>
                    <h3 class="mb-0">{{ number_format($variantCount) }}</h3>
                    <div class="text-muted small">{{ number_format($mappedCount) }} mapped to our SKU</div>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card"><div class="card-body">
                    <p class="text-muted mb-1 small">CJ stock read</p>
                    <h5 class="mb-0">{{ ($settings['inventory']['stock_pull'] ?? true) ? 'On (hourly)' : 'Off' }}</h5>
                    <div class="text-muted small">
                        {{ $stockSyncedAt ? 'last '.\Illuminate\Support\Carbon::parse($stockSyncedAt)->diffForHumans() : 'not read yet' }}
                    </div>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card"><div class="card-body">
                    <p class="text-muted mb-1 small">Order fetch</p>
                    <h5 class="mb-0">{{ ($settings['order']['fetch_orders'] ?? true) ? 'On (every 30 min)' : 'Off' }}</h5>
                    <div class="text-muted small">{{ number_format($orderCount) }} CJdropshipping orders saved</div>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card"><div class="card-body">
                    <p class="text-muted mb-1 small">Push to CJ</p>
                    <h5 class="mb-0">Not available</h5>
                    <div class="text-muted small">CJ has no stock, price or listing push</div>
                </div></div>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header"><h5 class="card-title mb-0">Quick actions</h5></div>
            <div class="card-body d-flex flex-wrap gap-2">
                <a href="{{ route('marketplace.manager.cjdropshipping.connect') }}" class="btn btn-outline-secondary"><i class="ri-plug-line me-1"></i> Connection</a>
                <a href="{{ route('marketplace.manager.cjdropshipping.products') }}" class="btn btn-outline-primary"><i class="ri-list-check me-1"></i> Products</a>
                <a href="{{ route('marketplace.manager.cjdropshipping.inventory') }}" class="btn btn-outline-primary"><i class="ri-stock-line me-1"></i> Inventory</a>
                <a href="{{ route('marketplace.manager.cjdropshipping.orders') }}" class="btn btn-outline-primary"><i class="ri-shopping-bag-line me-1"></i> Orders</a>
                <a href="{{ route('marketplace.manager.cjdropshipping.settings') }}" class="btn btn-outline-primary"><i class="ri-settings-3-line me-1"></i> Settings</a>
            </div>
        </div>
    </div>
</div>
@endsection
