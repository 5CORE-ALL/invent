<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\TikTok1DataController;
use App\Http\Controllers\MarketPlace\TikTok2DataController;
use App\Http\Controllers\MarketPlace\Temu1DataController;
use App\Http\Controllers\MarketPlace\Temu2DataController;
use App\Http\Controllers\MarketPlace\Temu3DataController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

/**
 * Diagnostic: counts "Missing specifics" the way the Item Data page does, for a main page and a page that mirrors it,
 * and lists the cells that are blank on the mirror but filled (or absent) on the main page. Read only.
 *
 *   php artisan item-data:compare temu1 temu2
 */
class ItemDataCompareCommand extends Command
{
    protected $signature = 'item-data:compare {main=temu1} {mirror=temu2} {--limit=25}';

    protected $description = 'Compare Missing specifics of an Item Data page with the page that mirrors it (read only)';

    private const MAP = [
        'temu1' => Temu1DataController::class, 'temu2' => Temu2DataController::class, 'temu3' => Temu3DataController::class,
        'tiktok1' => TikTok1DataController::class, 'tiktok2' => TikTok2DataController::class,
    ];

    public function handle(): int
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(0);
        $a = $this->load((string) $this->argument('main'));
        $b = $this->load((string) $this->argument('mirror'));
        if ($a === null || $b === null) {
            return 1;
        }
        $ta = $this->tabs($a);
        $tb = $this->tabs($b);
        $this->line('Rows: '.$this->argument('main').' '.count($a).' | '.$this->argument('mirror').' '.count($b));
        $this->line('Missing specifics: '.$this->argument('main').' '.$ta['missing'].' ('.$ta['cells'].' cells) | '.$this->argument('mirror').' '.$tb['missing'].' ('.$tb['cells'].' cells)');
        $this->line('Category tabs: '.count($ta['cats']).' vs '.count($tb['cats']));

        $bySkuA = [];
        foreach ($a as $row) {
            $bySkuA[mb_strtolower(trim((string) $row['sku']))] = $row;
        }
        $why = ['column absent on main' => 0, 'main has a value' => 0, 'blank on both' => 0, 'sku not on main' => 0, 'category differs' => 0];
        $samples = [];
        $perCat = [];
        foreach ($b as $row) {
            $sku = mb_strtolower(trim((string) $row['sku']));
            $spec = is_array($row['specifics'] ?? null) ? $row['specifics'] : [];
            $main = $bySkuA[$sku] ?? null;
            $mainSpec = $main && is_array($main['specifics'] ?? null) ? $main['specifics'] : [];
            $mainKeys = [];
            foreach ($mainSpec as $n => $v) {
                $mainKeys[$this->key((string) $n)] = $v;
            }
            foreach ($spec as $name => $value) {
                if (str_starts_with((string) $name, '__') || $this->key((string) $name) === 'sku' || ! $this->blank($value)) {
                    continue;
                }
                $k = $this->key((string) $name);
                if ($main === null) {
                    $reason = 'sku not on main';
                } elseif (trim((string) $main['category']) !== trim((string) $row['category'])) {
                    $reason = 'category differs';
                } elseif (! array_key_exists($k, $mainKeys)) {
                    $reason = 'column absent on main';
                } elseif (! $this->blank($mainKeys[$k])) {
                    $reason = 'main has a value';
                } else {
                    $reason = 'blank on both';
                }
                $why[$reason]++;
                $perCat[$row['category']][$reason] = ($perCat[$row['category']][$reason] ?? 0) + 1;
                if (count($samples[$reason] ?? []) < (int) $this->option('limit')) {
                    $samples[$reason][] = [$row['sku'], (string) $row['category'], (string) $name, $main ? (string) ($mainKeys[$k] ?? '(no column)') : '(no row)'];
                }
            }
        }
        $this->newLine();
        $this->info('Blank cells on '.$this->argument('mirror').' by reason (all columns, all rows):');
        foreach ($why as $reason => $n) {
            $this->line(sprintf('  %-24s %d', $reason, $n));
        }
        foreach ($samples as $reason => $list) {
            $this->newLine();
            $this->info('Examples - '.$reason.' (sku | mirror category | column | main value):');
            foreach ($list as $s) {
                $this->line('  '.implode(' | ', $s));
            }
        }
        $this->newLine();
        $this->info('Per mirror category (top 15 by blank cells):');
        uasort($perCat, static fn ($x, $y) => array_sum($y) <=> array_sum($x));
        foreach (array_slice($perCat, 0, 15, true) as $cat => $reasons) {
            $this->line('  '.($cat ?: '(no category)').'  '.json_encode($reasons));
        }

        return 0;
    }

    /** @return list<array<string, mixed>>|null */
    private function load(string $name): ?array
    {
        $class = self::MAP[$name] ?? null;
        if ($class === null) {
            $this->error('Unknown page "'.$name.'". Use one of: '.implode(', ', array_keys(self::MAP)));

            return null;
        }
        $response = app($class)->rows(Request::create('/', 'GET'));
        $json = json_decode((string) $response->getContent(), true);
        if (! is_array($json) || ! isset($json['data'])) {
            $this->error($name.': rows() failed: '.substr((string) $response->getContent(), 0, 300));

            return null;
        }

        return $json['data'];
    }

    private function key(string $name): string
    {
        return mb_strtolower(preg_replace('/[^a-z0-9]+/i', '', preg_replace('/\([^)]*\)/', '', $name)) ?? '');
    }

    private function blank($v): bool
    {
        return $v === null || $v === '' || $v === [] || $v === '—' || (is_string($v) && trim($v) === '');
    }

    /** Missing specifics the way the page counts them: per category tab, every spec column of the tab, every row of the tab. */
    private function tabs(array $rows): array
    {
        $byCat = [];
        foreach ($rows as $row) {
            $byCat[(string) ($row['category'] ?? '')][] = $row;
        }
        $missing = 0;
        $cells = 0;
        $cats = [];
        foreach ($byCat as $cat => $list) {
            $cols = [];
            foreach ($list as $row) {
                foreach (is_array($row['specifics'] ?? null) ? $row['specifics'] : [] as $n => $v) {
                    if (! str_starts_with((string) $n, '__') && $this->key((string) $n) !== 'sku' && $this->key((string) $n) !== '') {
                        $cols[$this->key((string) $n)] = true;
                    }
                }
            }
            $m = 0;
            foreach ($list as $row) {
                $have = [];
                foreach (is_array($row['specifics'] ?? null) ? $row['specifics'] : [] as $n => $v) {
                    $k = $this->key((string) $n);
                    $have[$k] = ($have[$k] ?? true) && $this->blank($v);
                }
                foreach (array_keys($cols) as $c) {
                    $cells++;
                    if (! array_key_exists($c, $have) || $have[$c]) {
                        $m++;
                    }
                }
            }
            $missing += $m;
            $cats[$cat] = $m;
        }

        return ['missing' => $missing, 'cells' => $cells, 'cats' => $cats];
    }
}
