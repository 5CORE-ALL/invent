<?php

namespace App\Services\MarketplaceManager;

/**
 * Channels enabled in the Marketplace Manager UI.
 * Add new marketplaces here as they are implemented — each gets its own queue worker.
 */
class MarketplaceManagerRegistry
{
    /**
     * Legacy shared queue (still watched during migration). Prefer queueFor($slug).
     *
     * @deprecated Use queueFor() — inventory/order jobs are per-marketplace for parallelism.
     */
    public const QUEUE = 'marketplace-manager';

    /** Dedicated worker so label → Shopify fulfill is never stuck behind order/inventory sync. */
    public const QUEUE_TRACKING = 'mm-tracking';

    public const QUEUE_PREFIX = 'mm-';

    /**
     * Dedicated Laravel queue name for one marketplace (parallel workers).
     * Example: reverb → mm-reverb
     */
    public static function queueFor(string $slug): string
    {
        $slug = strtolower(trim($slug));
        if ($slug === '' || ! self::isSupported($slug)) {
            return self::QUEUE;
        }

        return self::QUEUE_PREFIX.$slug;
    }

    /**
     * High-priority listings / qty-push queue so inventory writes are not
     * stuck behind order import on mm-{slug}.
     */
    public static function listingsQueueFor(string $slug): string
    {
        return self::queueFor($slug).'-listings';
    }

    /**
     * Channels whose Shopify order import and its slow follow-up work each get their own
     * queue + worker, so a backlog of other mm-{slug} jobs (inventory, tracking, address
     * sync ...) can never hold orders back from Shopify again.
     * Add a slug here to give another channel the same isolation.
     *
     * @var list<string>
     */
    public const SPLIT_ORDER_QUEUE_SLUGS = ['tiktok2'];

    /** Queue that only runs "create the order on Shopify" jobs for a split channel. */
    public static function importQueueFor(string $slug): string
    {
        $slug = strtolower(trim($slug));

        return in_array($slug, self::SPLIT_ORDER_QUEUE_SLUGS, true)
            ? self::queueFor($slug).'-import'
            : self::queueFor($slug);
    }

    /** Queue for the post-create follow-ups (customer / address sync, inventory push, Veeqo). */
    public static function finishQueueFor(string $slug): string
    {
        $slug = strtolower(trim($slug));

        return in_array($slug, self::SPLIT_ORDER_QUEUE_SLUGS, true)
            ? self::queueFor($slug).'-finish'
            : self::queueFor($slug);
    }

    /**
     * Every queue an import job for this channel may be waiting on (the legacy
     * mm-{slug} queue can still hold jobs queued before the split).
     *
     * @return list<string>
     */
    public static function importQueuesToScan(string $slug): array
    {
        return array_values(array_unique([self::importQueueFor($slug), self::queueFor($slug)]));
    }

    /**
     * Route an import job pushed to a channel's main queue onto its dedicated import queue.
     */
    public static function routeImportQueue(string $queue, object $job): string
    {
        if (! preg_match('/^App\\\\Jobs\\\\Import\w+ToShopify$/', $job::class)) {
            return $queue;
        }
        foreach (self::SPLIT_ORDER_QUEUE_SLUGS as $slug) {
            if ($queue === self::queueFor($slug)) {
                return self::importQueueFor($slug);
            }
        }

        return $queue;
    }

    /**
     * All dedicated marketplace queue names (for workers / status).
     *
     * @return list<string>
     */
    public static function queueNames(): array
    {
        $names = [self::QUEUE_TRACKING];
        foreach (self::slugs() as $slug) {
            $names[] = self::queueFor($slug);
            // High-priority listing syncs (TikTok etc.) — avoid waiting behind order/inventory backlog.
            $names[] = self::queueFor($slug).'-listings';
            if (in_array($slug, self::SPLIT_ORDER_QUEUE_SLUGS, true)) {
                $names[] = self::importQueueFor($slug);
                $names[] = self::finishQueueFor($slug);
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @return array<int, array{
     *     slug: string,
     *     label: string,
     *     short: string,
     *     source_shop: string,
     *     logo: string,
     *     enabled: bool,
     *     mp_channel_keys: list<string>
     * }>
     *
     * mp_channel_keys = channel_master.channel names that match this marketplace
     * on /all-marketplace-master (case-insensitive lookup).
     */
    public static function channels(): array
    {
        return [
            [
                'slug' => 'amazon',
                'label' => 'Amazon',
                'short' => 'AMZ',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/amazon.png',
                'enabled' => true,
                // Active Channels Master stores this as Amazon.
                'mp_channel_keys' => ['Amazon', 'amazon'],
            ],
            [
                'slug' => 'aliexpress',
                'label' => 'AliExpress',
                'short' => 'AE',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/aliexpress.png',
                'enabled' => true,
                'mp_channel_keys' => ['Aliexpress', 'AliExpress'],
            ],
            [
                'slug' => 'alibaba',
                'label' => 'Alibaba',
                'short' => 'AB',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/alibaba.svg',
                'enabled' => true,
                'mp_channel_keys' => ['Alibaba'],
            ],
            [
                'slug' => 'reverb',
                'label' => 'Reverb',
                'short' => 'RV',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/reverb.png',
                'enabled' => true,
                'mp_channel_keys' => ['Reverb'],
            ],
            [
                'slug' => 'newegg',
                'label' => 'Newegg',
                'short' => 'NE',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/newegg.svg',
                'enabled' => true,
                'mp_channel_keys' => ['Newegg', 'NewEgg'],
            ],
            [
                'slug' => 'shein',
                'label' => 'Shein',
                'short' => 'SH',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/Shein.jpg',
                'enabled' => true,
                'mp_channel_keys' => ['Shein'],
            ],
            [
                'slug' => 'topdawg',
                'label' => 'TopDawg',
                'short' => 'TD',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/topdawg.svg',
                'enabled' => true,
                'mp_channel_keys' => ['TopDawg', 'topdawg', 'Topdawg'],
            ],
            [
                'slug' => 'temu',
                'label' => 'Temu',
                'short' => 'TM',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/temu.jpeg',
                'enabled' => true,
                'mp_channel_keys' => ['Temu', 'temu'],
            ],
            [
                'slug' => 'temu2',
                'label' => 'Temu 2',
                'short' => 'T2',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/temu.jpeg',
                'enabled' => true,
                'mp_channel_keys' => ['Temu 2', 'Temu2', 'temu2', 'TemuTwo'],
            ],
            [
                'slug' => 'temu3',
                'label' => 'Temu 3',
                'short' => 'T3',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/temu.jpeg',
                'enabled' => true,
                'mp_channel_keys' => ['Temu 3', 'Temu3', 'temu3', 'TemuThree'],
            ],
            [
                'slug' => 'ebay1',
                'label' => 'eBay 1',
                'short' => 'E1',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/1.png',
                'enabled' => true,
                'mp_channel_keys' => ['Ebay', 'eBay', 'eBay 1', 'Ebay 1', 'ebay1'],
            ],
            [
                'slug' => 'ebay2',
                'label' => 'eBay 2',
                'short' => 'E2',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/2.png',
                'enabled' => true,
                // Active Channels Master stores this as EbayTwo (alias "Ebay 2").
                'mp_channel_keys' => ['EbayTwo', 'eBay 2', 'Ebay 2'],
            ],
            [
                'slug' => 'ebay3',
                'label' => 'eBay 3',
                'short' => 'E3',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/3.png',
                'enabled' => true,
                // Active Channels Master stores this as EbayThree (alias "Ebay 3").
                'mp_channel_keys' => ['EbayThree', 'eBay 3', 'Ebay 3'],
            ],
            [
                'slug' => 'faire',
                'label' => 'Faire',
                'short' => 'FR',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/faire.svg',
                'enabled' => true,
                'mp_channel_keys' => ['Faire'],
            ],
            [
                'slug' => 'tiktok',
                'label' => 'TikTok Shop',
                'short' => 'TT',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/tiktok.png',
                'enabled' => true,
                'mp_channel_keys' => ['TikTok Shop', 'TikTok', 'Tiktok', 'tiktok', 'TikTokShop'],
            ],
            [
                'slug' => 'tiktok2',
                'label' => 'TikTok 2',
                'short' => 'TT2',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/tiktok.png',
                'enabled' => true,
                'mp_channel_keys' => ['TikTok Shop 2', 'Tiktok Shop 2', 'TikTok 2', 'Tiktok2', 'tiktok2', 'TikTok2'],
            ],
            [
                'slug' => 'pls',
                'label' => 'Shopify PLS',
                'short' => 'PLS',
                'source_shop' => 'Shopify PLS',
                'logo' => 'uploads/shopify.png',
                'enabled' => true,
                'mp_channel_keys' => ['PLS', 'Shopify PLS', 'pls', 'ProLightSounds', 'Pro Light Sounds'],
            ],
            [
                'slug' => 'purchasingpower',
                'label' => 'Purchasing Power',
                'short' => 'PP',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/purchasingpower.svg',
                'enabled' => true,
                'mp_channel_keys' => ['Purchasing Power', 'purchasingpower', 'PurchasingPower'],
            ],
            [
                'slug' => 'wayfair',
                'label' => 'Wayfair',
                'short' => 'WF',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/wayfair.png',
                'enabled' => true,
                'mp_channel_keys' => ['Wayfair', 'wayfair'],
            ],
            [
                'slug' => 'bestbuy',
                'label' => 'Best Buy',
                'short' => 'BB',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/bestbuy.jpeg',
                'enabled' => true,
                'mp_channel_keys' => ['Best Buy USA', 'BestBuy USA', 'Bestbuy USA', 'Best Buy', 'bestbuy', 'Bestbuy'],
            ],
            [
                'slug' => 'macy',
                'label' => "Macy's",
                'short' => 'MC',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/macy.png',
                'enabled' => true,
                'mp_channel_keys' => ["Macy's", "Macy's, Inc.", 'Macys', 'Macy', 'macy', 'macys'],
            ],
            [
                'slug' => 'doba',
                'label' => 'Doba',
                'short' => 'DB',
                'source_shop' => 'Shopify B2C',
                'logo' => 'uploads/doba.png',
                'enabled' => true,
                'mp_channel_keys' => ['Doba', 'doba', 'DOBA'],
            ],
            [
                'slug' => 'b5cb2b',
                'label' => 'Business 5 Core (B2B)',
                'short' => 'B5B',
                'source_shop' => 'Laravel store',
                'logo' => 'uploads/laravel.svg',
                'enabled' => true,
                'mp_channel_keys' => [
                    'Business 5 Core (B2B)',
                    'Business 5 Core B2B',
                    'Business5Core B2B',
                    'b5cb2b',
                ],
            ],
        ];
    }

    public static function logoUrl(string $slug): ?string
    {
        $channel = self::find($slug);

        if ($channel === null || empty($channel['logo'])) {
            return null;
        }

        return asset($channel['logo']);
    }

    public static function slugs(): array
    {
        return array_column(self::channels(), 'slug');
    }

    /**
     * Route where() pattern for Marketplace Manager / marketplace/{slug} URLs.
     */
    public static function routePattern(): string
    {
        return implode('|', self::slugs());
    }

    public static function find(string $slug): ?array
    {
        foreach (self::channels() as $channel) {
            if ($channel['slug'] === strtolower($slug)) {
                return $channel;
            }
        }

        return null;
    }

    public static function isSupported(string $slug): bool
    {
        return self::find($slug) !== null;
    }
}
