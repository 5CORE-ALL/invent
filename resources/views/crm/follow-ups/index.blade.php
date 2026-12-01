@extends('layouts.vertical', ['title' => 'CRM Follow-ups', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Follow-ups',
        'sub_title' => 'B2B marketing follow-ups',
    ])

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card">
        <div class="card-body py-2">
            <form class="d-flex flex-nowrap align-items-center gap-2 mb-2" method="get" action="{{ route('crm.follow-ups.index') }}" style="overflow-x:auto;">
                <a href="{{ route('crm.dashboard') }}" class="btn btn-outline-secondary btn-sm flex-shrink-0">Dashboard</a>
                <a href="{{ route('crm.follow-ups.create') }}" class="btn btn-primary btn-sm flex-shrink-0">New follow-up</a>
                <a href="{{ route('crm.follow-ups.export', request()->only(['customer_id', 'status'])) }}" class="btn btn-outline-success btn-sm flex-shrink-0">Export CSV</a>
                <input type="number" name="customer_id" class="form-control form-control-sm" placeholder="Customer ID"
                       value="{{ $filters['customer_id'] ?? '' }}" style="width:140px;flex:0 0 140px;">
                <select name="status" class="form-select form-select-sm" style="width:140px;flex:0 0 140px;">
                    <option value="">All statuses</option>
                    @foreach (['pending', 'completed', 'postponed', 'cancelled'] as $st)
                        <option value="{{ $st }}" @selected(($filters['status'] ?? '') === $st)>{{ ucfirst($st) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary btn-sm flex-shrink-0">Filter</button>
            </form>

            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Title</th>
                            <th>Customer</th>
                            <th>Status</th>
                            <th>Scheduled</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($followUps as $fu)
                            <tr>
                                <td>{{ $fu->id }}</td>
                                <td>{{ $fu->title }}</td>
                                <td>
                                    @if ($fu->customer)
                                        <a href="{{ route('crm.customers.show', $fu->customer) }}">{{ $fu->customer->name }}</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td><span class="badge bg-secondary">{{ $fu->status }}</span></td>
                                <td>{{ optional($fu->scheduled_at)->format('Y-m-d H:i') ?? '—' }}</td>
                                <td><a href="{{ route('crm.follow-ups.show', $fu) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-muted text-center py-4">No follow-ups found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $followUps->links() }}
        </div>
    </div>
@endsection
