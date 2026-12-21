<?php

namespace App\Http\Controllers\MarketPlace\Concerns;

use App\Http\Controllers\MarketPlace\Temu1DataController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Temu 2 and Temu 3 Data show exactly what Temu 1 Data shows: the same category tabs, the same column heads (item
 * specifics), column groups and Source Data columns, and every blank cell takes the value Temu 1 has for the SKU, so
 * "Missing specifics" is the same figure on the three pages. A value of the shop itself is never replaced. App only:
 * nothing is sent to Temu. Same wiring TikTok 2 has for TikTok 1 (heads_from + From TikTok 1).
 *
 * The host class extends Temu1DataController (t(), aspectKey(), cacheKey(), cfg() ...).
 */
trait MirrorsTemu1Data
{
    /** The cfg() entries that make a Temu shop page follow Temu 1. */
    protected function temu1MirrorCfg(): array
    {
        return [
            // "From Temu 1" button: fetches the Temu 1 Data page into this one.
            'copy_from' => ['label' => 'Temu 1', 'path' => '/sync-from-temu1'],
            // Same column heads, groups and Source Data columns as Temu 1; a blank cell takes the Temu 1 value.
            'heads_from' => 'temu1',
        ];
    }

    protected function mirrorsHeadsExactly(): bool
    {
        return true;
    }

    /**
     * GET /temu2-item-data/rows  (and temu3)
     * The rows of this shop, but the item specifics of every SKU are the ones Temu 1 shows for it: the same columns in the
     * same tab, the same values. A value only this shop has for a column Temu 1 leaves blank is kept. Titles, prices,
     * listing state, goods ID and the pending edits stay the shop's own. Nothing to load from Temu either: the attribute
     * lists are Temu 1's.
     */
    public function rows(\Illuminate\Http\Request $request)
    {
        $own = parent::rows($request);
        try {
            $ownJson = $own->getData(true);
            if (! is_array($ownJson) || ! isset($ownJson['data']) || ! is_array($ownJson['data'])) {
                return $own;
            }
            $mainJson = app(Temu1DataController::class)->rows($request)->getData(true);
            if (! is_array($mainJson) || ! isset($mainJson['data']) || ! is_array($mainJson['data'])) {
                return $own;
            }
            $main = [];
            foreach ($mainJson['data'] as $row) {
                $main[mb_strtolower(trim((string) ($row['sku'] ?? '')))] = $row;
            }
            $blank = static fn ($v): bool => $v === null || $v === '' || $v === [] || (is_string($v) && trim($v) === '');
            foreach ($ownJson['data'] as $i => $row) {
                $source = $main[mb_strtolower(trim((string) ($row['sku'] ?? '')))] ?? null;
                if ($source === null) {
                    continue;
                }
                $mine = [];
                foreach (is_array($row['specifics'] ?? null) ? $row['specifics'] : [] as $name => $value) {
                    if (! $blank($value)) {
                        $mine[$this->aspectKey((string) $name)] = $value;
                    }
                }
                $specifics = is_array($source['specifics'] ?? null) ? $source['specifics'] : [];
                foreach ($specifics as $name => $value) {
                    $key = $this->aspectKey((string) $name);
                    if ($blank($value) && isset($mine[$key])) {
                        $specifics[$name] = $mine[$key];
                    }
                }
                $ownJson['data'][$i]['specifics'] = $specifics;
                $ownJson['data'][$i]['category'] = (string) ($source['category'] ?? $row['category'] ?? '');
                $ownJson['data'][$i]['push_cols'] = array_values(array_filter(
                    (array) ($row['push_cols'] ?? []),
                    static fn ($col) => array_key_exists($col, $specifics)
                ));
            }
            // Columns and values come from Temu 1, so there is no attribute list to load for this shop.
            $ownJson['temu_pending'] = [];
            $ownJson['attr_pending'] = [];
            $ownJson['cell_styles'] = (object) ($ownJson['cell_styles'] ?? []);

            return response()->json($ownJson);
        } catch (\Throwable $e) {
            Log::warning('Temu item data: could not copy the Temu 1 rows', ['error' => $e->getMessage()]);

            return $own;
        }
    }

    /**
     * No column of its own: the eBay rule that always keeps MPN / Model / UPC when a SKU has them stored would show a UPC
     * column on the few SKUs whose own Temu pull has one, although Temu 1 has no such column (every other SKU of the tab
     * then counted as missing it). The columns are exactly the Temu 1 ones.
     */
    protected function keepsOwnColumn(string $aspectKey): bool
    {
        return false;
    }

    /**
     * The Temu 1 heads, plus the columns Temu 1 adds from Temu's attribute list of each category, without the columns
     * deleted from a Temu 1 category tab (Temu 1 hides them, but their stored values stay in its table).
     */
    protected function mainHeads(): ?array
    {
        $heads = parent::mainHeads();
        if ($heads === null) {
            return $heads;
        }
        try {
            foreach (app(Temu1DataController::class)->mirrorTemplateHeads() as $hash => $names) {
                foreach ($names as $nameKey => $name) {
                    $heads['byCat'][$hash][$nameKey] ??= $name;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Temu item data: could not read the Temu 1 attribute columns', ['error' => $e->getMessage()]);
        }
        if (! Schema::hasTable('temu1_removed_columns')) {
            return $heads;
        }
        foreach (DB::table('temu1_removed_columns')->get(['category_hash', 'name_key']) as $removed) {
            unset($heads['byCat'][(string) $removed->category_hash][(string) $removed->name_key]);
            unset($heads['sources'][(string) $removed->category_hash][(string) $removed->name_key]);
        }

        return $heads;
    }

    /** @var array{paths: array<string, string>, ids: array<string, string>}|null */
    private ?array $temu1MirrorMemo = null;

    /** The category each SKU has on the Temu 1 page: the shop shows the same category tabs as Temu 1. */
    private function temu1Categories(iterable $listing = []): array
    {
        if ($this->temu1MirrorMemo === null || $listing !== []) {
            try {
                $this->temu1MirrorMemo = app(Temu1DataController::class)->mirrorCategories($listing);
            } catch (\Throwable $e) {
                Log::warning('Temu item data: could not read the Temu 1 categories', ['error' => $e->getMessage()]);
                $this->temu1MirrorMemo = ['paths' => [], 'ids' => []];
            }
        }

        return $this->temu1MirrorMemo;
    }

    protected function categoriesBySku(iterable $listing): array
    {
        return array_replace(parent::categoriesBySku($listing), $this->temu1Categories($listing)['paths']);
    }

    protected function pulledSpecificsBySku(): array
    {
        $out = parent::pulledSpecificsBySku();
        $mirror = $this->temu1Categories();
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
     * POST /temu2-item-data/sync-from-temu1  (and temu3)
     * Fetches the Temu 1 Data page into this one, for every SKU: the category and the item specifics, and the columns,
     * column groups and cell colours added on the Temu 1 page. Only blank cells are filled; a value this page already
     * has is kept. App only, nothing is sent to Temu. The product name, the pending edits and the goods ID are never
     * copied (each shop has its own).
     */
    public function syncFromTemu1()
    {
        foreach (['item_specifics', 'extra_columns', 'column_sources', 'column_groups', 'cell_styles'] as $name) {
            if (! Schema::hasTable($this->t($name)) || ! Schema::hasTable('temu1_'.$name)) {
                return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (table temu1_'.$name.' / '.$this->t($name).' is missing).'], 500);
            }
        }
        @set_time_limit(600);
        $own = $this->t('item_specifics');
        $now = now();
        $stats = ['skus' => 0, 'cells' => 0, 'categories' => 0, 'columns' => 0, 'groups' => 0, 'styles' => 0];
        $blank = static fn ($v): bool => $v === null || $v === '' || $v === [] || (is_string($v) && trim($v) === '');

        DB::table('temu1_item_specifics')->orderBy('id')->chunkById(500, function ($chunk) use ($own, $now, $blank, &$stats) {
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
            foreach (DB::table('temu1_'.$name)->get() as $source) {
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

        Log::info($this->shopLabel().' item data: fetched from Temu 1', $stats + ['user_id' => request()->user()?->id]);

        return response()->json(['success' => true] + $stats);
    }
}
