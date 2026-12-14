<?php

namespace App\Http\Controllers\PurchaseMaster;

use App\Http\Controllers\Controller;
use App\Models\ChinaInventoryFollowup;
use App\Models\ProductMaster;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * China Inventory Followup: Tabulator page of followup entries (Image / Parent / SKU / Supplier / Qty).
 * The "++ Add" modal picks a supplier, then one or more SKUs with a quantity each.
 * Image / parent / SKU come from Product Master (+ Shopify image), same as the other purchase pages.
 */
class ChinaInventoryFollowupController extends Controller
{
    private const TABLE = 'china_inventory_followups';

    public function index()
    {
        $suppliers = Supplier::distinctNameRowsForDropdownJson()->pluck('name')->values();

        // Forwarders come from Suppliers (same as China Load).
        $forwarders = Supplier::where('type', 'Forwarders')->whereNotNull('name')->where('name', '!=', '')
            ->orderBy('name')->pluck('name')->unique()->values();

        // Container No = the CNTR list of the Quotations Container page (open containers, newest first),
        // e.g. "Container 106" shown as "CNTR 106".
        $containerNos = collect(app(ContainerQuotationController::class)->readyToShipContainers());

        return view('purchase-master.china_inventory_followup.index', compact('suppliers', 'forwarders', 'containerNos'));
    }

    /**
     * `entries`: saved followups; `skus`: every non-parent SKU for the modal dropdown.
     */
    public function data()
    {
        if (! Schema::hasTable(self::TABLE)) {
            return response()->json([
                'success' => false,
                'message' => 'China inventory followup table is missing — run php artisan migrate on the server.',
            ], 500);
        }

        $products = $this->productLookup();

        $entries = [];
        // Received rows go to the bottom; newest first within each group.
        foreach (ChinaInventoryFollowup::query()->orderByRaw('received_at IS NOT NULL')->orderByDesc('id')->get() as $entry) {
            $p = $products[$this->normalize($entry->sku)] ?? null;
            $cp = $p['cp'] ?? null;
            $entries[] = [
                'id' => $entry->id,
                'image' => $p['image'] ?? null,
                'parent' => $p['parent'] ?? '',
                'sku' => $entry->sku,
                'supplier' => $entry->supplier,
                'container_no' => $entry->container_no ?? '',
                'forwarder' => $entry->forwarder ?? '',
                'qty' => (int) $entry->qty,
                'cp' => $cp,
                'amt' => $cp !== null ? round($cp * (int) $entry->qty, 2) : null, // Amt Cal = Qty × CP
                'is_received' => $entry->received_at ? 1 : 0,
                'received_at' => $entry->received_at?->format('j M y'), // e.g. 1 Apr 26
                'received_at_full' => $entry->received_at?->format('j M y H:i'),
                'received_by' => $entry->received_by ?? '',
                'received_remarks' => $entry->received_remarks ?? '',
            ];
        }

        $skus = [];
        foreach ($products as $p) {
            if (! $p['is_parent']) {
                $skus[] = ['sku' => $p['sku'], 'parent' => $p['parent']];
            }
        }

        return response()->json(['success' => true, 'entries' => $entries, 'skus' => $skus]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'supplier' => 'required|string|max:191',
            'container_no' => 'nullable|string|max:191',
            'forwarder' => 'nullable|string|max:191',
            'items' => 'required|array|min:1|max:500',
            'items.*.sku' => 'required|string|max:191',
            'items.*.qty' => 'required|integer|min:1|max:100000000',
        ], [
            'items.required' => 'Add at least one SKU with a quantity.',
            'items.*.sku.required' => 'Select a SKU for every row.',
            'items.*.qty.required' => 'Enter a quantity for every row.',
            'items.*.qty.integer' => 'Quantity must be a whole number.',
            'items.*.qty.min' => 'Quantity must be at least 1.',
        ]);

        if (! Schema::hasTable(self::TABLE)) {
            return response()->json([
                'success' => false,
                'message' => 'China inventory followup table is missing — run php artisan migrate on the server.',
            ], 500);
        }

        $user = Auth::user()?->name ?? 'N/A';
        $supplier = trim($validated['supplier']);
        $containerNo = trim((string) ($validated['container_no'] ?? '')) ?: null;
        $forwarder = trim((string) ($validated['forwarder'] ?? '')) ?: null;

        DB::transaction(function () use ($validated, $supplier, $containerNo, $forwarder, $user) {
            foreach ($validated['items'] as $item) {
                $entry = ChinaInventoryFollowup::create([
                    'supplier' => $supplier,
                    'container_no' => $containerNo,
                    'forwarder' => $forwarder,
                    'sku' => trim($item['sku']),
                    'qty' => (int) $item['qty'],
                    'created_by' => $user,
                ]);
                $this->logHistory($entry, 'added', 'Added '.(int) $item['qty'].' qty for '.$supplier);
            }
        });

        return response()->json([
            'success' => true,
            'message' => count($validated['items']).' SKU(s) added.',
        ]);
    }

    /**
     * "Recd": mark an entry as received (green, moved to the bottom) with details / remarks.
     * Calling it again on an already received entry only updates the remarks; both are kept in history.
     */
    public function markReceived(Request $request, int $id)
    {
        $validated = $request->validate([
            'remarks' => 'required|string|max:5000',
        ], [
            'remarks.required' => 'Enter the received details / remarks.',
        ]);

        $entry = ChinaInventoryFollowup::findOrFail($id);
        $user = Auth::user()?->name ?? 'N/A';
        $remarks = trim($validated['remarks']);
        $alreadyReceived = (bool) $entry->received_at;

        DB::transaction(function () use ($entry, $remarks, $user, $alreadyReceived) {
            if (! $alreadyReceived) {
                $entry->received_at = now();
                $entry->received_by = $user;
            }
            $entry->received_remarks = $remarks;
            $entry->save();
            $this->logHistory($entry, $alreadyReceived ? 'remark_updated' : 'received', $remarks);
        });

        return response()->json([
            'success' => true,
            'message' => $alreadyReceived ? 'Remarks updated.' : 'Marked as received.',
        ]);
    }

    public function history(int $id)
    {
        $entry = ChinaInventoryFollowup::findOrFail($id);

        $rows = DB::table('china_inventory_followup_history')
            ->where('followup_id', $entry->id)
            ->orderByDesc('id')
            ->get(['action', 'remarks', 'user_name', 'created_at'])
            ->map(fn ($r) => [
                'action' => $r->action,
                'remarks' => $r->remarks,
                'user' => $r->user_name,
                'at' => $r->created_at ? date('j M y H:i', strtotime($r->created_at)) : '',
            ])->all();

        return response()->json(['success' => true, 'sku' => $entry->sku, 'history' => $rows]);
    }

    private function logHistory(ChinaInventoryFollowup $entry, string $action, ?string $remarks): void
    {
        DB::table('china_inventory_followup_history')->insert([
            'followup_id' => $entry->id,
            'sku' => $entry->sku,
            'action' => $action,
            'remarks' => $remarks,
            'user_id' => Auth::id(),
            'user_name' => Auth::user()?->name ?? 'N/A',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** CP (cost price) as stored in CP Master: product_master Values->cp (also accepts CP / CP$). */
    private function cpFromValues(array $values): ?float
    {
        $raw = $values['cp'] ?? $values['CP'] ?? $values['CP$'] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }
        $clean = is_numeric($raw) ? (string) $raw : preg_replace('/[^0-9.\-]/', '', (string) $raw);

        return is_numeric($clean) ? round((float) $clean, 2) : null;
    }

    private function normalize($sku): string
    {
        return strtoupper(trim(preg_replace('/\s+/', ' ', str_replace("\u{00a0}", ' ', (string) $sku))));
    }

    /**
     * Product Master rows keyed by normalized SKU, with the same image priority as CP Master:
     * uploaded local image, then Shopify image, then other local image / main image.
     */
    private function productLookup(): array
    {
        $shopifyImages = [];
        foreach (DB::table('shopify_skus')
            ->select('sku', 'image_src')
            ->whereNotNull('image_src')
            ->where('image_src', '!=', '')
            ->orderBy('id')
            ->cursor() as $row) {
            $shopifyImages[$this->normalize($row->sku)] = $row->image_src;
        }

        $lookup = [];
        $products = ProductMaster::query()
            ->orderBy('parent')
            ->orderBy('sku')
            ->get(['id', 'parent', 'sku', 'main_image', 'Values']);

        foreach ($products as $product) {
            $key = $this->normalize($product->sku);
            if ($key === '') {
                continue;
            }
            $values = is_array($product->Values) ? $product->Values : (json_decode((string) $product->Values, true) ?: []);

            $local = $values['image_path'] ?? null;
            if ($local && str_contains($local, 'storage/')) {
                $image = '/'.ltrim($local, '/');
            } elseif (! empty($shopifyImages[$key])) {
                $image = $shopifyImages[$key];
            } elseif ($local) {
                $image = '/'.ltrim($local, '/');
            } else {
                $image = $product->main_image ?: null;
            }

            $lookup[$key] = [
                'image' => $image,
                'parent' => $product->parent,
                'sku' => $product->sku,
                'cp' => $this->cpFromValues($values),
                'is_parent' => stripos((string) $product->sku, 'PARENT') !== false,
            ];
        }

        return $lookup;
    }
}
