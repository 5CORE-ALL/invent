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
        foreach (['updated_at', 'ebay_price'] as $optional) {
            if (Schema::hasColumn($this->account->metricsTable, $optional)) {
                $cols[] = $optional;
            }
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
            foreach ($this->skuSources() as [$table, $itemCol, $skuCol]) {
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

    /**
     * The account's SKU sources in order of trust: live tables first, dated backups of the metrics table last (they are
     * snapshots of "item id → SKU" from before a relist overwrote it).
     *
     * @return list<array{0:string,1:string,2:string}>
     */
    public function skuSources(): array
    {
        $sources = $this->account->skuSources;
        foreach ($this->account->backupTablePatterns as $pattern) {
            foreach ($this->tablesLike($pattern) as $table) {
                $sources[] = [$table, 'item_id', 'sku'];
            }
        }

        return $sources;
    }

    /** @return list<string> newest first */
    private function tablesLike(string $pattern): array
    {
        try {
            if (DB::connection()->getDriverName() !== 'mysql') {
                return [];
            }
            $names = array_map(fn ($r) => (string) array_values((array) $r)[0], DB::select('SHOW TABLES LIKE ?', [$pattern]));
            rsort($names);

            return $names;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Every SKU Product Master knows (so a campaign named after a SKU can be recognised as one).
     *
     * @return list<string>
     */
    public function productSkus(): array
    {
        if (! Schema::hasTable('product_master') || ! Schema::hasColumn('product_master', 'sku')) {
            return [];
        }
        $q = DB::table('product_master')->whereNotNull('sku')->where('sku', '!=', '');
        if (Schema::hasColumn('product_master', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        return $q->pluck('sku')->map(fn ($s) => trim((string) $s))->all();
    }

    /**
     * normalized sku => stock (Shopify inventory), the same number the Eligible auto-enrollment checks.
     *
     * @return array<string, float>
     */
    public function stockBySku(): array
    {
        if (! Schema::hasTable('shopify_skus') || ! Schema::hasColumn('shopify_skus', 'inv')) {
            return [];
        }
        $out = [];
        foreach (DB::table('shopify_skus')->whereNotNull('sku')->get(['sku', 'inv']) as $r) {
            $out[EbayAdsAccount::normSku($r->sku)] ??= (float) $r->inv; // first row wins, like the enrollment's LIMIT 1
        }

        return $out;
    }

    /**
     * normalized sku => campaigns of ad rows this reconciler retired earlier. A retired row is gone from the ads table,
     * but "this SKU had campaign X on its old listing" is still the evidence a relist needs.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function previousCampaigns(): array
    {
        if (! Schema::hasTable('ebay_ad_reconcile_audit')) {
            return [];
        }
        $out = [];
        $q = DB::table('ebay_ad_reconcile_audit')->where('account', $this->account->key)->whereIn('action', ['archive_row', 'remap_row'])
            ->where('created_at', '>=', Carbon::now()->subDays(180))->orderByDesc('id')->limit(5000);
        foreach ($q->get(['listing_id', 'sku', 'before_row']) as $a) {
            $before = json_decode((string) $a->before_row, true);
            $cid = trim((string) ($before['campaign_id'] ?? ''));
            $sku = trim((string) ($a->sku ?: ($before['sku'] ?? '')));
            if (! is_array($before) || $cid === '' || $sku === '') {
                continue;
            }
            $out[EbayAdsAccount::normSku($sku)][] = [
                'listing_id' => trim((string) $a->listing_id), 'campaign_id' => $cid,
                'campaign_name' => $before['campaign_name'] ?? null, 'campaign_status' => strtoupper(trim((string) ($before['campaign_status'] ?? ''))),
            ];
        }

        return $out;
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
