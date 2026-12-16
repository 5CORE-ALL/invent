<?php

namespace App\Services\EbayAds;

use InvalidArgumentException;

/**
 * Where one eBay account keeps its ad rows, listing metrics and the tables that remember which SKU an old item id had.
 */
final class EbayAdsAccount
{
    /**
     * @param  list<array{0:string,1:string,2:string}>  $skuSources  [table, item id column, sku column]
     * @param  list<string>  $backupTablePatterns  SQL LIKE patterns of dated backups of the metrics table (item id + sku columns)
     */
    public function __construct(
        public readonly string $key,
        public readonly string $adsTable,
        public readonly string $metricsTable,
        public readonly array $skuSources,
        public readonly array $backupTablePatterns = [],
    ) {}

    public static function make(string $key): self
    {
        return match ($key) {
            'ebay1' => new self('ebay1', 'ebay_campaign_ads', 'ebay_metrics', [
                ['ebay_order_items', 'item_id', 'sku'],
                ['fetch_api_for_ebay_data_metric_data', 'item_id', 'sku'],
                ['ebay1_item_specifics', 'item_id', 'sku'],
                ['listing_manager_channel_drafts', 'external_listing_id', 'seller_sku'],
                ['hero2_ebay_pushes', 'item_id', 'sku'],
            ], ['ebay\\_metrics\\_bak\\_%', 'ebay\\_metrics\\_price\\_bak\\_%']),
            'ebay2' => new self('ebay2', 'ebay2_campaign_ads', 'ebay_2_metrics', [
                ['ebay2_order_items', 'item_id', 'sku'],
                ['ebay2_item_specifics', 'item_id', 'sku'],
                ['hero2_ebay_pushes', 'item_id', 'sku'],
            ], ['ebay\\_2\\_metrics\\_bak\\_%']),
            default => throw new InvalidArgumentException("Unknown eBay account '{$key}' (use ebay1 or ebay2)."),
        };
    }

    /** SKU compared case- and whitespace-insensitively; never fuzzy (OPEN BOX / pack variants are other products). */
    public static function normSku(?string $sku): string
    {
        return strtoupper(trim((string) preg_replace('/\s+/u', ' ', (string) $sku)));
    }
}
