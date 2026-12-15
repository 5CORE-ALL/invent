<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\TikTok1DataController;
use App\Http\Controllers\MarketPlace\TikTok2DataController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TikTok 2 Data must have the same column heads as TikTok 1 Data. Lists (default) or deletes (--apply) every head of a
 * category that TikTok 2 has and TikTok 1 does not: the stored item-specific values, the hand-added columns and the
 * Source Data columns of TikTok 2. App only: nothing is changed on TikTok, TikTok 1 is never touched.
 */
class TikTok2PruneHeads extends Command
{
    protected $signature = 'tiktok2:prune-heads {--apply : Delete the extra heads (without it only the list is shown)} {--show=40 : How many extra heads to list per kind}';

    protected $description = 'TikTok 2 Data: find (and with --apply delete) column heads TikTok 1 Data does not have';

    /** Columns every page creates itself (SKU autofill), so they are never an "extra". */
    private const KEEP = ['mpn', 'model', 'upc', 'sku'];

    private static function key(string $name): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/i', '', $name) ?? $name);
    }

    private static function skuKey(string $sku): string
    {
        return strtoupper(trim(str_replace("\u{00a0}", ' ', $sku)));
    }

    private static function hash(string $category): string
    {
        return sha1(strtolower(trim($category)));
    }

    /** @return list<array<string, mixed>> */
    private function rowsOf(object $controller): array
    {
        $json = $controller->rows(Request::create('/', 'GET'))->getData(true);
        if (($json['status'] ?? 500) !== 200) {
            $this->error((string) ($json['message'] ?? 'Could not read the rows.'));

            return [];
        }

        return (array) ($json['data'] ?? []);
    }

    public function handle(): int
    {
        @ini_set('memory_limit', '2G');
        @set_time_limit(0);
        foreach (['item_specifics', 'extra_columns', 'column_sources'] as $name) {
            if (! Schema::hasTable('tiktok2_'.$name)) {
                $this->error('Table tiktok2_'.$name.' is missing. Run php artisan migrate first.');

                return self::FAILURE;
            }
        }
        $apply = (bool) $this->option('apply');
        $show = max(1, (int) $this->option('show'));

        // 1. The heads TikTok 1 shows, per category.
        $this->line('Reading TikTok 1 ...');
        $heads = [];
        foreach ($this->rowsOf(app(TikTok1DataController::class)) as $row) {
            $category = trim((string) ($row['category'] ?? ''));
            if ($category === '' || ! is_array($row['specifics'] ?? null)) {
                continue;
            }
            foreach (array_keys($row['specifics']) as $name) {
                if (! str_starts_with((string) $name, '__') && self::key((string) $name) !== '') {
                    $heads[$category][self::key((string) $name)] = (string) $name;
                }
            }
        }
        if ($heads === []) {
            $this->error('TikTok 1 gave no columns, nothing to compare with. Nothing was changed.');

            return self::FAILURE;
        }
        $this->line(count($heads).' TikTok 1 categories, '.array_sum(array_map('count', $heads)).' heads.');

        // 2. The category of every TikTok 2 SKU (the same as TikTok 1) and the heads TikTok 2 shows now.
        $this->line('Reading TikTok 2 ...');
        $categoryOf = [];
        $hashToCategory = [];
        $shownExtra = [];
        foreach ($this->rowsOf(app(TikTok2DataController::class)) as $row) {
            $category = trim((string) ($row['category'] ?? ''));
            $categoryOf[self::skuKey((string) ($row['sku'] ?? ''))] = $category;
            if ($category === '') {
                continue;
            }
            $hashToCategory[self::hash($category)] = $category;
            foreach (array_keys(is_array($row['specifics'] ?? null) ? $row['specifics'] : []) as $name) {
                $k = self::key((string) $name);
                if ($k !== '' && ! str_starts_with((string) $name, '__') && ! isset($heads[$category][$k]) && ! in_array($k, self::KEEP, true)) {
                    $shownExtra[$category][$k] = (string) $name;
                }
            }
        }

        $report = ['stored' => [], 'extra_columns' => [], 'column_sources' => []];
        $counts = ['stored' => 0, 'extra_columns' => 0, 'column_sources' => 0];

        // 3. Stored item-specific values of TikTok 2.
        foreach (DB::table('tiktok2_item_specifics')->select(['id', 'sku', 'specifics'])->orderBy('id')->cursor() as $row) {
            $category = $categoryOf[self::skuKey((string) $row->sku)] ?? '';
            if ($category === '' || ! isset($heads[$category])) {
                continue;
            }
            $decoded = json_decode((string) $row->specifics, true);
            if (! is_array($decoded)) {
                continue;
            }
            $drop = [];
            foreach (array_keys($decoded) as $name) {
                $k = self::key((string) $name);
                if (str_starts_with((string) $name, '__') || $k === '' || isset($heads[$category][$k]) || in_array($k, self::KEEP, true)) {
                    continue;
                }
                $drop[] = $name;
                $report['stored'][$category][$k] = (string) $name;
            }
            if ($drop === []) {
                continue;
            }
            $counts['stored'] += count($drop);
            if ($apply) {
                foreach ($drop as $name) {
                    unset($decoded[$name]);
                }
                DB::table('tiktok2_item_specifics')->where('id', $row->id)->update([
                    'specifics' => json_encode($decoded, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
            }
        }

        // 4. Columns added by hand to a TikTok 2 category tab, and its Source Data columns.
        foreach (['extra_columns' => 'name_key', 'column_sources' => 'column_key'] as $table => $keyColumn) {
            foreach (DB::table('tiktok2_'.$table)->get() as $row) {
                $category = $hashToCategory[(string) $row->category_hash] ?? '';
                if ($category === '' || ! isset($heads[$category])) {
                    continue;
                }
                $k = (string) $row->{$keyColumn};
                if (isset($heads[$category][$k]) || in_array($k, self::KEEP, true)) {
                    continue;
                }
                $report[$table][$category][$k] = (string) ($row->name ?? $row->column_name ?? $k);
                $counts[$table]++;
                if ($apply) {
                    DB::table('tiktok2_'.$table)->where('id', $row->id)->delete();
                }
            }
        }
        if ($apply) {
            Cache::forget('tiktok2data.column_options');
        }

        // 5. Report.
        $labels = ['stored' => 'Stored item-specific values', 'extra_columns' => 'Hand-added columns', 'column_sources' => 'Source Data columns'];
        foreach ($report as $kind => $byCategory) {
            $this->info($labels[$kind].': '.$counts[$kind].' extra'.($apply ? ' (deleted)' : ''));
            $listed = 0;
            foreach ($byCategory as $category => $names) {
                if ($listed++ >= $show) {
                    $this->line('  ... '.(count($byCategory) - $show).' more categories');
                    break;
                }
                $this->line('  '.$category.': '.implode(', ', array_slice(array_values($names), 0, 12)).(count($names) > 12 ? ' ... (+'.(count($names) - 12).')' : ''));
            }
        }
        $shown = array_sum(array_map('count', $shownExtra));
        $this->info('Heads TikTok 2 shows that TikTok 1 does not: '.$shown.($apply ? ' (before the delete)' : ''));
        foreach (array_slice($shownExtra, 0, $show, true) as $category => $names) {
            $this->line('  '.$category.': '.implode(', ', array_slice(array_values($names), 0, 12)));
        }
        if (! $apply) {
            $this->warn('Nothing was deleted. Run it again with --apply to delete the extras listed above.');
        }

        return self::SUCCESS;
    }
}
