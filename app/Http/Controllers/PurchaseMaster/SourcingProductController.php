<?php

namespace App\Http\Controllers\PurchaseMaster;

use App\Http\Controllers\Controller;
use App\Models\ProductMaster;
use App\Models\SourcingProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * "Sourcing Products" section: products still being sourced. They are kept out of CP Masters and every
 * other page; only Purchase Forecast Analysis and Purchase Order show them (see SourcingProduct).
 */
class SourcingProductController extends Controller
{
    public function index()
    {
        return view('purchase-master.sourcing-products.index', [
            'tableReady' => SourcingProduct::tableReady(),
        ]);
    }

    public function data()
    {
        if (! SourcingProduct::tableReady()) {
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first.', 'data' => []], 500);
        }

        return response()->json([
            'success' => true,
            'data' => SourcingProduct::query()->orderByDesc('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'sku' => 'required|string|max:191',
            'parent' => 'nullable|string|max:191',
            'title' => 'nullable|string|max:255',
            'supplier' => 'nullable|string|max:191',
            'image_path' => 'nullable|string|max:500',
            'item_link' => 'nullable|string|max:500',
            'cp' => 'nullable|numeric|min:0',
            'moq' => 'nullable|integer|min:0',
            'cbm' => 'nullable|numeric|min:0',
            'remark' => 'nullable|string|max:5000',
        ]);

        $sku = trim($v['sku']);
        if ($error = $this->skuConflict($sku)) {
            return response()->json(['success' => false, 'message' => $error], 422);
        }

        $row = SourcingProduct::create(array_merge($v, [
            'sku' => $sku,
            'created_by' => Auth::user()?->name,
        ]));

        return response()->json(['success' => true, 'data' => $row]);
    }

    /** Inline edit of a single field. */
    public function update(Request $request, int $id)
    {
        $request->validate([
            'field' => 'required|string|in:'.implode(',', SourcingProduct::EDITABLE),
            'value' => 'nullable|string|max:5000',
        ]);

        $row = SourcingProduct::findOrFail($id);
        $field = $request->input('field');
        $value = trim((string) $request->input('value', ''));

        if ($field === 'sku') {
            if ($value === '') {
                return response()->json(['success' => false, 'message' => 'SKU cannot be empty.'], 422);
            }
            if (SourcingProduct::normalizeSku($value) !== SourcingProduct::normalizeSku($row->sku)
                && ($error = $this->skuConflict($value))) {
                return response()->json(['success' => false, 'message' => $error], 422);
            }
        } elseif (in_array($field, ['cp', 'cbm'], true)) {
            if ($value !== '' && (! is_numeric($value) || (float) $value < 0)) {
                return response()->json(['success' => false, 'message' => strtoupper($field).' must be a positive number.'], 422);
            }
        } elseif ($field === 'moq') {
            if ($value !== '' && (! ctype_digit($value))) {
                return response()->json(['success' => false, 'message' => 'MOQ must be a whole number.'], 422);
            }
        }

        $row->{$field} = $value === '' ? null : $value;
        $row->save();

        return response()->json(['success' => true, 'data' => $row->fresh()]);
    }

    public function destroy(Request $request)
    {
        $ids = array_filter((array) $request->input('ids', []), 'is_numeric');
        if ($ids === []) {
            return response()->json(['success' => false, 'message' => 'Nothing selected.'], 422);
        }

        $deleted = SourcingProduct::whereIn('id', $ids)->delete();

        return response()->json(['success' => true, 'deleted' => $deleted]);
    }

    /**
     * Sourcing finished: move the product into CP Master (as "Coming") and take it out of Sourcing.
     */
    public function promote(int $id)
    {
        $row = SourcingProduct::findOrFail($id);

        if (ProductMaster::query()->whereRaw('TRIM(UPPER(sku)) = ?', [SourcingProduct::normalizeSku($row->sku)])->exists()) {
            return response()->json(['success' => false, 'message' => 'This SKU already exists in CP Master.'], 422);
        }

        try {
            $product = DB::transaction(function () use ($row) {
                $values = $row->toValues();
                $values['status'] = 'upcoming'; // shows as "Coming" in CP Master
                if (filled($row->title)) {
                    $values['title'] = $row->title;
                }

                $product = ProductMaster::create([
                    'sku' => trim($row->sku),
                    'parent' => $row->parent,
                    'Values' => $values,
                ]);
                $row->delete();

                return $product;
            });
        } catch (\Throwable $e) {
            Log::error('Sourcing promote failed', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Could not move to CP Master: '.$e->getMessage()], 500);
        }

        return response()->json(['success' => true, 'product_id' => $product->id]);
    }

    /** Message when the SKU is already used by a sourcing row or a CP Master product, else null. */
    private function skuConflict(string $sku): ?string
    {
        $key = SourcingProduct::normalizeSku($sku);

        if (isset(SourcingProduct::mapBySku()[$key])) {
            return 'This SKU is already in Sourcing.';
        }
        if (ProductMaster::query()->whereRaw('TRIM(UPPER(sku)) = ?', [$key])->exists()) {
            return 'This SKU already exists in CP Master.';
        }

        return null;
    }
}
