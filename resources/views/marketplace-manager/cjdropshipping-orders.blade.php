@extends('layouts.vertical', ['title' => $title ?? 'CJ Dropshipping Orders', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('content')
@php
    $statusBadge = [
        'CREATED' => 'bg-secondary-subtle text-secondary',
        'IN_CART' => 'bg-secondary-subtle text-secondary',
        'UNPAID' => 'bg-warning-subtle text-warning',
        'UNSHIPPED' => 'bg-info-subtle text-info',
        'SHIPPED' => 'bg-primary-subtle text-primary',
        'DELIVERED' => 'bg-success-subtle text-success',
        'CANCELLED' => 'bg-danger-subtle text-danger',
    ];
@endphp
<div class="row">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-3 mt-3 flex-wrap gap-2">
            <div>
                <h4 class="mb-1">CJ Dropshipping Orders</h4>
                <p class="text-muted mb-0">
                    CJdropshipping orders: <strong>{{ number_format($nativeCount) }}</strong>
                    · all orders on the CJ account (every marketplace): <strong>{{ number_format($allCount) }}</strong>
                    @if(!empty($syncedAt))
                        · last synced {{ \Illuminate\Support\Carbon::parse($syncedAt)->diffForHumans() }}
                    @else
                        · not synced yet
                    @endif
                </p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('marketplace.manager.index') }}" class="btn btn-outline-secondary btn-sm">Back to Marketplace Manager</a>
                @if($ready && $configured)
                    <form method="post" action="{{ route('marketplace.manager.cjdropshipping.orders.sync') }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-success btn-sm"><i class="ri-refresh-line me-1"></i> Sync newest</button>
                    </form>
                    <form method="post" action="{{ route('marketplace.manager.cjdropshipping.orders.sync') }}" class="d-inline"
                          onsubmit="return confirm('Read the whole CJ order history? This can take a few minutes.');">
                        @csrf
                        <input type="hidden" name="full" value="1">
                        <button type="submit" class="btn btn-outline-success btn-sm">Sync all history</button>
                    </form>
                @endif
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success py-2">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger py-2">{{ session('error') }}</div>
        @endif
        @if(!$configured)
            <div class="alert alert-warning py-2">
                CJ Dropshipping API key is not set. Add <code>CJDROPSHIPPING_API_KEY=…</code> to <code>.env</code> and run
                <code>php artisan config:clear</code>.
            </div>
        @endif
        @if(!$ready)
            <div class="alert alert-warning py-2">The <code>cj_orders</code> table is missing. Run <code>php artisan migrate --force</code>.</div>
        @endif

        <div class="card mb-3">
            <div class="card-body py-2">
                <form method="get" action="{{ route('marketplace.manager.cjdropshipping.orders') }}" class="row g-2 align-items-center">
                    <input type="hidden" name="scope" value="{{ $scope }}">
                    <div class="col-md-5">
                        <input type="text" name="q" value="{{ $search }}" class="form-control"
                               placeholder="Search order #, CJ order, customer, tracking, SKU, marketplace order…">
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-select" onchange="this.form.submit()">
                            <option value="">All statuses</option>
                            @foreach($statuses as $st)
                                <option value="{{ $st }}" @selected($status === $st)>{{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary">Filter</button>
                        @if($search !== '' || $status !== '')
                            <a href="{{ route('marketplace.manager.cjdropshipping.orders', ['scope' => $scope]) }}" class="btn btn-light">Clear</a>
                        @endif
                    </div>
                </form>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <a href="{{ route('marketplace.manager.cjdropshipping.orders', array_filter(['scope' => 'cj', 'status' => $status ?: null, 'q' => $search ?: null])) }}"
                       class="btn btn-sm {{ $scope === 'cj' ? 'btn-dark' : 'btn-outline-secondary' }}">
                        CJdropshipping only <span class="ms-1">{{ number_format($nativeCount) }}</span>
                    </a>
                    <a href="{{ route('marketplace.manager.cjdropshipping.orders', array_filter(['scope' => 'all', 'status' => $status ?: null, 'q' => $search ?: null])) }}"
                       class="btn btn-sm {{ $scope === 'all' ? 'btn-dark' : 'btn-outline-secondary' }}">
                        All orders <span class="ms-1">{{ number_format($allCount) }}</span>
                    </a>
                    @foreach($bySource as $src => $count)
                        @continue($src === 'cjdropshipping')
                        <a href="{{ route('marketplace.manager.cjdropshipping.orders', array_filter(['scope' => $src, 'status' => $status ?: null, 'q' => $search ?: null])) }}"
                           class="btn btn-sm {{ $scope === $src ? 'btn-dark' : 'btn-outline-secondary' }}">
                            {{ $src }} <span class="ms-1">{{ number_format($count) }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Order #</th>
                                <th>CJ order</th>
                                <th>Placed (CJ time)</th>
                                <th>Customer</th>
                                <th>Ship to</th>
                                <th>Source</th>
                                <th>SKU</th>
                                <th class="text-end">Amount</th>
                                <th>Status</th>
                                <th>Tracking</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $row)
                                @php $st = strtoupper((string) $row->status); @endphp
                                <tr>
                                    <td><code>{{ $row->order_num ?: $row->order_id }}</code></td>
                                    <td class="text-muted small">{{ $row->cj_order_id ?: '—' }}</td>
                                    <td class="text-nowrap">{{ optional($row->store_created_at)->format('Y-m-d H:i') ?: '—' }}</td>
                                    <td>{{ $row->customer_name ?: '—' }}</td>
                                    <td class="text-nowrap">{{ trim(($row->ship_city ? $row->ship_city.', ' : '').($row->ship_province ? $row->ship_province.' ' : '').($row->ship_country ?: '')) ?: '—' }}</td>
                                    <td>
                                        <span class="badge {{ $row->is_cj_native ? 'bg-success-subtle text-success' : 'bg-light text-muted' }}">{{ $row->source }}</span>
                                        @if($row->source_ref)
                                            <div class="text-muted small">{{ $row->source_ref }}</div>
                                        @endif
                                    </td>
                                    <td class="small">{{ $row->sku ?: '—' }}</td>
                                    <td class="text-end">
                                        @if($row->product_amount !== null && $row->product_amount > 0)
                                            {{ number_format($row->product_amount, 2) }} {{ $row->currency }}
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge {{ $statusBadge[$st] ?? 'bg-light text-muted' }}">{{ $row->status ?: '—' }}</span>
                                        @if($row->sub_status)
                                            <div class="text-muted small">{{ $row->sub_status }}</div>
                                        @endif
                                    </td>
                                    <td class="small">
                                        @if($row->track_number)
                                            @if($row->tracking_url)
                                                <a href="{{ $row->tracking_url }}" target="_blank" rel="noopener">{{ $row->track_number }}</a>
                                            @else
                                                {{ $row->track_number }}
                                            @endif
                                            @if($row->logistic_name)
                                                <div class="text-muted">{{ $row->logistic_name }}</div>
                                            @endif
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="text-center text-muted py-4">
                                        No orders for this filter. Click <strong>Sync newest</strong> to read them from CJ.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if(method_exists($rows, 'links') && $rows->total() > 0)
                <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="text-muted small">
                        Showing {{ number_format($rows->firstItem()) }}–{{ number_format($rows->lastItem()) }} of {{ number_format($rows->total()) }}
                    </div>
                    <div>{{ $rows->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
