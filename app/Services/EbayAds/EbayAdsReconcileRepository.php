<?php

namespace App\Services\EbayAds;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reads (never writes) everything the planner needs, plus the run bookkeeping queries. */
final class EbayAdsReconcileRepository
{
    public function __construct(private readonly EbayAdsAccount $account) {}

    /** @return list<object> */
    public function ads(): array
    {
        return DB::table($this->account->adsTable)->orderBy('id')->get()->all();
    }

    /** @return list<object> */
    public function metrics(): array
    {
        $cols = ['item_id', 'sku', 'listing_status'];
        if (Schema::hasColumn($this->account->metricsTable, 'updated_at')) {
            $cols[] = 'updated_at';
        }

        return DB::table($this->account->metricsTable)->whereNotNull('item_id')->get($cols)->all();
    }

    /** @return list<object> */
    public function history(): array
    {
        if (! Schema::hasTable('ebay_listing_id_history')) {
            return [];
        }

        return DB::table('ebay_listing_id_history')->where('account', $this->account->key)->get(['item_id', 'sku'])->all();
    }

    /**
     * item id => SKUs found in order history & co. The first table that knows the item wins, so a fresh source is not
     * outvoted by an older one. Several different SKUs for one id stay in the list (the planner calls that ambiguous).
     *
     * @return callable(list<string>):array<string, list<string>>
     */
    public function skuLookup(): callable
    {
        return function (array $itemIds): array {
            $found = [];
            $itemIds = array_values(array_unique(array_filter($itemIds)));
            foreach ($this->account->skuSources as [$table, $itemCol, $skuCol]) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $itemCol) || ! Schema::hasColumn($table, $skuCol)) {
                    continue;
                }
                $left = array_values(array_filter($itemIds, fn ($id) => ! isset($found[$id])));
                foreach (array_chunk($left, 500) as $chunk) {
                    $hits = DB::table($table)->whereIn($itemCol, $chunk)->whereNotNull($skuCol)->where($skuCol, '!=', '')
                        ->distinct()->get([$itemCol.' as item', $skuCol.' as sku']);
                    $seen = [];
                    foreach ($hits as $h) {
                        $seen[trim((string) $h->item)][EbayAdsAccount::normSku($h->sku)] = trim((string) $h->sku);
                    }
                    foreach ($seen as $item => $skus) {
                        $found[$item] = array_values($skus);
                    }
                }
            }

            return $found;
        };
    }

    public function lastSuccess(?string $mode = null): ?object
    {
        if (! Schema::hasTable('ebay_ad_reconcile_runs')) {
            return null;
        }
        $q = DB::table('ebay_ad_reconcile_runs')->where('account', $this->account->key)->where('status', 'success')->where('dry_run', false);
        if ($mode !== null) {
            $q->where('mode', $mode);
        }

        return $q->orderByDesc('id')->first();
    }

    /**
     * Rows / listings / SKUs touched since the last successful run (2 h overlap), plus everything an open review item
     * points at. null = no usable watermark, so the run must look at everything.
     *
     * @return array{row_ids: array<int,true>, listing_ids: array<string,true>, skus: array<string,true>}|null
     */
    public function incrementalScope(): ?array
    {
        $last = $this->lastSuccess();
        if (! $last || ! $last->started_at) {
            return null;
        }
        $since = Carbon::parse($last->started_at)->subHours(2)->format('Y-m-d H:i:s');
        $scope = ['row_ids' => [], 'listing_ids' => [], 'skus' => []];

        $ads = DB::table($this->account->adsTable)
            ->where(fn ($q) => $q->where('updated_at', '>=', $since)->orWhere('created_at', '>=', $since))
            ->get(['id', 'listing_id', 'sku']);
        foreach ($ads as $r) {
            $scope['row_ids'][(int) $r->id] = true;
            $scope['listing_ids'][trim((string) $r->listing_id)] = true;
            if (trim((string) $r->sku) !== '') {
                $scope['skus'][EbayAdsAccount::normSku($r->sku)] = true;
            }
        }

        if (Schema::hasColumn($this->account->metricsTable, 'updated_at')) {
            foreach (DB::table($this->account->metricsTable)->where('updated_at', '>=', $since)->get(['item_id', 'sku']) as $m) {
                $scope['listing_ids'][trim((string) $m->item_id)] = true;
                if (trim((string) $m->sku) !== '') {
                    $scope['skus'][EbayAdsAccount::normSku($m->sku)] = true;
                }
            }
        }

        foreach (DB::table('ebay_ad_reconcile_items')->where('account', $this->account->key)->where('status', 'OPEN')->get(['ads_row_id', 'listing_id', 'sku']) as $i) {
            if ($i->ads_row_id) {
                $scope['row_ids'][(int) $i->ads_row_id] = true;
            }
            if ($i->listing_id) {
                $scope['listing_ids'][(string) $i->listing_id] = true;
            }
            if (trim((string) $i->sku) !== '') {
                $scope['skus'][EbayAdsAccount::normSku($i->sku)] = true;
            }
        }

        return $scope;
    }
}
