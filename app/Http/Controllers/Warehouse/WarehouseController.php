<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\IncomingData;
use Illuminate\Http\Request;
use App\Models\Warehouse;
use App\Models\Inventory;
use App\Models\ProductMaster;
use App\Models\OpenboxInventory;
use App\Support\SkuImageResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class WarehouseController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $warehouses = Warehouse::latest()->get();
        return view('warehouses.all-warehouse', compact('warehouses'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'group' => 'required|string',
            'location' => 'required|string',
        ]);

        Warehouse::create($validated);

        return response()->json(['success' => true, 'message' => 'Warehouse added successfully.']);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        return response()->json(Warehouse::findOrFail($id));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'group' => 'required|string',
            'location' => 'required|string',
        ]);

        $warehouse = Warehouse::findOrFail($id);
        $warehouse->update($validated);

        return response()->json(['success' => true, 'message' => 'Warehouse updated successfully.']);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
       $warehouse = Warehouse::findOrFail($id);
        $warehouse->delete();

        return response()->json(['success' => true, 'message' => 'Warehouse deleted Successfully']);

    }

    public function list()
    {
        return response()->json(Warehouse::all());
    }

    public function viewWarehouseSkus($id): JsonResponse
    {
        // $warehouse = Warehouse::findOrFail($id);

        // $skus = Inventory::select('sku')
        //     ->select('verified_stock', 'sku','warehouse_id','approved_by','created_at')
        //     ->where('warehouse_id', $id)
        //     ->groupBy('sku')
        //     ->get();

        $skus = Inventory::with('warehouse')
            ->where('warehouse_id', $id)
            ->select('sku', 'verified_stock', 'warehouse_id', 'approved_by', 'created_at')
            ->orderBy('created_at', 'desc')
            ->get();

        $data = $skus->map(function ($item) {
            return [
                'sku' => $item->sku,
                'total_quantity' => $item->verified_stock,
                'warehouse_name' => $item->warehouse->name ?? '',
                'approved_by' => $item->approved_by,
                'date' => Carbon::parse($item->created_at)->format('d M Y, h:i A'),
            ];
        }); 

        return response()->json(['data' => $data]);

        // return view('warehouses.warehouse-skus-listing', compact('warehouse', 'skus'));
    }


    public function returnGodown(Request $request)
    {
        $warehouseId = 1;
        $data = Inventory::with('warehouse')->where('warehouse_id', $warehouseId)->get();

        if ($request->ajax()) {
            return response()->json(['data' => $data]);
        }
        
        return view('warehouses.return-godown', compact('data'));
    }

    public function openBoxGodown(Request $request)
    {
        $warehouseId = 2;
        // "<SKU> OPENBOX" rows are already represented by openbox_inventories; skip them here to avoid double counting.
        $openboxData = Inventory::with('warehouse')
            ->where('warehouse_id', $warehouseId)
            ->where('sku', 'NOT LIKE', '% OPENBOX')
            ->get();
        $incomingData = IncomingData::with('warehouse')->where('warehouse_id', $warehouseId)->get();
        $openboxInventory = OpenboxInventory::with('warehouse')
            ->where('warehouse_id', $warehouseId)
            ->orderByDesc('approved_at')
            ->get();

        // toBase(): plain concatenation (Eloquent merge() de-dupes by primary key across different tables)
        // Tag each row with its source table so the edit action knows which record to update.
        $tag = fn ($rows, string $source) => $rows->map(function ($row) use ($source) {
            $row->setAttribute('source', $source);
            return $row;
        });

        $data = $tag($openboxInventory, 'openbox')->toBase()
            ->merge($tag($openboxData, 'inventory')->toBase())
            ->merge($tag($incomingData, 'incoming')->toBase())
            ->values();

        // SKU thumbnails (an "<SKU> OPENBOX" row uses the image of its original SKU).
        $images = SkuImageResolver::forSkus(
            $data->map(fn ($r) => OpenboxInventory::baseFromSku((string) $r->sku))
        );
        $data->each(function ($r) use ($images) {
            $k = strtolower(trim(OpenboxInventory::baseFromSku((string) $r->sku)));
            $r->setAttribute('image_url', $images[$k] ?? null);
        });

        if ($request->ajax()) {
            return response()->json(['data' => $data]);
        }

        $skus = ProductMaster::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->where('sku', 'NOT LIKE', 'PARENT %')
            ->orderBy('sku')
            ->pluck('sku');

        return view('warehouses.openbox-godown', compact('data', 'skus'));
    }

    /**
     * Edit quantity / reason of a row shown on the Open Box godown page.
     * $source: openbox (openbox_inventories) | inventory (inventories) | incoming (incoming_data).
     */
    public function updateOpenBoxRow(Request $request, string $source, int $id): JsonResponse
    {
        $validated = $request->validate([
            'quantity' => 'required|integer|min:0',
            'reason' => 'nullable|string|max:1000',
        ]);

        $row = $this->findOpenBoxRow($source, $id);

        if (! $row) {
            return response()->json(['success' => false, 'message' => 'Row not found in Open Box godown.'], 404);
        }

        $qty = (int) $validated['quantity'];
        $reason = trim((string) ($validated['reason'] ?? ''));

        $this->setOpenBoxQuantity($row, $source, $qty);
        $row->reason = $reason !== '' ? $reason : null;
        $row->save();

        return response()->json(['success' => true, 'message' => 'Row updated.', 'data' => $row]);
    }

    /**
     * Bulk edit selected rows. Only the fields that are filled in are applied.
     */
    public function bulkUpdateOpenBoxRows(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1|max:500',
            'items.*.source' => 'required|in:openbox,inventory,incoming',
            'items.*.id' => 'required|integer',
            'quantity' => 'nullable|integer|min:0',
            'reason' => 'nullable|string|max:1000',
        ]);

        $hasQty = isset($validated['quantity']) && $validated['quantity'] !== '';
        $reason = trim((string) ($validated['reason'] ?? ''));

        if (! $hasQty && $reason === '') {
            return response()->json([
                'success' => false,
                'message' => 'Enter a quantity and/or a reason to apply.',
            ], 422);
        }

        $updated = 0;
        DB::transaction(function () use ($validated, $hasQty, $reason, &$updated) {
            foreach ($validated['items'] as $item) {
                $row = $this->findOpenBoxRow($item['source'], (int) $item['id']);
                if (! $row) {
                    continue;
                }
                if ($hasQty) {
                    $this->setOpenBoxQuantity($row, $item['source'], (int) $validated['quantity']);
                }
                if ($reason !== '') {
                    $row->reason = $reason;
                }
                $row->save();
                $updated++;
            }
        });

        return response()->json([
            'success' => true,
            'message' => "{$updated} row(s) updated.",
            'updated' => $updated,
        ]);
    }

    private function findOpenBoxRow(string $source, int $id)
    {
        $row = match ($source) {
            'openbox' => OpenboxInventory::find($id),
            'inventory' => Inventory::find($id),
            'incoming' => IncomingData::find($id),
            default => null,
        };

        return ($row && (int) $row->warehouse_id === OpenboxInventory::WAREHOUSE_ID) ? $row : null;
    }

    private function setOpenBoxQuantity($row, string $source, int $qty): void
    {
        if ($source === 'inventory') {
            $row->verified_stock = $qty;
        } else {
            $row->quantity = $qty;
        }
    }

    /**
     * Add inventory (quantity) for a SKU in the Open Box godown.
     * The selected SKU is stored as a new SKU with an " OPENBOX" suffix in the
     * `openbox_inventories` table. Local only: no Shopify sync.
     * Adds to the existing row if the OPENBOX SKU is already present.
     */
    public function storeOpenBoxInventory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:255',
            'quantity' => 'required|integer|min:1',
            'reason' => 'nullable|string|max:1000',
        ]);

        $baseSku = OpenboxInventory::baseFromSku($validated['sku']);

        if (! ProductMaster::query()->where('sku', $baseSku)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Selected SKU was not found in Product Master.',
            ], 422);
        }

        $newSku = OpenboxInventory::makeSku($baseSku);
        $qty = (int) $validated['quantity'];
        $reason = trim((string) ($validated['reason'] ?? ''));

        $row = OpenboxInventory::firstOrNew(['sku' => $newSku]);
        $row->base_sku = $baseSku;
        $row->quantity = (int) ($row->quantity ?? 0) + $qty;
        $row->warehouse_id = OpenboxInventory::WAREHOUSE_ID;
        if ($reason !== '') {
            $row->reason = $reason;
        }
        $row->approved_by = Auth::user()->name ?? 'N/A';
        $row->approved_at = Carbon::now('America/New_York');
        $row->save();

        return response()->json([
            'success' => true,
            'message' => "Added {$qty} unit(s) to {$newSku}. Total: {$row->quantity}.",
            'data' => $row,
        ]);
    }

    public function showroomGodown(Request $request)
    {
        $warehouseId = 3;
        $data = Inventory::with('warehouse')->where('warehouse_id', $warehouseId)->get();

        if ($request->ajax()) {
            return response()->json(['data' => $data]);
        }

        return view('warehouses.showroom-godown', compact('data'));
    }

    public function usedItemGodown(Request $request)
    {
        $warehouseId = 4;
        $data = Inventory::with('warehouse')->where('warehouse_id', $warehouseId)->get();

        if ($request->ajax()) {
            return response()->json(['data' => $data]);
        }

        return view('warehouses.useditem-godown', compact('data'));
    }

    public function trashGodown(Request $request)
    {
        $warehouseId = 5;
        $trashData = Inventory::with('warehouse')->where('warehouse_id', $warehouseId)->get();
        $incomingData = IncomingData::with('warehouse')->where('warehouse_id', $warehouseId)->get();
        $data = $trashData->merge($incomingData)->values();

        if ($request->ajax()) {
            return response()->json(['data' => $data]);
        }

        return view('warehouses.trash-godown', compact('data'));
    }


    public function mainGodown(Request $request)
    {
        $warehouseId = 6;
        $data = IncomingData::with('warehouse')->where('warehouse_id', $warehouseId)->get();

        if ($request->ajax()) {
            return response()->json(['data' => $data]);
        }

        return view('warehouses.main-godown', compact('data'));
    }


}


