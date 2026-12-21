<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\MarketPlace\Concerns\MirrorsMainRows;
use App\Models\Tiktok2Order;
use App\Models\TikTokProductTwo;
use App\Models\TiktokTwoShopDataView;
use App\Services\TikTok2ShopService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * "TikTok 2 Data": the TikTok 1 Data page (and so the Amz Data page) for the TikTok 2 shop: its own listing rows, metrics,
 * API account, category list, attribute lists and item-specific tables (tiktok2_item_specifics ...).
 * A blank category column takes the value Amz Data / eBay 1 Data holds for the same field.
 */
class TikTok2DataController extends TikTok1DataController
{
    // The item specifics (columns and values) of every SKU are the ones TikTok 1 shows for it.
    use MirrorsMainRows;

    protected function mainRowsController(): string
    {
        return TikTok1DataController::class;
    }

    protected function shopKey(): string
    {
        return 'tiktok2';
    }

    protected function apiClass(): string
    {
        return TikTok2ShopService::class;
    }

    protected function titleTable(): string
    {
        return '';
    }

    protected function orderModel(): string
    {
        return Tiktok2Order::class;
    }

    protected function cfg(): array
    {
        return array_replace(parent::cfg(), [
            'key' => 'tiktok2',
            'label' => 'TikTok 2',
            'prefix' => 'tiktok2',
            'registry' => 'tiktokshop2',
            'base' => '/tiktok2-item-data',
            'metric' => TikTokProductTwo::class,
            'dataView' => TiktokTwoShopDataView::class,
            'service' => TikTok2ShopService::class,
            'page' => 'TikTok 2 Data',
            // "From TikTok 1" button: fetches the TikTok 1 Data page into this one.
            'copy_from' => ['label' => 'TikTok 1', 'path' => '/sync-from-tiktok1'],
            // Same column heads (item specifics), column groups and Source Data columns as TikTok 1, like eBay 2 / eBay 3 have
            // eBay 1's: a cell that is blank here takes the value TikTok 1 has for the SKU, a value of this shop is never replaced.
            'heads_from' => 'tiktok1',
        ]);
    }

    protected function mirrorsHeadsExactly(): bool
    {
        return true;
    }

    /**
     * The TikTok 1 heads, without the columns deleted from a TikTok 1 category tab (TikTok 1 hides them, but their stored
     * values stay in its table, so they must not count as heads here).
     */
    protected function mainHeads(): ?array
    {
        $heads = parent::mainHeads();
        if ($heads === null) {
            return $heads;
        }
        // The columns TikTok 1 adds from TikTok's attribute list of the category are heads too (blank until a value is known).
        try {
            foreach (app(TikTok1DataController::class)->mirrorTemplateHeads() as $hash => $names) {
                foreach ($names as $nameKey => $name) {
                    $heads['byCat'][$hash][$nameKey] ??= $name;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('TikTok 2 item data: could not read the TikTok 1 attribute columns', ['error' => $e->getMessage()]);
        }
        if (! Schema::hasTable('tiktok1_removed_columns')) {
            return $heads;
        }
        foreach (DB::table('tiktok1_removed_columns')->get(['category_hash', 'name_key']) as $removed) {
            unset($heads['byCat'][(string) $removed->category_hash][(string) $removed->name_key]);
            unset($heads['sources'][(string) $removed->category_hash][(string) $removed->name_key]);
        }

        return $heads;
    }

    /** @var array{paths: array<string, string>, ids: array<string, string>}|null */
    private ?array $mirrorMemo = null;

    /** The category each SKU has on the TikTok 1 page: TikTok 2 shows the same category tabs as TikTok 1. */
    private function tiktok1Categories(iterable $listing = []): array
    {
        if ($this->mirrorMemo === null || $listing !== []) {
            try {
                $this->mirrorMemo = app(TikTok1DataController::class)->mirrorCategories($listing);
            } catch (\Throwable $e) {
                Log::warning('TikTok 2 item data: could not read the TikTok 1 categories', ['error' => $e->getMessage()]);
                $this->mirrorMemo = ['paths' => [], 'ids' => []];
            }
        }

        return $this->mirrorMemo;
    }

    protected function categoriesBySku(iterable $listing): array
    {
        return array_replace(parent::categoriesBySku($listing), $this->tiktok1Categories($listing)['paths']);
    }

    protected function pulledSpecificsBySku(): array
    {
        $out = parent::pulledSpecificsBySku();
        $mirror = $this->tiktok1Categories();
        foreach ($out as $key => $pulled) {
            $path = $mirror['paths'][$key] ?? '';
            if ($path === '') {
                continue;
            }
            $out[$key]['category_path'] = $path;
            if (($mirror['ids'][$key] ?? '') !== '') {
                $out[$key]['category_id'] = $mirror['ids'][$key];
            }
        }

        return $out;
    }

    /**
     * POST /tiktok2-item-data/sync-from-tiktok1
     * Fetches the TikTok 1 Data page into this one, for every SKU: the category and the item specifics, and the columns,
     * column groups and cell colours added on the TikTok 1 page. Only blank cells are filled; a value this page already
     * has is kept. App only, nothing is sent to TikTok. The product title, the pending edits and the product ID are never
     * copied (each shop has its own).
     */
    public function syncFromTikTok1()
    {
        try {
            return $this->runSyncFromTikTok1();
        } catch (\Throwable $e) {
            Log::error('TikTok 2 item data: fetch from TikTok 1 failed', ['error' => $e->getMessage(), 'at' => $e->getFile().':'.$e->getLine()]);

            return response()->json(['success' => false, 'message' => 'Fetch from TikTok 1 failed: '.$e->getMessage()], 500);
        }
    }

    private function runSyncFromTikTok1()
    {
        foreach (['item_specifics', 'extra_columns', 'column_sources', 'column_groups', 'cell_styles'] as $name) {
            if (! Schema::hasTable($this->t($name)) || ! Schema::hasTable('tiktok1_'.$name)) {
                return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (table tiktok1_'.$name.' / '.$this->t($name).' is missing).'], 500);
            }
        }
        @set_time_limit(600);
        $own = $this->t('item_specifics');
        $now = now();
        $stats = ['skus' => 0, 'cells' => 0, 'categories' => 0, 'columns' => 0, 'groups' => 0, 'styles' => 0];
        $blank = static fn ($v): bool => $v === null || $v === '' || $v === [] || (is_string($v) && trim($v) === '');

        DB::table('tiktok1_item_specifics')->orderBy('id')->chunkById(500, function ($chunk) use ($own, $now, $blank, &$stats) {
            $mine = DB::table($own)->whereIn('sku', $chunk->pluck('sku')->all())->get()->keyBy('sku');
            foreach ($chunk as $source) {
                $sourceSpecs = json_decode((string) $source->specifics, true);
                $sourceSpecs = is_array($sourceSpecs) ? $sourceSpecs : [];
                $row = $mine->get($source->sku);
                $specs = $row ? json_decode((string) $row->specifics, true) : [];
                $specs = is_array($specs) ? $specs : [];

                $filled = 0;
                foreach ($sourceSpecs as $name => $value) {
                    if (str_starts_with((string) $name, '__') || $blank($value)) {
                        continue;
                    }
                    $target = (string) $name;
                    foreach (array_keys($specs) as $existing) {
                        if ($this->aspectKey((string) $existing) === $this->aspectKey((string) $name)) {
                            $target = (string) $existing;
                            break;
                        }
                    }
                    if (! array_key_exists($target, $specs) || $blank($specs[$target])) {
                        $specs[$target] = $value;
                        $filled++;
                    }
                }

                $payload = ['updated_at' => $now];
                $setCategory = ! $blank($source->category_id) && (! $row || $blank($row->category_id));
                if ($setCategory) {
                    $payload['category_id'] = $source->category_id;
                    $payload['category_path'] = $source->category_path;
                    $stats['categories']++;
                } elseif ($row && $blank($row->category_path) && ! $blank($source->category_path)) {
                    $payload['category_path'] = $source->category_path;
                }
                if ($filled > 0 || $setCategory || ! $row) {
                    $payload['specifics'] = json_encode($specs, JSON_UNESCAPED_UNICODE);
                    if ($row) {
                        DB::table($own)->where('id', $row->id)->update($payload);
                    } else {
                        DB::table($own)->insert($payload + [
                            'sku' => $source->sku, 'item_id' => null, 'category_id' => $source->category_id,
                            'category_path' => $source->category_path, 'pulled_at' => null, 'created_at' => $now,
                        ]);
                    }
                    $stats['cells'] += $filled;
                }
                $stats['skus']++;
            }
        });

        $copyRows = function (string $name, array $keys, string $stat) use (&$stats): void {
            $keyOf = static fn ($row): string => implode("\x1f", array_map(static fn ($k) => (string) $row->{$k}, $keys));
            $have = [];
            foreach (DB::table($this->t($name))->get($keys) as $existing) {
                $have[$keyOf($existing)] = true;
            }
            $batch = [];
            foreach (DB::table('tiktok1_'.$name)->get() as $source) {
                if (isset($have[$keyOf($source)])) {
                    continue;
                }
                $payload = (array) $source;
                unset($payload['id']);
                $batch[] = $payload;
                $stats[$stat]++;
                if (count($batch) >= 500) {
                    DB::table($this->t($name))->insert($batch);
                    $batch = [];
                }
            }
            if ($batch !== []) {
                DB::table($this->t($name))->insert($batch);
            }
        };
        $copyRows('extra_columns', ['category_hash', 'name_key'], 'columns');
        $copyRows('column_sources', ['category_hash', 'column_key'], 'columns');
        $copyRows('column_groups', ['name'], 'groups');
        $copyRows('cell_styles', ['sku', 'field'], 'styles');
        Cache::forget($this->cacheKey('column_options'));

        Log::info('TikTok 2 item data: fetched from TikTok 1', $stats + ['user_id' => request()->user()?->id]);

        return response()->json(['success' => true] + $stats);
    }
}
