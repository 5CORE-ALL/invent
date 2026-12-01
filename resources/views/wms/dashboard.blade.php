@extends('layouts.vertical', ['title' => 'Warehouse (WMS)', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('content')
    @include('wms._subnav')

    <div class="row g-2">
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body py-2 d-flex flex-wrap align-items-center gap-1">
                    <h6 class="card-title mb-0 flex-grow-1">Warehouse structure</h6>
                    <p class="text-muted small mb-0 order-3 w-100">Manage warehouses, zones, racks, shelves, and bins with auto-generated location codes.</p>
                    <a href="{{ route('wms.structure') }}" class="btn btn-primary btn-sm order-2">Open</a>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body py-2 d-flex flex-wrap align-items-center gap-1">
                    <h6 class="card-title mb-0 flex-grow-1">Live inventory</h6>
                    <p class="text-muted small mb-0 order-3 w-100">Filter by warehouse, bin, or SKU. Colour hints for low or empty stock.</p>
                    <a href="{{ route('wms.inventory') }}" class="btn btn-primary btn-sm order-2">Open</a>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body py-2 d-flex flex-wrap align-items-center gap-1">
                    <h6 class="card-title mb-0 flex-grow-1">Barcode scan</h6>
                    <p class="text-muted small mb-0 order-3 w-100">USB scanner or device camera (mobile). Large input, instant lookup.</p>
                    <a href="{{ route('wms.scan') }}" class="btn btn-primary btn-sm order-2">Open</a>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body py-2 d-flex flex-wrap align-items-center gap-1">
                    <h6 class="card-title mb-0 flex-grow-1">Pick / Putaway</h6>
                    <p class="text-muted small mb-0 order-3 w-100">Lock stock for picks, confirm moves via AJAX (no full page reload).</p>
                    <div class="d-flex gap-2 order-2">
                        <a href="{{ route('wms.pick') }}" class="btn btn-outline-primary btn-sm">Pick</a>
                        <a href="{{ route('wms.putaway') }}" class="btn btn-outline-primary btn-sm">Putaway</a>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body py-2 d-flex flex-wrap align-items-center gap-1">
                    <h6 class="card-title mb-0 flex-grow-1">Smart locate</h6>
                    <p class="text-muted small mb-0 order-3 w-100">Search SKU or barcode and see full hierarchy path per bin.</p>
                    <a href="{{ route('wms.locate') }}" class="btn btn-primary btn-sm order-2">Open</a>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body py-2 d-flex flex-wrap align-items-center gap-1">
                    <h6 class="card-title mb-0 flex-grow-1">Movement history</h6>
                    <p class="text-muted small mb-0 order-3 w-100">Timeline of GRN, putaway, pick, pack, dispatch, and adjustments.</p>
                    <a href="{{ route('wms.movements') }}" class="btn btn-primary btn-sm order-2">Open</a>
                </div>
            </div>
        </div>
    </div>

    <div class="alert alert-light border mt-2 mb-0 py-2 small">
        <strong>Roles:</strong> set <code>users.role</code> to <code>warehouse_staff</code> or <code>staff</code> for scan/move;
        <code>warehouse_manager</code> or <code>manager</code> for adjustments; <code>admin</code> for full access.
        <strong>API:</strong> Sanctum personal access token required — <code>$user->createToken('wms')->plainTextToken</code>.
    </div>
@endsection
