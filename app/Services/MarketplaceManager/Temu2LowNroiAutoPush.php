<?php

namespace App\Services\MarketplaceManager;

use App\Models\ChannelTabulatorColumnSetting;
use App\Models\Temu2Metric;
use App\Models\Temu2Pricing;
use App\Services\TemuShopifySalesService;
use App\Support\Marketplace\AutomatedListingPage;
use App\Support\Marketplace\Temu2Nroi;
use Illuminate\Support\Facades\Schema;

/**
 * Listing Temu 2 "Auto Push": while ON, every SKU whose NROI% (at its Temu 2 price) is below 30 is kept at 0 inventory
 * on Temu 2. The switch is stored here; the temu2:auto-push-low-nroi command (scheduled) does the pushing.
 */
final class Temu2LowNroiAutoPush
{
    private const SETTING_KEY = 'temu2_low_nroi_auto_push';

    public static function isEnabled(): bool
    {
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::SETTING_KEY)->first();
        } catch (\Throwable) {
            return false;
        }
        $vis = is_array($row?->visibility) ? $row->visibility : [];

        return (bool) ($vis['enabled'] ?? false);
    }

    public static function setEnabled(bool $on): void
    {
        $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::SETTING_KEY)->first();
        $vis = is_array($row?->visibility) ? $row->visibility : [];
        $vis['enabled'] = $on;
        $vis['changed_at'] = now()->toDateTimeString();
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::SETTING_KEY],
            ['visibility' => $vis, 'column_order' => []]
        );
    }

    /**
     * Remember how the last real run went (kept next to the switch, so it survives cache clears). Used by the
     * catch-up schedule to notice a missed hour.
     *
     * @param  array<string, mixed>  $result
     */
    public static function recordRun(bool $ok, array $result = [], ?string $error = null): void
    {
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::SETTING_KEY)->first();
            $vis = is_array($row?->visibility) ? $row->visibility : [];
            $vis['last_run_at'] = now()->toDateTimeString();
            $vis['last_run_ok'] = $ok;
            if ($ok) {
                $vis['last_ok_at'] = $vis['last_run_at'];
            }
            $vis['last_run'] = [
                'below_30' => (int) ($result['below_30'] ?? 0),
                'linked' => (int) ($result['linked'] ?? 0),
                'updated' => (int) ($result['updated'] ?? 0),
                'failed' => (int) ($result['failed'] ?? 0),
                'message' => $error ?? (string) ($result['message'] ?? ''),
            ];
            ChannelTabulatorColumnSetting::query()->updateOrCreate(
                ['channel_name' => self::SETTING_KEY],
                ['visibility' => $vis, 'column_order' => $row?->column_order ?? []]
            );
        } catch (\Throwable) {
            // bookkeeping must never break the push
        }
    }

    /** Minutes since the last fully successful run, or null when it never ran. */
    public static function minutesSinceLastOk(): ?int
    {
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::SETTING_KEY)->first();
        } catch (\Throwable) {
            return null;
        }
        $vis = is_array($row?->visibility) ? $row->visibility : [];
        $at = $vis['last_ok_at'] ?? null;
        if (! is_string($at) || $at === '') {
            return null;
        }
        try {
            return (int) \Illuminate\Support\Carbon::parse($at)->diffInMinutes(now());
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Temu 2 listing rows with NROI% at the Temu 2 marketplace price (the live base price on Temu 2, same number the
     * Temu 2 Analytics page uses). A SKU that is not on Temu 2 yet has no marketplace price, so it uses its Std Prc,
     * which is the price it would be published with.
     */
    public static function rowsWithNroi()
    {
        $rows = AutomatedListingPage::rows('temu2');
        $live = self::marketplacePrices();
        $zeroed = self::zeroedOnTemu2();
        foreach ($rows as $row) {
            // Already at 0 on Temu 2 (pushed by Auto Push or set by hand): the NROI% < 30 badge leaves it out.
            $row->temu2_zeroed = isset($zeroed[strtoupper(trim((string) $row->sku))]);
            $key = TemuShopifySalesService::normalizeTemuSku((string) $row->sku);
            $price = $live[$key] ?? null;
            $source = 'temu2';
            if (! ($price > 0)) {
                $price = isset($row->std_price) ? (float) $row->std_price : null;
                $source = 'std';
            }
            try {
                $row->nroi_percent = Temu2Nroi::forProduct($row, $price);
            } catch (\Throwable $e) {
                $row->nroi_percent = null;
            }
            $row->nroi_price = $price > 0 ? round((float) $price, 2) : null;
            $row->nroi_price_source = $row->nroi_percent === null ? null : $source;
        }

        return $rows;
    }

    /**
     * SKUs that have a linked Temu 2 listing whose synced quantity is 0 (same match rules as Temu2InventorySyncService::zeroSkus,
     * so "already at 0" here means exactly "nothing left to push" there).
     *
     * @return array<string, true> UPPERCASE raw SKU => true
     */
    public static function zeroedOnTemu2(): array
    {
        $out = [];
        $seen = [];
        try {
            foreach (Temu2Metric::query()
                ->whereNotNull('goods_id')
                ->where('sku', '!=', '')
                ->whereColumn('sku', '!=', 'goods_id')
                ->get(['sku', 'goods_id', 'quantity']) as $metric) {
                $raw = trim((string) $metric->sku);
                $key = strtoupper($raw);
                if ($raw === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                if (! MarketplaceLiveInventoryRules::isLinked((string) $metric->goods_id, $raw)) {
                    continue;
                }
                if ($metric->quantity !== null && $metric->quantity !== '' && is_numeric($metric->quantity) && (int) $metric->quantity === 0) {
                    $out[$key] = true;
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $out;
    }

    /**
     * @return array<string, float> normalized SKU => base price on Temu 2. A price on the Temu 2 pricing sheet wins over the
     *                              synced marketplace price, as it does on the Temu 2 Analytics page.
     */
    public static function marketplacePrices(): array
    {
        $out = [];
        foreach (Temu2Metric::query()->get(['sku', 'base_price']) as $metric) {
            $key = TemuShopifySalesService::normalizeTemuSku((string) $metric->sku);
            $price = (float) ($metric->base_price ?? 0);
            if ($key !== '' && $price > 0 && ! isset($out[$key])) {
                $out[$key] = $price;
            }
        }
        if (Schema::hasTable('temu2_pricing')) {
            $seen = [];
            foreach (Temu2Pricing::query()->get(['sku', 'base_price']) as $sheet) {
                $key = TemuShopifySalesService::normalizeTemuSku((string) $sheet->sku);
                $price = ($sheet->base_price !== null && $sheet->base_price !== '') ? (float) $sheet->base_price : 0.0;
                if ($key !== '' && $price > 0 && ! isset($seen[$key])) {
                    $seen[$key] = true;
                    $out[$key] = $price;
                }
            }
        }

        return $out;
    }

    /** @return list<string> SKUs below NROI 30 (children only, not marked NRL). */
    public static function lowSkus(): array
    {
        $low = [];
        foreach (self::rowsWithNroi() as $row) {
            $sku = trim((string) $row->sku);
            if ($sku === '' || stripos($sku, 'PARENT') !== false || ($row->nr_req ?? '') === 'NR') {
                continue;
            }
            if (Temu2Nroi::isLow($row->nroi_percent !== null ? (float) $row->nroi_percent : null)) {
                $low[] = $sku;
            }
        }

        return $low;
    }

    /**
     * Every SKU Auto Push keeps at 0, as a lookup set (UPPERCASE raw SKU and its Shopify-normalized form => true).
     * Cached for 5 minutes. The Shopify inventory syncs (4-hourly full sync, 15-minute mismatch pass) read this, so they
     * never push Shopify stock back onto a SKU this switch has zeroed. Empty while the switch is off.
     *
     * @return array<string, true>
     */
    public static function lowSkuSet(): array
    {
        if (! self::isEnabled()) {
            return [];
        }
        $cache = \Illuminate\Support\Facades\Cache::store();
        try {
            $set = $cache->get('temu2_low_nroi_sku_set');
            if (is_array($set) && $set !== []) {
                return $set;
            }
            $set = [];
            foreach (self::lowSkus() as $sku) {
                $set[strtoupper(trim($sku))] = true;
                $norm = \App\Models\ShopifySku::normalizeSkuForShopifyLookup($sku);
                if ($norm !== '') {
                    $set[strtoupper($norm)] = true;
                }
            }
            if ($set !== []) {
                // Never cache an empty result (a DB hiccup would let a sync push full stock for 5 minutes), and keep a
                // long-lived copy to fall back on if the next computation fails.
                $cache->put('temu2_low_nroi_sku_set', $set, 300);
                $cache->forever('temu2_low_nroi_sku_set_last_good', $set);
            }

            return $set;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Temu2 low-NROI set failed, using last known set', ['error' => $e->getMessage()]);
            $last = $cache->get('temu2_low_nroi_sku_set_last_good');

            return is_array($last) ? $last : [];
        }
    }

    /**
     * Set the low-NROI SKUs to 0 on Temu 2. SKUs already at 0 there are left alone, so a scheduled run only sends changes.
     *
     * @return array<string, mixed>
     */
    public function run(bool $preview = false): array
    {
        $low = self::lowSkus();
        $result = app(Temu2InventorySyncService::class)->zeroSkus($low, $preview, true);
        $result['below_30'] = count($low);
        $result['preview'] = $preview;
        unset($result['skus']);

        return $result;
    }
}
