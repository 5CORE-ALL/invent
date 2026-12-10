<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\Ebay2DataController;
use App\Http\Controllers\MarketPlace\Ebay3DataController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Diagnostic: why eBay 2 / eBay 3 Data still has "Missing specifics" while eBay 1 has none.
 * Lists the blank item-specific cells per category and column, and for sample SKUs says whether eBay 1 holds a value.
 */
class EbayDataMissingGap extends Command
{
    protected $signature = 'ebay:missing-gap {channel=ebay2 : ebay2 or ebay3} {--top=12 : categories / columns to show} {--samples=3}';

    protected $description = 'Show which item-specific cells are still blank on eBay 2/3 Data and whether eBay 1 has a value for them';

    public function handle(): int
    {
        $channel = (string) $this->argument('channel');
        $controller = $channel === 'ebay3' ? new Ebay3DataController : new Ebay2DataController;
        $payload = $controller->rows(Request::create('/x', 'GET'))->getData(true);
        if ((int) ($payload['status'] ?? 500) !== 200) {
            $this->error((string) ($payload['message'] ?? 'rows failed'));

            return self::FAILURE;
        }

        $key = static fn (string $s): string => strtoupper(trim(str_replace("\u{00a0}", ' ', $s)));
        $aspect = static fn (string $s): string => strtolower(preg_replace('/[^a-z0-9]+/i', '', $s) ?? $s);

        $main = [];
        foreach (DB::table('ebay1_item_specifics')->select(['sku', 'category_path', 'specifics'])->get() as $r) {
            $d = json_decode((string) $r->specifics, true);
            $vals = [];
            foreach (is_array($d) ? $d : [] as $n => $v) {
                if (is_scalar($v) && trim((string) $v) !== '') {
                    $vals[$aspect((string) $n)] = trim((string) $v);
                }
            }
            $main[$key((string) $r->sku)] = ['cat' => (string) $r->category_path, 'vals' => $vals];
        }

        $isBlank = static fn ($v): bool => $v === null || (is_array($v) ? $v === [] : in_array(trim((string) $v), ['', '—'], true));

        $cats = [];
        foreach ((array) $payload['data'] as $row) {
            $sku = (string) ($row['sku'] ?? '');
            $parent = (string) ($row['parent'] ?? '');
            if ($parent !== '' && strcasecmp($sku, $parent) === 0) {
                continue;
            }
            $cat = (string) ($row['category'] ?? '');
            $cats[$cat]['rows'][] = $row;
        }

        $total = 0;
        $report = [];
        foreach ($cats as $cat => $info) {
            $cols = [];
            foreach ($info['rows'] as $row) {
                foreach (array_keys((array) ($row['specifics'] ?? [])) as $n) {
                    if (! str_starts_with((string) $n, '__') && $aspect((string) $n) !== 'sku') {
                        $cols[$aspect((string) $n)] = (string) $n;
                    }
                }
            }
            foreach ($cols as $ak => $name) {
                $blank = [];
                foreach ($info['rows'] as $row) {
                    $spec = (array) ($row['specifics'] ?? []);
                    $val = null;
                    foreach ($spec as $n => $v) {
                        if ($aspect((string) $n) === $ak && ! $isBlank($v)) {
                            $val = $v;
                            break;
                        }
                    }
                    if ($val === null) {
                        $blank[] = (string) $row['sku'];
                    }
                }
                if ($blank !== []) {
                    $total += count($blank);
                    $report[] = ['cat' => $cat, 'col' => $name, 'ak' => $ak, 'n' => count($blank), 'rows' => count($info['rows']), 'skus' => $blank];
                }
            }
        }
        usort($report, static fn ($a, $b) => $b['n'] <=> $a['n']);

        $this->info(strtoupper($channel).': about '.$total.' blank item-specific cells ('.count($report).' category/column pairs).');
        $sameStats = ['ebay1_has_value' => 0, 'ebay1_no_sku' => 0, 'ebay1_sku_but_no_value' => 0, 'ebay1_other_category' => 0];
        foreach ($report as $item) {
            foreach ($item['skus'] as $sku) {
                $m = $main[$key($sku)] ?? null;
                if ($m === null) {
                    $sameStats['ebay1_no_sku']++;
                } elseif (isset($m['vals'][$item['ak']])) {
                    $sameStats['ebay1_has_value']++;
                } elseif (strcasecmp(trim($m['cat']), trim($item['cat'])) !== 0) {
                    $sameStats['ebay1_other_category']++;
                } else {
                    $sameStats['ebay1_sku_but_no_value']++;
                }
            }
        }
        $this->line('Blank cells by reason: '.json_encode($sameStats));
        $this->line('  ebay1_no_sku = SKU has no stored eBay 1 item-specifics row; ebay1_sku_but_no_value = eBay 1 has the SKU in the same category but no value for that column;');
        $this->line('  ebay1_other_category = eBay 1 stores the SKU under another category; ebay1_has_value = should have been filled (code not live?).');

        $this->newLine();
        foreach (array_slice($report, 0, (int) $this->option('top')) as $item) {
            $this->line(sprintf('%5d/%-5d  [%s]  %s', $item['n'], $item['rows'], $item['cat'] !== '' ? $item['cat'] : '(no category)', $item['col']));
            foreach (array_slice($item['skus'], 0, (int) $this->option('samples')) as $sku) {
                $m = $main[$key($sku)] ?? null;
                $this->line('        '.$sku.' -> eBay 1: '.($m === null ? 'SKU not stored' : ('cat='.($m['cat'] !== '' ? $m['cat'] : '(none)').'; value='.($m['vals'][$item['ak']] ?? '(none)'))));
            }
        }

        return self::SUCCESS;
    }
}
