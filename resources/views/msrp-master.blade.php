@extends('layouts.vertical', ['title' => 'MSRP Master', 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .msrp-stat { border: 1px solid #e9ecef; border-radius: 8px; padding: 10px 14px; background: #fff; min-width: 150px; }
        .msrp-stat .n { font-size: 22px; font-weight: 700; line-height: 1.1; }
        .msrp-stat .l { font-size: 12px; color: #6c757d; }
        .msrp-table th { font-size: 12px; text-transform: uppercase; color: #6c757d; }
        .msrp-table td { vertical-align: middle; font-size: 13px; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', ['page_title' => 'MSRP Master', 'sub_title' => 'Product Master'])

    @php
        $apiCount = count(array_filter($channels, fn ($c) => $c['mode'] === 'api'));
        $csvCount = count($channels) - $apiCount;
    @endphp

    <div class="card">
        <div class="card-body">
            <p class="text-muted mb-3">
                MSRP is the maximum retail price from the Product Master <strong>MSRP</strong> field. Marketplaces marked
                <span class="badge bg-success">API</span> receive it automatically with new listings and with every price push.
                For the <span class="badge bg-warning text-dark">CSV</span> marketplaces (no API, or an API without an MSRP field) download the file and upload it in the seller portal.
                An MSRP is only sent when it is above our selling price.
            </p>

            <div class="d-flex flex-wrap gap-2 mb-3">
                <div class="msrp-stat"><div class="n">{{ number_format($stats['total']) }}</div><div class="l">SKUs in Product Master</div></div>
                <div class="msrp-stat"><div class="n text-success">{{ number_format($stats['with_msrp']) }}</div><div class="l">with MSRP</div></div>
                <div class="msrp-stat"><div class="n text-danger">{{ number_format($stats['missing']) }}</div><div class="l">without MSRP</div></div>
                <div class="msrp-stat"><div class="n text-warning">{{ number_format($stats['price_above']) }}</div><div class="l">our price above MSRP</div></div>
                <div class="msrp-stat"><div class="n">{{ $apiCount }} / {{ $csvCount }}</div><div class="l">API / CSV marketplaces</div></div>
            </div>

            <div class="d-flex flex-wrap gap-2 mb-3">
                <a class="btn btn-primary btn-sm" href="{{ route('msrp.master.export', ['channel' => 'csv_all']) }}">
                    <i class="fas fa-download"></i> Download CSV for all CSV marketplaces
                </a>
                <a class="btn btn-outline-secondary btn-sm" href="{{ route('msrp.master.export', ['channel' => 'csv_all', 'all' => 1]) }}">
                    <i class="fas fa-download"></i> Same, including SKUs without MSRP
                </a>
                <a class="btn btn-outline-secondary btn-sm" href="{{ route('product.master') }}">
                    <i class="fas fa-edit"></i> Edit MSRP in Product Master
                </a>
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-hover msrp-table mb-0">
                    <thead>
                        <tr>
                            <th>Marketplace</th>
                            <th>MSRP delivery</th>
                            <th>How</th>
                            <th class="text-end">File</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($channels as $c)
                            <tr>
                                <td class="fw-semibold">{{ $c['label'] }}</td>
                                <td>
                                    @if ($c['mode'] === 'api')
                                        <span class="badge bg-success">API</span>
                                    @else
                                        <span class="badge bg-warning text-dark">CSV</span>
                                    @endif
                                </td>
                                <td class="text-muted">{{ $c['how'] }}</td>
                                <td class="text-end">
                                    <a class="btn btn-sm {{ $c['mode'] === 'csv' ? 'btn-outline-primary' : 'btn-outline-secondary' }}"
                                       href="{{ route('msrp.master.export', ['channel' => $c['key']]) }}">
                                        <i class="fas fa-file-csv"></i> CSV
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
