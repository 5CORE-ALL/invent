<?php

namespace App\Console\Commands;

use App\Services\Ebay2ApiService;
use App\Services\EbayApiService;
use App\Services\EbayThreeApiService;
use App\Support\Marketplace\EbaySkuSales;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Explains why the L30 / L90 / All sales of one SKU on /listing-ebay* differ from eBay: shows what we stored, what the
 * metrics table holds, and every eBay order line that could belong to the SKU (same label, same item id or similar label).
 */
class EbaySkuSalesCheck extends Command
{
    protected $signature = 'ebay:sku-sales-check {sku : e.g. "CS 05 2W WoG 2PAIR"} {--account=1 : 1, 2 or 3} {--months=24}';

    protected $description = 'Compare the stored eBay sales of one SKU with the eBay orders';

    public function handle(): int
    {
        @set_time_limit(0);
        $sku = trim((string) $this->argument('sku'));
        $account = (int) $this->option('account');
        $key = EbaySkuSales::key($sku);
        $squash = static fn (string $s): string => preg_replace('/[^A-Z0-9]/', '', strtoupper($s)) ?? '';

        $this->info('--- Stored sales ('.EbaySkuSales::table($account).')');
        $row = Schema::hasTable(EbaySkuSales::table($account))
            ? DB::table(EbaySkuSales::table($account))->where('sku_key', $key)->first()
            : null;
        $this->line($row ? json_encode($row) : 'No row for this SKU key "'.$key.'".');

        $metricsTable = match ($account) {
            2 => 'ebay_2_metrics',
            3 => 'ebay_3_metrics',
            default => 'ebay_metrics',
        };
        $this->info('--- '.$metricsTable);
        $itemIds = [];
        foreach (DB::table($metricsTable)->whereRaw('LOWER(TRIM(sku)) = ?', [mb_strtolower($sku)])->get() as $m) {
            $this->line(json_encode([
                'sku' => $m->sku, 'item_id' => $m->item_id ?? null, 'ebay_l30' => $m->ebay_l30 ?? null,
                'listing_status' => $m->listing_status ?? null, 'quantity_sold' => $m->quantity_sold ?? null,
            ]));
            if (! empty($m->item_id)) {
                $itemIds[] = trim((string) $m->item_id);
            }
        }
        if ($itemIds === []) {
            $this->warn('No metrics row with an item id for this SKU.');
        }

        $service = match ($account) {
            2 => app(Ebay2ApiService::class),
            3 => app(EbayThreeApiService::class),
            default => app(EbayApiService::class),
        };
        $token = $service->generateBearerToken();
        if (! $token) {
            $this->error('No eBay token.');

            return self::FAILURE;
        }

        $this->info('--- eBay order lines (same SKU, same item id, or similar label)');
        $now = Carbon::now('UTC');
        $oldest = $now->copy()->subMonths(max(3, min(36, (int) $this->option('months'))));
        $cut30 = $now->copy()->subDays(30);
        $cut90 = $now->copy()->subDays(90);
        $windowEnd = $now->copy();
        $tot = ['l30' => 0, 'l90' => 0, 'all' => 0];
        $labels = [];
        while ($windowEnd->greaterThan($oldest)) {
            $start = $windowEnd->copy()->subDays(30);
            if ($start->lessThan($oldest)) {
                $start = $oldest->copy();
            }
            $url = 'https://api.ebay.com/sell/fulfillment/v1/order?filter=creationdate:['.$start->format('Y-m-d\TH:i:s.000\Z').'..'.$windowEnd->format('Y-m-d\TH:i:s.000\Z').']&limit=200';
            do {
                $r = Http::withToken($token)->timeout(60)->get($url);
                if ($r->failed()) {
                    $this->warn('window failed: '.mb_substr($r->body(), 0, 160));
                    break 2;
                }
                foreach ((array) ($r->json('orders') ?? []) as $order) {
                    $canceled = strtoupper((string) ($order['cancelStatus']['cancelState'] ?? '')) === 'CANCELED';
                    $at = Carbon::parse((string) ($order['creationDate'] ?? $now->toIso8601String()));
                    foreach ((array) ($order['lineItems'] ?? []) as $line) {
                        $ls = trim((string) ($line['sku'] ?? ''));
                        $iid = trim((string) ($line['legacyItemId'] ?? ''));
                        $same = EbaySkuSales::key($ls) === $key;
                        $byItem = $iid !== '' && in_array($iid, $itemIds, true);
                        $similar = $ls !== '' && $squash($ls) === $squash($sku);
                        if (! $same && ! $byItem && ! $similar) {
                            continue;
                        }
                        $qty = (int) ($line['quantity'] ?? 0);
                        $why = $same ? 'same sku' : ($byItem ? 'SAME ITEM ID, label "'.$ls.'"' : 'SIMILAR label "'.$ls.'"');
                        $this->line(sprintf('%s qty %d item %s %s%s', $at->toDateString(), $qty, $iid, $why, $canceled ? ' [CANCELED]' : ''));
                        if ($canceled) {
                            continue;
                        }
                        $labels[$ls] = true;
                        $tot['all'] += $qty;
                        $tot['l90'] += $at->greaterThanOrEqualTo($cut90) ? $qty : 0;
                        $tot['l30'] += $at->greaterThanOrEqualTo($cut30) ? $qty : 0;
                    }
                }
                $url = $r->json('next');
            } while ($url);
            $windowEnd = $start->copy();
        }

        $this->info('--- Totals from the orders eBay returned: L30 '.$tot['l30'].' | L90 '.$tot['l90'].' | all '.$tot['all']);
        $this->line('Oldest order date read: '.$oldest->toDateString().' (eBay\'s "Sold quantity" is lifetime, so sales older than this are not in the orders).');

        return self::SUCCESS;
    }
}
