@php
    $active = $active ?? 'overview';
    $tabs = [
        'overview' => ['label' => 'Overview', 'route' => route('marketplace.manager.cjdropshipping.index')],
        'connect' => ['label' => 'Connect', 'route' => route('marketplace.manager.cjdropshipping.connect')],
        'products' => ['label' => 'Products', 'route' => route('marketplace.manager.cjdropshipping.products')],
        'inventory' => ['label' => 'Inventory', 'route' => route('marketplace.manager.cjdropshipping.inventory')],
        'orders' => ['label' => 'Orders', 'route' => route('marketplace.manager.cjdropshipping.orders')],
        'settings' => ['label' => 'Settings', 'route' => route('marketplace.manager.cjdropshipping.settings')],
    ];
@endphp
<a href="{{ route('marketplace.manager.index') }}" class="text-muted small"><i class="ri-arrow-left-line"></i> Marketplace Manager</a>
<div class="d-flex align-items-center gap-2 mt-2 mb-3">
    <h4 class="mb-0">{{ $heading ?? 'CJ Dropshipping' }}</h4>
    @if(isset($connected))
        @if($connected)
            <span class="badge bg-success-subtle text-success"><i class="ri-checkbox-circle-line"></i> API key set</span>
        @else
            <span class="badge bg-danger-subtle text-danger"><i class="ri-error-warning-line"></i> Not connected</span>
        @endif
    @endif
</div>
@if(session('success'))
    <div class="alert alert-success py-2">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger py-2">{{ session('error') }}</div>
@endif
<ul class="nav nav-tabs nav-bordered mb-3">
    @foreach($tabs as $key => $tab)
        <li class="nav-item">
            <a href="{{ $tab['route'] }}" class="nav-link {{ $active === $key ? 'active' : '' }}">{{ $tab['label'] }}</a>
        </li>
    @endforeach
</ul>
