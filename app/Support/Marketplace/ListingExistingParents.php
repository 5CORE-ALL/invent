<?php

namespace App\Support\Marketplace;

use App\Models\ProductMaster;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * "Add to an existing parent listing" support for the Publish variation listing window.
 *
 * Only channels whose publish service can really attach a SKU to a live parent listing
 * report support here; for every other channel the window keeps its old behaviour.
 */
final class ListingExistingParents
{
    /** Channels (after ListingChannelCounts::normalize) that can attach to a live parent. */
    private const SUPPORTED = [
        'ebay', 'ebay1', 'ebayone',
        'ebay2', 'ebaytwo',
        'ebay3', 'ebaythree',
        'aliexpress',
        // Temu adds the new SKU to the chosen goods id (see Temu2ListingPublishService::publishSkus).
        'temu', 'temu2', 'temu3',
        // Amazon: the child SKU is sent with child_parent_sku_relationship pointing at the parent's seller SKU.
        'amazon', 'amazonfba', 'amz', 'amzfbm',
    ];

    public static function supports(string $channel): bool
    {
        return in_array(ListingChannelCounts::normalize($channel), self::SUPPORTED, true);
    }

    public static function isAmazon(string $channel): bool
    {
        return in_array(ListingChannelCounts::normalize($channel), ['amazon', 'amazonfba', 'amz', 'amzfbm'], true);
    }

    public static function isEbay(string $channel): bool
    {
        return str_starts_with(ListingChannelCounts::normalize($channel), 'ebay');
    }

    /**
     * Live parent listings that already hold siblings of this group.
     *
     * @param  list<string>  $groupSkus  every child SKU of the group (listed or not)
     * @param  array<string, string>  $listedMap  lower-case SKU => listing id (marketplace's own id)
     * @return list<array{id: string, title: string, skus: list<string>, sku_count: int}>
     */
    public static function forGroup(string $channel, array $groupSkus, array $listedMap): array
    {
        if (self::isAmazon($channel)) {
            return self::amazonParentsForGroup($groupSkus);
        }
        $rows = self::siblingParents($channel, $groupSkus, $listedMap);
        if (self::supports($channel)) {
            return $rows;
        }

        // Marketplaces that cannot attach by id (Doba, Reverb ...): the SKUs are published under the parent's name, so show every parent
        // of this product family that is already listed, the one with the same name first.
        $seen = [];
        foreach ($rows as $r) {
            $seen[$r['id']] = true;
        }
        $names = self::groupParentNames($groupSkus);
        foreach (self::related($channel, $names) as $r) {
            if (! isset($seen[$r['id']])) {
                $rows[] = $r;
            }
        }

        return $rows;
    }

    /** @return list<string> Product Master parent names of these SKUs */
    private static function groupParentNames(array $groupSkus): array
    {
        $names = [];
        try {
            foreach (ProductMaster::query()->whereNull('deleted_at')->whereIn('sku', array_values(array_filter(array_map('trim', $groupSkus))))->pluck('parent') as $p) {
                $p = trim((string) $p);
                if ($p !== '' && strcasecmp($p, 'standalone') !== 0) {
                    $names[strtolower($p)] = $p;
                }
            }
        } catch (\Throwable) {
        }

        return array_values($names);
    }

    /**
     * Parents already on the marketplace that share the group's name or its first word (CONGO 2 / CONGO 3), same name first.
     *
     * @param  list<string>  $names
     * @return list<array{id: string, title: string, parent: string, skus: list<string>, sku_count: int}>
     */
    private static function related(string $channel, array $names): array
    {
        if ($names === []) {
            return [];
        }
        $firsts = [];
        foreach ($names as $n) {
            $w = preg_split('/[^\p{L}\p{N}]+/u', strtolower($n), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if (($w[0] ?? '') !== '' && strlen($w[0]) >= 3) {
                $firsts[] = $w[0];
            }
        }
        $lower = array_map('strtolower', $names);
        $out = [];
        foreach (self::search($channel, '', '', 500) as $row) {
            $p = strtolower(trim($row['parent']));
            if ($p === '') {
                continue;
            }
            $exact = in_array($p, $lower, true);
            $w = preg_split('/[^\p{L}\p{N}]+/u', $p, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($exact || in_array($w[0] ?? '', $firsts, true)) {
                $row['_exact'] = $exact ? 0 : 1;
                $out[] = $row;
            }
        }
        usort($out, static fn ($a, $b) => [$a['_exact'], -$a['sku_count']] <=> [$b['_exact'], -$b['sku_count']]);

        return array_map(static function ($r) {
            unset($r['_exact']);

            return $r;
        }, array_slice($out, 0, 12));
    }

    /** Parents that already hold siblings of this group (listed SKUs of the group itself). */
    private static function siblingParents(string $channel, array $groupSkus, array $listedMap): array
    {
        $byId = [];
        foreach ($groupSkus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                continue;
            }
            $id = trim((string) ($listedMap[strtolower($sku)] ?? ''));
            if ($id !== '') {
                $byId[$id][] = $sku;
            }
        }
        if ($byId === []) {
            return [];
        }

        $titles = [];
        $totals = [];
        $cfg = ChannelListingRegistry::get($channel);
        $model = (string) ($cfg['listed']['model'] ?? '');
        $column = (string) ($cfg['listed']['column'] ?? '');
        if (self::isEbay($channel) && $model !== '' && class_exists($model) && $column !== '') {
            try {
                $table = (new $model())->getTable();
                if (Schema::hasTable($table)) {
                    $ids = array_keys($byId);
                    $totals = $model::query()->whereIn($column, $ids)
                        ->selectRaw($column.' as listing_id, COUNT(*) as n')
                        ->groupBy($column)
                        ->pluck('n', 'listing_id')
                        ->all();
                    if (Schema::hasColumn($table, 'ebay_title')) {
                        $titles = $model::query()->whereIn($column, $ids)
                            ->whereNotNull('ebay_title')
                            ->pluck('ebay_title', $column)
                            ->all();
                    }
                }
            } catch (\Throwable) {
            }
        }

        $out = [];
        foreach ($byId as $id => $skus) {
            $total = (int) ($totals[$id] ?? count($skus));
            // A listing with one SKU is a single listing, not a parent (eBay cannot turn it into a variation listing).
            if ($total < self::minSkus($channel)) {
                continue;
            }
            $out[] = [
                'id' => (string) $id,
                'title' => trim((string) ($titles[$id] ?? '')),
                'skus' => array_values(array_unique($skus)),
                'sku_count' => max($total, count($skus)),
            ];
        }
        usort($out, static fn ($a, $b) => $b['sku_count'] <=> $a['sku_count']);

        return $out;
    }

    /** Fewest SKUs a live listing must hold to count as a parent. */
    private static function minSkus(string $channel): int
    {
        // Marketplaces that cannot attach by id publish under the parent's name: a one-SKU listing is still a parent worth showing.
        return ListingChannelCounts::normalize($channel) === 'aliexpress' || ! self::supports($channel) ? 1 : 2;
    }

    /**
     * Every parent (variation) listing on this marketplace, searchable by parent name, SKU,
     * listing id or title. Works for any marketplace whose listing ids are stored in the database.
     *
     * @return list<array{id: string, title: string, parent: string, skus: list<string>, sku_count: int}>
     */
    public static function search(string $channel, string $query = '', string $preferParent = '', int $limit = 60): array
    {
        $key = ListingChannelCounts::normalize($channel);
        if ($key === '') {
            return [];
        }

        $all = Cache::remember('lp_existing_parents_v3:'.$key, 60, static fn () => self::isAmazon($channel) ? self::amazonStoredParents() : self::buildAll($channel));

        if (self::isAmazon($channel)) {
            $q = trim($query);
            // Not in the stored report (a parent has no price or stock, so it may not be in it): ask Amazon for the exact SKU typed.
            $typed = self::amazonProbe($q === '' ? [] : [$q, $q.' PARENT', 'PARENT '.$q]);
            $known = array_column($all, 'id');
            foreach ($typed as $row) {
                if (! in_array($row['id'], $known, true)) {
                    array_unshift($all, $row);
                }
            }
        }

        $q = strtolower(trim($query));
        $prefer = strtolower(trim($preferParent));
        $hits = [];
        foreach ($all as $row) {
            if ($q !== '') {
                $hay = strtolower($row['id'].' '.$row['parent'].' '.$row['title'].' '.implode(' ', $row['skus']));
                $match = true;
                foreach (preg_split('/\s+/', $q) ?: [] as $word) {
                    if ($word !== '' && ! str_contains($hay, $word)) {
                        $match = false;
                        break;
                    }
                }
                if (! $match) {
                    continue;
                }
            }
            $row['_rank'] = ($prefer !== '' && strtolower($row['parent']) === $prefer) ? 0 : 1;
            $hits[] = $row;
        }

        usort($hits, static fn ($a, $b) => [$a['_rank'], -$a['sku_count']] <=> [$b['_rank'], -$b['sku_count']]);

        return array_map(static function ($row) {
            unset($row['_rank']);

            return $row;
        }, array_slice($hits, 0, max(1, $limit)));
    }

    /** "WALL SPK PARENT" / "PARENT WALL SPK" -> "WALL SPK" (the Product Master parent name). */
    public static function amazonParentName(string $sellerSku): string
    {
        $name = preg_replace('/\bPARENT\b/i', ' ', $sellerSku) ?? $sellerSku;
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name, " \t-_");

        return $name;
    }

    /**
     * Child SKUs of a parent name from Product Master, to show how many variations it holds.
     *
     * @param  list<string>  $names
     * @return array<string, list<string>> lower-case parent name => SKUs
     */
    private static function childrenByParentName(array $names): array
    {
        $names = array_values(array_unique(array_filter(array_map(static fn ($n) => strtolower(trim((string) $n)), $names))));
        if ($names === []) {
            return [];
        }
        $out = [];
        try {
            $rows = ProductMaster::query()->whereNull('deleted_at')->whereNotNull('sku')
                ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(parent))'), $names)
                ->whereRaw("UPPER(TRIM(sku)) NOT LIKE '%PARENT%'")
                ->get(['sku', 'parent']);
            foreach ($rows as $r) {
                $out[strtolower(trim((string) $r->parent))][] = trim((string) $r->sku);
            }
        } catch (\Throwable) {
        }

        return $out;
    }

    /**
     * Variation parents of Amazon saved from the listings report (seller SKU containing PARENT).
     *
     * @return list<array{id: string, title: string, parent: string, skus: list<string>, sku_count: int}>
     */
    private static function amazonStoredParents(): array
    {
        if (! Schema::hasTable('amazon_listings_raw')) {
            return [];
        }
        $rows = \App\Models\AmazonListingRaw::query()
            ->whereNotNull('seller_sku')
            ->whereRaw("UPPER(seller_sku) LIKE '%PARENT%'")
            ->orderBy('seller_sku')
            ->limit(1500)
            ->get(['seller_sku', 'item_name']);
        $names = [];
        foreach ($rows as $r) {
            $names[] = self::amazonParentName((string) $r->seller_sku);
        }
        $children = self::childrenByParentName($names);
        $out = [];
        $seen = [];
        foreach ($rows as $r) {
            $id = trim((string) $r->seller_sku);
            if ($id === '' || isset($seen[strtolower($id)])) {
                continue;
            }
            $seen[strtolower($id)] = true;
            $name = self::amazonParentName($id);
            $kids = $children[strtolower($name)] ?? [];
            $out[] = ['id' => $id, 'title' => trim((string) $r->item_name), 'parent' => $name, 'skus' => $kids, 'sku_count' => count($kids)];
        }

        return $out;
    }

    /**
     * Ask Amazon for these exact seller SKUs; the ones that exist are parent candidates.
     *
     * @param  list<string>  $skus
     * @return list<array{id: string, title: string, parent: string, skus: list<string>, sku_count: int}>
     */
    private static function amazonProbe(array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map(static fn ($s) => trim((string) $s), $skus), static fn ($s) => $s !== '' && strlen($s) <= 100)));
        if ($skus === []) {
            return [];
        }
        $found = [];
        foreach ($skus as $sku) {
            $info = Cache::remember('lp_amz_probe_v1:'.md5(strtolower($sku)), 300, static function () use ($sku) {
                try {
                    return app(\App\Services\AmazonSpApiService::class)->parentListingInfo($sku);
                } catch (\Throwable) {
                    return ['found' => false];
                }
            });
            if (! ($info['found'] ?? false)) {
                continue;
            }
            // A listing that is a child (or standalone) is not a parent to add to.
            if (! ($info['is_parent'] ?? false) && stripos($sku, 'PARENT') === false) {
                continue;
            }
            $id = trim((string) ($info['seller_sku'] ?? $sku)) ?: $sku;
            $name = self::amazonParentName($id);
            $kids = self::childrenByParentName([$name])[strtolower($name)] ?? [];
            $found[$id] = ['id' => $id, 'title' => trim((string) ($info['title'] ?? '')), 'parent' => $name, 'skus' => $kids, 'sku_count' => count($kids)];
        }

        return array_values($found);
    }

    /**
     * The Amazon parent(s) of this group of SKUs: stored report first, else ask Amazon for "<parent> PARENT" / "PARENT <parent>".
     *
     * @param  list<string>  $groupSkus
     * @return list<array{id: string, title: string, parent: string, skus: list<string>, sku_count: int}>
     */
    private static function amazonParentsForGroup(array $groupSkus): array
    {
        $names = [];
        try {
            $rows = ProductMaster::query()->whereNull('deleted_at')->whereIn('sku', array_values(array_filter(array_map('trim', $groupSkus))))->pluck('parent');
            foreach ($rows as $p) {
                $p = trim((string) $p);
                if ($p !== '' && strcasecmp($p, 'standalone') !== 0) {
                    $names[strtolower($p)] = $p;
                }
            }
        } catch (\Throwable) {
        }
        if ($names === []) {
            return [];
        }
        $out = [];
        foreach (self::amazonStoredParents() as $row) {
            if (isset($names[strtolower($row['parent'])])) {
                $out[$row['id']] = $row;
            }
        }
        if ($out === []) {
            $probe = [];
            foreach ($names as $n) {
                $probe[] = $n.' PARENT';
                $probe[] = 'PARENT '.$n;
                $probe[] = $n;
            }
            foreach (self::amazonProbe($probe) as $row) {
                $out[$row['id']] = $row;
            }
        }

        return array_values($out);
    }

    /**
     * @return list<array{id: string, title: string, parent: string, skus: list<string>, sku_count: int}>
     */
    private static function buildAll(string $channel): array
    {
        $cfg = ChannelListingRegistry::get($channel);
        if ($cfg === null) {
            return [];
        }

        $products = ProductMaster::query()
            ->whereNull('deleted_at')
            ->whereNotNull('sku')
            ->whereRaw("UPPER(TRIM(sku)) NOT LIKE 'PARENT%'")
            ->get(['sku', 'parent']);
        $skus = [];
        $parentOf = [];
        foreach ($products as $p) {
            $sku = trim((string) $p->sku);
            if ($sku === '') {
                continue;
            }
            $skus[] = $sku;
            $parentOf[strtolower($sku)] = trim((string) $p->parent);
        }

        try {
            $listedMap = ChannelListingRegistry::loadListedIds($cfg, $skus);
        } catch (\Throwable) {
            return [];
        }

        $byId = [];
        foreach ($skus as $sku) {
            $id = trim((string) ($listedMap[strtolower($sku)] ?? ''));
            if ($id === '' || strcasecmp($id, $sku) === 0) {
                continue;
            }
            $byId[$id][] = $sku;
        }

        $titles = [];
        $model = (string) ($cfg['listed']['model'] ?? '');
        $column = (string) ($cfg['listed']['column'] ?? '');
        if (self::isEbay($channel) && $model !== '' && class_exists($model) && $column !== '') {
            try {
                $table = (new $model())->getTable();
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'ebay_title')) {
                    $titles = $model::query()->whereIn($column, array_keys($byId))
                        ->whereNotNull('ebay_title')
                        ->pluck('ebay_title', $column)
                        ->all();
                }
            } catch (\Throwable) {
            }
        }

        $min = self::minSkus($channel);
        $out = [];
        foreach ($byId as $id => $listedSkus) {
            $listedSkus = array_values(array_unique($listedSkus));
            if (count($listedSkus) < $min) {
                continue;
            }
            $counts = [];
            foreach ($listedSkus as $sku) {
                $name = $parentOf[strtolower($sku)] ?? '';
                if ($name !== '') {
                    $counts[$name] = ($counts[$name] ?? 0) + 1;
                }
            }
            arsort($counts);
            $out[] = [
                'id' => (string) $id,
                'title' => trim((string) ($titles[$id] ?? '')),
                'parent' => (string) (array_key_first($counts) ?? ''),
                'skus' => $listedSkus,
                'sku_count' => count($listedSkus),
            ];
        }

        if (self::isEbay($channel)) {
            $out = self::mergeLiveEbayParents($channel, $out);
        }

        usort($out, static fn ($a, $b) => $b['sku_count'] <=> $a['sku_count']);

        return $out;
    }

    /**
     * Add the variation / "PARENT ..." listings eBay itself reports as live, including the ones
     * whose SKUs are not saved in our metrics table yet.
     *
     * @param  list<array{id: string, title: string, parent: string, skus: list<string>, sku_count: int}>  $rows
     * @return list<array{id: string, title: string, parent: string, skus: list<string>, sku_count: int}>
     */
    private static function mergeLiveEbayParents(string $channel, array $rows): array
    {
        $key = ListingChannelCounts::normalize($channel);
        $store = match (true) {
            in_array($key, ['ebay2', 'ebaytwo'], true) => 2,
            in_array($key, ['ebay3', 'ebaythree'], true) => 3,
            default => 1,
        };

        try {
            $live = app(\App\Services\MarketplaceManager\EbayPortalListingStatusSync::class)->activeParentListings($store);
        } catch (\Throwable) {
            return $rows;
        }

        $byId = [];
        foreach ($rows as $i => $row) {
            $byId[$row['id']] = $i;
        }
        foreach ($live as $item) {
            if (isset($byId[$item['id']])) {
                $i = $byId[$item['id']];
                $rows[$i]['title'] = $item['title'] !== '' ? $item['title'] : $rows[$i]['title'];
                if ($item['parent'] !== '') {
                    $rows[$i]['parent'] = $item['parent'];
                }
                $rows[$i]['skus'] = array_values(array_unique(array_merge($rows[$i]['skus'], $item['skus'])));
                $rows[$i]['sku_count'] = max($rows[$i]['sku_count'], $item['sku_count'], count($rows[$i]['skus']));

                continue;
            }
            $rows[] = $item;
        }

        return $rows;
    }
}
