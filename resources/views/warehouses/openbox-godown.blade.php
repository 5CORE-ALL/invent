@extends('layouts.vertical', ['title' => 'Openbox Godown', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
    @vite(['node_modules/admin-resources/rwd-table/rwd-table.min.css'])
    <!-- Add DataTables Buttons CSS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.3.6/css/buttons.dataTables.min.css">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">


    <style>
        /* Your existing styles */
        .dt-buttons .btn {
            margin-left: 10px;
        }

        .dataTables_wrapper .dataTables_filter input {
            border-radius: 4px;
            border: 1px solid #ddd;
            padding: 5px;
        }
    </style>
    <style>
        /* Add this to your existing styles */
        .table-responsive {
            position: relative;
            border: 1px solid #dee2e6;
            max-height: 600px;
            /* or whatever height you prefer */
            overflow-y: auto;
        }

        .table-responsive thead th {
            position: sticky;
            top: 0;
            background-color: #2c6ed5;
            /* Grid blue color */
            color: white;
            /* White text for better contrast */
            z-index: 10;
            padding: 12px 15px;
            /* Adjust padding as needed */
            font-weight: 600;
            /* Make header text slightly bold */
            border-bottom: 2px solid #1a56b7;
            /* Darker blue border bottom */
        }

        /* Optional: Add some shadow to the sticky header */
        .table-responsive thead th {
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
        }

        /* Hover effect for header cells */
        .table-responsive thead th:hover {
            background-color: #1a56b7;
            /* Slightly darker blue on hover */
        }

        /* Style for table cells to match the design */
        .table-responsive tbody td {
            padding: 10px 15px;
            vertical-align: middle;
            border-bottom: 1px solid #e0e0e0;
        }

        /* Alternate row coloring for better readability */
        .table-responsive tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        /* Hover effect for rows */
        .table-responsive tbody tr:hover {
            background-color: #ebf2fb;
        }
    </style>
    <style>
        .sku-thumb {
            width: 44px;
            height: 44px;
            object-fit: cover;
            border-radius: 4px;
            border: 1px solid #dee2e6;
            background: #fff;
        }
        #selectAllRows, .row-select { cursor: pointer; }
        .ob-hist-dot {
            display: inline-block; width: 11px; height: 11px; border-radius: 50%;
            background: #fff; border: 2px solid #2c6ed5; cursor: pointer; vertical-align: middle; margin-left: 4px;
        }
        .ob-hist-dot:hover, .ob-hist-dot:focus { background: #fde68a; outline: none; }
        /* Toolbar badges: one size for all */
        .ob-badge {
            display: inline-flex; align-items: center; justify-content: center;
            width: 124px; height: 30px; padding: 0 6px; flex: 0 0 auto;
            font-size: .8rem; font-weight: 600; white-space: nowrap; border-radius: 6px;
        }
        .sprice-input.sprice-saved { border-color: #198754; background-color: #f0fff4; }

        /* ---- Add Inventory (multi-SKU) modal ---- */
        .ob-modal .modal-content { border: 0; border-radius: 18px; box-shadow: 0 24px 60px rgba(30, 41, 90, .28); }
        .ob-modal .modal-header {
            border: 0; color: #fff; padding: 18px 24px;
            border-radius: 18px 18px 0 0;
            background: linear-gradient(135deg, #4f46e5 0%, #2c6ed5 55%, #06b6d4 100%);
        }
        .ob-modal .ob-modal-icon {
            width: 40px; height: 40px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center;
            background: rgba(255, 255, 255, .2); font-size: 1.1rem; margin-right: 12px;
        }
        .ob-modal .modal-title { font-weight: 700; line-height: 1.2; }
        .ob-modal .ob-modal-sub { font-size: .78rem; opacity: .85; font-weight: 400; }
        .ob-modal .modal-body { background: #f6f8fd; padding: 18px 24px; }
        .ob-modal .modal-footer { border: 0; background: #fff; padding: 14px 24px; border-radius: 0 0 18px 18px; justify-content: space-between; }
        .ob-lines { max-height: 46vh; overflow-y: auto; padding: 2px 4px 2px 0; }
        .ob-line {
            display: grid; grid-template-columns: 26px minmax(0, 1fr) 120px minmax(0, 190px) 34px; gap: 10px; align-items: start;
            background: #fff; border: 1px solid #e3e8f4; border-radius: 12px; padding: 12px; margin-bottom: 10px;
            box-shadow: 0 1px 2px rgba(30, 41, 90, .04); animation: obLineIn .18s ease-out;
        }
        .ob-line:focus-within { border-color: #7c9df0; box-shadow: 0 0 0 3px rgba(44, 110, 213, .12); }
        .ob-line.ob-invalid { border-color: #ef4444; box-shadow: 0 0 0 3px rgba(239, 68, 68, .12); }
        @keyframes obLineIn { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: none; } }
        .ob-line-no {
            width: 26px; height: 26px; margin-top: 6px; border-radius: 50%; background: #e8eefc; color: #2c6ed5;
            font-size: .75rem; font-weight: 700; display: inline-flex; align-items: center; justify-content: center;
        }
        .ob-line .form-control, .ob-line .select2-container--default .select2-selection--single {
            border-radius: 10px; border-color: #dbe2f1; min-height: 38px;
        }
        .ob-line .select2-container--default .select2-selection--single { height: 38px; display: flex; align-items: center; }
        .ob-line .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px; }
        .ob-line-preview { font-size: .72rem; color: #64748b; margin-top: 4px; min-height: 1em; }
        .ob-line-preview strong { color: #2c6ed5; }
        .ob-line-remove {
            width: 34px; height: 34px; margin-top: 2px; border: 0; border-radius: 10px; background: #fff1f2; color: #e11d48;
            display: inline-flex; align-items: center; justify-content: center; transition: background .15s;
        }
        .ob-line-remove:hover { background: #ffe0e4; }
        .ob-line-remove:disabled { opacity: .35; pointer-events: none; }
        .ob-add-line {
            width: 100%; border: 2px dashed #b9c8ec; background: transparent; color: #2c6ed5; font-weight: 600;
            border-radius: 12px; padding: 10px; transition: background .15s, border-color .15s;
        }
        .ob-add-line:hover { background: #eaf0ff; border-color: #2c6ed5; }
        .ob-summary { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        .ob-pill {
            display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 999px;
            background: #eef2ff; color: #3730a3; font-size: .8rem; font-weight: 600;
        }
        .ob-save-btn {
            border: 0; border-radius: 12px; padding: 9px 22px; font-weight: 600; color: #fff;
            background: linear-gradient(135deg, #16a34a, #22c55e); box-shadow: 0 6px 14px rgba(34, 197, 94, .3);
        }
        .ob-save-btn:hover { color: #fff; filter: brightness(1.05); }
        .ob-save-btn:disabled { opacity: .7; }
        @media (max-width: 767px) { .ob-line { grid-template-columns: 26px 1fr 34px; } .ob-line > .ob-col-qty, .ob-line > .ob-col-reason { grid-column: 2 / 3; } }
    </style>
    <style>
        /* Override DataTables styles if needed */
        #inventoryTable thead th {
            background-color: #2c6ed5 !important;
            color: white !important;
        }

        /* Ensure DataTables sorting icons are visible */
        #inventoryTable thead th.sorting:after,
        #inventoryTable thead th.sorting_asc:after,
        #inventoryTable thead th.sorting_desc:after {
            color: white !important;
            opacity: 0.8 !important;
        }


    </style>
@endsection

@section('content')
    @include('layouts.shared/page-title', [
        'page_title' => 'Openbox Warehouse',
        'sub_title' => 'Openbox Warehouse',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">

                    <!-- Search Box and Add Button-->
                    <div class="d-flex align-items-center flex-nowrap gap-2 mb-3 ob-toolbar">
                        <div class="d-flex align-items-center flex-nowrap gap-2 flex-grow-1" style="min-width:0">
                            <button type="button" class="btn btn-primary text-nowrap" id="openAddInventoryModal">
                                <i class="fas fa-plus me-1"></i> ADD OPEN BOX INV
                            </button>
                            <button type="button" class="btn btn-success text-nowrap" id="openAddSaleModal">
                                <i class="fas fa-plus me-1"></i> Sales
                            </button>
                            <button type="button" class="btn btn-info text-white text-nowrap" id="openSalesRecordsModal">
                                <i class="fas fa-list me-1"></i> Sale Open Box Records
                            </button>
                            <button type="button" class="btn btn-danger text-nowrap d-none" id="deleteSelectedBtn" title="Delete all ticked rows">
                                <i class="fas fa-trash me-1"></i> Delete Selected (<span id="deleteSelectedCount">0</span>)
                            </button>
                            <span class="badge ob-badge bg-primary ms-2" id="totalQtyBadge" title="Sum of quantity for the rows shown (follows the search)">
                                Total Qty: <span id="totalQty">0</span>
                            </span>
                            <span class="badge ob-badge bg-secondary" title="Number of rows shown">
                                Rows: <span id="badgeRows">0</span>
                            </span>
                            <span class="badge ob-badge bg-warning text-dark" title="Rows ticked as listed on eBay">
                                eBay: <span id="badgeEbay">0</span>
                            </span>
                            <span class="badge ob-badge bg-danger" title="Rows ticked as listed on Reverb">
                                Reverb: <span id="badgeReverb">0</span>
                            </span>
                            <span class="badge ob-badge bg-success" title="Rows ticked as listed on Vinted">
                                Vinted: <span id="badgeVinted">0</span>
                            </span>
                            <span class="badge ob-badge bg-dark" title="Rows ticked as listed on Depop">
                                Depop: <span id="badgeDepop">0</span>
                            </span>
                            <span class="badge ob-badge bg-info text-dark" title="Sales by quantity: number of sales recorded (one per sale)">
                                Sales Qty: <span id="badgeSalesQty">0</span>
                            </span>
                            <span class="badge ob-badge bg-success" title="Sales by value: total of all recorded sale values">
                                Sales $: <span id="badgeSalesValue">0</span>
                            </span>
                        </div>
                        <!-- <div class="col-md-6 d-flex align-items-center">
                            <button type="button" class="btn btn-primary" id="openAddWarehouseModal" data-bs-toggle="modal" data-bs-target="#addWarehouseModal">
                                <i class="fas fa-plus me-1"></i> CREATE INCOMING
                            </button>
                            <div class="dataTables_length ms-3"></div>
                        </div> -->

                        <select id="invFilter" class="form-select form-select-sm flex-shrink-0" style="width:120px" title="Filter by inventory (quantity)">
                            <option value="all">All Inv</option>
                            <option value="gt0">Inv &gt; 0</option>
                            <option value="eq0">Inv = 0</option>
                        </select>
                        <div class="flex-shrink-0" style="width:260px">
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                                <input type="text" id="customSearch" class="form-control" placeholder="Search all columns">
                                <button class="btn btn-outline-secondary" type="button" id="clearSearch">Clear</button>
                            </div>
                        </div>
                    </div>


                    <!-- <div class="col-md-6 text-end">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal"
                            data-bs-target="#addWarehouseModal">
                            <i class="fas fa-plus me-1"></i> ADD WAREHOUSE
                        </button>
                        <button type="button" class="btn btn-success ms-2" id="downloadExcel">
                            <i class="fas fa-file-excel me-1"></i> Download Excel
                        </button>
                    </div> -->




                    <!-- Add Purchase Order Modal -->
                    <!-- <div class="modal fade" id="addWarehouseModal1" tabindex="-1" aria-labelledby="addWarehouseModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-xl">
                            <form id="purchaseOrderForm" method="POST">
                            @csrf
                            <div class="modal-content" style="border: none; border-radius: 0; box-shadow: 0 10px 30px rgba(0,0,0,0.2);">

                                <div class="modal-header" style="background: linear-gradient(135deg, #6B73FF 0%, #000DFF 100%); border-bottom: 4px solid #4D55E6; padding: 1.5rem; border-radius: 0;">
                                    <h5 class="modal-title" id="warehouseModalLabel"
                                        style="color: white; font-weight: 800; font-size: 1.8rem; letter-spacing: 1px;">
                                        <i class="fas fa-plus-circle me-2"></i>ADD NEW PURCHASE ORDER
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>

                                <div class="modal-body" style="background-color: #F8FAFF; padding: 2rem;">
                                    <input type="hidden" id="warehouseId" name="id">
                                    <div id="form-errors-warehouse" class="mb-3"></div>
                                        <div class="row mb-4">
                                            
                                            <div class="col-md-6 mb-3">
                                                <label for="po_date" class="form-label fw-bold text-secondary">Date</label>
                                                <input type="text" id="po_date" name="po_date" class="form-control" readonly>
                                            </div>
                                           
                                            <div class="col-md-6 mb-3">
                                                <label for="purchase_order_no" class="form-label fw-bold text-secondary">PO Number</label>
                                                <input type="text" id="purchase_order_no" name="purchase_order_no" class="form-control" readonly>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="supplier" class="form-label fw-bold text-secondary">Supplier</label>
                                                <select id="supplier_id" name="supplier_id" class="form-select" required>
                                                    <option value="" disabled selected>Select Supplier</option>
                                                        <option value=""></option>
                                                </select>
                                            </div>
                                           
                                            <div class="col-md-6 mb-3">
                                                <label for="warehouse" class="form-label fw-bold text-secondary">Warehouse</label>
                                                <select id="warehouse_id" name="warehouse_id" class="form-select" required>
                                                    <option value="" disabled selected>Select Warehouse</option>
                                                        <option value=""></option>
                                                </select>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="parent" class="form-label fw-bold text-secondary">Parent</label>
                                                <select id="parent" name="parent" class="form-select" required>
                                                    <option value="" disabled selected>Select Parent</option>
                                                        <option value=""></option>
                                                </select>
                                            </div>
                                           
                                            <div class="col-md-6 mb-3">
                                                <label for="sku" class="form-label fw-bold text-secondary">SKU</label>
                                                <select id="sku" name="sku" class="form-select" required>
                                                    <option value="" disabled selected>Select SKU</option>
                                                        <option value=""></option>
                                                </select>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="qty" class="form-label fw-bold text-secondary">Quantity</label>
                                                <input type="number" id="qty" name="qty" class="form-control">
                                            </div>
                                           
                                            <div class="col-md-6 mb-3">
                                                <label for="rate" class="form-label fw-bold text-secondary">Rate</label>
                                                <input type="number" id="rate" name="rate" class="form-control">
                                            </div>

                                            <div class="col-md-12 mb-3">
                                                <div class="form-group">
                                                    <label for="currency" class="form-label fw-bold" style="color: #4A5568;">Currency</label>
                                                    <select class="form-select" id="currency" name="currency"
                                                        style="border: 2px solid #E2E8F0; border-radius: 6px; padding: 0.75rem; background-color: white;" required>
                                                        <option selected disabled>Select Currency</option>
                                                        <option value="RMB">RMB</option>
                                                        <option value="USD">USD</option>
                                                    </select>
                                                    <div class="invalid-feedback"></div>
                                                </div>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="rmb_amt" class="form-label fw-bold text-secondary">Amount-RMB</label>
                                                <input type="number" id="rmb_amt" name="rmb_amt" class="form-control" readonly>
                                            </div>
                                           
                                            <div class="col-md-6 mb-3">
                                                <label for="usd_amt" class="form-label fw-bold text-secondary">Amount-USD</label>
                                                <input type="number" id="usd_amt" name="usd_amt" class="form-control" readonly>
                                            </div>
                                            <div class="col-md-12">
                                                <label for="cbm" class="form-label fw-bold text-secondary">CBM</label>
                                                <input type="text" id="cbm" name="cbm" class="form-control">
                                            </div>
                                           
                                        </div>
                                    </form>
                                </div>

                                <input type="hidden" id="warehouseId">
                                <div class="modal-footer"
                                    style="background: linear-gradient(135deg, #F8FAFF 0%, #E6F0FF 100%); border-top: 4px solid #E2E8F0; padding: 1.5rem; border-radius: 0;">
                                    <button type="button" class="btn btn-lg" data-bs-dismiss="modal"
                                        style="background: linear-gradient(135deg, #FF6B6B 0%, #FF0000 100%); color: white; border: none; border-radius: 6px; padding: 0.75rem 2rem; font-weight: 700; letter-spacing: 0.5px;">
                                        Cancel
                                    </button>
                                    <button type="submit" class="btn btn-lg" id="saveWarehouseBtn"
                                        style="background: linear-gradient(135deg, #4ADE80 0%, #22C55E 100%); color: white; border: none; border-radius: 6px; padding: 0.75rem 2rem; font-weight: 700; letter-spacing: 0.5px;">
                                        Save
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div> -->


                    <!-- Add Inventory Modal (multi-SKU) -->
                    <div class="modal fade ob-modal" id="addInventoryModal" tabindex="-1" aria-labelledby="addInventoryModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered modal-xl">
                            <form id="addInventoryForm" class="modal-content" novalidate>
                                <div class="modal-header">
                                    <span class="ob-modal-icon"><i class="fas fa-boxes-stacked"></i></span>
                                    <div class="me-auto">
                                        <h5 class="modal-title" id="addInventoryModalLabel">Add Open Box Inv</h5>
                                        <div class="ob-modal-sub">Add or reduce one or many SKUs at once. Use <strong>+</strong> qty to add and <strong>&minus;</strong> qty to reduce. Saved as <strong>"SKU OPENBOX"</strong>.</div>
                                    </div>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div id="addInventoryErrors"></div>

                                    <div class="ob-lines" id="obLines"></div>

                                    <button type="button" class="ob-add-line" id="obAddLine">
                                        <i class="fas fa-plus me-1"></i> Add another SKU
                                    </button>
                                </div>
                                <div class="modal-footer">
                                    <div class="ob-summary">
                                        <span class="ob-pill"><i class="fas fa-barcode"></i> <span id="obSumSkus">0</span> SKU(s)</span>
                                        <span class="ob-pill"><i class="fas fa-cubes"></i> <span id="obSumQty">0</span> net unit(s)</span>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" class="btn ob-save-btn" id="saveInventoryBtn">
                                            <i class="fas fa-save me-1"></i> Save All
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Add Sale Modal -->
                    <div class="modal fade" id="addSaleModal" tabindex="-1" aria-labelledby="addSaleModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <form id="addSaleForm" class="modal-content" novalidate>
                                <div class="modal-header bg-success text-white">
                                    <h5 class="modal-title" id="addSaleModalLabel"><i class="fas fa-plus-circle me-2"></i>Add Sale</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div id="addSaleErrors"></div>
                                    <div class="mb-3">
                                        <label for="saleSku" class="form-label fw-bold">SKU <span class="text-danger">*</span></label>
                                        <select id="saleSku" class="form-select" style="width:100%" required>
                                            <option value="" selected disabled>Select SKU</option>
                                        </select>
                                    </div>
                                    <div class="mb-0">
                                        <label for="saleValue" class="form-label fw-bold">Sale Value ($) <span class="text-danger">*</span></label>
                                        <input type="number" id="saleValue" class="form-control" min="0.01" step="0.01" value="1" placeholder="Enter sale value" required>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-success" id="saveSaleBtn"><i class="fas fa-save me-1"></i> Save</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Sale Open Box Records Modal -->
                    <div class="modal fade" id="salesRecordsModal" tabindex="-1" aria-labelledby="salesRecordsModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-xl modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header bg-info text-white">
                                    <h5 class="modal-title" id="salesRecordsModalLabel"><i class="fas fa-list me-2"></i>Sale Open Box Records</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <input type="text" id="salesSearch" class="form-control form-control-sm" style="max-width:260px" placeholder="Search SKU / user">
                                        <div class="fw-bold">Total: <span id="salesTotal">$0.00</span> <span class="text-muted">(<span id="salesCount">0</span> sales)</span></div>
                                    </div>
                                    <div id="salesTable"></div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- History Modal -->
                    <div class="modal fade" id="historyModal" tabindex="-1" aria-labelledby="historyModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header bg-primary text-white">
                                    <h5 class="modal-title" id="historyModalLabel"><i class="fas fa-history me-2"></i>History — <span id="historySku"></span></h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="table-responsive" style="max-height:420px">
                                        <table class="table table-sm align-middle mb-0">
                                            <thead>
                                                <tr><th>DATE</th><th>USER</th><th>ACTION</th><th>QTY</th><th>REASON</th></tr>
                                            </thead>
                                            <tbody id="historyBody"></tbody>
                                        </table>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Edit Row Modal (edits every ticked row at once when the clicked row is part of a selection) -->
                    <div class="modal fade" id="editRowModal" tabindex="-1" aria-labelledby="editRowModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <form id="editRowForm" class="modal-content" novalidate>
                                <div class="modal-header bg-primary text-white">
                                    <h5 class="modal-title" id="editRowModalLabel"><i class="fas fa-pen me-2"></i><span id="editRowTitle">Edit Inventory</span></h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div id="editRowErrors"></div>
                                    <input type="hidden" id="editRowSource">
                                    <input type="hidden" id="editRowId">

                                    <div class="mb-3">
                                        <label class="form-label fw-bold">SKU</label>
                                        <input type="text" id="editRowSku" class="form-control" readonly>
                                    </div>
                                    <p class="text-muted small d-none" id="editRowBulkHint">Only the fields you fill in are applied to every selected row.</p>
                                    <div class="mb-3">
                                        <label for="editRowQty" class="form-label fw-bold">Quantity <span class="text-danger" id="editRowQtyStar">*</span></label>
                                        <input type="number" id="editRowQty" class="form-control" min="0" step="1" required>
                                    </div>
                                    <div class="mb-0">
                                        <label for="editRowReason" class="form-label fw-bold">Reason</label>
                                        <input type="text" id="editRowReason" class="form-control" maxlength="1000" placeholder="Optional">
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-success" id="saveEditRowBtn">
                                        <i class="fas fa-save me-1"></i> Update
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Progress Modal -->
                    <div id="progressModal" class="modal fade" tabindex="-1">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header bg-primary text-white">
                                    <h5 class="modal-title">Processing Data</h5>
                                </div>
                                <div class="modal-body">
                                    <div id="progress-container" class="mb-3"></div>
                                    <div id="error-container"></div>
                                    <div id="success-alert" class="alert alert-success" style="display:none">
                                        All sheets updated successfully!
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button id="cancelUploadBtn" class="btn btn-secondary">Cancel</button>
                                    <button id="doneBtn" class="btn btn-primary" style="display:none">Done</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- DataTable -->
                    <div class="table-responsive">
                        <table id="inventoryTable" class="table dt-responsive nowrap w-100">
                            <thead>
                                <tr>
                                    <th class="text-center" style="width:40px"><input type="checkbox" class="form-check-input" id="selectAllRows" title="Select all"></th>
                                    <th class="text-center">IMAGE</th>
                                    <th>SKU</th>
                                    <th>EBAY PRC</th>
                                    <th>SPRICE</th>
                                    <th>S GPFT</th>
                                    <th>S PFT</th>
                                    <th>S GROI</th>
                                    <th>S ROI</th>
                                    <th>QUANTITY</th>
                                    <th class="text-center">EBAY</th>
                                    <th class="text-center">REVERB</th>
                                    <th class="text-center">VINTED</th>
                                    <th class="text-center">DEPOP</th>
                                    <th>WAREHOUSE</th>
                                    <!-- <th>REASON</th> -->
                                    <th>USER</th>
                                    <th>DATE</th>
                                    <th class="text-center">ACTION</th>
                                </tr>
                            </thead>
                            <tbody id="inventory-table-body">
                                <!-- Rows will be dynamically inserted here -->
                            </tbody>
                        </table>
                    </div>
                    <!-- Rainbow Wave Loader -->
                    <div id="rainbow-loader" class="rainbow-loader">
                        <div class="wave"></div>
                        <div class="wave"></div>
                        <div class="wave"></div>
                        <div class="wave"></div>
                        <div class="wave"></div>
                        <div class="loading-text">Loading Openbox Warehouse Data...</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <!-- Load jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>


    <script>


        document.addEventListener('DOMContentLoaded', function() {
            // Set zoom level
            document.body.style.zoom = "75%";

            // Select2 positions its dropdown from getBoundingClientRect() values, which are wrong inside a CSS-zoomed
            // body (dropdown shows displaced / closes straight away). Cancel the page zoom inside the modals that
            // contain a Select2 so their coordinates line up.
            ['addInventoryModal', 'addSaleModal'].forEach(id => {
                document.getElementById(id).style.zoom = String(1 / 0.75);
            });

            // Show loader immediately
            document.getElementById('rainbow-loader').style.display = 'block';

            // Store the loaded data globally
            let tableData = [];

            // Selected rows ("source:id"), kept across search/re-render
            const selectedRows = new Set();

            // Rows currently shown (after search); the toolbar badges summarise these
            let shownData = [];
            let searchBound = false;

            // Sales badges: one sale record = 1 unit sold, value = sum of the recorded sale values
            function setSalesBadges(count, value) {
                document.getElementById('badgeSalesQty').textContent = Number(count || 0).toLocaleString();
                document.getElementById('badgeSalesValue').textContent = '$' + Number(value || 0)
                    .toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            function refreshSalesBadges() {
                $.getJSON('{{ route('openbox.godown.sales.list') }}', function (res) {
                    const rows = res.data || [];
                    setSalesBadges(rows.length, rows.reduce((sum, r) => sum + (Number(r.sale_value) || 0), 0));
                });
            }

            function updateBadges() {
                const rows = shownData || [];
                const totalQty = rows.reduce((sum, r) => sum + (Number(r.verified_stock ?? r.quantity) || 0), 0);
                const count = ch => rows.filter(r => r['ch_' + ch]).length;

                document.getElementById('totalQty').textContent = totalQty.toLocaleString();
                document.getElementById('badgeRows').textContent = rows.length.toLocaleString();
                document.getElementById('badgeEbay').textContent = count('ebay');
                document.getElementById('badgeReverb').textContent = count('reverb');
                document.getElementById('badgeVinted').textContent = count('vinted');
                document.getElementById('badgeDepop').textContent = count('depop');
            }

            // "Ujjal Roy" -> "Ujjal"
            function firstName(name) {
                const n = String(name || '').trim();
                return n ? n.split(/\s+/)[0] : '-';
            }

            // "Open Box Godown" / "Openbox Godown" -> "OB Godown"
            function shortWarehouseName(name) {
                if (!name) return '-';
                return String(name).replace(/open\s*box/i, 'OB');
            }

            // eBay rule inputs (take-home %, channel ads %) from the server
            let profitMeta = { percentage: 0, ad_percent: 0 };

            // S GPFT / S PFT / S GROI / S ROI for a given SPRICE (same formulas as the eBay page)
            function calcProfits(item, sprice) {
                const s = parseFloat(sprice);
                if (!(s > 0)) return null;
                const pct = Number(profitMeta.percentage) || 0;
                const ad = Number(profitMeta.ad_percent) || 0;
                const lp = Number(item.lp) || 0;
                const ship = Number(item.ship) || 0;
                const net = s * pct - ship - lp;
                const gpft = (net / s) * 100;
                return {
                    gpft: gpft,
                    pft: gpft - ad,
                    groi: lp > 0 ? (net / lp) * 100 : 0,
                    roi: lp > 0 ? ((net - s * ad / 100) / lp) * 100 : 0
                };
            }

            function profitCellHtml(val, name) {
                if (val == null) return `<td class="pf-${name}">-</td>`;
                const cls = val < 0 ? 'text-danger' : 'text-success';
                return `<td class="pf-${name} fw-semibold ${cls}">${val.toFixed(1)}%</td>`;
            }

            function profitCellsHtml(item, sprice) {
                const p = calcProfits(item, sprice);
                return profitCellHtml(p ? p.gpft : null, 'gpft')
                    + profitCellHtml(p ? p.pft : null, 'pft')
                    + profitCellHtml(p ? p.groi : null, 'groi')
                    + profitCellHtml(p ? p.roi : null, 'roi');
            }

            function updateSelectionUI() {
                const boxes = document.querySelectorAll('#inventory-table-body .row-select');
                const checked = Array.from(boxes).filter(b => b.checked).length;
                const all = document.getElementById('selectAllRows');
                if (all) {
                    all.checked = boxes.length > 0 && checked === boxes.length;
                    all.indeterminate = checked > 0 && checked < boxes.length;
                }
                // "Delete Selected (n)" shows while any row is ticked (selection survives search / filter changes)
                const delBtn = document.getElementById('deleteSelectedBtn');
                if (delBtn) {
                    document.getElementById('deleteSelectedCount').textContent = selectedRows.size;
                    delBtn.classList.toggle('d-none', selectedRows.size === 0);
                }
            }

            function setupProgressModal() {
                const progressModal = new bootstrap.Modal(document.getElementById('progressModal'));
                const cancelUploadBtn = document.getElementById('cancelUploadBtn');
                const doneBtn = document.getElementById('doneBtn');
                let uploadInProgress = false;
                let currentUpload = null;

                cancelUploadBtn.addEventListener('click', function() {
                    if (uploadInProgress && currentUpload) {
                        currentUpload.abort();
                    }
                    progressModal.hide();
                });

                doneBtn.addEventListener('click', function() {
                    progressModal.hide();
                });

                window.showUploadProgress = function(sheets) {
                    const progressContainer = document.getElementById('progress-container');
                    const errorContainer = document.getElementById('error-container');

                    progressContainer.innerHTML = '';
                    errorContainer.innerHTML = '';
                    document.getElementById('success-alert').style.display = 'none';
                    doneBtn.style.display = 'none';
                    cancelUploadBtn.disabled = false;
                    uploadInProgress = true;

                    sheets.forEach(sheet => {
                        progressContainer.innerHTML += `
                            <div class="progress-item mb-3" id="${sheet.id}-container">
                                <h6 class="d-flex align-items-center">
                                    <i class="fas fa-file-excel text-primary me-2"></i>
                                    ${sheet.displayName}
                                    <span id="${sheet.id}-icon" class="ms-auto">
                                        <i class="fas fa-circle-notch fa-spin"></i>
                                    </span>
                                </h6>
                                <div class="progress">
                                    <div id="${sheet.id}-progress" class="progress-bar progress-bar-striped progress-bar-animated" 
                                        role="progressbar" style="width: 0%"></div>
                                </div>
                                <div id="${sheet.id}-status" class="small text-muted mt-1">Initializing...</div>
                                <div id="${sheet.id}-error" class="small text-danger mt-1"></div>
                            </div>
                        `;
                    });

                    progressModal.show();
                };

                window.updateUploadProgress = function(sheetId, progress, status, isSuccess, errorMessage) {
                    const progressEl = document.getElementById(`${sheetId}-progress`);
                    const statusEl = document.getElementById(`${sheetId}-status`);
                    const iconEl = document.getElementById(`${sheetId}-icon`);
                    const errorEl = document.getElementById(`${sheetId}-error`);

                    if (progressEl && statusEl && iconEl) {
                        progressEl.style.width = `${progress}%`;

                        if (isSuccess) {
                            progressEl.classList.remove('progress-bar-animated');
                            progressEl.classList.add('bg-success');
                            statusEl.textContent = status || 'Completed successfully';
                            statusEl.classList.add('text-success');
                            iconEl.innerHTML = '<i class="fas fa-check-circle text-success"></i>';
                        } else if (progress === 100) {
                            progressEl.classList.remove('progress-bar-animated');
                            progressEl.classList.add('bg-danger');
                            statusEl.textContent = status || 'Failed';
                            statusEl.classList.add('text-danger');
                            iconEl.innerHTML = '<i class="fas fa-times-circle text-danger"></i>';

                            if (errorMessage) {
                                errorEl.textContent = errorMessage;
                                document.getElementById('error-container').innerHTML += `
                                    <div class="alert alert-danger py-2 mb-2">
                                        <i class="fas fa-exclamation-triangle me-2"></i>
                                        <strong>${sheetId} Error:</strong> ${errorMessage}
                                    </div>
                                `;
                            }
                        } else {
                            statusEl.textContent = status || 'Processing...';
                        }
                    }
                };

                window.completeUpload = function(successCount, totalCount) {
                    uploadInProgress = false;
                    cancelUploadBtn.disabled = true;

                    if (successCount === totalCount) {
                        document.getElementById('success-alert').style.display = 'block';
                        doneBtn.style.display = 'block';
                    } else {
                        document.getElementById('error-container').innerHTML += `
                            <div class="alert alert-warning mt-3">
                                <i class="fas fa-info-circle me-2"></i>
                                ${successCount}/${totalCount} sheets updated successfully
                            </div>
                        `;
                        doneBtn.style.display = 'block';
                    }
                };
            }

            function initializeTable() {
                loadData(); // binds the search box once, on first load
                setupAddWarehouseModal();
                setupProgressModal();
                setupEditDeleteButtons();
                // setupEditButtons();
            }
            

            $(document).ready(function () {

                // ---- Add Inventory modal (multi-SKU) ----
                const addInventoryModalEl = document.getElementById('addInventoryModal');
                const addInventoryModal = new bootstrap.Modal(addInventoryModalEl);
                const allSkus = @json($skus);
                const skuOptionsHtml = '<option value=""></option>'
                    + allSkus.map(s => `<option value="${escapeHtml(s)}">${escapeHtml(s)}</option>`).join('');
                const $obLines = $('#obLines');

                function renumberLines() {
                    const $lines = $obLines.children('.ob-line');
                    $lines.each(function (i) { $(this).find('.ob-line-no').text(i + 1); });
                    $lines.find('.ob-line-remove').prop('disabled', $lines.length <= 1);
                    updateAddSummary();
                }

                function updateAddSummary() {
                    let skus = 0, units = 0;
                    $obLines.children('.ob-line').each(function () {
                        const sku = $(this).find('.ob-line-sku').val();
                        const qty = parseInt($(this).find('.ob-line-qty').val(), 10) || 0;
                        if (sku) skus++;
                        if (sku) units += qty;
                    });
                    $('#obSumSkus').text(skus);
                    $('#obSumQty').text((units > 0 ? '+' : '') + units);
                }

                function addInventoryLine(openSelect) {
                    const $line = $(`
                        <div class="ob-line">
                            <span class="ob-line-no">1</span>
                            <div>
                                <select class="form-select ob-line-sku" style="width:100%">${skuOptionsHtml}</select>
                                <div class="ob-line-preview">New SKU: <strong>&mdash;</strong></div>
                            </div>
                            <div class="ob-col-qty">
                                <input type="number" class="form-control ob-line-qty" step="1" placeholder="Qty (+ add / - reduce)" title="Positive adds to inventory, negative (e.g. -2) reduces it">
                            </div>
                            <div class="ob-col-reason">
                                <input type="text" class="form-control ob-line-reason" maxlength="1000" placeholder="Reason (optional)">
                            </div>
                            <button type="button" class="ob-line-remove" title="Remove this SKU"><i class="fas fa-trash-can"></i></button>
                        </div>`);
                    $obLines.append($line);

                    $line.find('.ob-line-sku').select2({
                        dropdownParent: $('#addInventoryModal .modal-content'),
                        placeholder: 'Search & select SKU',
                        width: '100%'
                    });

                    renumberLines();
                    const el = $obLines[0];
                    el.scrollTop = el.scrollHeight;
                    if (openSelect) $line.find('.ob-line-sku').select2('open');
                    return $line;
                }

                function resetInventoryLines() {
                    $obLines.find('.ob-line-sku').each(function () { $(this).select2('destroy'); });
                    $obLines.empty();
                    $('#addInventoryErrors').empty();
                    addInventoryLine(false);
                }

                $('#obAddLine').on('click', function () { addInventoryLine(true); });

                function refreshLinePreview($line) {
                    const v = $line.find('.ob-line-sku').val();
                    const qty = parseInt($line.find('.ob-line-qty').val(), 10) || 0;
                    const name = v ? escapeHtml(v) + ' OPENBOX' : '&mdash;';
                    const $p = $line.find('.ob-line-preview');
                    if (qty < 0) $p.html('<span class="text-danger">Reduces</span> <strong class="text-danger">' + name + '</strong> by ' + Math.abs(qty));
                    else $p.html('New SKU: <strong>' + name + '</strong>');
                }
                $obLines.on('change', '.ob-line-sku', function () {
                    const $line = $(this).closest('.ob-line');
                    refreshLinePreview($line);
                    $line.removeClass('ob-invalid');
                    updateAddSummary();
                    if ($(this).val()) $line.find('.ob-line-qty').trigger('focus');
                });
                $obLines.on('input', '.ob-line-qty', function () {
                    const $line = $(this).closest('.ob-line');
                    $line.removeClass('ob-invalid');
                    refreshLinePreview($line);
                    updateAddSummary();
                });
                $obLines.on('click', '.ob-line-remove', function () {
                    const $line = $(this).closest('.ob-line');
                    if ($obLines.children('.ob-line').length <= 1) return;
                    $line.find('.ob-line-sku').select2('destroy');
                    $line.remove();
                    renumberLines();
                });
                // Enter in a row never submits: on the last row it starts the next row
                $obLines.on('keydown', '.ob-line-qty, .ob-line-reason', function (e) {
                    if (e.key !== 'Enter') return;
                    e.preventDefault();
                    const $line = $(this).closest('.ob-line');
                    if ($line.is(':last-child')) addInventoryLine(true);
                    else $line.next().find('.ob-line-sku').select2('open');
                });

                $('#openAddInventoryModal').on('click', function () {
                    resetInventoryLines();
                    addInventoryModal.show();
                });
                addInventoryModalEl.addEventListener('shown.bs.modal', function () {
                    $obLines.find('.ob-line-sku').first().select2('open');
                });

                $('#addInventoryForm').on('submit', function (e) {
                    e.preventDefault();

                    const $errors = $('#addInventoryErrors').empty();
                    const items = [];
                    let bad = 0;

                    $obLines.children('.ob-line').each(function () {
                        const $l = $(this);
                        const sku = $l.find('.ob-line-sku').val();
                        const qtyRaw = $l.find('.ob-line-qty').val();
                        const qty = parseInt(qtyRaw, 10);
                        $l.removeClass('ob-invalid');

                        if (!sku && !qtyRaw) return; // untouched row: ignore
                        if (!sku || !qty) {
                            $l.addClass('ob-invalid');
                            bad++;
                            return;
                        }
                        items.push({ sku: sku, quantity: qty, reason: $l.find('.ob-line-reason').val().trim() });
                    });

                    if (bad) {
                        $errors.html('<div class="alert alert-danger py-2">Each row needs a SKU and a quantity that is not 0 (highlighted in red). Use a minus (e.g. -2) to reduce inventory. Remove rows you do not need.</div>');
                        return;
                    }
                    if (!items.length) {
                        $errors.html('<div class="alert alert-danger py-2">Select at least one SKU and enter its quantity (+ to add, - to reduce).</div>');
                        return;
                    }

                    const $btn = $('#saveInventoryBtn').prop('disabled', true)
                        .html('<i class="fas fa-spinner fa-spin me-1"></i> Saving...');

                    $.ajax({
                        url: '{{ route('openbox.godown.store.many') }}',
                        method: 'POST',
                        contentType: 'application/json',
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                            'Accept': 'application/json'
                        },
                        data: JSON.stringify({ items: items }),
                        success: function () {
                            addInventoryModal.hide();
                            loadData();
                        },
                        error: function (xhr) {
                            const res = xhr.responseJSON || {};
                            let msg = res.message || 'Failed to add inventory.';
                            if (res.errors) {
                                msg = Object.values(res.errors).flat().join('<br>');
                            }
                            $errors.html('<div class="alert alert-danger py-2">' + msg + '</div>');
                        },
                        complete: function () {
                            $btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> Save All');
                        }
                    });
                });

                // ---- + Sales (record a sale) ----
                const addSaleModal = new bootstrap.Modal(document.getElementById('addSaleModal'));

                $('#saleSku').select2({
                    dropdownParent: $('#addSaleModal .modal-content'),
                    placeholder: 'Select SKU',
                    allowClear: true,
                    width: '100%'
                });

                $('#openAddSaleModal').on('click', function () {
                    // SKUs currently on this page (distinct, sorted)
                    const skus = Array.from(new Set(tableData.map(r => String(r.sku || '').trim()).filter(Boolean)))
                        .sort((a, b) => a.localeCompare(b));

                    const $sel = $('#saleSku').empty().append('<option value=""></option>');
                    skus.forEach(s => $sel.append($('<option>').val(s).text(s)));
                    $sel.val(null).trigger('change');

                    $('#saleValue').val('1'); // default sale value
                    $('#addSaleErrors').empty();
                    addSaleModal.show();
                });

                $('#addSaleForm').on('submit', function (e) {
                    e.preventDefault();

                    const $errors = $('#addSaleErrors').empty();
                    const sku = $('#saleSku').val();
                    const value = parseFloat($('#saleValue').val());

                    if (!sku) {
                        $errors.html('<div class="alert alert-danger py-2">Please select a SKU.</div>');
                        return;
                    }
                    if (!(value > 0)) {
                        $errors.html('<div class="alert alert-danger py-2">Sale value must be greater than 0.</div>');
                        return;
                    }

                    const $btn = $('#saveSaleBtn').prop('disabled', true)
                        .html('<i class="fas fa-spinner fa-spin me-1"></i> Saving...');

                    $.ajax({
                        url: '{{ route('openbox.godown.sales.store') }}',
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                            'Accept': 'application/json'
                        },
                        data: { sku: sku, sale_value: value },
                        success: function () {
                            addSaleModal.hide();
                            refreshSalesBadges();
                            if (salesTable) loadSales();
                        },
                        error: function (xhr) {
                            const res = xhr.responseJSON || {};
                            let msg = res.message || 'Failed to record sale.';
                            if (res.errors) {
                                msg = Object.values(res.errors).flat().join('<br>');
                            }
                            $errors.html('<div class="alert alert-danger py-2">' + msg + '</div>');
                        },
                        complete: function () {
                            $btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> Save');
                        }
                    });
                });

                // ---- Sale Open Box Records (Tabulator) ----
                const salesRecordsModal = new bootstrap.Modal(document.getElementById('salesRecordsModal'));
                let salesTable = null;

                function updateSalesTotals() {
                    if (!salesTable) return;
                    const rows = salesTable.getData('active');
                    const total = rows.reduce((sum, r) => sum + (Number(r.sale_value) || 0), 0);
                    $('#salesTotal').text('$' + total.toFixed(2));
                    $('#salesCount').text(rows.length);
                }

                function loadSales() {
                    $.getJSON('{{ route('openbox.godown.sales.list') }}', function (res) {
                        salesTable.setData(res.data || []).then(updateSalesTotals);
                    }).fail(function () {
                        alert('Failed to load sale records.');
                    });
                }

                function buildSalesTable() {
                    salesTable = new Tabulator('#salesTable', {
                        layout: 'fitColumns',
                        height: '420px',
                        placeholder: 'No sales recorded yet',
                        pagination: true,
                        paginationSize: 50,
                        initialSort: [{ column: 'sold_at', dir: 'desc' }],
                        columns: [
                            { title: 'DATE', field: 'sold_at', width: 190, formatter: c => escapeHtml(formatDateTime(c.getValue())) },
                            { title: 'USER', field: 'sold_by', formatter: c => escapeHtml(firstName(c.getValue())) },
                            { title: 'SKU', field: 'sku', widthGrow: 2 },
                            {
                                title: 'SALE VALUE', field: 'sale_value', hozAlign: 'right', sorter: 'number',
                                formatter: c => '$' + Number(c.getValue() || 0).toFixed(2)
                            }
                        ]
                    });
                    salesTable.on('dataFiltered', updateSalesTotals);
                }

                $('#openSalesRecordsModal').on('click', function () {
                    salesRecordsModal.show();
                });

                // Build/refresh once the modal is visible so Tabulator gets a real width
                document.getElementById('salesRecordsModal').addEventListener('shown.bs.modal', function () {
                    if (!salesTable) {
                        buildSalesTable();
                        salesTable.on('tableBuilt', loadSales);
                    } else {
                        salesTable.redraw(true);
                        loadSales();
                    }
                });

                $('#salesSearch').on('input', function () {
                    if (!salesTable) return;
                    const q = this.value.toLowerCase().trim();
                    salesTable.setFilter(q ? (row => String(row.sku).toLowerCase().includes(q) || String(row.sold_by || '').toLowerCase().includes(q)) : []);
                });

                // ---- Marketplace checkboxes (eBay / Reverb / Vinted / Depop) ----
                $(document).on('change', '.channel-check', function () {
                    const box = this;
                    const channel = String($(box).data('channel'));
                    const key = String($(box).data('key'));
                    const item = tableData.find(r => `${r.source}:${r.id}` === key);
                    if (!item) return;

                    const checked = box.checked;
                    box.disabled = true;

                    $.ajax({
                        url: '{{ route('openbox.godown.channel') }}',
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                            'Accept': 'application/json'
                        },
                        data: { sku: item.sku, channel: channel, checked: checked ? 1 : 0 },
                        success: function () {
                            // rows sharing this SKU share the flags
                            tableData.forEach(r => { if (String(r.sku).toUpperCase().trim() === String(item.sku).toUpperCase().trim()) r['ch_' + channel] = checked; });
                            $(`.channel-check[data-channel="${channel}"]`).each(function () {
                                const other = tableData.find(r => `${r.source}:${r.id}` === String($(this).data('key')));
                                if (other && other.sku === item.sku) this.checked = checked;
                            });
                            updateBadges();
                        },
                        error: function () {
                            box.checked = !checked;
                            alert('Failed to save.');
                        },
                        complete: function () {
                            box.disabled = false;
                        }
                    });
                });

                // ---- History dot (USER column) ----
                const historyModal = new bootstrap.Modal(document.getElementById('historyModal'));
                const actionLabels = { added: 'Added', reduced: 'Reduced', returned: 'Return', edited: 'Edited', bulk_edit: 'Bulk edit', created: 'Created', deleted: 'Deleted' };

                function openHistory(dot) {
                    const sku = String(dot.dataset.sku || '');
                    const item = tableData.find(r => String(r.source) === String(dot.dataset.source) && String(r.id) === String(dot.dataset.id));

                    $('#historySku').text(sku);
                    $('#historyBody').html('<tr><td colspan="5" class="text-center text-muted">Loading...</td></tr>');
                    historyModal.show();

                    $.ajax({
                        url: '{{ route('openbox.godown.history') }}',
                        method: 'GET',
                        data: { sku: sku },
                        headers: { 'Accept': 'application/json' },
                        success: function (res) {
                            const rows = (res.data || []).slice();

                            // Rows created before logging existed: show their original entry from the row itself.
                            if (item && !rows.some(r => r.action === 'added' || r.action === 'returned')) {
                                rows.push({
                                    action: 'created',
                                    old_qty: null,
                                    new_qty: item.verified_stock ?? item.quantity ?? null,
                                    new_reason: item.reason || '',
                                    user: item.approved_by || '-',
                                    at: item.approved_at || ''
                                });
                            }

                            if (!rows.length) {
                                $('#historyBody').html('<tr><td colspan="5" class="text-center text-muted">No history</td></tr>');
                                return;
                            }

                            $('#historyBody').html(rows.map(r => {
                                const qty = r.old_qty != null && r.new_qty != null
                                    ? `${r.old_qty} → ${r.new_qty}`
                                    : (r.new_qty != null ? String(r.new_qty) : '-');
                                return `<tr>
                                    <td class="text-nowrap">${escapeHtml(formatDateTime(r.at))}</td>
                                    <td>${escapeHtml(r.user || '-')}</td>
                                    <td>${escapeHtml(actionLabels[r.action] || r.action)}</td>
                                    <td>${escapeHtml(qty)}</td>
                                    <td>${escapeHtml(r.new_reason || '-')}</td>
                                </tr>`;
                            }).join(''));
                        },
                        error: function () {
                            $('#historyBody').html('<tr><td colspan="5" class="text-center text-danger">Failed to load history.</td></tr>');
                        }
                    });
                }

                $(document).on('click', '.ob-hist-dot', function () { openHistory(this); });
                $(document).on('keydown', '.ob-hist-dot', function (e) {
                    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openHistory(this); }
                });

                // ---- SPRICE inline edit: live profit recalculation + save ----
                function findRowByKey(key) {
                    return tableData.find(r => `${r.source}:${r.id}` === key);
                }

                $(document).on('input', '.sprice-input', function () {
                    const item = findRowByKey(String($(this).data('key')));
                    if (!item) return;
                    const p = calcProfits(item, this.value);
                    const tr = this.closest('tr');
                    [['gpft', p && p.gpft], ['pft', p && p.pft], ['groi', p && p.groi], ['roi', p && p.roi]].forEach(([name, val]) => {
                        const td = tr.querySelector('.pf-' + name);
                        td.className = 'pf-' + name + (val == null ? '' : ' fw-semibold ' + (val < 0 ? 'text-danger' : 'text-success'));
                        td.textContent = val == null ? '-' : val.toFixed(1) + '%';
                    });
                });

                $(document).on('change', '.sprice-input', function () {
                    const input = this;
                    const item = findRowByKey(String($(input).data('key')));
                    if (!item) return;

                    const raw = input.value.trim();
                    input.disabled = true;

                    $.ajax({
                        url: '{{ route('openbox.godown.sprice') }}',
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                            'Accept': 'application/json'
                        },
                        data: { sku: item.sku, sprice: raw === '' ? '' : raw },
                        success: function (res) {
                            if (res.cleared) {
                                // back to default: eBay price x 0.80
                                item.sprice_saved = false;
                                item.sprice = item.ebay_price != null
                                    ? Math.round(item.ebay_price * (profitMeta.sprice_factor || 0.8) * 100) / 100
                                    : null;
                                input.value = item.sprice != null ? item.sprice.toFixed(2) : '';
                                input.classList.remove('sprice-saved');
                                $(input).trigger('input');
                            } else {
                                item.sprice_saved = true;
                                item.sprice = res.sprice;
                                input.classList.add('sprice-saved');
                            }
                        },
                        error: function (xhr) {
                            alert((xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save SPRICE.');
                            input.value = item.sprice != null ? Number(item.sprice).toFixed(2) : '';
                            $(input).trigger('input');
                        },
                        complete: function () {
                            input.disabled = false;
                        }
                    });
                });

                // ---- Selection (checkboxes) + bulk edit ----
                $(document).on('change', '.row-select', function () {
                    const key = String($(this).data('key'));
                    this.checked ? selectedRows.add(key) : selectedRows.delete(key);
                    updateSelectionUI();
                });

                // Header checkbox selects / clears every row currently shown (respects search filter)
                $('#selectAllRows').on('change', function () {
                    const on = this.checked;
                    document.querySelectorAll('#inventory-table-body .row-select').forEach(b => {
                        b.checked = on;
                        const key = String(b.dataset.key);
                        on ? selectedRows.add(key) : selectedRows.delete(key);
                    });
                    updateSelectionUI();
                });

                // ---- Edit row modal: the pen on a ticked row edits ALL ticked rows (bulk) ----
                const editRowModal = new bootstrap.Modal(document.getElementById('editRowModal'));
                let editBulkItems = null; // null = single-row edit, array = bulk edit of selected rows

                $(document).on('click', '.edit-row-btn', function () {
                    const source = String($(this).data('source'));
                    const id = String($(this).data('id'));
                    const key = `${source}:${id}`;
                    const item = tableData.find(r => String(r.source) === source && String(r.id) === id);
                    if (!item) return;

                    $('#editRowErrors').empty();

                    if (selectedRows.has(key) && selectedRows.size > 1) {
                        // Bulk: apply to every ticked row; empty fields keep their current value
                        editBulkItems = Array.from(selectedRows).map(k => {
                            const [s, i] = k.split(':');
                            return { source: s, id: parseInt(i, 10) };
                        });
                        $('#editRowTitle').text(`Edit ${editBulkItems.length} selected rows`);
                        $('#editRowSku').val(`${editBulkItems.length} rows selected`);
                        $('#editRowQty').val('').prop('required', false).attr('placeholder', 'Leave empty to keep current');
                        $('#editRowReason').val('').attr('placeholder', 'Leave empty to keep current');
                        $('#editRowQtyStar').addClass('d-none');
                        $('#editRowBulkHint').removeClass('d-none');
                    } else {
                        editBulkItems = null;
                        $('#editRowTitle').text('Edit Inventory');
                        $('#editRowSource').val(source);
                        $('#editRowId').val(id);
                        $('#editRowSku').val(item.sku || '');
                        $('#editRowQty').val(item.verified_stock ?? item.quantity ?? 0).prop('required', true).attr('placeholder', '');
                        $('#editRowReason').val(item.reason || '').attr('placeholder', 'Optional');
                        $('#editRowQtyStar').removeClass('d-none');
                        $('#editRowBulkHint').addClass('d-none');
                    }

                    editRowModal.show();
                });

                // ---- Delete: the trash on a ticked row deletes ALL ticked rows ----
                const selectedItems = () => Array.from(selectedRows).map(k => {
                    const [s, i] = k.split(':');
                    return { source: s, id: parseInt(i, 10) };
                });

                $(document).on('click', '#deleteSelectedBtn', function () {
                    const items = selectedItems();
                    if (!items.length) return;
                    deleteRows(items, `${items.length} selected row(s)`, $(this));
                });

                $(document).on('click', '.delete-row-btn', function () {
                    const $btn = $(this);
                    const source = String($btn.data('source'));
                    const id = String($btn.data('id'));
                    const key = `${source}:${id}`;

                    // A ticked row's trash deletes every ticked row (bulk); an un-ticked row deletes just itself
                    if (selectedRows.has(key)) {
                        const items = selectedItems();
                        deleteRows(items, items.length === 1 ? 'the selected row' : `${items.length} selected rows`, $btn);
                        return;
                    }
                    const item = tableData.find(r => String(r.source) === source && String(r.id) === id);
                    deleteRows([{ source: source, id: parseInt(id, 10) }], `"${item ? item.sku : 'this row'}"`, $btn);
                });

                function deleteRows(items, what, $btn) {
                    if (!confirm(`Delete ${what}? This cannot be undone.`)) return;

                    $btn.prop('disabled', true);
                    $.ajax({
                        url: '{{ route('openbox.godown.delete') }}',
                        method: 'POST',
                        contentType: 'application/json',
                        data: JSON.stringify({ items: items }),
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                            'Accept': 'application/json'
                        },
                        success: function () {
                            items.forEach(i => selectedRows.delete(`${i.source}:${i.id}`));
                            $btn.prop('disabled', false);
                            loadData();
                        },
                        error: function (xhr) {
                            $btn.prop('disabled', false);
                            alert((xhr.responseJSON && xhr.responseJSON.message) || 'Failed to delete.');
                        }
                    });
                }

                $('#editRowForm').on('submit', function (e) {
                    e.preventDefault();

                    const $errors = $('#editRowErrors').empty();
                    const qtyRaw = $('#editRowQty').val().trim();
                    const qty = parseInt(qtyRaw, 10);
                    const reasonRaw = $('#editRowReason').val().trim();
                    const bulk = editBulkItems !== null;

                    if (bulk && qtyRaw === '' && reasonRaw === '') {
                        $errors.html('<div class="alert alert-danger py-2">Enter a quantity and/or a reason.</div>');
                        return;
                    }
                    if ((!bulk || qtyRaw !== '') && (isNaN(qty) || qty < 0)) {
                        $errors.html('<div class="alert alert-danger py-2">Quantity must be 0 or more.</div>');
                        return;
                    }

                    const $btn = $('#saveEditRowBtn').prop('disabled', true)
                        .html('<i class="fas fa-spinner fa-spin me-1"></i> Updating...');

                    const request = bulk
                        ? {
                            url: '{{ route('openbox.godown.bulk') }}',
                            method: 'POST',
                            contentType: 'application/json',
                            data: JSON.stringify({
                                items: editBulkItems,
                                quantity: qtyRaw === '' ? null : qty,
                                reason: reasonRaw === '' ? null : reasonRaw
                            })
                        }
                        : {
                            url: '/openbox-godown/' + encodeURIComponent($('#editRowSource').val()) + '/' + encodeURIComponent($('#editRowId').val()),
                            method: 'PUT',
                            data: { quantity: qty, reason: $('#editRowReason').val() }
                        };

                    $.ajax(Object.assign(request, {
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                            'Accept': 'application/json'
                        },
                        success: function () {
                            editRowModal.hide();
                            if (bulk) selectedRows.clear();
                            loadData();
                        },
                        error: function (xhr) {
                            const res = xhr.responseJSON || {};
                            let msg = res.message || 'Failed to update row.';
                            if (res.errors) {
                                msg = Object.values(res.errors).flat().join('<br>');
                            }
                            $errors.html('<div class="alert alert-danger py-2">' + msg + '</div>');
                        },
                        complete: function () {
                            $btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> Update');
                        }
                    }));
                });

                $('#incomingForm').on('submit', function (e) {
                    e.preventDefault();

                    const formData = $(this).serialize();

                    $.ajax({
                        url: '{{ route("incoming.store") }}',
                        method: 'POST',
                        data: formData,
                        success: function (response) {
                            $('#addWarehouseModal').modal('hide');
                            loadData(); // Reload after store
                            $('#incomingForm')[0].reset(); // Optional: clear form
                        },
                        error: function (xhr) {
                            console.log(xhr.responseJSON);
                            alert('Error storing purchase order.');
                        }
                    });
                });

                $('#sku').select2({
                    dropdownParent: $('#addWarehouseModal'),
                    placeholder: "Select SKU",
                    allowClear: true
                });
                
                // Auto-fill Parent when select sku
                $('#sku').on('change', function () {
                    const parent = $(this).find('option:selected').data('parent');
                    $('#parent').val(parent || '');
                });

               

               
                $(document).on('click', '#openAddWarehouseModal', function () {
                    $('#incomingForm')[0].reset(); // Only resets for add
                    $('#warehouseId').val('');
                    $('#warehouseModalLabel').text('Create Incoming');
                    // $('#warehouseGroup').val('').trigger('change');

                    // Auto-fill PO number and date when modal is shown
                    // const today = new Date();
                    // const formattedDate = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
                    const ohioTime = new Date(
                        new Intl.DateTimeFormat('en-US', {
                            timeZone: 'America/New_York',
                            year: 'numeric',
                            month: '2-digit',
                            day: '2-digit',
                        }).format(new Date())
                    );

                    // Format to YYYY-MM-DD for input field
                    const yyyy = ohioTime.getFullYear();
                    const mm = String(ohioTime.getMonth() + 1).padStart(2, '0');
                    const dd = String(ohioTime.getDate()).padStart(2, '0');
                    const formattedDate = `${yyyy}-${mm}-${dd}`;

                    $('#date').val(formattedDate);

                    $('#addWarehouseModal').modal('show');
                });

            });


            function loadData() {
                $.ajax({
                    url: '/openbox-godown',
                    method: 'GET',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    beforeSend: function () {
                        $('#rainbow-loader').show(); 
                    },
                    success: function (response) {
                        tableData = response.data || [];
                        if (response.meta) {
                            profitMeta = response.meta;
                            setSalesBadges(response.meta.sales_qty, response.meta.sales_value);
                        }
                        // drop selections for rows that no longer exist
                        const existing = new Set(tableData.map(r => `${r.source}:${r.id}`));
                        Array.from(selectedRows).forEach(k => { if (!existing.has(k)) selectedRows.delete(k); });
                        if (!searchBound) { setupSearch(); searchBound = true; }
                        applyFilters(); // keeps the current search + Inv filter choice after a refresh
                        $('#rainbow-loader').hide();
                    },
                    error: function(xhr) {
                        console.error("Load error:", xhr.responseText);
                    }
                });
            }

            
            function renderTable(data) {
                console.log(data,'data');
                
                const tbody = document.getElementById('inventory-table-body');
                tbody.innerHTML = '';

                shownData = data;
                updateBadges();

                if (data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="18" class="text-center">No records found</td></tr>';
                    updateSelectionUI();
                    return;
                }

                data.forEach(item => {
                    const row = document.createElement('tr');

                    const rowKey = `${item.source}:${item.id}`;
                    const imgUrl = String(item.image_url || '').trim();
                    const imgCell = imgUrl
                        ? `<img class="sku-thumb" src="${escapeHtml(imgUrl)}" alt="" loading="lazy" onerror="this.style.display='none'; this.nextElementSibling.style.display='inline';"><span class="text-muted small" style="display:none">—</span>`
                        : '<span class="text-muted small">—</span>';

                    row.innerHTML = `
                        <td class="text-center">
                            <input type="checkbox" class="form-check-input row-select" data-key="${escapeHtml(rowKey)}" ${selectedRows.has(rowKey) ? 'checked' : ''}>
                        </td>
                        <td class="text-center">${imgCell}</td>
                        <td>${item.sku || '-'}</td>
                        <td>${item.ebay_price != null ? '$' + Number(item.ebay_price).toFixed(2) : '-'}</td>
                        <td>
                            <input type="number" step="0.01" min="0"
                                class="form-control form-control-sm sprice-input ${item.sprice_saved ? 'sprice-saved' : ''}"
                                data-key="${escapeHtml(rowKey)}" data-sku="${escapeHtml(item.sku)}"
                                value="${item.sprice != null ? Number(item.sprice).toFixed(2) : ''}"
                                placeholder="-" style="width:90px">
                        </td>
                        ${profitCellsHtml(item, item.sprice)}
                        <td>${item.verified_stock ?? item.quantity ?? 0}</td>
                        ${['ebay', 'reverb', 'vinted', 'depop'].map(ch => `
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input channel-check"
                                    data-key="${escapeHtml(rowKey)}" data-channel="${ch}" ${item['ch_' + ch] ? 'checked' : ''}>
                            </td>`).join('')}
                        <td>${escapeHtml(shortWarehouseName(item.warehouse && item.warehouse.name))}</td>
                        <td class="text-nowrap">
                            ${escapeHtml(firstName(item.approved_by))}
                            <span class="ob-hist-dot" role="button" tabindex="0" title="History"
                                data-sku="${escapeHtml(item.sku)}" data-source="${escapeHtml(item.source)}" data-id="${escapeHtml(item.id)}"></span>
                        </td>
                        <td>${formatDateTime(item.approved_at)}</td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-primary edit-row-btn"
                                data-source="${escapeHtml(item.source)}" data-id="${escapeHtml(item.id)}" title="Edit">
                                <i class="fas fa-pen"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger delete-row-btn ms-1"
                                data-source="${escapeHtml(item.source)}" data-id="${escapeHtml(item.id)}" title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    `;

                    tbody.appendChild(row);
                });
                updateSelectionUI();
            }



            function setupSearch() {
                const searchInput = document.getElementById('customSearch');
                const clearButton = document.getElementById('clearSearch');

                searchInput.addEventListener('input', debounce(function() {
                    applyFilters();
                }, 300));

                clearButton.addEventListener('click', function() {
                    searchInput.value = '';
                    applyFilters();
                });
            }

            // Search box + Inv filter dropdown -> rows to render
            function applyFilters() {
                const term = (document.getElementById('customSearch').value || '').toLowerCase().trim();
                const inv = document.getElementById('invFilter').value;

                const rows = tableData.filter(item => {
                    const qty = Number(item.verified_stock ?? item.quantity) || 0;
                    if (inv === 'gt0' && !(qty > 0)) return false;
                    if (inv === 'eq0' && qty !== 0) return false;
                    if (!term) return true;
                    return Object.values(item).some(value => String(value).toLowerCase().includes(term));
                });

                renderTable(rows);
            }

            document.getElementById('invFilter').addEventListener('change', applyFilters);


            function setupAddWarehouseModal() {
                const modal = document.getElementById('addProductModal');
                const saveBtn = document.getElementById('saveProductBtn');
                const refreshParentsBtn = document.getElementById('refreshParents');

                $(saveBtn).off('click');

            }

            function setupEditDeleteButtons() {
                // EDIT BUTTON
                $(document).on('click', '.edit-btn', function () {
                    const id = $(this).data('id');
                    const warehouse = tableData.find(w => w.id == id);

                    if (warehouse) {
                        $('#warehouseModalLabel').text('Edit Warehouse');
                        $('#warehouseId').val(warehouse.id);
                        $('#warehouseName').val(warehouse.name);
                        $('#warehouseGroup').val(warehouse.group).trigger('change');
                        $('#warehouseLocation').val(warehouse.location);
                        $('#addWarehouseModal').modal('show');
                    }
                });

                // DELETE BUTTON
                $(document).on('click', '.delete-btn', function () {
                    const id = $(this).data('id');

                    if (confirm('Are you sure you want to delete this warehouse?')) {
                        $.ajax({
                            url: `/warehouses/${id}`,
                            type: 'DELETE',
                            headers: {
                                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                            },
                            success: function () {
                                loadData(); // Refresh table
                            },
                            error: function (xhr) {
                                alert('Failed to delete warehouse.');
                                console.error(xhr.responseText);
                            }
                        });
                    }
                });
            }


            function deleteWarehouse(id) {
                $.ajax({
                    url: `/warehouses/${id}`,
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function (response) {
                        loadData(); // Refresh table
                    },
                    error: function () {
                        alert("Failed to delete warehouse.");
                    }
                });
            }


            function validateProductForm() {
                let isValid = true;
                const requiredFields = ['labelQty', 'cps', 'ship', 'wtAct', 'wtDecl', 'w', 'l', 'h'];

                requiredFields.forEach(id => {
                    const field = document.getElementById(id);
                    if (!field.value.trim()) {
                        showFieldError(field, 'This field is required');
                        isValid = false;
                    } else if (isNaN(field.value)) {
                        showFieldError(field, 'Must be a number');
                        isValid = false;
                    } else {
                        clearFieldError(field);
                    }
                });

                return isValid;
            }

            function getFormData() {
                return {
                    SKU: document.getElementById('sku').value,
                    Parent: document.getElementById('parent').value || '',
                    Label_QTY: document.getElementById('labelQty').value,
                    CP: document.getElementById('cps').value,
                    SHIP: document.getElementById('ship').value,
                    WT_ACT: document.getElementById('wtAct').value,
                    WT_DECL: document.getElementById('wtDecl').value,
                    W: document.getElementById('w').value,
                    L: document.getElementById('l').value,
                    H: document.getElementById('h').value,
                    '5C': document.getElementById('l2Url').value || '',
                    pcbox: document.getElementById('pcbox').value || '',
                    l1: document.getElementById('l1').value || '',
                    b: document.getElementById('b').value || '',
                    h1: document.getElementById('h1').value || '',
                    UPC: document.getElementById('upc').value || ''
                };
            }

            async function saveProduct(formData) {
                try {
                    const sheets = [{
                            name: 'ProductMaster',
                            displayName: 'Product Master',
                            id: 'product-master'
                        },
                        {
                            name: 'Amz',
                            displayName: 'Amz',
                            id: 'amazon'
                        },
                        {
                            name: 'Ebay',
                            displayName: 'Ebay',
                            id: 'ebay'
                        },
                        {
                            name: 'ShopifyB2C',
                            displayName: 'Shopify B2C',
                            id: 'shopifyb2c'
                        },
                        {
                            name: 'Mecy',
                            displayName: 'Mecy',
                            id: 'mecy'
                        },
                        {
                            name: 'NeweggB2C',
                            displayName: 'Newegg B2C',
                            id: 'neweggb2c'
                        }
                    ];

                    showUploadProgress(sheets);
                    const saveBtn = document.getElementById('saveProductBtn');
                    saveBtn.disabled = true;
                    saveBtn.innerHTML = formData.operation === 'update' ?
                        '<i class="fas fa-spinner fa-spin me-2"></i> Updating...' :
                        '<i class="fas fa-spinner fa-spin me-2"></i> Saving...';

                    currentUpload = new AbortController();
                    const response = await fetch('/api/sync-sheets', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify(formData),
                        signal: currentUpload.signal
                    });

                    const contentType = response.headers.get('content-type');
                    if (!contentType || !contentType.includes('application/json')) {
                        const textResponse = await response.text();
                        throw new Error('Server returned an HTML error page. Please check the server logs.');
                    }

                    const data = await response.json();

                    if (!response.ok) {
                        throw new Error(data.message || `Server returned status ${response.status}`);
                    }

                    let successCount = 0;
                    sheets.forEach(sheet => {
                        const result = data.results[sheet.name];
                        if (result?.success) {
                            updateUploadProgress(sheet.id, 100, 'Completed successfully', true);
                            successCount++;
                        } else {
                            updateUploadProgress(sheet.id, 100, 'Failed', false, result?.message);
                        }
                    });

                    completeUpload(successCount, sheets.length);

                    if (successCount === sheets.length) {
                        showAlert('success', 'All sheets updated successfully!');
                        return true;
                    } else {
                        showAlert('warning', `${successCount}/${sheets.length} sheets updated successfully`);
                        return false;
                    }
                } catch (error) {
                    let errorMessage = error.message;
                    if (error.name === 'AbortError') {
                        errorMessage = 'Request was cancelled';
                    } else if (error.message.includes('HTML error page')) {
                        errorMessage = 'Server error occurred. Please try again or contact support.';
                    }

                    showAlert('danger', errorMessage);
                    updateUploadProgress('product-master', 100, 'Failed', false, errorMessage);
                    completeUpload(0, 1);
                    return false;
                } finally {
                    currentUpload = null;
                    const saveBtn = document.getElementById('saveProductBtn');
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = formData.operation === 'update' ?
                        '<i class="fas fa-save me-2"></i> Update Product' :
                        '<i class="fas fa-save me-2"></i> Save Product';
                }
            }

            function resetProductForm() {
                document.getElementById('incomingForm').reset();

                document.querySelectorAll('.is-invalid').forEach(el => {
                    el.classList.remove('is-invalid');
                    const feedback = el.closest('.form-group')?.querySelector('.invalid-feedback');
                    if (feedback) feedback.textContent = '';
                });
                document.getElementById('form-errors').innerHTML = '';

                const saveBtn = document.getElementById('saveProductBtn');
                const newSaveBtn = saveBtn.cloneNode(true);
                saveBtn.parentNode.replaceChild(newSaveBtn, saveBtn);

                newSaveBtn.innerHTML = '<i class="fas fa-save me-2"></i> Save Product';
                newSaveBtn.onclick = async function() {
                    if (!validateProductForm()) return;

                    const formData = getFormData();
                    formData.operation = 'create';

                    // Display the data being sent to the server
                    console.log('Data being sent to server:\n' + JSON.stringify(formData, null, 2));

                    const success = await saveProduct(formData);
                    if (success) {
                        bootstrap.Modal.getInstance(document.getElementById('addProductModal')).hide();
                        loadData();
                    }
                };

                newSaveBtn.removeAttribute('data-original-sku');
                newSaveBtn.removeAttribute('data-original-parent');
            }


            function editProduct(product) {
                const modal = new bootstrap.Modal(document.getElementById('addProductModal'));
                const saveBtn = document.getElementById('saveProductBtn');

                $(saveBtn).off('click');
                const newSaveBtn = saveBtn.cloneNode(true);
                saveBtn.parentNode.replaceChild(newSaveBtn, saveBtn);

                newSaveBtn.setAttribute('data-original-sku', product.SKU || '');
                newSaveBtn.setAttribute('data-original-parent', product.Parent || '');

                newSaveBtn.innerHTML = '<i class="fas fa-save me-2"></i> Update Product';
                newSaveBtn.addEventListener('click', async function handleUpdate() {
                    if (!validateProductForm()) return;

                    const formData = getFormData();
                    formData.operation = 'update';
                    formData.original_sku = newSaveBtn.getAttribute('data-original-sku');
                    formData.original_parent = newSaveBtn.getAttribute('data-original-parent');

                    // Display the data being sent to the server
                    console.log('Data being sent to server:\n' + JSON.stringify(formData, null, 2));

                    const success = await saveProduct(formData);
                    if (success) {
                        bootstrap.Modal.getInstance(document.getElementById('addProductModal')).hide();
                        loadData();
                        resetProductForm();
                    }
                });

                const fields = {
                    sku: product.SKU || '',
                    parent: product.Parent || '',
                    labelQty: product['Label QTY'] || '1',
                    cps: product.CP || '',
                    ship: product.SHIP || '',
                    wtAct: product['WT ACT'] || product.weight_actual || '',
                    wtDecl: product['WT DECL'] || product.WT_DECL || product.wt_decl || product
                        .weight_declared || '',
                    w: product.W || product.width || product.Width || product.product_width || '',
                    l: product.L || product.length || item.Length || product.product_length || '',
                    h: product.H || product.height || product.product_height || '',
                    l2Url: product['5C'] || '',
                    pcbox: product.pcbox || '',
                    l1: product.l1 || '',
                    b: product.b || '',
                    h1: product.h1 || '',
                    upc: product.upc || ''
                };

                Object.entries(fields).forEach(([id, value]) => {
                    const element = document.getElementById(id);
                    if (element) element.value = value;
                });

                calculateCBM();
                calculateLP();
                modal.show();
            }

            function escapeHtml(str) {
                if (!str) return '';
                return String(str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            // "2025-09-02 05:07:00" -> "2 Sep 25 05:07:00" (parsed from the string, no timezone shift)
            function formatDateTime(value) {
                if (!value) return '-';
                const m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2})(?::\d{2})?)?/); // time shown as HH:mm (no seconds)
                if (!m) return escapeHtml(value);
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                const date = `${parseInt(m[3], 10)} ${months[parseInt(m[2], 10) - 1]} ${m[1].slice(-2)}`;
                return m[4] ? `${date} ${m[4]}` : date;
            }

            function formatNumber(num, decimals) {
                if (num === undefined || num === null) return '-';
                const n = parseFloat(num);
                return isNaN(n) ? '-' : n.toFixed(decimals);
            }

            function debounce(func, wait) {
                let timeout;
                return function() {
                    const context = this,
                        args = arguments;
                    clearTimeout(timeout);
                    timeout = setTimeout(() => func.apply(context, args), wait);
                };
            }

            function showError(message) {
                document.getElementById('rainbow-loader').innerHTML = `
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        ${escapeHtml(message)}
                    </div>
                `;
            }

            function showAlert(type, message) {
                const alert = document.createElement('div');
                alert.className = `alert alert-${type} alert-dismissible fade show`;
                alert.innerHTML = `
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                `;

                const container = document.getElementById('form-errors');
                container.innerHTML = '';
                container.appendChild(alert);
            }

            function showFieldError(field, message) {
                const formGroup = field.closest('.form-group');
                if (!formGroup) return;

                let errorElement = formGroup.querySelector('.invalid-feedback');
                if (!errorElement) {
                    errorElement = document.createElement('div');
                    errorElement.className = 'invalid-feedback';
                    formGroup.appendChild(errorElement);
                }

                field.classList.add('is-invalid');
                errorElement.textContent = message;
            }

            function clearFieldError(field) {
                const formGroup = field.closest('.form-group');
                if (!formGroup) return;

                const errorElement = formGroup.querySelector('.invalid-feedback');
                if (errorElement) {
                    field.classList.remove('is-invalid');
                    errorElement.textContent = '';
                }
            }

            initializeTable();
        });
    </script>

@endsection
