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
    protected $signature = 'shein:listed-audit {--listed : Also print every SKU counted as Listed} {--verify=0 : Ask Shein live about this many Missing L SKUs that have a saved code and INV above 0 (read-only)}';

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
