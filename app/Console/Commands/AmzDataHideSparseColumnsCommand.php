<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\Amz1DataController;
use App\Services\MarketplaceManager\Amz1DataService;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Amz Data: a product type tab shows the union of the columns of its SKUs, so a few SKUs pulled from Amazon with dozens of
 * attributes the rest of the tab never had add those columns, blank, to every row (Missing specifics 1,314 -> 9,743).
 * This hides such columns the same way "Delete column" does: it records them in amz1_removed_columns for the tab. Stored
 * values are not touched, and a column comes back when it is added again with Add column. Dry run unless --apply.
 */
class AmzDataHideSparseColumnsCommand extends Command
{
    protected $signature = 'amz-data:hide-sparse-columns {--max-share=0.1 : hide columns that fewer than this share of the tab rows have} {--min-rows=20 : only tabs with at least this many rows} {--apply : write the changes (default is a dry run)}';

    protected $description = 'Amz Data: hide the columns only a few SKUs of a product type tab have (dry run unless --apply)';

    public function handle(): int
    {
        if (! Schema::hasTable(Amz1DataService::REMOVED_TABLE)) {
            $this->error('The Amz Data tables do not exist yet.');

            return 1;
        }
        $maxShare = max(0.0, min(0.9, (float) $this->option('max-share')));
        $minRows = max(1, (int) $this->option('min-rows'));
        $apply = (bool) $this->option('apply');

        $json = app(Amz1DataController::class)->rows(Request::create('/amz-data/rows', 'GET'))->getData(true);
        $rows = is_array($json['data'] ?? null) ? $json['data'] : [];
        if ($rows === []) {
            $this->error('The page returned no rows.');

            return 1;
        }

        $aspectKey = static fn (string $name): string => strtolower(preg_replace('/[^a-z0-9]+/i', '', $name) ?? $name);
        $byCategory = [];
        foreach ($rows as $row) {
            $byCategory[trim((string) ($row['category'] ?? ''))][] = $row;
        }

        $total = 0;
        foreach ($byCategory as $category => $tabRows) {
            if ($category === '' || count($tabRows) < $minRows) {
                continue;
            }
            $count = [];
            $names = [];
            foreach ($tabRows as $row) {
                foreach (is_array($row['specifics'] ?? null) ? $row['specifics'] : [] as $name => $value) {
                    $key = $aspectKey((string) $name);
                    if ($key === '' || $key === 'sku' || str_starts_with((string) $name, '__')) {
                        continue;
                    }
                    $count[$key] = ($count[$key] ?? 0) + 1;
                    $names[$key] ??= (string) $name;
                }
            }
            $sparse = [];
            foreach ($count as $key => $n) {
                if ($n / count($tabRows) < $maxShare) {
                    $sparse[$key] = $names[$key];
                }
            }
            if ($sparse === []) {
                continue;
            }
            $this->line($category.': '.count($tabRows).' rows, '.count($count).' columns, hiding '.count($sparse).': '.implode(', ', array_slice(array_values($sparse), 0, 8)).(count($sparse) > 8 ? ', ...' : ''));
            $total += count($sparse);

            if ($apply) {
                $hash = sha1(strtolower($category));
                foreach ($sparse as $key => $name) {
                    $exists = DB::table(Amz1DataService::REMOVED_TABLE)->where('category_hash', $hash)->where('name_key', $key)->exists();
                    if (! $exists) {
                        DB::table(Amz1DataService::REMOVED_TABLE)->insert([
                            'category_hash' => $hash,
                            'category' => mb_substr($category, 0, 500),
                            'name' => $name,
                            'name_key' => $key,
                            'removed_by' => null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }

        $this->info(($apply ? 'Hidden: ' : 'Would hide: ').$total.' column(s).'.($apply ? '' : ' Run again with --apply to do it.'));

        return 0;
    }
}
