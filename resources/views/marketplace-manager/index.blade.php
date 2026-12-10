@extends('layouts.vertical', ['title' => $title ?? 'Marketplace Manager', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
<style>
    .mm-channel-card { border: 1px solid #e9ecef; border-radius: 10px; transition: box-shadow .15s; }
    .mm-channel-card:hover { box-shadow: 0 4px 12px rgba(0,0,0,.08); }
    .mm-status-dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; }
    .mm-status-dot.connected { background: #0ab39c; }
    .mm-status-dot.disconnected { background: #f06548; }
    .mm-mp-logo { width: 28px; height: 28px; object-fit: contain; flex-shrink: 0; }
    .mm-mp-name { font-weight: 600; color: #0d6efd; text-decoration: none; }
    .mm-mp-name:hover { text-decoration: underline; }
    .mm-mp-name.is-inactive { color: #6c757d; font-weight: 600; }
    .mm-mp-missing { color: #adb5bd; }
    .mm-topbar .btn { padding: 0.15rem 0.55rem; font-size: 0.78rem; white-space: nowrap; }
</style>
@endsection

@section('content')
<div class="row">
    <div class="col-12">
        <div class="mm-topbar d-flex align-items-center mt-3 mb-3 py-2 flex-nowrap gap-2" style="overflow-x:auto;">
            <h4 class="mb-0 flex-shrink-0" title="Only marketplaces with an API. Sync listings, inventory, and orders.">Marketplace Manager</h4>
            <span class="badge bg-primary flex-shrink-0" style="color: white; font-weight: bold;" title="Marketplace Manager API channels">
                Channels: {{ number_format(count($channels ?? [])) }}
            </span>
            <div class="small text-nowrap flex-grow-1" style="min-width:0; overflow:hidden; text-overflow:ellipsis;" title="All marketplace listings read this once (no per-page Shopify API).">
                <strong>Shared Shopify live store</strong>
                — All SKUs: <strong>{{ number_format((int) ($shopifySkuCount ?? 0)) }}</strong>
                <span class="text-muted">(active {{ number_format((int) ($shopifyActiveSkuCount ?? 0)) }})</span>
                @if(!empty($shopifyCatalogSyncedAt))
                    · last synced {{ $shopifyCatalogSyncedAt }}
                @else
                    · not synced yet
                @endif
                @if(!empty($shopifyRefreshStatus['status']))
                    · refresh: {{ $shopifyRefreshStatus['status'] }}
                @endif
            </div>
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                @include('marketplace._fetch-tracking-now', [
                    'fetchTrackingUrl' => route('marketplace.manager.fetch.tracking.now'),
                    'fetchTrackingStatusUrl' => route('marketplace.manager.fetch.tracking.status'),
                ])
                <form method="post" action="{{ route('marketplace.manager.refresh.shopify') }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-success">
                        <i class="ri-store-2-line me-1"></i> Refresh Shopify
                    </button>
                </form>
                <a href="{{ route('marketplace.manager.shopify.active') }}" class="btn btn-sm btn-outline-dark">
                    View Shopify SKUs
                </a>
                <a href="{{ route('marketplace.manager.cjdropshipping.orders') }}" class="btn btn-sm btn-outline-primary" title="Orders of the CJ Dropshipping supplier account">
                    CJ Orders
                </a>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success py-2">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger py-2">{{ session('error') }}</div>
        @endif

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Marketplace</th>
                                <th title="Active Channels Master channel name (/all-marketplace-master)">MP</th>
                                <th>Source Shop</th>
                                <th>Connection</th>
                                <th>Listings</th>
                                <th>Inventory Sync</th>
                                <th>Order Import</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($channels as $ch)
                                @php $hasManager = !empty($ch['has_manager']) && !empty($ch['slug']); @endphp
                                <tr>
                                    <td>
                                        @if($hasManager)
                                            <div class="d-flex align-items-center gap-2">
                                                @if(!empty($ch['logo']))
                                                    <img src="{{ asset($ch['logo']) }}" alt="{{ $ch['label'] }}" class="mm-mp-logo"
                                                         onerror="this.style.display='none'">
                                                @endif
                                                <span class="badge bg-dark">{{ $ch['short'] }}</span>
                                                <strong>{{ $ch['label'] }}</strong>
                                            </div>
                                        @else
                                            <span class="mm-mp-missing" title="No Marketplace Manager integration">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if(!empty($ch['mp_channel']))
                                            @php
                                                $mpName = $ch['mp_channel'];
                                                $mpLink = $ch['mp_missing_link'] ?? null;
                                                $mpActive = !empty($ch['mp_is_active']);
                                            @endphp
                                            @if($mpLink)
                                                <a href="{{ $mpLink }}" target="_blank" rel="noopener noreferrer"
                                                   class="mm-mp-name {{ $mpActive ? '' : 'is-inactive' }}"
                                                   title="{{ $mpActive ? 'Open Active Channel view' : 'Matched channel_master row (not Active)' }}">
                                                    {{ $mpName }}
                                                </a>
                                            @else
                                                <span class="mm-mp-name {{ $mpActive ? '' : 'is-inactive' }}"
                                                      title="{{ $mpActive ? 'Active Channels Master name' : 'Matched channel_master row (not Active)' }}">
                                                    {{ $mpName }}
                                                </span>
                                            @endif
                                            @unless($mpActive)
                                                <span class="badge bg-light text-muted ms-1" title="Not Active on /all-marketplace-master">Inactive</span>
                                            @endunless
                                        @else
                                            <span class="mm-mp-missing" title="No matching channel_master row">—</span>
                                        @endif
                                    </td>
                                    <td>{{ $hasManager ? ($ch['source_shop'] ?? '—') : '—' }}</td>
                                    <td>
                                        @if($hasManager)
                                            <span class="mm-status-dot {{ !empty($ch['connected']) ? 'connected' : 'disconnected' }} me-1"></span>
                                            {{ !empty($ch['connected']) ? 'Connected' : 'Not connected' }}
                                        @else
                                            <span class="mm-mp-missing">—</span>
                                        @endif
                                    </td>
                                    <td>{{ $hasManager ? number_format((int) ($ch['listings_count'] ?? 0)) : '—' }}</td>
                                    <td>
                                        @if(! $hasManager)
                                            <span class="mm-mp-missing">—</span>
                                        @elseif($ch['sync_settings']['inventory']['inventory_sync'] ?? false)
                                            <span class="badge bg-success-subtle text-success">On</span>
                                        @else
                                            <span class="badge bg-light text-muted">Off</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if(! $hasManager)
                                            <span class="mm-mp-missing">—</span>
                                        @else
                                            @php
                                                $fetchOn = $ch['sync_settings']['order']['fetch_orders'] ?? true;
                                                $autoOn = $ch['sync_settings']['order']['auto_import_to_shopify'] ?? false;
                                            @endphp
                                            @if(! $fetchOn)
                                                <span class="badge bg-light text-muted">Fetch Off</span>
                                            @elseif($autoOn)
                                                <span class="badge bg-success-subtle text-success">Fetch + Auto</span>
                                            @else
                                                <span class="badge bg-info-subtle text-info">Fetch only</span>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @if($hasManager)
                                            <a href="{{ route('marketplace.manager.show', $ch['slug']) }}" class="btn btn-sm btn-outline-primary">Manage</a>
                                        @else
                                            <span class="mm-mp-missing">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">No active channels found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="alert alert-info mt-3 mb-0">
            <i class="ri-information-line me-1"></i>
            Only channels with a live API appear here (Amazon, AliExpress, Alibaba, Reverb, Newegg, Shein, TopDawg, Temu, Temu 2, Temu 3, eBay 1–3, Faire, TikTok, TikTok 2, PLS, Purchasing Power, Wayfair, Best Buy, Macy’s, Doba, and Business 5 Core B2B). Sheet-only marketplaces stay on Active Channels Master.
        </div>
    </div>
</div>
@endsection
