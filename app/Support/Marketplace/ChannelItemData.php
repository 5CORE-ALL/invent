<?php

namespace App\Support\Marketplace;

/**
 * The marketplaces that have an "Item Data" page (the same page as eBay 1 Data / Amz Data): every listing row of the
 * marketplace, category wise, with its item specifics as columns.
 *
 * eBay 1/2/3, Temu 1/2/3, TikTok 1/2 and Amazon have their own controllers (they pull and push the item specifics
 * through the marketplace API). Every other marketplace of the listing registry is built from this list by
 * ChannelItemDataController:
 *  - the rows, the category tabs, editing, added columns, Source Data, headers, colours and history work the same;
 *  - the data is entered with Import CSV and taken out with Export CSV;
 *  - `api` tells whether the marketplace is connected by API in this app (its title, price, stock and sales come from
 *    the API sync, shown on the page). A live pull / push of the item specifics is only offered where `live` is true.
 */
final class ChannelItemData
{
    /**
     * Registry key (ChannelListingRegistry) => page settings.
     *
     * @var array<string, array{label: string, site: string, api: bool, live?: bool}>
     */
    private const CHANNELS = [
        'walmart' => ['label' => 'Walmart', 'site' => 'Walmart', 'api' => true],
        'shein' => ['label' => 'Shein', 'site' => 'Shein', 'api' => true],
        'doba' => ['label' => 'Doba', 'site' => 'Doba', 'api' => true],
        'reverb' => ['label' => 'Reverb', 'site' => 'Reverb', 'api' => true],
        'macys' => ['label' => "Macy's", 'site' => "Macy's", 'api' => true],
        'wayfair' => ['label' => 'Wayfair', 'site' => 'Wayfair', 'api' => true],
        'pls' => ['label' => 'Shopify PLS', 'site' => 'Shopify', 'api' => true],
        'bestbuyusa' => ['label' => 'Best Buy USA', 'site' => 'Best Buy', 'api' => true],
        'faire' => ['label' => 'Faire', 'site' => 'Faire', 'api' => true],
        'neweggb2c' => ['label' => 'Newegg B2C', 'site' => 'Newegg', 'api' => true],
        'neweggb2b' => ['label' => 'Newegg B2B', 'site' => 'Newegg', 'api' => true],
        'aliexpress' => ['label' => 'AliExpress', 'site' => 'AliExpress', 'api' => true],
        'alibaba' => ['label' => 'Alibaba', 'site' => 'Alibaba', 'api' => true],
        'shopifyb2c' => ['label' => 'Shopify Main', 'site' => 'Shopify', 'api' => true],
        'topdawg' => ['label' => 'TopDawg', 'site' => 'TopDawg', 'api' => true],
        'purchasingpower' => ['label' => 'Purchasing Power', 'site' => 'Purchasing Power', 'api' => true],

        'shopifywholesale' => ['label' => 'Shopify B2B', 'site' => 'Shopify', 'api' => false],
        'business5core' => ['label' => 'Business 5Core', 'site' => 'Business 5Core', 'api' => false],
        'b5cb2b' => ['label' => 'B5C B2B', 'site' => 'B5C B2B', 'api' => false],
        'fbmarketplace' => ['label' => 'FB Marketplace', 'site' => 'Facebook Marketplace', 'api' => false],
        'fbshop' => ['label' => 'FB Shop', 'site' => 'Facebook Shop', 'api' => false],
        'instagramshop' => ['label' => 'Instagram Shop', 'site' => 'Instagram Shop', 'api' => false],
        'mercariwoship' => ['label' => 'Mercari w/o Ship', 'site' => 'Mercari', 'api' => false],
        'mercariwship' => ['label' => 'Mercari w Ship', 'site' => 'Mercari', 'api' => false],
        'depop' => ['label' => 'Depop', 'site' => 'Depop', 'api' => false],
        'vinted' => ['label' => 'Vinted', 'site' => 'Vinted', 'api' => false],
        'poshmark' => ['label' => 'Poshmark', 'site' => 'Poshmark', 'api' => false],
        'offerup' => ['label' => 'OfferUp', 'site' => 'OfferUp', 'api' => false],
        'dhgate' => ['label' => 'DHgate', 'site' => 'DHgate', 'api' => false],
        'tiendamia' => ['label' => 'Tiendamia', 'site' => 'Tiendamia', 'api' => false],
        'yamibuy' => ['label' => 'Yamibuy', 'site' => 'Yamibuy', 'api' => false],
        'autods' => ['label' => 'AutoDS', 'site' => 'AutoDS', 'api' => false],
        'spocket' => ['label' => 'Spocket', 'site' => 'Spocket', 'api' => false],
        'zendrop' => ['label' => 'Zendrop', 'site' => 'Zendrop', 'api' => false],
        'syncee' => ['label' => 'Syncee', 'site' => 'Syncee', 'api' => false],
        'cjdropshipping' => ['label' => 'CJ Dropshipping', 'site' => 'CJ Dropshipping', 'api' => false],
        'appscenic' => ['label' => 'Appscenic', 'site' => 'Appscenic', 'api' => false],
        'swgearexchange' => ['label' => 'SW Gear Exchange', 'site' => 'SW Gear Exchange', 'api' => false],
    ];

    /**
     * @return array<string, array{key: string, label: string, site: string, api: bool, live: bool, base: string, route: string}>
     */
    public static function all(): array
    {
        $out = [];
        foreach (self::CHANNELS as $key => $meta) {
            $out[$key] = self::build($key, $meta);
        }

        return $out;
    }

    /** @return array{key: string, label: string, site: string, api: bool, live: bool, base: string, route: string}|null */
    public static function find(string $key): ?array
    {
        return isset(self::CHANNELS[$key]) ? self::build($key, self::CHANNELS[$key]) : null;
    }

    /**
     * Marketplaces whose Item Data page and Marketplace Export share one data set: the categories and columns come from
     * the marketplace's own template sheet (or API), and the category and values of a SKU are the same on both pages.
     */
    public const EXPORT_LINKED = ['macys', 'bestbuyusa', 'doba', 'topdawg', 'purchasingpower'];

    /** Export template key (name without punctuation) => channel key, where the two differ. */
    private const TEMPLATE_ALIASES = ['bestbuy' => 'bestbuyusa'];

    public static function isExportLinked(string $key): bool
    {
        return in_array($key, self::EXPORT_LINKED, true);
    }

    /**
     * The marketplace an export template belongs to ("macys", "purchasing-power", "bestbuy" ...), or null.
     *
     * @return array{key: string, label: string, site: string, api: bool, live: bool, base: string, route: string}|null
     */
    public static function forTemplate(string $templateKey): ?array
    {
        $norm = preg_replace('/[^a-z0-9]/', '', strtolower($templateKey)) ?? '';
        $norm = self::TEMPLATE_ALIASES[$norm] ?? $norm;

        return $norm !== '' ? self::find($norm) : null;
    }

    /** @param  array{label: string, site: string, api: bool, live?: bool}  $meta */
    private static function build(string $key, array $meta): array
    {
        return [
            'key' => $key,
            'label' => $meta['label'],
            'site' => $meta['site'],
            'api' => $meta['api'],
            'live' => (bool) ($meta['live'] ?? false),
            'base' => '/'.$key.'-item-data',
            'route' => $key.'.item.data',
        ];
    }
}
