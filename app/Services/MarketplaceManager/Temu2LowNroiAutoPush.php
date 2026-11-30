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
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::SETTING_KEY],
            ['visibility' => ['enabled' => $on, 'changed_at' => now()->toDateTimeString()], 'column_order' => []]
        );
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
        foreach ($rows as $row) {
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
