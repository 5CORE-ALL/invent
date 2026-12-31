<?php

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Models\EbayItemNotReceivedRecord;
use App\Models\EbayItemNotReceivedRemark;
use App\Models\EbayItemNotReceivedRemovalLog;
use App\Services\Ebay2ApiService;
use App\Services\EbayApiService;
use App\Services\EbayItemNotReceivedReportImport;
use App\Services\EbaySellerStandardsClient;
use App\Services\EbayThreeApiService;
use App\Support\Marketplace\EbaySaleDayInventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Account Health: "Item not received" cases of an eBay account (the route's `channel` default). The overall seller
 * standards come from eBay's Analytics API, the cases from the uploaded Seller Hub report.
 */
class EbayItemNotReceivedReportController extends Controller
{
    private const ACCOUNTS = [
        1 => ['label' => 'eBay 1', 'metrics' => 'ebay_metrics'],
        2 => ['label' => 'eBay 2', 'metrics' => 'ebay_2_metrics'],
        3 => ['label' => 'eBay 3', 'metrics' => 'ebay_3_metrics'],
    ];

    public function index(int $channel)
    {
        abort_unless(isset(self::ACCOUNTS[$channel]), 404);

        return view('channels.ebay-item-not-received-report', ['channel' => $channel, 'label' => self::ACCOUNTS[$channel]['label']]);
    }

    private function token(int $channel): string
    {
        return match ($channel) {
            2 => app(Ebay2ApiService::class)->generateBearerToken(),
            3 => app(EbayThreeApiService::class)->generateBearerToken(),
            default => app(EbayApiService::class)->generateBearerToken(),
        };
    }

    /** eBay's seller standards through the Analytics API (cached for 30 minutes; ?refresh=1 asks eBay again). */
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
        if (! Schema::hasTable('ebay_item_not_received_records')) {
            return response()->json([]);
        }
        $metricsTable = self::ACCOUNTS[$channel]['metrics'];

        $date = fn ($value) => $value?->format('Y-m-d H:i');
        $remarks = $this->remarkHistory()->groupBy('record_id');
        $removals = $this->removalLog()->groupBy('record_id');
        $records = EbayItemNotReceivedRecord::query()->where('channel', $channel)
            ->orderByDesc('case_file_date')->orderByDesc('id')->get();
        $skus = Schema::hasTable($metricsTable)
            ? DB::table($metricsTable)->whereIn('item_id', $records->pluck('item_id')->filter()->unique()->values())
                ->whereNotNull('sku')->pluck('sku', 'item_id')->all()
            : [];
        $inventory = EbaySaleDayInventory::forRecords($records, $skus);

        return response()->json($records->map(fn (EbayItemNotReceivedRecord $r) => [
            'id' => $r->id,
            'transaction_id' => $r->transaction_id,
            'case_id' => $r->case_id,
            'item_id' => $r->item_id,
            'sku' => $skus[$r->item_id] ?? '',
            'inv' => $inventory[$r->id]['closing'] ?? null,
            'inv_info' => $inventory[$r->id] ?? null,
            'item_title' => $r->item_title,
            'buyer_id' => $r->buyer_id,
            'item_price' => $r->item_price,
            'category' => $r->category,
            'shipping_category' => $r->shipping_category,
            'transaction_date' => $date($r->transaction_date),
            'estimated_delivery_date' => $date($r->estimated_delivery_date),
            'handle_by_date' => $date($r->handle_by_date),
            'stated_handling_time' => $r->stated_handling_time,
            'tracking_number' => $r->tracking_number,
            'delivered_date' => $date($r->delivered_date),
            'case_file_date' => $date($r->case_file_date),
            'included_in_rate' => $r->included_in_rate === null ? '' : ($r->included_in_rate ? 'Yes' : 'No'),
            'removed' => (bool) $r->removed,
            ...$this->remarkFields($remarks->get($r->id, collect()), $removals->get($r->id, collect())),
            'last_uploaded' => $r->updated_at?->format('Y-m-d'),
        ]));
    }

    /** Adds new cases only; cases uploaded before are never overwritten. */
    public function upload(Request $request, EbayItemNotReceivedReportImport $import, int $channel): JsonResponse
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
            return response()->json(['message' => 'The file has no cases.'], 422);
        }

        $now = now();
        $rows = array_map(fn ($row) => $row + ['uploaded_by' => $request->user()?->id, 'created_at' => $now, 'updated_at' => $now], $parsed['rows']);

        [$added, $updated] = DB::transaction(function () use ($rows, $channel) {
            $added = 0;
            $updated = 0;
            foreach (array_chunk($rows, 300) as $chunk) {
                $existing = EbayItemNotReceivedRecord::query()->where('channel', $channel)->whereIn('row_key', array_column($chunk, 'row_key'))->count();
                $updated += $existing;
                $added += count($chunk) - $existing;
                // Cases already uploaded are left exactly as they are; only new ones are inserted.
                DB::table('ebay_item_not_received_records')->insertOrIgnore($chunk);
            }

            return [$added, $updated];
        });

        $message = "{$added} cases added, {$updated} already uploaded (kept as they were).";
        if ($parsed['skipped'] > 0) {
            $message .= " {$parsed['skipped']} rows without a transaction ID or case ID were skipped.";
        }

        return response()->json(['message' => $message]);
    }

    /** Ticks or unticks a case as removed. */
    public function saveRemoved(Request $request, EbayItemNotReceivedRecord $record, int $channel): JsonResponse
    {
        $data = $request->validate(['removed' => ['required', 'boolean']]);
        $removed = (bool) $data['removed'];

        try {
            if ($removed !== (bool) $record->removed) {
                $record->forceFill(['removed' => $removed])->save();
                if (Schema::hasTable('ebay_item_not_received_removal_log')) {
                    EbayItemNotReceivedRemovalLog::create(['record_id' => $record->id, 'removed' => $removed, 'user_id' => $request->user()?->id]);
                }
            }

            return response()->json(['removed' => (bool) $record->removed] + $this->remarkFields($this->remarkHistory($record->id), $this->removalLog($record->id)));
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    /** Saves a row's remark. Earlier remarks are kept as its history. */
    public function saveRemark(Request $request, EbayItemNotReceivedRecord $record, int $channel): JsonResponse
    {
        $request->validate(['remark' => ['present', 'nullable', 'string', 'max:1000']]);
        $remark = (string) $request->input('remark');

        try {
            if ($remark !== (string) $this->remarkHistory($record->id)->first()?->remark) {
                EbayItemNotReceivedRemark::create(['record_id' => $record->id, 'remark' => $remark, 'user_id' => $request->user()?->id]);
            }

            return response()->json($this->remarkFields($this->remarkHistory($record->id), $this->removalLog($record->id)));
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    /** @return Collection<int, EbayItemNotReceivedRemark> newest first, for one row or for all */
    private function remarkHistory(?int $recordId = null): Collection
    {
        if (! Schema::hasTable('ebay_item_not_received_remarks')) {
            return collect();
        }

        return EbayItemNotReceivedRemark::query()
            ->with('user:id,name')
            ->when($recordId, fn ($query) => $query->where('record_id', $recordId))
            ->orderByDesc('id')
            ->get();
    }

    /** @return Collection<int, EbayItemNotReceivedRemovalLog> newest first, for one row or for all */
    private function removalLog(?int $recordId = null): Collection
    {
        if (! Schema::hasTable('ebay_item_not_received_removal_log')) {
            return collect();
        }

        return EbayItemNotReceivedRemovalLog::query()
            ->with('user:id,name')
            ->when($recordId, fn ($query) => $query->where('record_id', $recordId))
            ->orderByDesc('id')
            ->get();
    }

    /**
     * The latest remark, plus one history list with the remarks and the Removed ticks, newest first.
     *
     * @param  Collection<int, EbayItemNotReceivedRemark>  $history
     * @param  Collection<int, EbayItemNotReceivedRemovalLog>|null  $removals
     */
    private function remarkFields(Collection $history, ?Collection $removals = null): array
    {
        $entries = $history->map(fn (EbayItemNotReceivedRemark $h) => [
            'remark' => $h->remark,
            'user' => $h->user?->name,
            'time' => $h->created_at?->getTimestamp() ?? 0,
            'at' => $h->created_at?->format('Y-m-d H:i'),
        ])->concat(($removals ?? collect())->map(fn (EbayItemNotReceivedRemovalLog $l) => [
            'remark' => $l->removed ? '[Ticked as removed]' : '[Unticked, not removed]',
            'user' => $l->user?->name,
            'time' => $l->created_at?->getTimestamp() ?? 0,
            'at' => $l->created_at?->format('Y-m-d H:i'),
        ]))->sortByDesc('time')->map(fn (array $e) => ['remark' => $e['remark'], 'user' => $e['user'], 'at' => $e['at']]);

        return [
            'remark' => (string) $history->first()?->remark,
            'remark_history' => $entries->values()->all(),
        ];
    }
}