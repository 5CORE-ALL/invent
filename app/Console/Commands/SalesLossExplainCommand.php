<?php

namespace App\Console\Commands;

use App\Http\Controllers\Channels\SalesLossOrderController;
use App\Models\ShopifySku;
use App\Services\TemuShopifySalesService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only: shows, step by step, how /sales-loss-order gets GPFT / GROI / NPFT / NROI for one order.
 *
 *   php artisan sales-loss:explain PO-211-01087337605753535
 */
class SalesLossExplainCommand extends Command
{
    protected $signature = 'sales-loss:explain {order : Order number (or part of it)}';

    protected $description = 'Show the GPFT / GROI / NPFT / NROI calculation of one order on /sales-loss-order (read-only)';

    public function handle(): int
    {
        $needle = strtolower(trim((string) $this->argument('order')));
        $controller = app(SalesLossOrderController::class);
        $call = function (string $method, ...$args) use ($controller) {
            $m = new \ReflectionMethod($controller, $method);
            $m->setAccessible(true);

            return $m->invoke($controller, ...$args);
        };

        $this->line('Building the order list (30 days) ...');
        $rows = $call('collectSloRows');
        $hits = array_values(array_filter($rows, static function (array $r) use ($needle): bool {
            foreach (['order_id', 'order_number', 'order_id_api'] as $k) {
                if ($needle !== '' && str_contains(strtolower((string) ($r[$k] ?? '')), $needle)) {
                    return true;
                }
            }

            return false;
        }));
        if ($hits === []) {
            $this->error('No order matching "'.$needle.'" in the last 30 days of this page.');

            return self::FAILURE;
        }

        foreach ($hits as $row) {
            $this->explain($row, $call);
        }

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $row */
    private function explain(array $row, callable $call): void
    {
        $slug = (string) ($row['mm_slug'] ?? '');
        $this->newLine();
        $this->info('ORDER '.($row['order_id'] ?? '?').'  channel='.$slug.'  sku='.($row['sku'] ?? '').'  date='.($row['order_date'] ?? ''));

        $ctxAll = $call('siteProfitContextBySlug');
        $ctx = $ctxAll[$slug] ?? ['margin' => 0.80, 'ads' => 0.0, 'ship_key' => 'ship', 'is_temu' => false, 'is_temu2' => false, 'no_ads' => false];
        $priceMap = $call('listingPriceBySlugAndNorm', [$row]);

        $qty = max(1, (int) ($row['quantity'] ?? 1));
        $amount = is_numeric($row['amount'] ?? null) ? (float) $row['amount'] : 0.0;
        $orderUnit = $amount > 0 ? round($amount / $qty, 2) : 0.0;

        $listing = 0.0;
        $listingFrom = '-';
        foreach ($call('rowLookupSkus', $row) as $lookupSku) {
            $norm = ShopifySku::normalizeSkuForShopifyLookup($lookupSku);
            if ($norm !== '' && isset($priceMap[$slug][$norm])) {
                $listing = (float) $priceMap[$slug][$norm];
                $listingFrom = $lookupSku;
                break;
            }
        }
        $price = in_array($slug, ['doba', 'wayfair', 'purchasingpower'], true)
            ? ($orderUnit > 0 ? $orderUnit : $listing)
            : ($listing > 0 ? $listing : $orderUnit);

        $lp = is_numeric($row['lp'] ?? null) ? (float) $row['lp'] : 0.0;
        $c = $ctx;
        if ($c['ship_key'] !== 'none' && in_array($slug, ['doba', 'mercari'], true) && ($row['ship_rule'] ?? null) === 'prepaid') {
            $c['ship_key'] = 'none';
        }
        $ship = $call('shipForSiteRow', $row, $c);
        $margin = (float) $ctx['margin'];
        $ads = (float) $ctx['ads'];

        $this->line('INPUTS');
        $this->line(sprintf('  order amount        = $%.2f  (qty %d, per unit $%.2f)', $amount, $qty, $orderUnit));
        $this->line(sprintf('  listing price       = $%.2f  (found by SKU "%s")', $listing, $listingFrom));
        $this->line(sprintf('  PRICE USED          = $%.2f  (%s)', $price, $listing > 0 && ! in_array($slug, ['doba', 'wayfair', 'purchasingpower'], true) ? 'the site listing price, NOT the order amount' : "the order's own unit price"));
        $this->line(sprintf('  LP (cost)           = $%.2f', $lp));
        $this->line(sprintf('  ship cost used      = $%.2f  (column "%s"; row ship=%s ship_temu=%s)', $ship, $c['ship_key'], json_encode($row['ship'] ?? null), json_encode($row['ship_temu'] ?? null)));
        $this->line(sprintf('  margin (Marketplace %% page) = %.4f', $margin));
        $this->line(sprintf('  ads %% (channel master)      = %.2f%%%s', $ads, ! empty($ctx['no_ads']) ? '  (this channel ignores ads)' : ''));

        if ($slug === 'temu' || $slug === 'temu2' || $slug === 'temu3') {
            foreach ([['temu_metrics', $slug === 'temu2' ? 'temu2_metrics' : 'temu_metrics'], ['temu_pricing', $slug === 'temu2' ? 'temu2_pricing' : 'temu_pricing']] as [$label, $table]) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'base_price')) {
                    $vals = DB::table($table)->whereIn('sku', [(string) ($row['sku'] ?? ''), strtoupper((string) ($row['sku'] ?? ''))])->pluck('base_price')->all();
                    $this->line('  '.$table.'.base_price = '.json_encode($vals));
                }
            }
        }

        $this->line('FORMULAS');
        if ($price <= 0) {
            $this->warn('  no price found, so nothing can be calculated (shown empty).');

            return;
        }
        if (! empty($ctx['is_temu']) || ! empty($ctx['is_temu2'])) {
            $rPrice = TemuShopifySalesService::computeRPrice($price);
            $full = TemuShopifySalesService::computeFullTemuPrice($price);
            $this->line(sprintf('  Temu R price = base %.2f %s = %.2f', $price, $price <= 26.99 ? '+ 2.99 (base <= 26.99)' : '(unchanged, base > 26.99)', $rPrice));
            $this->line(sprintf('  Temu Full price = base x 1.1364%s = %.2f', ($price * 1.1364) <= 26.99 ? ' + 2.99' : '', $full));
            $gpft = $full > 0 ? TemuShopifySalesService::computeGpftPercent($full, $margin, $lp, $ship) : null;
            $groi = ($lp > 0 && $rPrice > 0) ? TemuShopifySalesService::computeGroiPercent($rPrice, $margin, $lp, $ship) : null;
            $this->line(sprintf('  GPFT%% = (Full %.2f x %.4f - LP %.2f - ship %.2f) / Full = %s', $full, $margin, $lp, $ship, $gpft === null ? '-' : round($gpft, 2).'%'));
            $this->line(sprintf('  GROI%% = (R price %.2f x %.4f - LP %.2f - ship %.2f) / LP = %s', $rPrice, $margin, $lp, $ship, $groi === null ? '-' : round($groi, 2).'%'));
            $noAds = ! empty($ctx['no_ads']) || ! empty($ctx['is_temu2']);
            $npft = $noAds ? $gpft : ($gpft === null ? null : ($ads == 100.0 ? $gpft : $gpft - $ads));
            $nroi = $noAds ? $groi : ($groi === null ? null : ($ads == 100.0 ? $groi : $groi - $ads));
            $this->line(sprintf('  NPFT%% = GPFT - ads %.2f = %s', $noAds ? 0 : $ads, $npft === null ? '-' : round($npft, 2).'%'));
            $this->line(sprintf('  NROI%% = GROI - ads %.2f = %s', $noAds ? 0 : $ads, $nroi === null ? '-' : round($nroi, 2).'%'));
        } else {
            $gross = ($price * $margin) - $lp - $ship;
            $gpft = ($gross / $price) * 100;
            $groi = $lp > 0 ? ($gross / $lp) * 100 : null;
            $this->line(sprintf('  gross profit = price %.2f x %.4f - LP %.2f - ship %.2f = $%.2f', $price, $margin, $lp, $ship, $gross));
            $this->line(sprintf('  GPFT%% = gross / price = %.2f%%', $gpft));
            $this->line(sprintf('  GROI%% = gross / LP = %s', $groi === null ? '-' : round($groi, 2).'%'));
            $adsUnit = $price * ($ads / 100);
            $this->line(sprintf('  NPFT%% = GPFT - ads %.2f = %.2f%%', $ads, $gpft - $ads));
            $this->line(sprintf('  NROI%% = (gross - ads $%.2f) / LP = %s', $adsUnit, $lp > 0 ? round((($gross - $adsUnit) / $lp) * 100, 2).'%' : '-'));
        }

        $this->line('WHAT THE PAGE HOLDS FOR THIS ROW');
        $this->line(sprintf('  GPFT %s | GROI %s | NPFT %s | NROI %s', json_encode($row['gpft_pct'] ?? null), json_encode($row['groi_pct'] ?? null), json_encode($row['npft_pct'] ?? null), json_encode($row['nroi_pct'] ?? null)));
    }
}
