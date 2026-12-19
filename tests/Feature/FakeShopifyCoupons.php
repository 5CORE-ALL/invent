<?php

namespace Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Stateful fake of the Shopify Admin GraphQL discount API, one state per store host. No real Shopify call is ever made
 * (Http::fake with a catch-all). It records every request so tests can assert exactly which operations were sent.
 */
class FakeShopifyCoupons
{
    public const MUTATIONS = ['discountCodeBasicCreate', 'discountCodeBasicUpdate', 'discountCodeActivate', 'discountCodeDeactivate'];

    /** @var array<string, array<string, mixed>> */
    public array $stores = [];

    /** Called as fn(string $op, string $host) right before a MUTATION is processed (lets a test inspect local state at that instant). */
    public ?\Closure $beforeMutation = null;

    /** @var list<array{host: string, url: string, op: string, vars: array<string, mixed>, token: ?string, query: string}> */
    public array $requests = [];

    /** @param  array<string, string>  $variants gid => sku */
    public function addStore(string $host, string $token, array $scopes, array $variants): void
    {
        $this->stores[$host] = [
            'token' => $token, 'scopes' => $scopes, 'variants' => $variants, 'discounts' => [], 'seq' => 1000 * (1 + count($this->stores)), // distinct id ranges per shop, like real shops
            // behaviour switches
            'throttle' => 0, 'throttle_mutation' => 0, 'http429' => 0, 'timeout_on_mutation' => false, 'timeout_after_apply' => false, 'read_timeouts' => 0,
            'http500_on_mutation' => false, 'ignore_percentage' => false, 'no_id' => false, 'deny_query' => null,
            'deny_mutation' => false, 'reject_variants' => false, 'create_taken' => false, 'create_user_error' => false,
            // Shopify says "ok" to an update but silently ignores productVariantsToRemove (the exact thing the read-back must catch)
            'remove_noop' => false,
            // Shopify refuses every discountCodeBasicUpdate with a userError (nothing is applied)
            'update_user_error' => false,
            // the update IS applied, then the response is a 500 (outcome unknown to the caller)
            'http500_after_apply' => false,
            // the update is applied but the very next read of the discount times out
            'fail_read_after_write' => 0,
            // Realistic status: derived from startsAt / endsAt at read time (like Shopify) instead of a stored flag
            'derive_status' => false,
            // discountCodeActivate behaviour switches (only with derive_status): refuse with a userError / say ok but do nothing / activate but wipe endsAt
            'activate_user_error' => false, 'activate_noop' => false, 'activate_moves_end' => false,
        ];
    }

    /** Change one field of a stored discount (e.g. 'whole_products', 'variants_overflow', 'status', 'code'). */
    public function setDiscount(string $host, string $id, string $key, mixed $value): void
    {
        $this->stores[$host]['discounts'][$id][$key] = $value;
    }

    public function set(string $host, string $key, mixed $value): void
    {
        $this->stores[$host][$key] = $value;
    }

    /** Pre-existing discount (not created by the app). */
    public function seedDiscount(string $host, string $code, array $variants = [], float $pct = 0.1): string
    {
        $id = 'gid://shopify/DiscountCodeNode/'.(++$this->stores[$host]['seq']);
        $this->stores[$host]['discounts'][$id] = [
            'title' => 'Manual '.$code, 'code' => $code, 'startsAt' => '2026-01-01T00:00:00Z', 'endsAt' => null, 'usageLimit' => null,
            'once' => false, 'pct' => $pct, 'variants' => $variants, 'status' => 'ACTIVE', 'used' => 0,
        ];

        return $id;
    }

    public function install(): void
    {
        Http::fake(fn (Request $r) => $this->handle($r));
    }

    /** @return list<string> operation names of every mutation request */
    public function mutations(?string $host = null): array
    {
        return array_values(array_map(fn ($q) => $q['op'], array_filter($this->requests, fn ($q) => in_array($q['op'], self::MUTATIONS, true) && ($host === null || $q['host'] === $host))));
    }

    public function count(string $op, ?string $host = null): int
    {
        return count(array_filter($this->requests, fn ($q) => $q['op'] === $op && ($host === null || $q['host'] === $host)));
    }

    public function discounts(string $host): array
    {
        $out = $this->stores[$host]['discounts'];
        foreach ($out as $id => $d) {
            $out[$id]['status'] = $this->statusOf($this->stores[$host], $d);   // derived (like Shopify) when the store runs in derive_status mode
        }

        return $out;
    }

    private function gql(array $data, array $extra = [])
    {
        return Http::response(['data' => $data] + $extra, 200, ['X-Shopify-API-Version' => '2026-10']);
    }

    private function denied(string $field, string $scope)
    {
        return Http::response(['errors' => [['message' => 'Access denied for '.$field.' field. Required access: `'.$scope.'` access scope.', 'extensions' => ['code' => 'ACCESS_DENIED']]]], 200);
    }

    private function op(string $q): string
    {
        foreach (array_merge(self::MUTATIONS, ['currentAppInstallation', 'codeDiscountNodeByCode', 'codeDiscountNode(', 'nodes(ids', 'productVariants(']) as $name) {
            if (str_contains($q, $name)) {
                return rtrim($name, '(');
            }
        }

        return 'unknown';
    }

    private function hasScope(array $s, string $need): bool
    {
        if (in_array($need, $s['scopes'], true)) {
            return true;
        }

        return str_starts_with($need, 'read_') && in_array('write_'.substr($need, 5), $s['scopes'], true);
    }

    private function handle(Request $r)
    {
        $host = (string) parse_url($r->url(), PHP_URL_HOST);
        $body = $r->data();
        $query = (string) ($body['query'] ?? '');
        $vars = (array) ($body['variables'] ?? []);
        $op = $this->op($query);
        $this->requests[] = ['host' => $host, 'url' => $r->url(), 'op' => $op, 'vars' => $vars, 'token' => $r->header('X-Shopify-Access-Token')[0] ?? null, 'query' => $query];

        if (! isset($this->stores[$host])) {
            return Http::response('not found', 404);
        }
        $s = &$this->stores[$host];
        if (($r->header('X-Shopify-Access-Token')[0] ?? null) !== $s['token']) {
            return Http::response(['errors' => '[API] Invalid API key or access token (unrecognized login or wrong password)'], 401);
        }
        $isMutation = in_array($op, self::MUTATIONS, true);
        if ($isMutation && $this->beforeMutation) {
            ($this->beforeMutation)($op, $host);
        }

        if (! $isMutation && $s['read_timeouts'] > 0) {
            $s['read_timeouts']--;
            throw new ConnectionException('cURL error 28: Operation timed out');
        }
        if ($isMutation && $s['timeout_on_mutation']) {
            throw new ConnectionException('cURL error 28: Operation timed out');
        }
        if ($s['http429'] > 0) {
            $s['http429']--;

            return Http::response('Throttled', 429, ['Retry-After' => '2']);
        }
        if ($s['throttle'] > 0) {
            $s['throttle']--;

            return Http::response(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]], 'extensions' => ['cost' => ['requestedQueryCost' => 100, 'throttleStatus' => ['maximumAvailable' => 1000, 'currentlyAvailable' => 50, 'restoreRate' => 50]]]], 200);
        }
        if ($isMutation && $s['throttle_mutation'] > 0) {
            $s['throttle_mutation']--;

            return Http::response(['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]], 200);
        }
        if ($isMutation && $s['http500_on_mutation']) {
            return Http::response('boom', 500);
        }

        if ($isMutation && $s['deny_mutation']) {
            return $this->denied($op, 'write_discounts'); // the scope list claims it, Shopify refuses the call
        }

        switch ($op) {
            case 'currentAppInstallation':
                return $this->gql(['currentAppInstallation' => ['accessScopes' => array_map(fn ($h) => ['handle' => $h], $s['scopes'])]]);

            case 'nodes(ids':
            case 'nodes':
                if (! $this->hasScope($s, 'read_products')) {
                    return $this->denied('nodes', 'read_products');
                }
                $nodes = [];
                foreach ((array) ($vars['ids'] ?? []) as $id) {
                    $nodes[] = isset($s['variants'][$id]) ? ['id' => $id, 'sku' => $s['variants'][$id], 'product' => ['id' => 'gid://shopify/Product/'.substr((string) $id, -4)]] : null;
                }

                return $this->gql(['nodes' => $nodes]);

            case 'productVariants':
                if (! $this->hasScope($s, 'read_products')) {
                    return $this->denied('productVariants', 'read_products');
                }
                $term = '';
                if (preg_match('/sku:"(.*)"/', (string) ($vars['q'] ?? ''), $m)) {
                    $term = stripcslashes($m[1]);
                }
                $nodes = [];
                foreach ($s['variants'] as $id => $sku) {
                    if (strcasecmp($sku, $term) === 0) {
                        $nodes[] = ['id' => $id, 'sku' => $sku, 'product' => ['id' => 'gid://shopify/Product/'.substr($id, -4)]];
                    }
                }

                return $this->gql(['productVariants' => ['nodes' => $nodes]]);

            case 'codeDiscountNodeByCode':
                if ($s['deny_query'] === 'read' || ! $this->hasScope($s, 'read_discounts')) {
                    return $this->denied('codeDiscountNodeByCode', 'read_discounts');
                }
                foreach ($s['discounts'] as $id => $d) {
                    if (strcasecmp($d['code'], (string) ($vars['c'] ?? '')) === 0) {
                        return $this->gql(['codeDiscountNodeByCode' => ['id' => $id, 'codeDiscount' => ['__typename' => 'DiscountCodeBasic', 'title' => $d['title']]]]);
                    }
                }

                return $this->gql(['codeDiscountNodeByCode' => null]);

            case 'codeDiscountNode':
                if ($s['deny_query'] === 'read' || ! $this->hasScope($s, 'read_discounts')) {
                    return $this->denied('codeDiscountNode', 'read_discounts');
                }
                $id = (string) ($vars['id'] ?? '');
                if (! isset($s['discounts'][$id])) {
                    return $this->gql(['codeDiscountNode' => null]);
                }

                return $this->gql(['codeDiscountNode' => $this->nodeShape($s, $id)]);

            case 'discountCodeBasicCreate':
                if (! $this->hasScope($s, 'write_discounts')) {
                    return $this->denied('discountCodeBasicCreate', 'write_discounts');
                }
                $in = (array) ($vars['d'] ?? []);
                if ($s['create_taken']) {
                    return $this->gql(['discountCodeBasicCreate' => ['codeDiscountNode' => null, 'userErrors' => [['field' => ['basicCodeDiscount', 'code'], 'code' => 'TAKEN', 'message' => 'Code must be unique.']]]]);
                }
                if ($s['create_user_error']) {
                    // even with an id in the payload, userErrors mean failure
                    return $this->gql(['discountCodeBasicCreate' => ['codeDiscountNode' => ['id' => 'gid://shopify/DiscountCodeNode/1'], 'userErrors' => [['field' => ['basicCodeDiscount', 'startsAt'], 'code' => 'INVALID', 'message' => 'Starts at is invalid']]]]);
                }
                foreach ($s['discounts'] as $d) {
                    if (strcasecmp($d['code'], (string) ($in['code'] ?? '')) === 0) {
                        return $this->gql(['discountCodeBasicCreate' => ['codeDiscountNode' => null, 'userErrors' => [['field' => ['basicCodeDiscount', 'code'], 'code' => 'TAKEN', 'message' => 'Code must be unique. Please try a different code.']]]]);
                    }
                }
                $add = (array) data_get($in, 'customerGets.items.products.productVariantsToAdd', []);
                foreach ($add as $v) {
                    if (! isset($s['variants'][$v])) {
                        return $this->gql(['discountCodeBasicCreate' => ['codeDiscountNode' => null, 'userErrors' => [['field' => ['basicCodeDiscount', 'customerGets', 'items', 'products', 'productVariantsToAdd'], 'code' => 'INVALID', 'message' => 'Product variant does not exist.']]]]);
                    }
                }
                $id = 'gid://shopify/DiscountCodeNode/'.(++$s['seq']);
                $s['discounts'][$id] = [
                    'title' => (string) ($in['title'] ?? ''), 'code' => (string) $in['code'], 'startsAt' => (string) $in['startsAt'], 'endsAt' => $in['endsAt'] ?? null,
                    'usageLimit' => $in['usageLimit'] ?? null, 'once' => (bool) ($in['appliesOncePerCustomer'] ?? false),
                    'pct' => $s['ignore_percentage'] ? 0.5 : (float) data_get($in, 'customerGets.value.percentage'), 'variants' => $add, 'status' => 'ACTIVE', 'used' => 0,
                ];
                if ($s['timeout_after_apply']) {
                    $s['timeout_after_apply'] = false;
                    throw new ConnectionException('cURL error 28: Operation timed out after the change was applied');
                }

                return $this->gql(['discountCodeBasicCreate' => ['codeDiscountNode' => $s['no_id'] ? null : ['id' => $id], 'userErrors' => []]]);

            case 'discountCodeBasicUpdate':
                if (! $this->hasScope($s, 'write_discounts')) {
                    return $this->denied('discountCodeBasicUpdate', 'write_discounts');
                }
                $id = (string) ($vars['id'] ?? '');
                if (! isset($s['discounts'][$id])) {
                    return $this->gql(['discountCodeBasicUpdate' => ['codeDiscountNode' => null, 'userErrors' => [['field' => ['id'], 'code' => 'INVALID', 'message' => 'Discount does not exist']]]]);
                }
                $in = (array) ($vars['d'] ?? []);
                if ($s['update_user_error']) {
                    return $this->gql(['discountCodeBasicUpdate' => ['codeDiscountNode' => null, 'userErrors' => [['field' => ['basicCodeDiscount', 'customerGets', 'items'], 'code' => 'INVALID', 'message' => 'Update refused.']]]]);
                }
                $d = &$s['discounts'][$id];
                foreach ((array) data_get($in, 'customerGets.items.products.productVariantsToAdd', []) as $v) {
                    if (! isset($s['variants'][$v]) || $s['reject_variants']) {
                        return $this->gql(['discountCodeBasicUpdate' => ['codeDiscountNode' => null, 'userErrors' => [['field' => ['basicCodeDiscount', 'customerGets', 'items'], 'code' => 'INVALID', 'message' => 'Product variant does not exist.']]]]);
                    }
                    $d['variants'][] = $v;
                }
                $d['variants'] = array_values(array_unique($d['variants']));
                $rm = (array) data_get($in, 'customerGets.items.products.productVariantsToRemove', []);
                if (! $s['remove_noop']) {
                    $d['variants'] = array_values(array_diff($d['variants'], $rm));
                }
                if (data_get($in, 'customerGets.value.percentage') !== null && ! $s['ignore_percentage']) {
                    $d['pct'] = (float) data_get($in, 'customerGets.value.percentage');
                }
                foreach (['title' => 'title', 'startsAt' => 'startsAt', 'endsAt' => 'endsAt', 'usageLimit' => 'usageLimit'] as $k => $f) {
                    if (array_key_exists($k, $in)) {
                        $d[$f] = $in[$k];
                    }
                }
                if (array_key_exists('appliesOncePerCustomer', $in)) {
                    $d['once'] = (bool) $in['appliesOncePerCustomer'];
                }
                if ($s['http500_after_apply']) {
                    $s['http500_after_apply'] = false;

                    return Http::response('boom after apply', 500);
                }
                if ($s['fail_read_after_write'] > 0) {
                    $s['read_timeouts'] = $s['fail_read_after_write'];
                    $s['fail_read_after_write'] = 0;
                }

                return $this->gql(['discountCodeBasicUpdate' => ['codeDiscountNode' => ['id' => $id], 'userErrors' => []]]);

            case 'discountCodeActivate':
            case 'discountCodeDeactivate':
                if (! $this->hasScope($s, 'write_discounts')) {
                    return $this->denied($op, 'write_discounts');
                }
                $id = (string) ($vars['id'] ?? '');
                if (isset($s['discounts'][$id])) {
                    $on = $op === 'discountCodeActivate';
                    if ($on) {
                        if ($s['activate_user_error']) {
                            return $this->gql([$op => ['codeDiscountNode' => null, 'userErrors' => [['field' => ['id'], 'code' => 'INVALID', 'message' => 'Discount cannot be activated.']]]]);
                        }
                        if (! $s['activate_noop']) {
                            $far = gmdate('Y-m-d\TH:i:s\Z', time() + 86400 * 365);
                            if ($s['derive_status']) {
                                $s['discounts'][$id]['endsAt'] = $s['activate_moves_end'] ? $far : null;   // an expired code is switched on by dropping / moving its end date
                            } else {
                                $s['discounts'][$id]['status'] = 'ACTIVE';
                                if ($s['activate_moves_end']) {
                                    $s['discounts'][$id]['endsAt'] = $far;
                                }
                            }
                        }
                    } else {
                        $s['discounts'][$id]['status'] = 'EXPIRED';
                        $s['discounts'][$id]['endsAt'] = gmdate('Y-m-d\TH:i:s\Z'); // Shopify: deactivate sets endsAt to now
                    }
                }

                return $this->gql([$op => ['codeDiscountNode' => ['id' => $id], 'userErrors' => []]]);
        }

        return Http::response(['errors' => [['message' => 'unexpected request in the fake: '.mb_substr($query, 0, 80)]]], 200);
    }

    private function statusOf(array $s, array $d): string
    {
        if (empty($s['derive_status'])) {
            return $d['status'];
        }
        $now = time();
        if (! empty($d['endsAt']) && strtotime((string) $d['endsAt']) <= $now) {
            return 'EXPIRED';
        }
        if (! empty($d['startsAt']) && strtotime((string) $d['startsAt']) > $now) {
            return 'SCHEDULED';
        }

        return 'ACTIVE';
    }

    private function nodeShape(array $s, string $id): array
    {
        $d = $s['discounts'][$id];

        return [
            'id' => $id,
            'codeDiscount' => [
                '__typename' => 'DiscountCodeBasic', 'title' => $d['title'], 'status' => $this->statusOf($s, $d), 'startsAt' => $d['startsAt'], 'endsAt' => $d['endsAt'],
                'usageLimit' => $d['usageLimit'], 'appliesOncePerCustomer' => $d['once'], 'asyncUsageCount' => $d['used'], 'totalSales' => null,
                'codes' => ['nodes' => [['code' => $d['code']]]],
                'customerGets' => [
                    'value' => ['__typename' => 'DiscountPercentage', 'percentage' => $d['pct']],
                    'items' => ['__typename' => 'DiscountProducts',
                        'products' => ['nodes' => ! empty($d['whole_products']) ? [['id' => 'gid://shopify/Product/9']] : []],
                        'productVariants' => [
                            'nodes' => array_map(fn ($v) => ['id' => $v, 'sku' => $s['variants'][$v] ?? ''], $d['variants']),
                            'pageInfo' => ['hasNextPage' => ! empty($d['variants_overflow'])],
                        ]],
                ],
            ],
        ];
    }
}
