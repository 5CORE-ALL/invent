<?php

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Models\AmazonOtdrSnapshot;
use App\Models\GofoException;
use App\Models\OnTimeDeliveryRecord;
use App\Models\OnTimeDeliveryRemark;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Services\OnTimeDeliveryReportImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OnTimeDeliveryReportController extends Controller
{
    public function index()
    {
        $history = Schema::hasTable('amazon_otdr_snapshots')
            ? AmazonOtdrSnapshot::query()
                ->where('marketplace_id', config('services.amazon_sp.marketplace_id', 'ATVPDKIKX0DER'))
                ->orderByDesc('snapshot_date')
                ->limit(30)
                ->get()
            : collect();

        return view('channels.on-time-delivery-report', ['history' => $history]);
    }

    public function data(): JsonResponse
    {
        if (! Schema::hasTable('on_time_delivery_records')) {
            return response()->json([]);
        }

        $date = fn ($value) => $value?->format('Y-m-d H:i');
        $types = $this->shippingMasterTypes();
        $remarks = $this->remarkHistory()->groupBy('record_id');
        $gofoOrders = $this->gofoExceptionOrders();

        return response()->json(
            OnTimeDeliveryRecord::query()
                ->orderByDesc('order_date')
                ->orderByDesc('id')
                ->get()
                ->map(fn (OnTimeDeliveryRecord $r) => [
                    'id' => $r->id,
                    'order_id' => $r->order_id,
                    'sku' => $r->sku,
                    'type' => $types[ShopifySku::normalizeSkuForShopifyLookup($r->sku)] ?? '',
                    'gofo_exception' => isset($gofoOrders[strtoupper(trim($r->order_id))]),
                    'unit_count' => $r->unit_count,
                    'order_date' => $date($r->order_date),
                    'promised_ship_date' => $date($r->promised_ship_date),
                    'ship_confirm_date' => $date($r->ship_confirm_date),
                    'carrier_first_scan_date' => $date($r->carrier_first_scan_date),
                    'promised_delivery_date' => $date($r->promised_delivery_date),
                    'promised_delivery_extended_date' => $date($r->promised_delivery_extended_date),
                    'actual_delivery_date' => $date($r->actual_delivery_date),
                    'late_with_extension' => $r->late_with_extension === null ? '' : ($r->late_with_extension ? 'Yes' : 'No'),
                    'carrier_name' => preg_replace('/^\s*gofo([\s,]+inc\.?)?\s*$/i', 'GOFO', (string) $r->carrier_name),
                    'ship_method' => match (strtoupper(trim((string) $r->ship_method))) {
                        'USPS_PTP_GAC' => 'USPS',
                        'STANDARD' => 'STD',
                        default => $r->ship_method,
                    },
                    'shipping_option' => $r->shipping_option,
                    'tracking_id' => $r->tracking_id,
                    ...$this->remarkFields($remarks->get($r->id, collect())),
                    'origin_country' => $r->origin_country,
                    'last_uploaded' => $r->updated_at?->format('Y-m-d'),
                ])
        );
    }

    /** @return array<string, int> order numbers listed on the GOFO Exceptions page, as keys */
    private function gofoExceptionOrders(): array
    {
        if (! Schema::hasTable('gofo_exceptions')) {
            return [];
        }

        return GofoException::query()->whereNotNull('order_id')->pluck('order_id')
            ->map(fn ($id) => strtoupper(trim($id)))->filter()->flip()->all();
    }

    /** Saves a row's remark. Earlier remarks are kept as its history. */
    public function saveRemark(Request $request, OnTimeDeliveryRecord $record): JsonResponse
    {
        $request->validate(['remark' => ['present', 'nullable', 'string', 'max:1000']]);
        $remark = (string) $request->input('remark');

        if ($remark !== (string) $this->remarkHistory($record->id)->first()?->remark) {
            OnTimeDeliveryRemark::create([
                'record_id' => $record->id,
                'remark' => $remark,
                'user_id' => $request->user()?->id,
            ]);
        }

        return response()->json($this->remarkFields($this->remarkHistory($record->id)));
    }

    /** @return Collection<int, OnTimeDeliveryRemark> newest first, for one row or for all */
    private function remarkHistory(?int $recordId = null): Collection
    {
        if (! Schema::hasTable('on_time_delivery_remarks')) {
            return collect();
        }

        return OnTimeDeliveryRemark::query()
            ->with('user:id,name')
            ->when($recordId, fn ($query) => $query->where('record_id', $recordId))
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  Collection<int, OnTimeDeliveryRemark>  $history  one row's remarks, newest first
     * @return array{remark: string, remark_history: array<int, array<string, ?string>>}
     */
    private function remarkFields(Collection $history): array
    {
        return [
            'remark' => (string) $history->first()?->remark,
            'remark_history' => $history->map(fn (OnTimeDeliveryRemark $h) => [
                'remark' => $h->remark,
                'user' => $h->user?->name,
                'at' => $h->created_at?->format('Y-m-d H:i'),
            ])->values()->all(),
        ];
    }

    /**
     * Shipping Master's Type (label type) by normalised SKU. As there, a product without one is STD.
     *
     * @return array<string, string>
     */
    private function shippingMasterTypes(): array
    {
        if (! Schema::hasTable('product_master')) {
            return [];
        }

        $types = [];
        foreach (ProductMaster::query()->get(['sku', 'Values']) as $product) {
            $type = trim((string) ($product->Values['label_type'] ?? ''));
            $types[ShopifySku::normalizeSkuForShopifyLookup($product->sku)] ??=
                in_array($type, ['ENV', 'STD', 'O-Size', 'Pallet', 'OV-Wt'], true) ? $type : 'STD';
        }

        return $types;
    }

    /** Adds new order lines and updates ones uploaded before; nothing else is removed. */
    public function upload(Request $request, OnTimeDeliveryReportImport $import): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:20480', 'extensions:csv,tsv,txt,xlsx,xls'],
        ]);
        @set_time_limit(300);

        try {
            $parsed = $import->parse($request->file('file'));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Could not read that file: '.mb_substr($e->getMessage(), 0, 300)], 422);
        }

        if ($parsed['rows'] === []) {
            return response()->json(['message' => 'The file has no orders marked late without a promise extension.'], 422);
        }

        $now = now();
        $rows = array_map(fn ($row) => $row + [
            'uploaded_by' => $request->user()?->id,
            'created_at' => $now,
            'updated_at' => $now,
        ], $parsed['rows']);

        [$added, $updated] = DB::transaction(function () use ($rows) {
            $added = 0;
            $updated = 0;
            foreach (array_chunk($rows, 500) as $chunk) {
                $existing = OnTimeDeliveryRecord::query()->whereIn('row_key', array_column($chunk, 'row_key'))->count();
                $updated += $existing;
                $added += count($chunk) - $existing;
                DB::table('on_time_delivery_records')->upsert(
                    $chunk,
                    ['row_key'],
                    array_values(array_diff(array_keys($chunk[0]), ['row_key', 'created_at']))
                );
            }

            return [$added, $updated];
        });

        $message = "{$added} late rows added, {$updated} updated.";
        if ($parsed['skipped'] > 0) {
            $message .= " {$parsed['skipped']} rows without an Order ID were skipped.";
        }
        if ($parsed['not_late'] > 0) {
            $message .= " {$parsed['not_late']} rows not marked late without a promise extension were skipped.";
        }
        if ($parsed['assumed_units'] > 0) {
            $message .= " {$parsed['assumed_units']} rows had no unit count and were counted as 1 unit.";
        }

        return response()->json(['message' => $message]);
    }
}
