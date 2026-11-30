<?php

namespace App\Services\MarketplaceManager;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Strict pre-create duplicate guard for marketplace → Shopify order push.
 *
 * Searches Shopify for an existing order matching channel order id / number
 * (name, tag, note, note attribute). Fail-closed: API errors block create.
 */
trait FindsExistingShopifyOrderByChannelRef
{
    /**
     * @param  array{store_url?: string, token?: string}  $config
     * @param  list<string>  $refs  Channel order ids / numbers to match
     * @param  list<string>  $tagPrefixes  e.g. ['temu-'] → tag "temu-{ref}"
     * @param  list<string>  $noteAttributeKeys  e.g. ['temu_order_id']
     * @return array{id: ?string, matched_by: ?string, error: ?string}
     */
    protected function findExistingShopifyOrderByRefs(
        array $config,
        array $refs,
        array $tagPrefixes = [],
        array $noteAttributeKeys = [],
        string $logContext = 'ShopifyDuplicateCheck'
    ): array {
        $storeUrl = trim((string) ($config['store_url'] ?? ''));
        $token = trim((string) ($config['token'] ?? ''));
        if ($storeUrl === '' || $token === '') {
            return [
                'id' => null,
                'matched_by' => null,
                'error' => 'Shopify store credentials are not configured — cannot run duplicate check.',
            ];
        }

        $candidates = [];
        foreach ($refs as $ref) {
            $ref = trim((string) $ref);
            if ($ref === '') {
                continue;
            }
            $candidates[$ref] = true;
            $stripped = ltrim($ref, '#');
            if ($stripped !== '' && $stripped !== $ref) {
                $candidates[$stripped] = true;
            }
        }
        $candidates = array_map('strval', array_keys($candidates));
        if ($candidates === []) {
            return [
                'id' => null,
                'matched_by' => null,
                'error' => 'No channel order id available for duplicate check.',
            ];
        }

        // 1) REST name lookup only when the ref can be a Shopify #name (short digits).
        // Channel ids like Faire bo_*, Amazon 113-…-… never match Shopify names and burn the 2 req/s budget.
        foreach ($candidates as $ref) {
            if (! $this->looksLikeShopifyOrderName($ref)) {
                continue;
            }
            $byName = $this->shopifyRestFindOrderByName($storeUrl, $token, $ref, $logContext);
            if (($byName['error'] ?? null) !== null) {
                return $byName;
            }
            if (! empty($byName['id'])) {
                return $byName;
            }
            usleep(550000);
        }

        // 2) GraphQL search: name / tag / note / custom attribute value.
        $gql = $this->shopifyGraphqlFindOrderByRefs(
            $storeUrl,
            $token,
            $candidates,
            $tagPrefixes,
            $noteAttributeKeys,
            $logContext
        );
        if (! empty($gql['id'])) {
            return $gql;
        }

        $graphqlFailed = ($gql['error'] ?? null) !== null;
        if (! $graphqlFailed) {
            return ['id' => null, 'matched_by' => null, 'error' => null];
        }

        // GraphQL is down — REST name + tags must both finish before create is allowed.
        $nameSearchCompleted = false;
        foreach ($candidates as $ref) {
            if (! $this->looksLikeShopifyOrderName($ref)) {
                continue;
            }
            $byName = $this->shopifyRestFindOrderByName($storeUrl, $token, $ref, $logContext);
            if (($byName['error'] ?? null) !== null) {
                return $byName;
            }
            $nameSearchCompleted = true;
            if (! empty($byName['id'])) {
                return $byName;
            }
        }

        $tagSearchCompleted = false;
        foreach ($candidates as $ref) {
            $raw = ltrim(trim($ref), '#');
            if ($raw === '' || preg_match('/^TT2?-\d+$/i', $raw) === 1) {
                continue;
            }
            foreach ($tagPrefixes as $prefix) {
                $tag = trim((string) $prefix).$raw;
                if ($tag === $raw) {
                    continue;
                }
                $byTag = $this->shopifyRestFindOrderByTag($storeUrl, $token, $tag, $logContext);
                if (($byTag['error'] ?? null) !== null) {
                    return $byTag;
                }
                $tagSearchCompleted = true;
                if (! empty($byTag['id'])) {
                    return $byTag;
                }
            }
        }

        // Both REST fallbacks finished with no match — this channel order is not in Shopify.
        if ($tagSearchCompleted && ($nameSearchCompleted || ! $this->candidatesIncludeShopifyName($candidates))) {
            Log::info($logContext.': GraphQL duplicate check failed; REST name/tags found no copy — create allowed', [
                'error' => $gql['error'],
                'refs' => $candidates,
            ]);

            return ['id' => null, 'matched_by' => null, 'error' => null];
        }

        Log::warning($logContext.': duplicate check incomplete — create blocked', [
            'error' => $gql['error'],
            'refs' => $candidates,
        ]);

        return [
            'id' => null,
            'matched_by' => null,
            'error' => (string) ($gql['error'] ?? 'Shopify duplicate check failed'),
        ];
    }

    /**
     * Recheck Shopify immediately before POST. Never create if the channel order already exists.
     *
     * @param  list<string>  $refs
     * @param  list<string>  $tagPrefixes
     * @param  list<string>  $noteAttributeKeys
     */
    protected function postOrderGuarded(
        array $config,
        array $payload,
        array $refs,
        array $tagPrefixes,
        array $noteAttributeKeys,
        string $logContext,
        ?string $localShopifyId = null
    ): ?string {
        $localShopifyId = trim((string) $localShopifyId);
        if ($localShopifyId !== '') {
            if (property_exists($this, 'lastDuplicateLinkMessage')) {
                $this->lastDuplicateLinkMessage = 'Already imported locally.';
            }

            return $localShopifyId;
        }

        return $this->createShopifyOrderOnce(
            $logContext,
            $refs,
            function () use ($config, $refs, $tagPrefixes, $noteAttributeKeys, $logContext) {
                return $this->findExistingShopifyOrderByRefs($config, $refs, $tagPrefixes, $noteAttributeKeys, $logContext);
            },
            fn () => $this->postOrder($config, $payload)
        );
    }

    /**
     * Claim the marketplace order, re-check Shopify, then create — so two processes can
     * never both create it. A null return with "Push blocked to avoid duplicates" in
     * lastFailureReason means retry later (the job treats it as retryable).
     *
     * @param  list<string>  $refs
     * @param  callable(): array{id: ?string, matched_by: ?string, error: ?string}  $findExisting
     * @param  callable(): ?string  $create
     */
    protected function createShopifyOrderOnce(string $logContext, array $refs, callable $findExisting, callable $create): ?string
    {
        $claim = ShopifyOrderCreateClaim::claim($logContext, $refs);
        if ($claim['state'] === 'exists') {
            if (property_exists($this, 'lastDuplicateLinkMessage')) {
                $this->lastDuplicateLinkMessage = 'Already created on Shopify as '.$claim['shopify_order_id'].' (create claim). Create skipped.';
            }
            Log::info($logContext.': Shopify order already created for this marketplace order — linking', [
                'shopify_order_id' => $claim['shopify_order_id'],
                'refs' => $refs,
            ]);

            return (string) $claim['shopify_order_id'];
        }
        if ($claim['state'] === 'busy') {
            $this->lastFailureReason = 'Another import is creating this order on Shopify right now. Push blocked to avoid duplicates.';
            if (property_exists($this, 'lastApiStatus')) {
                $this->lastApiStatus = null;
            }
            Log::info($logContext.': create already in progress elsewhere — skipped', ['refs' => $refs]);

            return null;
        }

        try {
            $existing = $findExisting();
        } catch (\Throwable $e) {
            ShopifyOrderCreateClaim::release($logContext, $refs);
            throw $e;
        }
        if (($existing['error'] ?? null) !== null) {
            ShopifyOrderCreateClaim::release($logContext, $refs);
            $this->lastFailureReason = $existing['error'].' Push blocked to avoid duplicates.';

            return null;
        }
        if (! empty($existing['id'])) {
            ShopifyOrderCreateClaim::complete($logContext, $refs, (string) $existing['id']);
            if (property_exists($this, 'lastDuplicateLinkMessage')) {
                $this->lastDuplicateLinkMessage = 'Already exists in Shopify as '.$existing['id']
                    .' (matched '.$existing['matched_by'].'). Create skipped.';
            }
            Log::info($logContext.': existing Shopify order found — create skipped', [
                'shopify_order_id' => $existing['id'],
                'matched_by' => $existing['matched_by'],
                'refs' => $refs,
            ]);

            return (string) $existing['id'];
        }
        if ($claim['taken_over']) {
            Log::warning($logContext.': earlier create never confirmed; Shopify search found no copy — creating', ['refs' => $refs]);
        }

        if (property_exists($this, 'lastApiStatus')) {
            $this->lastApiStatus = null;
        }
        $shopifyOrderId = null;
        try {
            $shopifyOrderId = $create();
        } finally {
            $shopifyOrderId = is_string($shopifyOrderId) ? trim($shopifyOrderId) : '';
            if ($shopifyOrderId !== '') {
                ShopifyOrderCreateClaim::complete($logContext, $refs, $shopifyOrderId);
            } elseif (ShopifyOrderCreateClaim::definitelyNotCreated(property_exists($this, 'lastApiStatus') ? $this->lastApiStatus : null)) {
                ShopifyOrderCreateClaim::release($logContext, $refs);
            } else {
                // 5xx / timeout: Shopify may have created it. Keep the claim; after
                // STALE_MINUTES the next attempt searches Shopify again before creating.
                Log::warning($logContext.': Shopify create result unknown — holding claim, will re-search before retrying', [
                    'refs' => $refs,
                    'status' => property_exists($this, 'lastApiStatus') ? $this->lastApiStatus : null,
                    'reason' => property_exists($this, 'lastFailureReason') ? $this->lastFailureReason : null,
                ]);
            }
        }

        return $shopifyOrderId !== '' ? $shopifyOrderId : null;
    }

    /**
     * @return array{id: ?string, matched_by: ?string, error: ?string}
     */
    protected function shopifyRestFindOrderByName(
        string $storeUrl,
        string $token,
        string $name,
        string $logContext
    ): array {
        $name = ltrim(trim($name), '#');
        if ($name === '') {
            return ['id' => null, 'matched_by' => null, 'error' => null];
        }

        try {
            $url = 'https://'.$storeUrl.'/admin/api/2024-01/orders.json';
            $response = $this->shopifyAdminRequest('GET', $url, $token, [
                'query' => [
                    'status' => 'any',
                    'name' => $name,
                    'limit' => 10,
                    'fields' => 'id,name,tags,note,note_attributes',
                ],
                'timeout' => 30,
            ]);

            if (! $response->successful()) {
                $status = $response->status();
                $this->rememberDuplicateCheckHttpStatus($status);
                $msg = 'Shopify duplicate check (name) failed: HTTP '.$status;

                Log::warning($logContext.': REST name search failed', [
                    'name' => $name,
                    'status' => $status,
                    'body' => mb_substr($response->body(), 0, 300),
                ]);

                return ['id' => null, 'matched_by' => null, 'error' => $msg, 'status' => $status];
            }

            $orders = $response->json('orders') ?? [];
            if (! is_array($orders)) {
                return ['id' => null, 'matched_by' => null, 'error' => null];
            }

            foreach ($orders as $order) {
                if (! is_array($order)) {
                    continue;
                }
                if ($this->shopifyOrderMatchesChannelRefs($order, [$name], [], [])) {
                    $id = (string) ($order['id'] ?? '');
                    if ($id !== '') {
                        return [
                            'id' => $id,
                            'matched_by' => 'name:'.($order['name'] ?? $name),
                            'error' => null,
                        ];
                    }
                }
            }

            return ['id' => null, 'matched_by' => null, 'error' => null];
        } catch (\Throwable $e) {
            Log::warning($logContext.': REST name search exception', [
                'name' => $name,
                'error' => $e->getMessage(),
            ]);

            return [
                'id' => null,
                'matched_by' => null,
                'error' => 'Shopify duplicate check (name) failed: '.$e->getMessage(),
            ];
        }
    }

    /**
     * @return array{id: ?string, matched_by: ?string, error: ?string}
     */
    protected function shopifyRestFindOrderByTag(
        string $storeUrl,
        string $token,
        string $tag,
        string $logContext
    ): array {
        $tag = trim($tag);
        if ($tag === '') {
            return ['id' => null, 'matched_by' => null, 'error' => null];
        }

        try {
            $url = 'https://'.$storeUrl.'/admin/api/2024-01/orders.json';
            $response = $this->shopifyAdminRequest('GET', $url, $token, [
                'query' => [
                    'status' => 'any',
                    'tag' => $tag,
                    'limit' => 10,
                    'fields' => 'id,name,tags,note,note_attributes',
                ],
                'timeout' => 30,
            ]);

            if (! $response->successful()) {
                $status = $response->status();
                $this->rememberDuplicateCheckHttpStatus($status);
                $msg = 'Shopify duplicate check (tag) failed: HTTP '.$status;

                Log::warning($logContext.': REST tag search failed', [
                    'tag' => $tag,
                    'status' => $status,
                    'body' => mb_substr($response->body(), 0, 300),
                ]);

                return ['id' => null, 'matched_by' => null, 'error' => $msg, 'status' => $status];
            }

            $orders = $response->json('orders') ?? [];
            if (! is_array($orders)) {
                return ['id' => null, 'matched_by' => null, 'error' => null];
            }

            foreach ($orders as $order) {
                if (! is_array($order)) {
                    continue;
                }
                $id = (string) ($order['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $tagsRaw = $order['tags'] ?? '';
                $tags = is_array($tagsRaw)
                    ? array_map('strval', $tagsRaw)
                    : array_map('trim', explode(',', (string) $tagsRaw));
                foreach ($tags as $existing) {
                    if (strcasecmp((string) $existing, $tag) === 0) {
                        return [
                            'id' => $id,
                            'matched_by' => 'tag:'.$tag,
                            'error' => null,
                        ];
                    }
                }
            }

            return ['id' => null, 'matched_by' => null, 'error' => null];
        } catch (\Throwable $e) {
            Log::warning($logContext.': REST tag search exception', [
                'tag' => $tag,
                'error' => $e->getMessage(),
            ]);

            return [
                'id' => null,
                'matched_by' => null,
                'error' => 'Shopify duplicate check (tag) failed: '.$e->getMessage(),
            ];
        }
    }

    /**
     * @param  list<string>  $candidates
     * @param  list<string>  $tagPrefixes
     * @param  list<string>  $noteAttributeKeys
     * @return array{id: ?string, matched_by: ?string, error: ?string}
     */
    protected function shopifyGraphqlFindOrderByRefs(
        string $storeUrl,
        string $token,
        array $candidates,
        array $tagPrefixes,
        array $noteAttributeKeys,
        string $logContext
    ): array {
        $parts = [];
        foreach ($candidates as $ref) {
            $escaped = $this->escapeShopifySearchValue($ref);
            if ($escaped === '') {
                continue;
            }
            $parts[] = 'name:'.$escaped;
            $parts[] = 'name:#'.$escaped;
            $parts[] = 'note:'.$escaped;
            foreach ($tagPrefixes as $prefix) {
                $tag = $this->escapeShopifySearchValue(trim($prefix).$ref);
                if ($tag !== '') {
                    $parts[] = 'tag:'.$tag;
                }
            }
        }
        $parts = array_values(array_unique($parts));
        if ($parts === []) {
            return ['id' => null, 'matched_by' => null, 'error' => null];
        }

        // Shopify query string OR groups — keep batches small.
        $batches = array_chunk($parts, 8);
        foreach ($batches as $batch) {
            $queryStr = 'status:any AND ('.implode(' OR ', $batch).')';
            $result = $this->shopifyGraphqlOrdersQuery($storeUrl, $token, $queryStr, $logContext);
            if (($result['error'] ?? null) !== null) {
                return $result;
            }
            foreach ($result['orders'] ?? [] as $order) {
                $match = $this->shopifyGraphqlOrderMatches($order, $candidates, $tagPrefixes, $noteAttributeKeys);
                if ($match !== null) {
                    return [
                        'id' => $match['id'],
                        'matched_by' => $match['matched_by'],
                        'error' => null,
                    ];
                }
            }
        }

        return ['id' => null, 'matched_by' => null, 'error' => null];
    }

    /**
     * @return array{orders?: list<array<string, mixed>>, error?: ?string}
     */
    protected function shopifyGraphqlOrdersQuery(
        string $storeUrl,
        string $token,
        string $queryStr,
        string $logContext
    ): array {
        $payload = [
            'query' => <<<'GQL'
query OrdersByRef($q: String!) {
  orders(first: 10, query: $q, sortKey: CREATED_AT, reverse: true) {
    edges {
      node {
        legacyResourceId
        name
        tags
        note
        customAttributes { key value }
      }
    }
  }
}
GQL,
            'variables' => ['q' => $queryStr],
        ];

        try {
            $response = $this->shopifyAdminRequest(
                'POST',
                'https://'.$storeUrl.'/admin/api/2024-01/graphql.json',
                $token,
                ['json' => $payload, 'timeout' => 45]
            );

            if (! $response->successful()) {
                $status = $response->status();
                $this->rememberDuplicateCheckHttpStatus($status);
                $msg = 'Shopify duplicate check (search) failed: HTTP '.$status;
                Log::warning($logContext.': GraphQL search failed', [
                    'status' => $status,
                    'query' => $queryStr,
                    'body' => mb_substr($response->body(), 0, 400),
                ]);

                return ['error' => $msg, 'status' => $status];
            }

            $json = $response->json() ?? [];
            if (! empty($json['errors']) && is_array($json['errors'])) {
                $first = (string) ($json['errors'][0]['message'] ?? 'GraphQL error');
                if (stripos($first, 'throttl') !== false) {
                    for ($retry = 1; $retry <= 3; $retry++) {
                        usleep($retry * 2000000);
                        $response = $this->shopifyAdminRequest(
                            'POST',
                            'https://'.$storeUrl.'/admin/api/2024-01/graphql.json',
                            $token,
                            ['json' => $payload, 'timeout' => 45]
                        );
                        $json = $response->json() ?? [];
                        $retryFirst = (string) ($json['errors'][0]['message'] ?? '');
                        if ($response->successful() && (empty($json['errors']) || stripos($retryFirst, 'throttl') === false)) {
                            break;
                        }
                    }
                }
            }
            if (! empty($json['errors']) && is_array($json['errors'])) {
                $first = (string) ($json['errors'][0]['message'] ?? 'GraphQL error');
                Log::warning($logContext.': GraphQL errors', [
                    'query' => $queryStr,
                    'errors' => $json['errors'],
                ]);

                if (stripos($first, 'throttl') !== false) {
                    $this->rememberDuplicateCheckHttpStatus(429);

                    return ['error' => 'Shopify duplicate check (search) failed: '.$first, 'status' => 429];
                }

                return ['error' => 'Shopify duplicate check (search) failed: '.$first];
            }

            $edges = $json['data']['orders']['edges'] ?? [];
            $orders = [];
            if (is_array($edges)) {
                foreach ($edges as $edge) {
                    $node = $edge['node'] ?? null;
                    if (is_array($node)) {
                        $orders[] = $node;
                    }
                }
            }

            return ['orders' => $orders, 'error' => null];
        } catch (\Throwable $e) {
            Log::warning($logContext.': GraphQL search exception', [
                'query' => $queryStr,
                'error' => $e->getMessage(),
            ]);

            return ['error' => 'Shopify duplicate check (search) failed: '.$e->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $order  REST order shape
     * @param  list<string>  $candidates
     * @param  list<string>  $tagPrefixes
     * @param  list<string>  $noteAttributeKeys
     */
    protected function shopifyOrderMatchesChannelRefs(
        array $order,
        array $candidates,
        array $tagPrefixes,
        array $noteAttributeKeys
    ): bool {
        $name = ltrim(trim((string) ($order['name'] ?? '')), '#');
        $note = (string) ($order['note'] ?? '');
        $tagsRaw = $order['tags'] ?? '';
        $tags = is_array($tagsRaw)
            ? array_map('strval', $tagsRaw)
            : array_map('trim', explode(',', (string) $tagsRaw));
        $attrs = [];
        foreach ($order['note_attributes'] ?? [] as $attr) {
            if (is_array($attr) && isset($attr['name'])) {
                $attrs[(string) $attr['name']] = (string) ($attr['value'] ?? '');
            }
        }

        foreach ($candidates as $ref) {
            $ref = ltrim(trim($ref), '#');
            if ($ref === '') {
                continue;
            }
            if (strcasecmp($name, $ref) === 0) {
                return true;
            }
            if ($note !== '' && str_contains($note, $ref)) {
                return true;
            }
            foreach ($tags as $tag) {
                if (strcasecmp((string) $tag, $ref) === 0) {
                    return true;
                }
                foreach ($tagPrefixes as $prefix) {
                    if (strcasecmp((string) $tag, trim($prefix).$ref) === 0) {
                        return true;
                    }
                }
            }
            foreach ($noteAttributeKeys as $key) {
                if (isset($attrs[$key]) && strcasecmp($attrs[$key], $ref) === 0) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $node  GraphQL order node
     * @param  list<string>  $candidates
     * @param  list<string>  $tagPrefixes
     * @param  list<string>  $noteAttributeKeys
     * @return array{id: string, matched_by: string}|null
     */
    protected function shopifyGraphqlOrderMatches(
        array $node,
        array $candidates,
        array $tagPrefixes,
        array $noteAttributeKeys
    ): ?array {
        $id = trim((string) ($node['legacyResourceId'] ?? ''));
        if ($id === '') {
            return null;
        }

        $restShape = [
            'id' => $id,
            'name' => $node['name'] ?? '',
            'note' => $node['note'] ?? '',
            'tags' => $node['tags'] ?? [],
            'note_attributes' => [],
        ];
        foreach ($node['customAttributes'] ?? [] as $attr) {
            if (is_array($attr)) {
                $restShape['note_attributes'][] = [
                    'name' => $attr['key'] ?? '',
                    'value' => $attr['value'] ?? '',
                ];
            }
        }

        if (! $this->shopifyOrderMatchesChannelRefs($restShape, $candidates, $tagPrefixes, $noteAttributeKeys)) {
            return null;
        }

        return [
            'id' => $id,
            'matched_by' => 'search:'.(string) ($node['name'] ?? $id),
        ];
    }

    protected function escapeShopifySearchValue(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        // Keep search tokens safe; wrap in quotes when special chars present.
        if (preg_match('/[\s:#\-]/', $value)) {
            $value = str_replace('"', '', $value);

            return '"'.$value.'"';
        }

        return $value;
    }

    protected function rememberDuplicateCheckHttpStatus(int $status): void
    {
        if (property_exists($this, 'lastApiStatus')) {
            $this->lastApiStatus = $status;
        }
    }

    /**
     * Shopify Admin names are typically short numeric (#334042). Channel ids are not.
     */
    protected function looksLikeShopifyOrderName(string $ref): bool
    {
        $ref = ltrim(trim($ref), '#');

        if ($ref === '') {
            return false;
        }
        if (preg_match('/^\d{1,12}$/', $ref) === 1) {
            return true;
        }

        // TikTok Shopify names are #TT-{id} / #TT2-{id}, not the raw 18-digit id.
        return preg_match('/^TT2?-\d+$/i', $ref) === 1;
    }

    /**
     * @param  list<string>  $candidates
     */
    protected function candidatesIncludeShopifyName(array $candidates): bool
    {
        foreach ($candidates as $ref) {
            if ($this->looksLikeShopifyOrderName((string) $ref)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{query?: array<string, mixed>, json?: array<string, mixed>, timeout?: int}  $options
     */
    protected function shopifyAdminRequest(string $method, string $url, string $token, array $options = [])
    {
        $last = null;
        $timeout = (int) ($options['timeout'] ?? 30);
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                $req = Http::withoutVerifying()->withHeaders([
                    'X-Shopify-Access-Token' => $token,
                    'Content-Type' => 'application/json',
                ])->timeout($timeout);
                $last = strtoupper($method) === 'POST'
                    ? $req->post($url, $options['json'] ?? [])
                    : $req->get($url, $options['query'] ?? []);
            } catch (\Throwable $e) {
                if ($attempt >= 5) {
                    throw $e;
                }
                usleep(max(1500000, $attempt * 1000000));
                continue;
            }
            if ($last->status() !== 429) {
                return $last;
            }
            $wait = (int) ($last->header('Retry-After') ?: (2 * $attempt));
            usleep(max(2000000, min(20000000, $wait * 1000000)));
        }

        return $last;
    }
}
