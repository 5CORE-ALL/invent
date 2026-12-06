<?php

namespace App\Support\Marketplace;

use App\Models\ProductMaster;
use App\Services\Support\AllMarketplaceChannelRegistry;
use Illuminate\Support\Facades\Log;

/**
 * MSRP (maximum retail price) of a SKU: the Product Master "MSRP" field (Values.msrp).
 *
 * Marketplaces whose API has a list-price / MSRP / compare-at field get it with the listing and with every price push
 * (see CHANNELS, mode "api"). The others get a CSV (SKU, MSRP, our price) to upload in the seller portal (mode "csv").
 *
 * An MSRP is only sent when it is above our selling price: a "list price" below the price is rejected or shown wrong.
 */
class MsrpCatalog
{
    /**
     * Delivery per marketplace key (AllMarketplaceChannelRegistry keys).
     * api = MSRP goes out through the marketplace API; csv = download the CSV and upload it in the seller portal.
     *
     * @var array<string, array{mode: string, how: string}>
     */
    public const CHANNELS = [
        'amazon' => ['mode' => 'api', 'how' => 'Listings Items PATCH: list_price (sent after each price push)'],
        'amazon_fba' => ['mode' => 'csv', 'how' => 'FBA price is managed by Amazon (same listing as Amazon)'],
        'ebay' => ['mode' => 'csv', 'how' => 'eBay strikethrough pricing needs the Promotional Pricing programme; upload in Seller Hub'],
        'ebay2' => ['mode' => 'csv', 'how' => 'eBay strikethrough pricing needs the Promotional Pricing programme; upload in Seller Hub'],
        'ebay3' => ['mode' => 'csv', 'how' => 'eBay strikethrough pricing needs the Promotional Pricing programme; upload in Seller Hub'],
        'macy' => ['mode' => 'api', 'how' => 'Mirakl offer / product: msrp (listing publish)'],
        'alibaba' => ['mode' => 'csv', 'how' => 'Alibaba API has no MSRP field'],
        'bestbuy' => ['mode' => 'api', 'how' => 'Mirakl offer / product: msrp (listing publish)'],
        'newegg' => ['mode' => 'api', 'how' => 'Update Item Price: MSRP (every price push)'],
        'reverb' => ['mode' => 'csv', 'how' => 'Reverb API has no MSRP field'],
        'doba' => ['mode' => 'csv', 'how' => 'Doba API has no MSRP field we can write'],
        'temu' => ['mode' => 'csv', 'how' => 'Temu cross price is the Std price today; upload MSRP in Seller Center if wanted'],
        'temu2' => ['mode' => 'csv', 'how' => 'Temu cross price is the Std price today; upload MSRP in Seller Center if wanted'],
        'temu3' => ['mode' => 'csv', 'how' => 'Temu cross price is the Std price today; upload MSRP in Seller Center if wanted'],
        'walmart' => ['mode' => 'api', 'how' => 'Price API: comparisonPrice (every price push)'],
        'shopify_pls' => ['mode' => 'api', 'how' => 'Variant compareAtPrice (every price push)'],
        'wayfair' => ['mode' => 'csv', 'how' => 'Wayfair price API has no MSRP field'],
        'faire' => ['mode' => 'api', 'how' => 'Product retail price (listing publish)'],
        'purchasing_power' => ['mode' => 'api', 'how' => 'Mirakl offer / product: msrp (listing publish)'],
        'shein' => ['mode' => 'csv', 'how' => 'Shein API has no MSRP field'],
        'tiktok' => ['mode' => 'csv', 'how' => 'TikTok Shop API has no MSRP field'],
        'tiktok2' => ['mode' => 'csv', 'how' => 'TikTok Shop API has no MSRP field'],
        'depop' => ['mode' => 'csv', 'how' => 'No API'],
        'instagram_shop' => ['mode' => 'csv', 'how' => 'No API'],
        'aliexpress' => ['mode' => 'csv', 'how' => 'AliExpress API has no MSRP field'],
        'mercari_wship' => ['mode' => 'csv', 'how' => 'No API'],
        'mercari_woship' => ['mode' => 'csv', 'how' => 'No API'],
        'fb_marketplace' => ['mode' => 'csv', 'how' => 'No API'],
        'fb_shop' => ['mode' => 'csv', 'how' => 'No API'],
        'shopify_b5c' => ['mode' => 'csv', 'how' => 'Business 5Core store: no price-push connection; upload in Shopify admin'],
        'b5cb2b' => ['mode' => 'csv', 'how' => 'B2B catalogue'],
        'topdawg' => ['mode' => 'api', 'how' => 'Supplier product: msrp (listing publish)'],
        'shopify_main' => ['mode' => 'api', 'how' => 'Variant compareAtPrice (every price push)'],
        'shopify_b2b' => ['mode' => 'csv', 'how' => 'B2B catalogue'],
    ];

    /** Product Master MSRP, or null when the SKU has none. */
    public static function forSku(string $sku): ?float
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }
        try {
            $product = ProductMaster::query()
                ->whereNull('deleted_at')
                ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])
                ->first(['id', 'sku', 'Values']);
        } catch (\Throwable $e) {
            Log::warning('MSRP lookup failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return null;
        }

        return $product ? self::fromValues($product->Values) : null;
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, float> upper-case trimmed SKU => MSRP
     */
    public static function forSkus(array $skus): array
    {
        $wanted = [];
        foreach ($skus as $sku) {
            $key = strtoupper(trim((string) $sku));
            if ($key !== '') {
                $wanted[$key] = true;
            }
        }
        if ($wanted === []) {
            return [];
        }

        $out = [];
        foreach (array_chunk(array_keys($wanted), 500) as $chunk) {
            $rows = ProductMaster::query()
                ->whereNull('deleted_at')
                ->whereIn(\Illuminate\Support\Facades\DB::raw('UPPER(TRIM(sku))'), $chunk)
                ->get(['id', 'sku', 'Values']);
            foreach ($rows as $row) {
                $msrp = self::fromValues($row->Values);
                if ($msrp !== null) {
                    $out[strtoupper(trim((string) $row->sku))] = $msrp;
                }
            }
        }

        return $out;
    }

    /**
     * The MSRP to send with a price: only when it is above the price (a crossed-out / list price must be higher).
     */
    public static function above(string $sku, float $price): ?float
    {
        $msrp = self::forSku($sku);
        if ($msrp === null || $price <= 0 || $msrp <= $price) {
            return null;
        }

        return round($msrp, 2);
    }

    /** @param  mixed  $values */
    public static function fromValues($values): ?float
    {
        if (! is_array($values)) {
            return null;
        }
        foreach (['msrp', 'MSRP', 'Msrp'] as $key) {
            if (! isset($values[$key])) {
                continue;
            }
            $raw = is_scalar($values[$key]) ? str_replace([',', '$', ' '], '', (string) $values[$key]) : '';
            if ($raw !== '' && is_numeric($raw) && (float) $raw > 0) {
                return round((float) $raw, 2);
            }
        }

        return null;
    }

    /**
     * Marketplaces with their delivery mode, in registry order.
     *
     * @return list<array{key: string, label: string, mode: string, how: string}>
     */
    public static function channels(): array
    {
        $out = [];
        foreach (app(AllMarketplaceChannelRegistry::class)->channels() as $ch) {
            $meta = self::CHANNELS[$ch['key']] ?? ['mode' => 'csv', 'how' => 'No MSRP field wired'];
            $out[] = ['key' => $ch['key'], 'label' => $ch['label'], 'mode' => $meta['mode'], 'how' => $meta['how']];
        }

        return $out;
    }
}
