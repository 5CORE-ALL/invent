<?php

namespace App\Console\Commands;

use App\Models\SheinMetric;
use App\Services\SheinApiService;
use App\Support\Marketplace\AutomatedListingPage;
use Illuminate\Console\Command;

/**
 * Read-only: shows what /listing-shein counts as Missing L / Listed and why, so it can be checked against the
 * Seller Hub "Export Products" file.
 *
 *   php artisan shein:listed-audit            (Missing L SKUs + cache state)
 *   php artisan shein:listed-audit --listed   (also print every Listed SKU with its saved code)
 */
class SheinListedAuditCommand extends Command
{
    protected $signature = 'shein:listed-audit {--listed : Also print every SKU counted as Listed} {--match : Read the Shein product list now (same as shein:fetch sync) and say, for each Missing L SKU with INV above 0, which Shein product carries that SKU} {--verify=0 : Ask Shein live about this many Missing L SKUs that have a saved code and INV above 0 (read-only)}';

    protected $description = 'Explain which SKUs /listing-shein counts as Missing L / Listed (read-only)';

    public function handle(): int
    {
        $names = SheinApiService::knownSkcNames();
        $codes = SheinApiService::knownSkuCodes();
        $this->line('Shein product-list cache: SKC names '.($names === null ? 'NOT cached (nothing is dropped)' : count($names)).', skuCodes '.($codes === null ? 'NOT cached (nothing is dropped)' : count($codes)));

        try {
            $this->line('shein_metrics: '.SheinMetric::query()->count().' rows, last written '.(SheinMetric::query()->max('updated_at') ?? 'never').' (server time now '.now()->toDateTimeString().')');
        } catch (\Throwable $e) {
            $this->line('shein_metrics: unreadable ('.$e->getMessage().')');
        }

        $norm = static fn (string $s): string => strtolower((string) preg_replace('/[^a-z0-9]/i', '', $s));
        $onShein = null;
        if ($this->option('match')) {
            $this->line('Reading Shein product list (this saves it like shein:fetch sync) ...');
            $onShein = [];
            $nItems = 0;
            foreach ((array) app(SheinApiService::class)->listAllProducts() as $p) {
                if (! is_array($p)) {
                    continue;
                }
                $nItems++;
                foreach ([(string) ($p['sku'] ?? ''), (string) ($p['seller_sku'] ?? ''), (string) ($p['product_number'] ?? '')] as $key) {
                    if ($norm($key) !== '') {
                        $onShein[$norm($key)] ??= $p;
                    }
                }
            }
            $this->line('Shein returned '.$nItems.' products/SKUs.');
        }

        $rows = AutomatedListingPage::rows('shein', false, false);
        $metrics = [];
        foreach (SheinMetric::query()->whereNotNull('sku')->get(['sku', 'shein_sku_code', 'status']) as $m) {
            $metrics[mb_strtolower(trim((string) $m->sku))] = $m;
        }

        $missing = [];
        $listed = [];
        $verifyLeft = max(0, (int) $this->option('verify'));
        $api = $verifyLeft > 0 ? app(SheinApiService::class) : null;
        foreach ($rows as $item) {
            $sku = trim((string) ($item->sku ?? ''));
            if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                continue;
            }
            if (($item->nr_req ?? 'REQ') === 'NR' || ! empty($item->page_created)) {
                continue;
            }
            $m = $metrics[mb_strtolower($sku)] ?? null;
            $code = trim((string) ($m->shein_sku_code ?? ''));
            $status = trim((string) ($m->status ?? ''));
            $line = $sku."\t".'INV '.(int) ($item->INV ?? 0)."\tcode=".($code !== '' ? $code : '-')."\tstatus=".($status !== '' ? $status : '-');
            if ((string) ($item->listed ?? '') === 'Listed') {
                $listed[] = $line;
            } else {
                if ($onShein !== null && (int) ($item->INV ?? 0) > 0) {
                    $hit = $onShein[$norm($sku)] ?? null;
                    $line .= $hit === null
                        ? "\tNOT on Shein under this SKU"
                        : "\tON SHEIN: code=".($hit['shein_sku_code'] ?? '?').' status='.(SheinApiService::shelfStatusFromItem((array) ($hit['raw_data'] ?? [])) ?? ($hit['status'] ?? '?')).' | Shein sku="'.($hit['sku'] ?? '').'" seller_sku="'.($hit['seller_sku'] ?? '').'" matched_by='.($hit['sku_source'] ?? '?');
                }
                if ($verifyLeft > 0 && $code !== '' && (int) ($item->INV ?? 0) > 0) {
                    $verifyLeft--;
                    $state = $api->getSkuCodeState($code);
                    $line .= "\tSHEIN NOW: ".$state['state'].' ('.$state['message'].')';
                    usleep(400000);
                }
                $missing[] = $line;
            }
        }

        $this->line('Missing L: '.count($missing).'   Listed: '.count($listed));
        $this->line('--- MISSING L ---');
        foreach ($missing as $l) {
            $this->line($l);
        }
        if ($this->option('listed')) {
            $this->line('--- LISTED ---');
            foreach ($listed as $l) {
                $this->line($l);
            }
        }

        return self::SUCCESS;
    }
}
