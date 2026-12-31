<?php

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Models\EbayLateShipmentRecord;
use App\Models\EbayLateShipmentRemark;
use App\Models\ShopifySku;
use App\Models\ShopifySkuInventoryHistory;
use App\Services\Ebay2ApiService;
use App\Services\EbayApiService;
use App\Services\EbaySellerStandardsClient;
use App\Services\EbayThreeApiService;
use App\Services\EbayLateShipmentReportImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Account Health: late shipment for eBay 1, 2 and 3 (the route's channel default). The rate comes from eBay's Analytics
 * API, the transactions from the uploaded Seller Hub report.
 */
class EbayLateShipmentReportController extends Controller
{
    private const ACCOUNTS = [
        1 => ['label' => 'eBay 1', 'metrics' => 'ebay_metrics'],
        2 => ['label' => 'eBay 2', 'metrics' => 'ebay_2_metrics'],
        3 => ['label' => 'eBay 3', 'metrics' => 'ebay_3_metrics'],
    ];

    public function index(int $channel)
    {
        abort_unless(isset(self::ACCOUNTS[$channel]), 404);

        return view('channels.ebay-late-shipment-report', ['channel' => $channel, 'label' => self::ACCOUNTS[$channel]['label']]);
    }

    private function token(int $channel): string
    {
        return match ($channel) {
            2 => app(Ebay2ApiService::class)->generateBearerToken(),
            3 => app(EbayThreeApiService::class)->generateBearerToken(),
            default => app(EbayApiService::class)->generateBearerToken(),
        };
    }

    /** eBay's own late shipment rate through the Analytics API (cached for 30 minutes; ?refresh=1 asks eBay again). */
    public function rate(Request $request, int $channel): JsonResponse
    {
        abort_unless(isset(self::ACCOUNTS[$channel]), 404);
        $key = 'ebay'.$channel.'_seller_standards_profiles';
        if ($request->boolean('refresh')) {
            Cache::forget($key);
        }
        $result = Cache::get($key);
        if (! is_array($result)) {
            try {
                $result = EbaySellerStandardsClient::profiles($this->token($channel));
            } catch (\Throwable $e) {
                $result = ['success' => false, 'message' => $e->getMessage()];
            }
            if ($result['success'] ?? false) {
                $result['fetched_at'] = now()->format('Y-m-d H:i');
                Cache::put($key, $result, now()->addMinutes(30));
            }
        }

        return response()->json($result);
    }

    public function data(int $channel): JsonResponse
    {
        abort_unless(isset(self::ACCOUNTS[$channel]), 404);
        if (! Schema::hasTable('ebay_late_shipment_records')) {
            return response()->json([]);
        }
        $metricsTable = self::ACCOUNTS[$channel]['metrics'];

        $date = fn ($value) => $value?->format('Y-m-d H:i');
        $remarks = $this->remarkHistory()->groupBy('record_id');
        $records = EbayLateShipmentRecord::query()->where('channel', $channel)->orderByDesc('transaction_date')->orderByDesc('id')->get();
        $skus = Schema::hasTable($metricsTable)
            ? DB::table($metricsTable)->whereIn('item_id', $records->pluck('item_id')->filter()->unique()->values())
                ->whereNotNull('sku')->pluck('sku', 'item_id')->all()
            : [];
        $inventory = $this->inventoryOnSaleDay($records, $skus);
        $yesNo = fn ($value) => $value === null ? '' : ($value ? 'Yes' : 'No');

        return response()->json($records->map(fn (EbayLateShipmentRecord $r) => [
            'id' => $r->id,
            'order_number' => $r->order_number,
            'item_id' => $r->item_id,
            'sku' => $skus[$r->item_id] ?? '',
            'inv' => $inventory[$r->id]['closing'] ?? null,
            'inv_info' => $inventory[$r->id] ?? null,
            'item_title' => $r->item_title,
            'transaction_date' => $date($r->transaction_date),
            'payment_cleared_date' => $date($r->payment_cleared_date),
            'counted' => $yesNo($r->counted),
            'tracking_late' => $yesNo($r->tracking_late),
            'buyer_late' => $yesNo($r->buyer_late),
            'stated_handling_time' => $r->stated_handling_time,
            'handle_by_date' => $date($r->handle_by_date),
            'first_scan_date' => $date($r->first_scan_date),
            'handling_missed' => $yesNo($r->handling_missed),
            'missed_hours' => $r->missed_hours === null ? null : (float) $r->missed_hours,
            'tracking_number' => $r->tracking_number,
            'tracking_upload_date' => $date($r->tracking_upload_date),
            'transaction_type' => $r->transaction_type,
            'max_estimated_delivery_date' => $date($r->max_estimated_delivery_date),
            'delivery_scan_date' => $date($r->delivery_scan_date),
            'carrier' => $r->carrier,
            'carrier_service' => $r->carrier_service,
            'category' => $r->category,
            'buyer_id' => $r->buyer_id,
            'transaction_id' => $r->transaction_id,
            'evaluation_period' => $r->evaluation_period,
            ...$this->remarkFields($remarks->get($r->id, collect())),
            'last_uploaded' => $r->updated_at?->format('Y-m-d'),
        ]));
    }

    /**
     * Inventory of each row's SKU on the day it was sold, from the Shopify daily snapshots (shopifysku_inventory_history,
     * Pacific days, the same figure the other INV pages use). Snapshots are daily, so it is the day's figure and not the
     * exact minute. A day without a snapshot uses the latest one before it, up to 30 days back. SKUs are matched the way
     * Shopify lookups are everywhere else (hyphen, underscore and space count the same). A row that cannot be matched
     * gets a 'reason' instead of numbers.
     *
     * @param  Collection<int, EbayLateShipmentRecord>  $records
     * @param  array<string, string>  $skuByItem
     * @return array<int, array<string, mixed>>  by record id
     */
    private function inventoryOnSaleDay(Collection $records, array $skuByItem): array
    {
        if (! Schema::hasTable('shopifysku_inventory_history')) {
            return [];
        }
        $lookback = 30;
        $norm = fn ($sku) => ShopifySku::normalizeSkuForShopifyLookup((string) $sku);

        $out = [];
        $dated = collect();
        foreach ($records as $r) {
            if (($skuByItem[$r->item_id] ?? '') === '') {
                $out[$r->id] = ['reason' => 'No SKU is known for this item ID (it is not in the eBay 1 listing data).'];
            } elseif (! $r->transaction_date) {
                $out[$r->id] = ['reason' => 'This row has no sold date.'];
            } else {
                $dated->push($r);
            }
        }
        if ($dated->isEmpty()) {
            return $out;
        }

        // Every SKU spelling used in the snapshots, by normalised SKU.
        $spellings = Cache::remember('ebay1_late_shipment_history_skus', now()->addMinutes(10), function () use ($norm) {
            $map = [];
            foreach (ShopifySkuInventoryHistory::query()->distinct()->pluck('sku') as $sku) {
                $map[$norm($sku)][] = $sku;
            }

            return $map;
        });

        $from = $dated->min('transaction_date')->copy()->startOfDay()->subDays($lookback)->toDateString();
        $to = $dated->max('transaction_date')->copy()->toDateString();
        $wanted = $dated->map(fn ($r) => $norm($skuByItem[$r->item_id]))->unique()->values();
        $rawSkus = $wanted->flatMap(fn ($key) => $spellings[$key] ?? [])->unique()->values();

        // Normalised SKU => list of [date, row], oldest first.
        $days = [];
        foreach ($rawSkus->chunk(400) as $chunk) {
            ShopifySkuInventoryHistory::query()
                ->whereIn('sku', $chunk->all())
                ->whereBetween('snapshot_date', [$from, $to])
                ->orderBy('snapshot_date')
                ->get(['sku', 'snapshot_date', 'opening_inventory', 'closing_inventory', 'sold_quantity', 'restocked_quantity'])
                ->each(function ($row) use (&$days, $norm) {
                    $days[$norm($row->sku)][] = [$row->snapshot_date->toDateString(), $row];
                });
        }

        foreach ($dated as $r) {
            $key = $norm($skuByItem[$r->item_id]);
            if (! isset($spellings[$key])) {
                $out[$r->id] = ['reason' => 'The SKU "'.$skuByItem[$r->item_id].'" has no inventory snapshots (it is not in the Shopify SKU history).'];

                continue;
            }
            $day = $r->transaction_date->toDateString();
            $earliest = $r->transaction_date->copy()->subDays($lookback)->toDateString();
            $found = null;
            foreach ($days[$key] ?? [] as [$date, $row]) {
                if ($date <= $day && $date >= $earliest) {
                    $found = [$date, $row]; // keeps the latest one on or before the day
                }
            }
            $out[$r->id] = $found ? [
                'sold_at' => $r->transaction_date->format('Y-m-d H:i'),
                'snapshot_date' => $found[0],
                'opening' => $found[1]->opening_inventory,
                'closing' => $found[1]->closing_inventory,
                'sold' => $found[1]->sold_quantity,
                'restocked' => $found[1]->restocked_quantity,
            ] : ['reason' => 'No daily snapshot of "'.$skuByItem[$r->item_id].'" on or in the '.$lookback.' days before '.$day.'.'];
        }

        return $out;
    }
    /** Adds new transactions and updates ones uploaded before; nothing else is removed. */
    public function upload(Request $request, EbayLateShipmentReportImport $import, int $channel): JsonResponse
    {
        abort_unless(isset(self::ACCOUNTS[$channel]), 404);
        $request->validate(['file' => ['required', 'file', 'max:20480', 'extensions:csv,tsv,txt,xlsx,xls']]);
        @set_time_limit(300);

        try {
            $parsed = $import->parse($request->file('file'), $channel);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Could not read that file: '.mb_substr($e->getMessage(), 0, 300)], 422);
        }
        if ($parsed['rows'] === []) {
            return response()->json(['message' => 'The file has no transactions.'], 422);
        }

        $now = now();
        $rows = array_map(fn ($row) => $row + ['uploaded_by' => $request->user()?->id, 'created_at' => $now, 'updated_at' => $now], $parsed['rows']);

        [$added, $updated] = DB::transaction(function () use ($rows) {
            $added = 0;
            $updated = 0;
            foreach (array_chunk($rows, 300) as $chunk) {
                $existing = EbayLateShipmentRecord::query()->where('channel', $channel)->whereIn('row_key', array_column($chunk, 'row_key'))->count();
                $updated += $existing;
                $added += count($chunk) - $existing;
                DB::table('ebay_late_shipment_records')->upsert(
                    $chunk,
                    ['row_key'],
                    array_values(array_diff(array_keys($chunk[0]), ['row_key', 'created_at']))
                );
            }

            return [$added, $updated];
        });

        $message = "{$added} late transactions added, {$updated} updated.";
        if ($parsed['evaluation_period']) {
            $message .= " Evaluation period: {$parsed['evaluation_period']}.";
        }
        if ($parsed['skipped'] > 0) {
            $message .= " {$parsed['skipped']} rows without a transaction ID or order were skipped.";
        }

        return response()->json(['message' => $message]);
    }

    /** Saves a row's remark. Earlier remarks are kept as its history. */
    public function saveRemark(Request $request, int $channel, EbayLateShipmentRecord $record): JsonResponse
    {
        $request->validate(['remark' => ['present', 'nullable', 'string', 'max:1000']]);
        $remark = (string) $request->input('remark');

        if ($remark !== (string) $this->remarkHistory($record->id)->first()?->remark) {
            EbayLateShipmentRemark::create(['record_id' => $record->id, 'remark' => $remark, 'user_id' => $request->user()?->id]);
        }

        return response()->json($this->remarkFields($this->remarkHistory($record->id)));
    }

    /** @return Collection<int, EbayLateShipmentRemark> newest first, for one row or for all */
    private function remarkHistory(?int $recordId = null): Collection
    {
        if (! Schema::hasTable('ebay_late_shipment_remarks')) {
            return collect();
        }

        return EbayLateShipmentRemark::query()
            ->with('user:id,name')
            ->when($recordId, fn ($query) => $query->where('record_id', $recordId))
            ->orderByDesc('id')
            ->get();
    }

    /** @param  Collection<int, EbayLateShipmentRemark>  $history */
    private function remarkFields(Collection $history): array
    {
        return [
            'remark' => (string) $history->first()?->remark,
            'remark_history' => $history->map(fn (EbayLateShipmentRemark $h) => [
                'remark' => $h->remark,
                'user' => $h->user?->name,
                'at' => $h->created_at?->format('Y-m-d H:i'),
            ])->values()->all(),
        ];
    }
}