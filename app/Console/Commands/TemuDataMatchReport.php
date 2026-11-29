<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\Temu1DataController;
use App\Http\Controllers\MarketPlace\Temu2DataController;
use App\Http\Controllers\MarketPlace\Temu3DataController;
use App\Http\Controllers\MarketPlace\TikTok1DataController;
use App\Http\Controllers\MarketPlace\TikTok2DataController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Temu Data pages: how well the item-specific columns match what Amz Data / eBay 1 Data hold.
 * Lists the Temu fields that stay blank on most SKUs, and the eBay 1 field names no Temu column took, so a field
 * that should match but has another name can be added to the alias list. Read only.
 */
class TemuDataMatchReport extends Command
{
    protected $signature = 'temu-data:match-report {--shop=temu1 : temu1, temu2, temu3, tiktok1 or tiktok2} {--top=40 : Lines per list}';

    protected $description = 'Temu Data: which Temu fields are filled from eBay 1 Data / Amz Data, and which stay blank';

    public function handle(): int
    {
        $shop = strtolower(trim((string) $this->option('shop')));
        $class = ['temu1' => Temu1DataController::class, 'temu' => Temu1DataController::class, 'temu2' => Temu2DataController::class, 'temu3' => Temu3DataController::class, 'tiktok1' => TikTok1DataController::class, 'tiktok' => TikTok1DataController::class, 'tiktok2' => TikTok2DataController::class][$shop] ?? null;
        if ($class === null) {
            $this->error('Unknown shop (use temu1, temu2, temu3, tiktok1 or tiktok2).');

            return self::FAILURE;
        }
        $site = str_starts_with($shop, 'tiktok') ? 'TikTok' : 'Temu';
        $top = max(5, (int) $this->option('top'));
        $data = app($class)->rows(Request::create('/rows', 'GET'))->getData(true)['data'] ?? [];

        $blank = $filled = [];
        $skus = 0;
        foreach ($data as $row) {
            $specifics = $row['specifics'] ?? [];
            if (! is_array($specifics) || $specifics === []) {
                continue;
            }
            $skus++;
            foreach ($specifics as $name => $value) {
                $name = (string) $name;
                if ($name === '' || str_starts_with($name, '__')) {
                    continue;
                }
                $has = is_scalar($value) && trim((string) $value) !== '';
                if ($has) {
                    $filled[$name] = ($filled[$name] ?? 0) + 1;
                } else {
                    $blank[$name] = ($blank[$name] ?? 0) + 1;
                }
            }
        }
        $this->info($shop.': '.count($data).' rows, '.$skus.' with item-specific columns');

        arsort($blank);
        $this->line("\n".$site." fields still blank (SKUs blank / SKUs filled):");
        foreach (array_slice($blank, 0, $top, true) as $name => $n) {
            $this->line(sprintf('  %-40s %5d / %d', mb_substr($name, 0, 40), $n, $filled[$name] ?? 0));
        }

        // eBay 1 / Amz field names with values, by how many SKUs hold them: the ones missing from the Temu columns.
        $temuNames = array_change_key_case(array_merge($blank, $filled), CASE_LOWER);
        foreach (['ebay1_item_specifics' => 'eBay 1 Data', 'amz1_item_specifics' => 'Amz Data'] as $table => $label) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $count = [];
            foreach (DB::table($table)->select('specifics')->get() as $r) {
                foreach ((array) json_decode((string) $r->specifics, true) as $name => $value) {
                    $name = (string) $name;
                    if ($name === '' || str_starts_with($name, '__') || ! is_scalar($value) || in_array(strtolower(trim((string) $value)), ['', 'does not apply'], true)) {
                        continue;
                    }
                    if (! isset($temuNames[strtolower($name)])) {
                        $count[$name] = ($count[$name] ?? 0) + 1;
                    }
                }
            }
            arsort($count);
            $this->line("\n".$label.' fields with a value and no '.$site.' column of the same name (SKUs):');
            foreach (array_slice($count, 0, $top, true) as $name => $n) {
                $this->line(sprintf('  %-40s %5d', mb_substr($name, 0, 40), $n));
            }
        }

        return self::SUCCESS;
    }
}
