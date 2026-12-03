@extends('layouts.vertical', ['title' => '4Seller Orders Upload'])

@section('content')
    <div class="container-fluid py-3">
        <h4 class="mb-3">4Seller Orders Upload</h4>

        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        @if (session('import_result'))
            @php($r = session('import_result'))
            <div class="alert alert-success">
                {{ $r['total'] }} rows read: {{ $r['created'] }} created, {{ $r['updated'] }} updated, {{ $r['skipped'] }} skipped.
                @foreach (array_slice($r['errors'], 0, 10) as $err)
                    <div class="small text-danger">{{ $err }}</div>
                @endforeach
            </div>
        @endif

        <div class="card mb-4">
            <div class="card-body">
                <form method="POST" action="{{ route('fourseller.orders.upload.store') }}" enctype="multipart/form-data" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-6">
                        <label class="form-label">4Seller order export (.txt, .tsv, .csv, .xlsx)</label>
                        <input type="file" name="file" class="form-control" accept=".txt,.tsv,.csv,.xlsx,.xls" required>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary">Upload</button>
                        <a href="{{ route('fourseller.orders.upload.template') }}" class="btn btn-outline-secondary">Download format</a>
                    </div>
                </form>
                <div class="text-muted small mt-2">Re-uploading the same orders updates them; nothing is duplicated.</div>
            </div>
        </div>

        <h6>Latest rows ({{ number_format($total) }} total)</h6>
        <div class="table-responsive">
            <table class="table table-sm table-striped">
                <thead>
                    <tr>
                        <th>Platform</th><th>Shop</th><th>Order</th><th>Status</th><th>SKU</th>
                        <th>Qty</th><th>Total</th><th>Tracking</th><th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recent as $o)
                        <tr>
                            <td>{{ $o->platform }}</td>
                            <td>{{ $o->shop_name }}</td>
                            <td>{{ $o->order_number }}</td>
                            <td>{{ $o->platform_order_status }}</td>
                            <td>{{ $o->shop_sku }}</td>
                            <td>{{ $o->quantity }}</td>
                            <td>{{ $o->order_total }} {{ $o->currency }}</td>
                            <td>{{ $o->tracking_no }}</td>
                            <td>{{ $o->create_time }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted">No orders uploaded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
