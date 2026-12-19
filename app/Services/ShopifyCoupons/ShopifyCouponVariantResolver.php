<?php

namespace App\Services\ShopifyCoupons;

use App\Models\ShopifySku;
use App\Models\ShopifyPlsVariant;

/**
 * SKU -> Shopify variant id for ONE account. The local tables are only a HINT: every id is read back from THAT account's
 * own store (read-only `nodes` query) and must exist there with the same SKU, otherwise it is rejected. So an id from
 * another store (B2C vs PLS vs B5C), a deleted variant or a wrong id can never reach a coupon. When there is no usable
 * local mapping (always the case for B5C) the store is searched by SKU and the match must be unique and exact.
 *
 * Read-only: this class never writes to Shopify or to the database.
 */
class ShopifyCouponVariantResolver
{
    public const GID_VARIANT = '#^gid://shopify/ProductVariant/\d+$#';

    /**
     * @param  list<string>  $skus
     * @return array{resolved: list<array{sku: string, variant_gid: string, product_gid: ?string}>, invalid: list<array{sku: string, reason: string}>}
     */
    public function resolve(ShopifyCouponClient $client, array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map(fn ($s) => trim((string) $s), $skus), fn ($s) => $s !== '')));
        $hints = [];
        foreach ($skus as $sku) {
            $hint = $this->localVariantGid($client->account, $sku);
            if ($hint !== null) {
                $hints[$sku] = $hint;
            }
        }

        $live = $hints === [] ? [] : $this->readVariants($client, array_values(array_unique($hints)));

        $resolved = [];
        $invalid = [];
        $seen = [];
        foreach ($skus as $sku) {
            $found = null;
            if (isset($hints[$sku], $live[$hints[$sku]]) && $this->sameSku($live[$hints[$sku]]['sku'], $sku)) {
                $found = $live[$hints[$sku]];
            } else {
                [$found, $why] = $this->lookupBySku($client, $sku);
                if ($found === null) {
                    $invalid[] = ['sku' => $sku, 'reason' => $why];

                    continue;
                }
            }
            if (isset($seen[$found['id']])) {
                $invalid[] = ['sku' => $sku, 'reason' => 'Duplicate of '.$seen[$found['id']].' (same Shopify variant)'];

                continue;
            }
            $seen[$found['id']] = $sku;
            $resolved[] = ['sku' => $sku, 'variant_gid' => $found['id'], 'product_gid' => $found['product_id']];
        }

        return ['resolved' => $resolved, 'invalid' => $invalid];
    }

    private function sameSku(?string $a, string $b): bool
    {
        return $a !== null && ShopifySku::normalizeSkuForShopifyLookup($a) === ShopifySku::normalizeSkuForShopifyLookup($b);
    }

    /** Local hint for this account only, never from another account's table. */
    private function localVariantGid(string $account, string $sku): ?string
    {
        try {
            $id = null;
            if ($account === ShopifyCouponAccounts::B2C) {
                $id = ShopifySku::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->value('variant_id');
            } elseif ($account === ShopifyCouponAccounts::PLS) {
                $id = ShopifyPlsVariant::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->value('shopify_variant_id');
            }
        } catch (\Throwable) {
            return null; // table missing / not synced: fall back to the live lookup
        }
        $digits = preg_replace('/\D/', '', (string) $id);

        return $digits !== '' ? 'gid://shopify/ProductVariant/'.$digits : null;
    }

    /**
     * @param  list<string>  $gids
     * @return array<string, array{id: string, sku: ?string, product_id: ?string}>
     */
    private function readVariants(ShopifyCouponClient $client, array $gids): array
    {
        $out = [];
        foreach (array_chunk($gids, 50) as $chunk) {
            $data = $client->query(
                'query($ids: [ID!]!) { nodes(ids: $ids) { ... on ProductVariant { id sku product { id } } } }',
                ['ids' => $chunk]
            );
            foreach ((array) ($data['nodes'] ?? []) as $n) {
                if (is_array($n) && ! empty($n['id'])) {
                    $out[(string) $n['id']] = ['id' => (string) $n['id'], 'sku' => $n['sku'] ?? null, 'product_id' => data_get($n, 'product.id')];
                }
            }
        }

        return $out;
    }

    /** @return array{0: ?array{id: string, sku: ?string, product_id: ?string}, 1: string} */
    private function lookupBySku(ShopifyCouponClient $client, string $sku): array
    {
        $q = 'sku:"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $sku).'"';
        $data = $client->query(
            'query($q: String!) { productVariants(first: 5, query: $q) { nodes { id sku product { id } } } }',
            ['q' => $q]
        );
        $hits = [];
        foreach ((array) data_get($data, 'productVariants.nodes', []) as $n) {
            if (is_array($n) && $this->sameSku($n['sku'] ?? null, $sku)) {
                $hits[] = ['id' => (string) $n['id'], 'sku' => $n['sku'] ?? null, 'product_id' => data_get($n, 'product.id')];
            }
        }
        if (count($hits) === 1) {
            return [$hits[0], ''];
        }

        return [null, $hits === [] ? 'SKU not found in the '.ShopifyCouponAccounts::label($client->account).' store' : 'SKU matches more than one variant in the store (ambiguous)'];
    }
}
