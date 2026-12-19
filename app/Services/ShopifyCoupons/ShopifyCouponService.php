<?php

namespace App\Services\ShopifyCoupons;

use App\Models\ShopifyCoupon;
use App\Models\ShopifyCouponAuditLog;
use App\Models\ShopifyCouponItem;
use App\Models\ShopifySku;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * REAL Shopify discount codes (customer types the code at checkout) via the Admin GraphQL discountCodeBasic* API.
 *
 * It does NOT touch prices, inventory, listing status, MAP, price-push jobs or any other marketplace. The only Shopify
 * mutations it can send are the four M_* constants below (create, update, activate, deactivate). Nothing is scheduled.
 *
 * Rules every public write follows:
 *  1. account-specific: credentials, product ids, coupon rows and discount ids are all keyed by the account;
 *  2. scopes are checked first and missing ones are reported (never skipped silently);
 *  3. `shopify_coupons.live_writes` is OFF by default -> the call is a DRY RUN (reads only) and says so;
 *  4. a coupon is reported as created / changed ONLY when Shopify confirmed it AND a follow-up read matches;
 *  5. every attempt, ok or not, is written to the account's audit log.
 */
class ShopifyCouponService
{
    private const M_CREATE = 'mutation($d: DiscountCodeBasicInput!) { discountCodeBasicCreate(basicCodeDiscount: $d) { codeDiscountNode { id } userErrors { field code message } } }';
    private const M_UPDATE = 'mutation($id: ID!, $d: DiscountCodeBasicInput!) { discountCodeBasicUpdate(id: $id, basicCodeDiscount: $d) { codeDiscountNode { id } userErrors { field code message } } }';
    private const M_ACTIVATE = 'mutation($id: ID!) { discountCodeActivate(id: $id) { codeDiscountNode { id } userErrors { field code message } } }';
    private const M_DEACTIVATE = 'mutation($id: ID!) { discountCodeDeactivate(id: $id) { codeDiscountNode { id } userErrors { field code message } } }';

    private const Q_NODE = 'query($id: ID!) { codeDiscountNode(id: $id) { id codeDiscount { __typename
        ... on DiscountCodeBasic { title status startsAt endsAt usageLimit appliesOncePerCustomer asyncUsageCount
            totalSales { amount currencyCode }
            codes(first: 5) { nodes { code } }
            customerGets { value { __typename ... on DiscountPercentage { percentage } }
                items { __typename ... on DiscountProducts {
                    products(first: 1) { nodes { id } }
                    productVariants(first: 100) { nodes { id sku } pageInfo { hasNextPage } } } } } } } } }';
    private const Q_BY_CODE = 'query($c: String!) { codeDiscountNodeByCode(code: $c) { id codeDiscount { __typename ... on DiscountCodeBasic { title } } } }';
    private const Q_SCOPES = 'query { currentAppInstallation { accessScopes { handle } } }';

    public const TITLE_PREFIX = '5C Coupon';

    /** shopify_coupon_items.state for a SKU the L30 sync took off the coupon because it sold (re-enrolment candidate). */
    public const ITEM_REMOVED_SOLD = 'removed_sold';

    public function __construct(
        private readonly ShopifyCouponAccounts $accounts,
        private readonly ShopifyCouponVariantResolver $resolver,
        private readonly ShopifyCouponSales $sales,
    ) {
    }

    // ------------------------------------------------------------------------------------------------------------
    // plumbing
    // ------------------------------------------------------------------------------------------------------------

    /** While true every write path behaves as a dry run, whatever shopify_coupons.live_writes says (read-only previews). */
    private bool $forceDryRun = false;

    public function liveWrites(): bool
    {
        return ! $this->forceDryRun && (bool) config('shopify_coupons.live_writes', false);
    }

    /** Run $fn with all writes forced into dry-run mode, then restore the previous mode (even if $fn throws). */
    public function dryRunOnly(\Closure $fn): mixed
    {
        $prev = $this->forceDryRun;
        $this->forceDryRun = true;
        try {
            return $fn();
        } finally {
            $this->forceDryRun = $prev;
        }
    }

    public function client(string $account): ShopifyCouponClient
    {
        ShopifyCouponAccounts::assertValid($account);
        $c = $this->accounts->credentials($account);

        return new ShopifyCouponClient($account, $c['domain'], $c['token']);
    }

    /**
     * @param  callable(): array<string, mixed>  $fn  returns ['message' => ..., ...]; throws ShopifyCouponException on failure
     * @return array<string, mixed>
     */
    private function guard(string $account, string $action, ?string $actor, callable $fn, ?string $code = null, ?int $couponId = null): array
    {
        try {
            ShopifyCouponAccounts::assertValid($account);
            $r = $fn();
            $r += ['ok' => true, 'kind' => null, 'dry_run' => false];
        } catch (ShopifyCouponException $e) {
            $r = ['ok' => false, 'kind' => $e->kind, 'message' => $e->getMessage(), 'missing_scopes' => $e->missingScopes, 'dry_run' => false] + $e->details;
        } catch (\Throwable $e) {
            Log::warning('ShopifyCoupons: unexpected failure', ['account' => $account, 'action' => $action, 'error' => get_class($e).': '.mb_substr($e->getMessage(), 0, 200)]);
            $r = ['ok' => false, 'kind' => ShopifyCouponException::API_ERROR, 'message' => 'Unexpected error: '.mb_substr($e->getMessage(), 0, 200), 'dry_run' => false];
        }
        $r['account'] = $account;
        $r['action'] = $action;

        // Remember sync-type failures on the coupon row. Typos, bad SKUs or a missing permission do not make a verified coupon "errored".
        $syncKinds = [ShopifyCouponException::TIMEOUT, ShopifyCouponException::API_ERROR, ShopifyCouponException::USER_ERROR, ShopifyCouponException::VERIFICATION_FAILED, ShopifyCouponException::THROTTLED];
        if (! $r['ok'] && in_array($r['kind'] ?? null, $syncKinds, true) && ($couponId ?? ($r['coupon']['id'] ?? null))) {
            ShopifyCoupon::query()->where('account', $account)->whereKey($couponId ?? $r['coupon']['id'])
                ->update(['last_error' => mb_substr((string) $r['message'], 0, 1000), 'last_error_kind' => $r['kind']]);
        }
        $this->audit($account, $action, $r, $actor, $code ?? ($r['coupon']['code'] ?? null), $couponId ?? ($r['coupon']['id'] ?? null));

        return $r;
    }

    /** @param  array<string, mixed>  $r */
    private function audit(string $account, string $action, array $r, ?string $actor, ?string $code, ?int $couponId): void
    {
        try {
            ShopifyCouponAuditLog::query()->create([
                'account' => $account,
                'shopify_coupon_id' => $couponId,
                'code' => $code,
                'action' => $action,
                'ok' => (bool) $r['ok'],
                'dry_run' => (bool) ($r['dry_run'] ?? false),
                'kind' => $r['kind'] ?? null,
                'message' => mb_substr((string) ($r['message'] ?? ''), 0, 2000),
                'details' => array_filter([
                    'missing_scopes' => $r['missing_scopes'] ?? null,
                    'planned' => $r['planned'] ?? null,
                    'invalid' => $r['invalid'] ?? null,
                    'ineligible' => $r['ineligible'] ?? null,
                    'removed' => $r['removed'] ?? null,
                    'added' => $r['added'] ?? null,
                    'held' => $r['held'] ?? null,
                    'data_health' => $r['data_health'] ?? null,
                    'verification' => $r['verification'] ?? null,
                    'skipped' => $r['skipped'] ?? null,
                    'missing_zero' => $r['missing_zero'] ?? null,
                    'coupon_state' => $r['coupon_state'] ?? null,
                    'original_ends_at' => $r['original_ends_at'] ?? null,
                    'reactivated' => ! empty($r['reactivated']) ? true : null,
                ]) ?: null,
                'actor' => $actor,
            ]);
        } catch (\Throwable $e) {
            Log::warning('ShopifyCoupons: audit write failed', ['account' => $account, 'error' => mb_substr($e->getMessage(), 0, 150)]);
        }
        Log::info('ShopifyCoupons '.$action, ['account' => $account, 'code' => $code, 'ok' => (bool) $r['ok'], 'dry_run' => (bool) ($r['dry_run'] ?? false), 'kind' => $r['kind'] ?? null, 'actor' => $actor]);
    }

    /** @return array<string, mixed> */
    private function lockedly(string $account, string $key, callable $fn): array
    {
        $lock = Cache::lock('shopify-coupon:'.$account.':'.$key, 120);
        if (! $lock->get()) {
            throw new ShopifyCouponException(ShopifyCouponException::DUPLICATE, 'Another change to this coupon is already running. Wait a moment and try again.');
        }
        try {
            return $fn();
        } finally {
            $lock->release();
        }
    }

    // ------------------------------------------------------------------------------------------------------------
    // scopes
    // ------------------------------------------------------------------------------------------------------------

    /** @return list<string> */
    private function grantedScopes(ShopifyCouponClient $client): array
    {
        $data = $client->query(self::Q_SCOPES);
        $granted = [];
        foreach ((array) data_get($data, 'currentAppInstallation.accessScopes', []) as $s) {
            $h = strtolower((string) ($s['handle'] ?? ''));
            if ($h !== '') {
                $granted[] = $h;
                if (str_starts_with($h, 'write_')) {
                    $granted[] = 'read_'.substr($h, 6); // Shopify: a write scope also grants the matching read scope
                }
            }
        }

        return array_values(array_unique($granted));
    }

    /** @param  list<string>  $needed */
    private function assertScopes(ShopifyCouponClient $client, array $needed): void
    {
        $missing = array_values(array_diff($needed, $this->grantedScopes($client)));
        if ($missing !== []) {
            throw ShopifyCouponException::missingScope($missing, $client->account);
        }
    }

    /** @return list<string> */
    private function neededScopes(bool $withProducts): array
    {
        return array_values(array_unique(array_merge(
            (array) config('shopify_coupons.required_scopes'),
            $withProducts ? (array) config('shopify_coupons.validation_scopes') : []
        )));
    }

    /**
     * Read-only permission report for one account. Reports missing scopes, never skips the account silently.
     *
     * @return array<string, mixed>
     */
    public function checkScopes(string $account, ?string $actor = null): array
    {
        return $this->guard($account, 'scopes', $actor, function () use ($account) {
            $client = $this->client($account);
            $granted = $this->grantedScopes($client);
            $required = $this->neededScopes(true);
            $missing = array_values(array_diff($required, $granted));

            $r = [
                'ok' => $missing === [],
                'kind' => $missing === [] ? null : ShopifyCouponException::MISSING_SCOPE,
                'shop' => $client->domain(),
                'api_version' => $client->apiVersion(),
                'served_version' => $client->lastServedVersion,
                'granted' => $granted,
                'required' => $required,
                'missing_scopes' => $missing,
                'message' => $missing === []
                    ? ShopifyCouponAccounts::label($account).': all required scopes granted ('.implode(', ', $required).').'
                    : ShopifyCouponAccounts::label($account).': MISSING '.implode(', ', $missing).'.',
            ];

            return $r;
        });
    }

    // ------------------------------------------------------------------------------------------------------------
    // input
    // ------------------------------------------------------------------------------------------------------------

    private function bad(string $message): never
    {
        throw new ShopifyCouponException(ShopifyCouponException::INVALID_INPUT, $message);
    }

    private function normCode(mixed $code): string
    {
        $code = strtoupper(trim((string) $code));
        if (! preg_match('/^[A-Z0-9_-]{3,64}$/', $code)) {
            $this->bad('Coupon code must be 3-64 characters: letters, digits, "-" or "_" (e.g. SAVE05OFF).');
        }

        return $code;
    }

    private function normPct(mixed $pct): float
    {
        if (! is_numeric($pct)) {
            $this->bad('Discount percentage must be a number.');
        }
        $pct = round((float) $pct, 2);
        $min = (float) config('shopify_coupons.min_percent', 1);
        $max = (float) config('shopify_coupons.max_percent', 90);
        if ($pct < $min || $pct > $max) {
            $this->bad('Discount percentage must be between '.$min.' and '.$max.'.');
        }

        return $pct;
    }

    private function normDate(mixed $v, string $label): Carbon
    {
        try {
            return Carbon::parse($v instanceof \DateTimeInterface ? $v->format('c') : (string) $v)->utc();
        } catch (\Throwable) {
            $this->bad($label.' is not a valid date/time.');
        }
    }

    /**
     * @param  mixed  $skus
     * @return list<string>
     */
    private function normSkus(mixed $skus): array
    {
        if (is_string($skus)) {
            $skus = preg_split('/[\r\n,;]+/', $skus) ?: [];
        }
        $out = [];
        foreach ((array) $skus as $s) {
            $s = trim((string) $s);
            if ($s !== '') {
                $out[strtoupper($s)] = $s;
            }
        }
        $out = array_values($out);
        $max = (int) config('shopify_coupons.max_items_per_coupon', 100);
        if (count($out) > $max) {
            $this->bad('A Shopify discount code can target at most '.$max.' products/variants (got '.count($out).').');
        }

        return $out;
    }

    private static function iso(Carbon $d): string
    {
        return $d->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /** Eloquent writes datetimes as-is and reads them in the app timezone, so convert first to keep the same instant. */
    private static function local(?Carbon $d): ?Carbon
    {
        return $d?->copy()->setTimezone((string) config('app.timezone', 'UTC'));
    }

    // ------------------------------------------------------------------------------------------------------------
    // reading (always allowed, read-only)
    // ------------------------------------------------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     *
     * @throws ShopifyCouponException not_found when Shopify has no such code discount
     */
    private function readRemote(ShopifyCouponClient $client, string $discountId): array
    {
        $data = $client->query(self::Q_NODE, ['id' => $discountId]);
        $node = $data['codeDiscountNode'] ?? null;
        if (! is_array($node) || empty($node['id'])) {
            throw new ShopifyCouponException(ShopifyCouponException::NOT_FOUND, 'Shopify has no code discount with id '.$discountId.' in the '.ShopifyCouponAccounts::label($client->account).' store.');
        }
        $d = (array) ($node['codeDiscount'] ?? []);
        if (($d['__typename'] ?? '') !== 'DiscountCodeBasic') {
            throw new ShopifyCouponException(ShopifyCouponException::API_ERROR, 'Discount '.$discountId.' is a '.($d['__typename'] ?? 'unknown').', not an amount-off code discount. Not touched.');
        }
        $itemsType = (string) data_get($d, 'customerGets.items.__typename', '');
        $variants = [];
        foreach ((array) data_get($d, 'customerGets.items.productVariants.nodes', []) as $n) {
            if (! empty($n['id'])) {
                $variants[(string) $n['id']] = (string) ($n['sku'] ?? '');
            }
        }
        $pct = data_get($d, 'customerGets.value.percentage');

        return [
            'discount_id' => (string) $node['id'],
            'title' => (string) ($d['title'] ?? ''),
            'status' => (string) ($d['status'] ?? ''),
            'starts_at' => ! empty($d['startsAt']) ? Carbon::parse($d['startsAt'])->utc() : null,
            'ends_at' => ! empty($d['endsAt']) ? Carbon::parse($d['endsAt'])->utc() : null,
            'usage_limit' => isset($d['usageLimit']) ? (int) $d['usageLimit'] : null,
            'applies_once_per_customer' => (bool) ($d['appliesOncePerCustomer'] ?? false),
            'usage_count' => isset($d['asyncUsageCount']) ? (int) $d['asyncUsageCount'] : null,
            'total_sales' => data_get($d, 'totalSales'),
            'codes' => array_values(array_map(fn ($c) => strtoupper((string) ($c['code'] ?? '')), (array) data_get($d, 'codes.nodes', []))),
            'percentage' => is_numeric($pct) ? round((float) $pct * 100, 2) : null,
            'items_kind' => $itemsType === 'DiscountProducts' ? 'products' : ($itemsType === 'AllDiscountItems' ? 'all' : strtolower($itemsType)),
            'variants' => $variants,
            // The read is capped at 100 variants. If Shopify says there are more, the list is NOT the whole list and nothing may be verified or changed from it.
            'variants_truncated' => (bool) data_get($d, 'customerGets.items.productVariants.pageInfo.hasNextPage', false),
            // A whole-product entitlement is not something this app manages (removing a variant would not remove it).
            'whole_products' => count((array) data_get($d, 'customerGets.items.products.nodes', [])) > 0,
        ];
    }

    /**
     * Before ANY write: the Shopify discount behind our record must really be the managed coupon.
     * Protects unrelated discounts from a wrong / corrupted discount_id.
     *
     * @param  array<string, mixed>  $got
     */
    private function assertManaged(ShopifyCoupon $coupon, array $got): void
    {
        if (! in_array(strtoupper($coupon->code), $got['codes'], true)) {
            throw new ShopifyCouponException(ShopifyCouponException::UNMANAGED, 'Discount '.$got['discount_id'].' on Shopify does not carry the code '.$coupon->code.' (it has: '.($got['codes'] === [] ? 'none' : implode(', ', $got['codes'])).'). It is not the coupon this app manages, so it was NOT touched.');
        }
        if ($got['items_kind'] !== 'products') {
            throw new ShopifyCouponException(ShopifyCouponException::UNMANAGED, 'Coupon '.$coupon->code.' does not target specific variants (it applies to '.$got['items_kind'].'). Not changed.');
        }
        if ($got['whole_products']) {
            throw new ShopifyCouponException(ShopifyCouponException::UNMANAGED, 'Coupon '.$coupon->code.' also targets whole products on Shopify, which this app does not manage. Not changed.');
        }
        if ($got['variants_truncated']) {
            throw new ShopifyCouponException(ShopifyCouponException::UNMANAGED, 'Coupon '.$coupon->code.' lists more than 100 variants on Shopify; the full list cannot be read, so it is not changed.');
        }
    }

    /** @return array{id: string, title: string}|null */
    private function findRemoteByCode(ShopifyCouponClient $client, string $code): ?array
    {
        $data = $client->query(self::Q_BY_CODE, ['c' => $code]);
        $n = $data['codeDiscountNodeByCode'] ?? null;

        return is_array($n) && ! empty($n['id']) ? ['id' => (string) $n['id'], 'title' => (string) data_get($n, 'codeDiscount.title', '')] : null;
    }

    /**
     * What differs between what we asked for and what Shopify now reports. Empty list = verified.
     *
     * @param  array<string, mixed>  $want  code, percentage, starts_at, ends_at, title, variants (list<gid>), state
     * @param  array<string, mixed>  $got   readRemote()
     * @return list<string>
     */
    private function diff(array $want, array $got): array
    {
        $d = [];
        if (isset($want['code']) && ! in_array(strtoupper($want['code']), $got['codes'], true)) {
            $d[] = 'code '.$want['code'].' not on the discount';
        }
        if (isset($want['percentage']) && ($got['percentage'] === null || abs($got['percentage'] - (float) $want['percentage']) > 0.005)) {
            $d[] = 'percentage is '.($got['percentage'] ?? 'unknown').' instead of '.$want['percentage'];
        }
        if (isset($want['title']) && $got['title'] !== $want['title']) {
            $d[] = 'title differs';
        }
        if (isset($want['starts_at']) && ($got['starts_at'] === null || abs($got['starts_at']->timestamp - $want['starts_at']->timestamp) > 60)) {
            $d[] = 'start date differs';
        }
        if (array_key_exists('ends_at', $want)) {
            $w = $want['ends_at'];
            if (($w === null) !== ($got['ends_at'] === null) || ($w !== null && abs($got['ends_at']->timestamp - $w->timestamp) > 60)) {
                $d[] = 'end date differs';
            }
        }
        if (array_key_exists('usage_limit', $want) && $got['usage_limit'] !== $want['usage_limit']) {
            $d[] = 'usage limit differs';
        }
        if (isset($want['applies_once_per_customer']) && $got['applies_once_per_customer'] !== (bool) $want['applies_once_per_customer']) {
            $d[] = 'once-per-customer differs';
        }
        if ($got['items_kind'] === 'products' && ! empty($got['variants_truncated'])) {
            $d[] = 'Shopify lists more than 100 variants on this discount; the product list cannot be fully verified';
        }
        if ($got['items_kind'] === 'products' && ! empty($got['whole_products'])) {
            $d[] = 'the discount also targets whole products (not managed by this app)';
        }
        if (isset($want['variants'])) {
            if ($got['items_kind'] !== 'products') {
                $d[] = 'discount does not apply to specific variants (it applies to '.$got['items_kind'].')';
            } else {
                $a = $want['variants'];
                $b = array_keys($got['variants']);
                sort($a);
                sort($b);
                if ($a !== $b) {
                    $d[] = 'product list differs (expected '.count($a).' variants, Shopify has '.count($b).')';
                }
            }
        }
        if (isset($want['state'])) {
            $active = in_array($got['status'], ['ACTIVE', 'SCHEDULED'], true);
            if ($want['state'] === 'active' && ! $active) {
                $d[] = 'status is '.$got['status'].', expected active';
            }
            if ($want['state'] === 'inactive' && $got['status'] !== 'EXPIRED') {
                $d[] = 'status is '.$got['status'].', expected inactive';
            }
        }

        return $d;
    }

    // ------------------------------------------------------------------------------------------------------------
    // create
    // ------------------------------------------------------------------------------------------------------------

    /**
     * @param  array{code: string, percentage: float|int|string, skus: mixed, title?: ?string, starts_at?: mixed, ends_at?: mixed, usage_limit?: ?int, applies_once_per_customer?: bool}  $in
     * @return array<string, mixed>
     */
    public function create(string $account, array $in, ?string $actor = null): array
    {
        $codeHint = isset($in['code']) ? strtoupper(trim((string) $in['code'])) : null;

        return $this->guard($account, 'create', $actor, function () use ($account, $in, $actor) {
            $code = $this->normCode($in['code'] ?? '');
            $pct = $this->normPct($in['percentage'] ?? null);
            $skus = $this->normSkus($in['skus'] ?? []);
            if ($skus === []) {
                $this->bad('Select at least one SKU for the coupon.');
            }
            $starts = isset($in['starts_at']) && $in['starts_at'] !== '' ? $this->normDate($in['starts_at'], 'Start') : Carbon::now('UTC');
            $ends = isset($in['ends_at']) && $in['ends_at'] !== '' ? $this->normDate($in['ends_at'], 'End') : null;
            if ($ends && $ends->lessThanOrEqualTo($starts)) {
                $this->bad('End date must be after the start date.');
            }
            $usageLimit = isset($in['usage_limit']) && $in['usage_limit'] !== '' ? max(1, (int) $in['usage_limit']) : null;
            $once = (bool) ($in['applies_once_per_customer'] ?? false);
            $title = trim((string) ($in['title'] ?? '')) !== '' ? mb_substr(trim((string) $in['title']), 0, 255) : self::TITLE_PREFIX.' '.$code;

            // Strict L30 = 0 rule, before anything reaches Shopify (not even a read).
            $this->assertL30Zero($account, $skus, 'Coupon not created');
            $client = $this->client($account);
            $this->assertScopes($client, $this->neededScopes(true));

            return $this->lockedly($account, $code, function () use ($account, $client, $code, $pct, $skus, $starts, $ends, $usageLimit, $once, $title, $actor) {
                $local = ShopifyCoupon::query()->where('account', $account)->where('code', $code)->first();
                if ($local && $local->shop_domain !== $client->domain()) {
                    throw new ShopifyCouponException(ShopifyCouponException::ACCOUNT_MISMATCH, 'Coupon '.$code.' belongs to store '.$local->shop_domain.', not '.$client->domain().'. Not touched.');
                }

                $remote = $this->findRemoteByCode($client, $code);
                if ($remote && ! $local) {
                    throw new ShopifyCouponException(ShopifyCouponException::DUPLICATE, 'Code '.$code.' already exists on '.ShopifyCouponAccounts::label($account).' (discount '.$remote['id'].', "'.$remote['title'].'") and was not created by this app. Nothing was changed.');
                }
                if ($local && $local->discount_id && $local->sync_status === 'verified' && ! $remote) {
                    throw new ShopifyCouponException(ShopifyCouponException::NOT_FOUND, 'Coupon '.$code.' is recorded as created but Shopify no longer has it. Not re-created automatically; review it first.');
                }

                $res = $this->resolver->resolve($client, $skus);
                if ($res['invalid'] !== []) {
                    return $this->failItems($res['invalid'], 'Coupon not created: '.count($res['invalid']).' SKU(s) are not valid variants in '.ShopifyCouponAccounts::label($account).'.');
                }
                // Shopify's own spelling of each SKU must pass the same rule as the spelling that was typed.
                $this->assertL30Zero($account, array_column($res['resolved'], 'sku'), 'Coupon not created');
                $variants = array_column($res['resolved'], 'variant_gid');

                $want = ['code' => $code, 'percentage' => $pct, 'title' => $title, 'starts_at' => $starts, 'ends_at' => $ends, 'variants' => $variants, 'state' => 'active']
                    + ['usage_limit' => $usageLimit, 'applies_once_per_customer' => $once];

                // Already there (a previous attempt we made): reconcile instead of creating again.
                if ($remote && $local) {
                    return $this->reconcile($client, $local, $remote['id'], $want, $res['resolved'], $local->sync_status === 'verified'
                        ? 'Coupon '.$code.' already exists on Shopify and matches the request; nothing was sent'
                        : 'Coupon '.$code.' was already on Shopify from an earlier attempt; it was read back and matches');
                }

                $planned = $this->createInput($title, $code, $pct, $starts, $ends, $variants, $usageLimit, $once);
                if (! $this->liveWrites()) {
                    return ['ok' => true, 'dry_run' => true, 'message' => 'DRY RUN: no coupon was created (live Shopify writes are disabled). Checked: scopes, code is free, '.count($variants).' SKU(s) are valid variants.', 'planned' => $planned, 'resolved' => $res['resolved']];
                }

                $coupon = $this->saveLocal($account, $client, $code, $title, $pct, $starts, $ends, $usageLimit, $once, $res['resolved'], $actor);

                try {
                    $data = $client->mutate(self::M_CREATE, ['d' => $planned]);
                } catch (ShopifyCouponException $e) {
                    // Outcome unknown (timeout) or refused: the local row stays NOT confirmed; a retry reconciles by reading first.
                    $coupon->update(['sync_status' => 'failed', 'last_error' => mb_substr($e->getMessage(), 0, 1000), 'last_error_kind' => $e->kind]);

                    throw $e;
                }
                $p = (array) ($data['discountCodeBasicCreate'] ?? []);
                $this->throwUserErrors($p, $coupon);
                $id = (string) data_get($p, 'codeDiscountNode.id', '');
                if ($id === '') {
                    $coupon->update(['sync_status' => 'failed', 'last_error' => 'Shopify did not return a discount id.', 'last_error_kind' => ShopifyCouponException::API_ERROR]);
                    throw new ShopifyCouponException(ShopifyCouponException::API_ERROR, 'Shopify did not return a discount id, so the coupon is NOT reported as created.');
                }
                $coupon->update(['discount_id' => $id]);

                return $this->verifyAndFinish($client, $coupon->refresh(), $want, 'Coupon '.$code.' created on '.ShopifyCouponAccounts::label($account).' and verified', ['created' => true]);
            });
        }, $codeHint);
    }

    /** @return array<string, mixed> */
    private function createInput(string $title, string $code, float $pct, Carbon $starts, ?Carbon $ends, array $variants, ?int $usageLimit, bool $once): array
    {
        $in = [
            'title' => $title,
            'code' => $code,
            'startsAt' => self::iso($starts),
            'context' => ['all' => 'ALL'],
            'combinesWith' => ['orderDiscounts' => false, 'productDiscounts' => false, 'shippingDiscounts' => true],
            'appliesOncePerCustomer' => $once,
            'customerGets' => [
                'value' => ['percentage' => round($pct / 100, 4)],
                'items' => ['products' => ['productVariantsToAdd' => array_values($variants)]],
            ],
        ];
        if ($ends) {
            $in['endsAt'] = self::iso($ends);
        }
        if ($usageLimit !== null) {
            $in['usageLimit'] = $usageLimit;
        }

        return $in;
    }

    /** @param  list<array{sku: string, variant_gid: string, product_gid: ?string}>  $resolved */
    private function saveLocal(string $account, ShopifyCouponClient $client, string $code, string $title, float $pct, Carbon $starts, ?Carbon $ends, ?int $usageLimit, bool $once, array $resolved, ?string $actor): ShopifyCoupon
    {
        return DB::transaction(function () use ($account, $client, $code, $title, $pct, $starts, $ends, $usageLimit, $once, $resolved, $actor) {
            $c = ShopifyCoupon::query()->firstOrNew(['account' => $account, 'code' => $code]);
            $c->fill([
                'shop_domain' => $client->domain(), 'title' => $title, 'percentage' => $pct, 'starts_at' => self::local($starts), 'ends_at' => self::local($ends),
                'usage_limit' => $usageLimit, 'applies_once_per_customer' => $once, 'desired_state' => 'active',
                'sync_status' => 'pending', 'last_error' => null, 'last_error_kind' => null,
            ]);
            if (! $c->exists) {
                $c->created_by = $actor;
            }
            $c->save();
            foreach ($resolved as $r) {
                ShopifyCouponItem::query()->updateOrCreate(
                    ['shopify_coupon_id' => $c->id, 'variant_gid' => $r['variant_gid']],
                    ['account' => $account, 'sku' => $r['sku'], 'product_gid' => $r['product_gid'], 'state' => 'pending']
                );
            }

            return $c;
        });
    }

    /** @param  list<array{sku: string, reason: string}>  $invalid */
    private function failItems(array $invalid, string $message): array
    {
        $e = new ShopifyCouponException(ShopifyCouponException::INVALID_ITEMS, $message.' '.implode('; ', array_map(fn ($i) => $i['sku'].': '.$i['reason'], array_slice($invalid, 0, 10))));
        // carry the per-SKU list to the caller through the result, not only the message
        return ['ok' => false, 'kind' => $e->kind, 'message' => $e->getMessage(), 'invalid' => $invalid, 'dry_run' => false];
    }

    /** @param  array<string, mixed>  $payload */
    private function throwUserErrors(array $payload, ?ShopifyCoupon $coupon = null): void
    {
        $errs = (array) ($payload['userErrors'] ?? []);
        if ($errs === []) {
            return;
        }
        $kind = ShopifyCouponException::USER_ERROR;
        $first = null;
        foreach ($errs as $e) {
            $code = strtoupper((string) ($e['code'] ?? ''));
            $field = implode('.', (array) ($e['field'] ?? []));
            $first ??= $code;
            if ($code === 'TAKEN' || $code === 'DUPLICATE') {
                $kind = ShopifyCouponException::DUPLICATE;
            } elseif ($code === 'EXCEEDED_MAX' || str_contains($field, 'productVariants') || str_contains($field, 'items')) {
                $kind = ShopifyCouponException::INVALID_ITEMS;
            }
        }
        $msg = collect($errs)->map(fn ($e) => ($e['message'] ?? 'error').(isset($e['field']) ? ' ('.implode('.', (array) $e['field']).')' : ''))->implode('; ');
        if ($coupon) {
            $upd = ['last_error' => mb_substr($msg, 0, 1000), 'last_error_kind' => $kind];
            // A refused change to an already VERIFIED coupon changed nothing: it stays verified (only the error is noted).
            if (! ($coupon->sync_status === 'verified' && $coupon->discount_id)) {
                $upd['sync_status'] = 'failed';
            }
            $coupon->update($upd);
        }

        throw new ShopifyCouponException($kind, 'Shopify refused the request: '.$msg, [], $first);
    }

    /**
     * A write whose outcome may be unknown (timeout / server error) must not leave a record claiming "verified".
     * The record's CONTENT (items, %, dates, discount id) is never touched by a failed call; only its status says
     * "re-check me" (drift). A refresh against Shopify returns it to verified when it still matches.
     *
     * @param  array<string, mixed>  $vars
     * @return array<string, mixed>
     */
    private function mutateOn(ShopifyCouponClient $client, ShopifyCoupon $coupon, string $mutation, array $vars): array
    {
        try {
            return $client->mutate($mutation, $vars);
        } catch (ShopifyCouponException $e) {
            if (in_array($e->kind, [ShopifyCouponException::TIMEOUT, ShopifyCouponException::API_ERROR], true) && $coupon->sync_status === 'verified') {
                $coupon->update(['sync_status' => 'drift']);
            }

            throw $e;
        }
    }

    /**
     * Every L30 decision that can lead to a write (and the report that previews one) reads the ledgers FRESH. The short-lived
     * snapshot cache is only for the read-only health display: a stale cache must never let a SKU that just sold pass the gate.
     *
     * @param  list<string>  $skus
     * @return array<string, array{state: string, l30: ?int, reason: string}>
     */
    private function classifyFresh(string $account, array $skus): array
    {
        $this->sales->forget($account);

        return $this->sales->classify($account, $skus);
    }

    /**
     * The strict rule, enforced at the service so no caller (UI, command, job) can bypass it: only L30 = 0 SKUs.
     *
     * @param  list<string>  $skus
     *
     * @throws ShopifyCouponException ineligible_sales when any SKU sold, sales_data_unavailable when sales cannot be trusted
     */
    private function assertL30Zero(string $account, array $skus, string $prefix): void
    {
        $bad = [];
        $anySold = false;
        foreach ($this->classifyFresh($account, $skus) as $sku => $c) {
            if ($c['state'] !== ShopifyCouponSales::ZERO) {
                $anySold = $anySold || $c['state'] === ShopifyCouponSales::SOLD;
                $bad[] = ['sku' => (string) $sku, 'state' => $c['state'], 'l30' => $c['l30'], 'reason' => (string) $c['reason']];
            }
        }
        if ($bad === []) {
            return;
        }
        $list = implode('; ', array_map(fn ($b) => $b['sku'].': '.$b['reason'], array_slice($bad, 0, 8))).(count($bad) > 8 ? '; +'.(count($bad) - 8).' more' : '');
        throw new ShopifyCouponException(
            $anySold ? ShopifyCouponException::INELIGIBLE_SALES : ShopifyCouponException::SALES_DATA_UNAVAILABLE,
            $prefix.': '.count($bad).' SKU(s) are not L30 = 0 in '.ShopifyCouponAccounts::label($account).' ('.$list.'). Only SKUs with exactly zero L30 sales may be enrolled; nothing was sent to Shopify.',
            [],
            null,
            ['ineligible' => $bad]
        );
    }

    /**
     * Read the coupon back and only then call it done.
     *
     * @param  array<string, mixed>  $want
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function verifyAndFinish(ShopifyCouponClient $client, ShopifyCoupon $coupon, array $want, string $okMessage, array $extra = []): array
    {
        try {
            $got = $this->readRemote($client, (string) $coupon->discount_id);
        } catch (ShopifyCouponException $e) {
            $coupon->update(['sync_status' => 'drift', 'last_error' => mb_substr($e->getMessage(), 0, 1000), 'last_error_kind' => ShopifyCouponException::VERIFICATION_FAILED]);

            return ['ok' => false, 'kind' => ShopifyCouponException::VERIFICATION_FAILED, 'message' => 'Shopify answered the change but the read-back failed ('.$e->getMessage().'). NOT reported as done.', 'coupon' => $this->present($coupon->refresh()), 'dry_run' => false];
        }
        $problems = $this->diff($want, $got);
        if ($problems !== []) {
            $coupon->update(['sync_status' => 'drift', 'shopify_status' => $got['status'], 'last_error' => mb_substr(implode('; ', $problems), 0, 1000), 'last_error_kind' => ShopifyCouponException::VERIFICATION_FAILED]);

            return ['ok' => false, 'kind' => ShopifyCouponException::VERIFICATION_FAILED, 'message' => 'Shopify accepted the request but the read-back does not match: '.implode('; ', $problems).'. NOT reported as done.', 'verification' => $problems, 'coupon' => $this->present($coupon->refresh()), 'dry_run' => false];
        }

        $this->applyVerified($coupon, $got);

        return ['ok' => true, 'message' => $okMessage.'.', 'coupon' => $this->present($coupon->refresh()), 'dry_run' => false] + $extra;
    }

    /** Persist a verified remote state (local DB only). @param  array<string, mixed>  $got */
    private function applyVerified(ShopifyCoupon $coupon, array $got): void
    {
        DB::transaction(function () use ($coupon, $got) {
            $coupon->update([
                'discount_id' => $got['discount_id'], 'title' => $got['title'] ?: $coupon->title, 'percentage' => $got['percentage'] ?? $coupon->percentage,
                'starts_at' => self::local($got['starts_at']) ?? $coupon->starts_at, 'ends_at' => self::local($got['ends_at']),
                'usage_limit' => $got['usage_limit'], 'applies_once_per_customer' => $got['applies_once_per_customer'],
                'shopify_status' => $got['status'], 'desired_state' => in_array($got['status'], ['ACTIVE', 'SCHEDULED'], true) ? 'active' : 'inactive',
                'sync_status' => 'verified', 'last_verified_at' => now(), 'last_error' => null, 'last_error_kind' => null,
                'usage_count' => $got['usage_count'], 'usage_checked_at' => now(),
            ]);
            if ($got['items_kind'] === 'products') {
                $known = ShopifyCouponItem::query()->where('shopify_coupon_id', $coupon->id)->get()->keyBy('variant_gid');
                foreach ($known as $gid => $item) {
                    // 'removed_sold' rows are history (taken off because the SKU sold); they are meant to be absent from Shopify.
                    if (! isset($got['variants'][$gid]) && $item->state !== self::ITEM_REMOVED_SOLD) {
                        $item->delete();
                    }
                }
                foreach ($got['variants'] as $gid => $sku) {
                    $it = $known->get($gid);
                    if ($it) {
                        $it->update(['state' => 'verified', 'verified_at' => now()]);
                    } else {
                        ShopifyCouponItem::query()->create(['shopify_coupon_id' => $coupon->id, 'account' => $coupon->account, 'sku' => $sku, 'variant_gid' => $gid, 'state' => 'verified', 'verified_at' => now()]);
                    }
                }
            }
        });
    }

    /**
     * A coupon of ours exists on Shopify already (retry after a timeout): verify instead of creating a second one.
     *
     * @param  array<string, mixed>  $want
     * @param  list<array<string, mixed>>  $resolved
     * @return array<string, mixed>
     */
    private function reconcile(ShopifyCouponClient $client, ShopifyCoupon $local, string $remoteId, array $want, array $resolved, string $okMessage): array
    {
        if ($local->discount_id && $local->discount_id !== $remoteId) {
            throw new ShopifyCouponException(ShopifyCouponException::DUPLICATE, 'Code '.$local->code.' is recorded with discount '.$local->discount_id.' but Shopify returns '.$remoteId.'. Not touched.');
        }
        // Read first. A create request that merely DIFFERS from the existing coupon must not damage that coupon's own
        // (verified) record, so nothing local changes unless the read-back matches the request.
        $got = $this->readRemote($client, $remoteId);
        $problems = $this->diff($want, $got);
        if ($problems !== []) {
            return [
                'ok' => false, 'kind' => ShopifyCouponException::DUPLICATE, 'verification' => $problems, 'dry_run' => false,
                'message' => 'Coupon '.$local->code.' already exists on Shopify but does not match the requested settings: '.implode('; ', $problems).'. Nothing was changed; use update / add products instead of create.',
            ];
        }
        $local->update(['discount_id' => $remoteId]);
        $this->applyVerified($local, $got);

        return ['ok' => true, 'created' => false, 'message' => $okMessage.'.', 'coupon' => $this->present($local->refresh()), 'dry_run' => false];
    }

    // ------------------------------------------------------------------------------------------------------------
    // update details
    // ------------------------------------------------------------------------------------------------------------

    /**
     * @param  array{percentage?: mixed, title?: ?string, starts_at?: mixed, ends_at?: mixed, clear_end?: bool, usage_limit?: mixed, applies_once_per_customer?: bool}  $changes
     * @return array<string, mixed>
     */
    public function update(string $account, int $couponId, array $changes, ?string $actor = null): array
    {
        return $this->guard($account, 'update', $actor, function () use ($account, $couponId, $changes) {
            $coupon = $this->findCoupon($account, $couponId);
            $client = $this->client($account);
            $this->guardDomain($coupon, $client);
            $this->assertScopes($client, $this->neededScopes(false));

            return $this->lockedly($account, $coupon->code, function () use ($client, $coupon, $changes) {
                $pre = $this->readRemote($client, $this->discountIdOf($coupon));
                $this->assertManaged($coupon, $pre);

                $input = [];
                $want = ['code' => $coupon->code, 'variants' => array_keys($pre['variants'])];
                if (array_key_exists('percentage', $changes) && $changes['percentage'] !== null) {
                    $pct = $this->normPct($changes['percentage']);
                    $input['customerGets'] = ['value' => ['percentage' => round($pct / 100, 4)]];
                    $want['percentage'] = $pct;
                }
                if (! empty($changes['title'])) {
                    $input['title'] = mb_substr(trim((string) $changes['title']), 0, 255);
                    $want['title'] = $input['title'];
                }
                $starts = $pre['starts_at'];
                $ends = $pre['ends_at'];
                if (! empty($changes['starts_at'])) {
                    $starts = $this->normDate($changes['starts_at'], 'Start');
                    $input['startsAt'] = self::iso($starts);
                    $want['starts_at'] = $starts;
                }
                if (! empty($changes['clear_end'])) {
                    $ends = null;
                    $input['endsAt'] = null;
                    $want['ends_at'] = null;
                } elseif (! empty($changes['ends_at'])) {
                    $ends = $this->normDate($changes['ends_at'], 'End');
                    $input['endsAt'] = self::iso($ends);
                    $want['ends_at'] = $ends;
                }
                if ($ends && $starts && $ends->lessThanOrEqualTo($starts)) {
                    $this->bad('End date must be after the start date.');
                }
                if (array_key_exists('usage_limit', $changes)) {
                    $ul = $changes['usage_limit'] === null || $changes['usage_limit'] === '' ? null : max(1, (int) $changes['usage_limit']);
                    $input['usageLimit'] = $ul;
                    $want['usage_limit'] = $ul;
                }
                if (array_key_exists('applies_once_per_customer', $changes)) {
                    $input['appliesOncePerCustomer'] = (bool) $changes['applies_once_per_customer'];
                    $want['applies_once_per_customer'] = (bool) $changes['applies_once_per_customer'];
                }
                if ($input === []) {
                    $this->bad('Nothing to change.');
                }
                if (! $this->liveWrites()) {
                    return ['ok' => true, 'dry_run' => true, 'message' => 'DRY RUN: coupon '.$coupon->code.' was not changed (live Shopify writes are disabled).', 'planned' => $input, 'coupon' => $this->present($coupon)];
                }

                $data = $this->mutateOn($client, $coupon, self::M_UPDATE, ['id' => $coupon->discount_id, 'd' => $input]);
                $this->throwUserErrors((array) ($data['discountCodeBasicUpdate'] ?? []), $coupon);

                return $this->verifyAndFinish($client, $coupon->refresh(), $want, 'Coupon '.$coupon->code.' updated and verified');
            });
        }, null, $couponId);
    }

    // ------------------------------------------------------------------------------------------------------------
    // add / remove products
    // ------------------------------------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function addItems(string $account, int $couponId, mixed $skus, ?string $actor = null): array
    {
        return $this->changeItems($account, $couponId, $skus, true, $actor);
    }

    /** @return array<string, mixed> */
    public function removeItems(string $account, int $couponId, mixed $skus, ?string $actor = null): array
    {
        return $this->changeItems($account, $couponId, $skus, false, $actor);
    }

    /** @return array<string, mixed> */
    private function changeItems(string $account, int $couponId, mixed $skus, bool $add, ?string $actor): array
    {
        return $this->guard($account, $add ? 'add_items' : 'remove_items', $actor, function () use ($account, $couponId, $skus, $add) {
            $skus = $this->normSkus($skus);
            if ($skus === []) {
                $this->bad('Select at least one SKU.');
            }
            $coupon = $this->findCoupon($account, $couponId);
            if ($add) {
                $this->assertL30Zero($account, $skus, 'Nothing was added');   // removal never needs eligibility, adding always does
            }
            $client = $this->client($account);
            $this->guardDomain($coupon, $client);
            $this->assertScopes($client, $this->neededScopes($add));

            return $this->lockedly($account, $coupon->code, function () use ($client, $coupon, $skus, $add) {
                // Always start from what Shopify has now; only the requested SKUs are added/removed (never a list replace).
                $pre = $this->readRemote($client, $this->discountIdOf($coupon));
                $this->assertManaged($coupon, $pre);
                $current = $pre['variants'];
                $max = (int) config('shopify_coupons.max_items_per_coupon', 100);

                if ($add) {
                    // A coupon that still carries a sold SKU is fixed by the L30 sync first, never by piling more on top of it.
                    $soldNow = array_keys(array_filter($this->classifyFresh($client->account, array_values($current)), fn ($c) => $c['state'] === ShopifyCouponSales::SOLD));
                    if ($soldNow !== []) {
                        throw new ShopifyCouponException(ShopifyCouponException::INELIGIBLE_SALES, 'Coupon '.$coupon->code.' still contains sold SKU(s) ('.implode(', ', array_slice($soldNow, 0, 8)).'). Run the L30 eligibility sync to remove them before adding products.', [], null, ['ineligible' => array_map(fn ($s) => ['sku' => $s, 'state' => ShopifyCouponSales::SOLD], $soldNow)]);
                    }
                    $res = $this->resolver->resolve($client, $skus);
                    if ($res['invalid'] !== []) {
                        return $this->failItems($res['invalid'], 'Nothing was added: '.count($res['invalid']).' SKU(s) are not valid variants in '.ShopifyCouponAccounts::label($client->account).'.');
                    }
                    $this->assertL30Zero($client->account, array_column($res['resolved'], 'sku'), 'Nothing was added');
                    $new = array_values(array_filter($res['resolved'], fn ($r) => ! isset($current[$r['variant_gid']])));
                    if ($new === []) {
                        return ['ok' => true, 'message' => 'Nothing to add: every SKU is already on coupon '.$coupon->code.'.', 'coupon' => $this->present($coupon)];
                    }
                    if (count($current) + count($new) > $max) {
                        $this->bad('Adding '.count($new).' would exceed Shopify\'s limit of '.$max.' products/variants per code (now '.count($current).').');
                    }
                    $ids = array_column($new, 'variant_gid');
                    $key = 'productVariantsToAdd';
                    $expect = array_merge(array_keys($current), $ids);
                } else {
                    $bySku = [];
                    foreach ($current as $gid => $sku) {
                        $bySku[ShopifySku::normalizeSkuForShopifyLookup($sku)] = $gid;
                    }
                    $ids = [];
                    $notIn = [];
                    foreach ($skus as $s) {
                        $gid = $bySku[ShopifySku::normalizeSkuForShopifyLookup($s)] ?? null;
                        if ($gid) {
                            $ids[] = $gid;
                        } else {
                            $notIn[] = ['sku' => $s, 'reason' => 'not on coupon '.$coupon->code];
                        }
                    }
                    if ($notIn !== []) {
                        return $this->failItems($notIn, 'Nothing was removed.');
                    }
                    if (count($current) - count($ids) < 1) {
                        $this->bad('That would leave coupon '.$coupon->code.' with no products. Deactivate the coupon instead.');
                    }
                    $key = 'productVariantsToRemove';
                    $expect = array_values(array_diff(array_keys($current), $ids));
                }

                $input = ['customerGets' => ['items' => ['products' => [$key => $ids]]]];
                if (! $this->liveWrites()) {
                    return ['ok' => true, 'dry_run' => true, 'message' => 'DRY RUN: '.count($ids).' SKU(s) would be '.($add ? 'added to' : 'removed from').' '.$coupon->code.' (live Shopify writes are disabled).', 'planned' => $input, 'coupon' => $this->present($coupon)];
                }

                $data = $this->mutateOn($client, $coupon, self::M_UPDATE, ['id' => $coupon->discount_id, 'd' => $input]);
                $this->throwUserErrors((array) ($data['discountCodeBasicUpdate'] ?? []), $coupon);

                return $this->verifyAndFinish($client, $coupon->refresh(), ['code' => $coupon->code, 'variants' => array_values($expect)], count($ids).' SKU(s) '.($add ? 'added to' : 'removed from').' coupon '.$coupon->code.' and verified');
            });
        }, null, $couponId);
    }

    // ------------------------------------------------------------------------------------------------------------
    // activate / deactivate
    // ------------------------------------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function activate(string $account, int $couponId, ?string $actor = null): array
    {
        return $this->setActive($account, $couponId, true, $actor);
    }

    /** @return array<string, mixed> */
    public function deactivate(string $account, int $couponId, ?string $actor = null): array
    {
        return $this->setActive($account, $couponId, false, $actor);
    }

    /** @return array<string, mixed> */
    private function setActive(string $account, int $couponId, bool $on, ?string $actor): array
    {
        return $this->guard($account, $on ? 'activate' : 'deactivate', $actor, function () use ($account, $couponId, $on) {
            $coupon = $this->findCoupon($account, $couponId);
            $client = $this->client($account);
            $this->guardDomain($coupon, $client);
            $this->assertScopes($client, $this->neededScopes(false));

            return $this->lockedly($account, $coupon->code, function () use ($client, $coupon, $on) {
                $pre = $this->readRemote($client, $this->discountIdOf($coupon));
                $this->assertManaged($coupon, $pre);
                $isActive = in_array($pre['status'], ['ACTIVE', 'SCHEDULED'], true);
                if ($isActive === $on) {
                    $this->applyVerified($coupon, $pre);

                    return ['ok' => true, 'message' => 'Coupon '.$coupon->code.' is already '.($on ? 'active' : 'inactive').' on Shopify (status '.$pre['status'].'). Nothing sent.', 'coupon' => $this->present($coupon->refresh())];
                }
                if ($on) {
                    // Switching a coupon ON exposes every product on it to customers: all of them must be proven L30 = 0 right now.
                    $this->assertL30Zero($client->account, array_values($pre['variants']), 'Coupon not activated');
                }
                if (! $this->liveWrites()) {
                    return ['ok' => true, 'dry_run' => true, 'message' => 'DRY RUN: coupon '.$coupon->code.' would be '.($on ? 'activated' : 'deactivated').' (live Shopify writes are disabled). Shopify sets the end date to now when a code is deactivated.', 'coupon' => $this->present($coupon)];
                }

                $key = $on ? 'discountCodeActivate' : 'discountCodeDeactivate';
                $data = $this->mutateOn($client, $coupon, $on ? self::M_ACTIVATE : self::M_DEACTIVATE, ['id' => $coupon->discount_id]);
                $this->throwUserErrors((array) ($data[$key] ?? []), $coupon);

                return $this->verifyAndFinish($client, $coupon->refresh(), ['code' => $coupon->code, 'state' => $on ? 'active' : 'inactive'], 'Coupon '.$coupon->code.' '.($on ? 'activated' : 'deactivated').' and verified');
            });
        }, null, $couponId);
    }

    // ------------------------------------------------------------------------------------------------------------
    // strict L30 = 0 eligibility
    // ------------------------------------------------------------------------------------------------------------

    /** Is this account's sales ledger fresh enough to believe a "zero"? @return array<string, mixed> */
    public function salesHealth(string $account): array
    {
        $s = $this->sales->snapshot($account);

        return ['healthy' => $s['healthy'], 'problems' => $s['problems'], 'source' => $s['source'], 'ledger_rows' => $s['rows'], 'checked_at' => $s['checked_at']];
    }

    /**
     * READ-ONLY. Every SKU on the coupon (as Shopify has it now) with its L30 state in THIS account.
     *
     * @return array<string, mixed>
     */
    public function eligibilityReport(string $account, int $couponId, ?string $actor = null): array
    {
        return $this->guard($account, 'l30_report', $actor, function () use ($account, $couponId) {
            $coupon = $this->findCoupon($account, $couponId);
            $client = $this->client($account);
            $this->guardDomain($coupon, $client);
            $this->assertScopes($client, $this->neededScopes(false));

            $pre = $this->readRemote($client, $this->discountIdOf($coupon));
            $this->assertManaged($coupon, $pre);
            $cls = $this->classifyFresh($account, array_values($pre['variants']));
            $members = [];
            foreach ($pre['variants'] as $gid => $sku) {
                $members[] = ['sku' => $sku, 'variant_gid' => $gid] + $cls[$sku];
            }
            $sold = array_values(array_map(fn ($m) => $m['sku'], array_filter($members, fn ($m) => $m['state'] === ShopifyCouponSales::SOLD)));

            return [
                'ok' => true, 'members' => $members, 'sold' => $sold, 'data_health' => $this->salesHealth($account), 'coupon' => $this->present($coupon),
                'message' => 'Coupon '.$coupon->code.': '.count($members).' SKU(s), '.count($sold).' with L30 >= 1 (to be removed by the L30 sync).',
            ];
        }, null, $couponId);
    }

    /**
     * The automation step. Makes ONE managed coupon obey the strict rule:
     *  - every member whose L30 is >= 1 is removed (productVariantsToRemove, nothing else is touched);
     *  - members whose L30 is null / unavailable are left exactly as they are (no removal, no addition);
     *  - with $opts['reenroll'] (and/or explicit $opts['candidates']) SKUs that are L30 = 0 again are added back, in the SAME update,
     *    but only into a coupon that is still usable (active, or deactivated by this automation with an end date still in the future);
     *  - if removing would leave the coupon with no products, NOTHING is removed (Shopify documents no behaviour for an
     *    empty product list): the coupon is deactivated instead (supported), its original end date is recorded, and it is
     *    reactivated automatically once an L30 = 0 SKU is enrolled again;
     *  - a coupon that someone ELSE deactivated is never reactivated and never enrolled into.
     * Always read back from Shopify; a removal/addition that is not visible in the read-back is reported as a failure.
     *
     * @param  array{reenroll?: bool, candidates?: mixed}  $opts
     * @return array<string, mixed>
     */
    public function syncEligibility(string $account, int $couponId, array $opts = [], ?string $actor = null): array
    {
        return $this->guard($account, 'l30_sync', $actor, function () use ($account, $couponId, $opts) {
            $coupon = $this->findCoupon($account, $couponId);
            $client = $this->client($account);
            $this->guardDomain($coupon, $client);
            $reenroll = ! empty($opts['reenroll']);
            $extra = $this->normSkus($opts['candidates'] ?? []);
            $this->assertScopes($client, $this->neededScopes($reenroll || $extra !== []));

            return $this->lockedly($account, $coupon->code, function () use ($client, $coupon, $reenroll, $extra) {
                $account = $client->account;
                $max = (int) config('shopify_coupons.max_items_per_coupon', 100);
                $pre = $this->readRemote($client, $this->discountIdOf($coupon));
                $this->assertManaged($coupon, $pre);
                $members = $pre['variants'];
                $health = $this->salesHealth($account);

                // Is this coupon usable for enrolment? Active, or deactivated by US (every product had sold) and still reviveable.
                $activeNow = in_array($pre['status'], ['ACTIVE', 'SCHEDULED'], true);
                if ($activeNow && ($coupon->auto_deactivated_at !== null || $coupon->auto_deactivated_ends_at !== null) && $this->liveWrites()) {
                    // The coupon is on again (the deactivation never landed, or a person switched it back on): our "we switched it off"
                    // marker is stale. Clear it, or a LATER manual deactivation would be mistaken for ours and be reactivated.
                    $coupon->update(['auto_deactivated_at' => null, 'auto_deactivated_ends_at' => null]);
                    $coupon->refresh();
                }
                $autoOff = ! $activeNow && $coupon->auto_deactivated_at !== null;
                $origEnd = $coupon->auto_deactivated_ends_at;
                $blocked = null;
                if (! $activeNow && ! $autoOff) {
                    $blocked = 'the coupon is '.($pre['status'] ?: 'not active').' and was not deactivated by the automation, so SKUs are not enrolled into it (reactivate it yourself if that is intended)';
                } elseif ($autoOff && $origEnd !== null && $origEnd->isPast()) {
                    $blocked = 'the coupon was deactivated by the automation and its original end date ('.$origEnd->toDateString().') has passed, so it cannot be reactivated';
                } elseif ($autoOff && $pre['ends_at'] !== null && $pre['ends_at']->gt($coupon->auto_deactivated_at->copy()->addMinutes(10))
                    && ! ($origEnd !== null && abs($pre['ends_at']->getTimestamp() - $origEnd->getTimestamp()) <= 120)) {
                    // (an end date equal to the recorded original is OUR OWN restore from a revival whose activation step failed: not a human edit)
                    // Shopify sets endsAt = now when a code is deactivated. An end date well after that moment was set by a person.
                    $blocked = 'its end date ('.$pre['ends_at']->toDateTimeString().' UTC) was changed after the automation deactivated it, so it is treated as managed by hand and is not reactivated';
                }

                // 0. SKUs we hold a row for that are no longer on Shopify. If one of them SOLD (a removal Shopify applied while its reply was
                //    lost), remember it as "removed because sold" so it can be re-enrolled later instead of being forgotten. If one is
                //    L30 = 0 (someone took it off by hand) it is only REPORTED: the automation never re-adds what a person removed.
                $removedEarlier = [];
                $missingZero = [];
                $gone = ShopifyCouponItem::query()->where('shopify_coupon_id', $coupon->id)->where('state', '!=', self::ITEM_REMOVED_SOLD)->whereNotIn('variant_gid', array_keys($members))->get();
                if ($gone->isNotEmpty()) {
                    $goneCls = $this->classifyFresh($account, $gone->pluck('sku')->all());
                    foreach ($gone as $g) {
                        $st = $goneCls[$g->sku]['state'] ?? null;
                        if ($st === ShopifyCouponSales::SOLD) {
                            $g->update(['state' => self::ITEM_REMOVED_SOLD, 'verified_at' => now()]);
                            $removedEarlier[] = $g->sku;
                        } elseif ($st === ShopifyCouponSales::ZERO) {
                            $missingZero[] = $g->sku;
                        }
                    }
                }

                // 1. who has to go, who is left alone because nothing can be proven
                $cls = $this->classifyFresh($account, array_values($members));
                $remove = [];
                $held = [];
                foreach ($members as $gid => $sku) {
                    $c = $cls[$sku];
                    if ($c['state'] === ShopifyCouponSales::SOLD) {
                        $remove[$gid] = $sku;
                    } elseif ($c['state'] !== ShopifyCouponSales::ZERO) {
                        $held[] = ['sku' => $sku, 'state' => $c['state'], 'reason' => $c['reason']];
                    }
                }

                // 2. who may come (back): only L30 = 0, verified against THIS account's store, only into a usable coupon
                $candidates = $extra;
                if ($reenroll) {
                    foreach (ShopifyCouponItem::query()->where('shopify_coupon_id', $coupon->id)->where('state', self::ITEM_REMOVED_SOLD)->pluck('sku') as $s) {
                        $candidates[] = (string) $s;
                    }
                }
                $memberKeys = array_flip(array_map(fn ($s) => ShopifySku::compactSkuForLookup($s), $members));
                $seen = [];
                $candidates = array_values(array_filter($candidates, function ($s) use ($memberKeys, &$seen) {
                    $k = ShopifySku::compactSkuForLookup($s);
                    if ($k === '' || isset($memberKeys[$k]) || isset($seen[$k])) {
                        return false;
                    }

                    return $seen[$k] = true;
                }));
                $add = [];
                $skipped = [];
                if ($candidates !== [] && $blocked !== null) {
                    foreach ($candidates as $s) {
                        $skipped[] = ['sku' => $s, 'state' => 'coupon_unusable', 'reason' => $blocked];
                    }
                    $candidates = [];
                }
                if ($candidates !== []) {
                    $ok = [];
                    foreach ($this->classifyFresh($account, $candidates) as $sku => $c) {
                        if ($c['state'] === ShopifyCouponSales::ZERO) {
                            $ok[] = (string) $sku;
                        } else {
                            $skipped[] = ['sku' => (string) $sku, 'state' => $c['state'], 'reason' => $c['reason']];
                        }
                    }
                    if ($ok !== []) {
                        $res = $this->resolver->resolve($client, $ok);
                        foreach ($res['invalid'] as $i) {
                            $skipped[] = ['sku' => $i['sku'], 'state' => 'invalid', 'reason' => $i['reason']];
                        }
                        // the sales are read AGAIN after the store lookup: a sale that landed in between holds the SKU back
                        $again = $this->classifyFresh($account, array_column($res['resolved'], 'sku'));
                        foreach ($res['resolved'] as $r) {
                            if (isset($members[$r['variant_gid']])) {
                                continue;
                            }
                            if (($again[$r['sku']]['state'] ?? null) !== ShopifyCouponSales::ZERO) {
                                $skipped[] = ['sku' => $r['sku'], 'state' => $again[$r['sku']]['state'] ?? 'unknown', 'reason' => $again[$r['sku']]['reason'] ?? 'not L30 = 0'];

                                continue;
                            }
                            $add[$r['variant_gid']] = $r['sku'];
                        }
                    }
                    $slots = max(0, $max - (count($members) - count($remove)));
                    if (count($add) > $slots) {
                        foreach (array_slice($add, $slots, null, true) as $sku) {
                            $skipped[] = ['sku' => $sku, 'state' => 'over_limit', 'reason' => 'the coupon would exceed '.$max.' products'];
                        }
                        $add = array_slice($add, 0, $slots, true);
                    }
                }

                $remaining = array_diff_key($members, $remove) + $add;
                // Revive a coupon we switched off: only when something is on it, EVERY remaining product is provably L30 = 0, and it is usable.
                $revive = $autoOff && $blocked === null && $remaining !== [] && $reenroll && $health['healthy']
                    && $held === [] && count(array_filter($remaining, fn ($sku, $gid) => isset($add[$gid]) || (($cls[$sku]['state'] ?? null) === ShopifyCouponSales::ZERO), ARRAY_FILTER_USE_BOTH)) === count($remaining);
                $report = [
                    'removed' => array_values(array_merge($removedEarlier, array_values($remove))), 'added' => array_values($add), 'held' => $held, 'skipped' => $skipped,
                    'missing_zero' => $missingZero, 'data_health' => $health, 'changed' => false, 'reactivated' => false,
                ];
                $stale = $health['healthy'] ? '' : ' Sales data is not trustworthy ('.implode('; ', $health['problems']).'): nothing was added, and members without a known L30 were left untouched.';
                $reviveInput = $revive ? ['endsAt' => $origEnd !== null ? self::iso($origEnd) : null] : [];
                $reviveWant = $revive ? ['ends_at' => $origEnd !== null ? $origEnd->copy()->utc() : null] : [];

                // 3a. nothing to change on the product list
                if ($remove === [] && $add === []) {
                    if (! $revive) {
                        $this->applyVerified($coupon, $pre);

                        return $report + ['ok' => true, 'message' => 'Coupon '.$coupon->code.': no change needed, every product is L30 = 0'.($held !== [] ? ' or has unknown L30 and was left alone ('.count($held).')' : '').'.'.($autoOff && $blocked !== null ? ' It stays INACTIVE: '.$blocked.'.' : '').($skipped !== [] ? ' Held back: '.count($skipped).' SKU(s) ('.implode(', ', array_map(fn ($s) => $s['sku'].': '.$s['reason'], array_slice($skipped, 0, 3))).').' : '').$stale, 'coupon' => $this->present($coupon->refresh()), 'dry_run' => false];
                    }
                    if (! $this->liveWrites()) {
                        return $report + ['ok' => true, 'dry_run' => true, 'planned' => ['reactivate' => true] + $reviveInput, 'message' => 'DRY RUN: coupon '.$coupon->code.' holds only L30 = 0 products again and would be REACTIVATED (live writes are disabled).', 'coupon' => $this->present($coupon)];
                    }

                    return $this->reviveCoupon($client, $coupon, $pre, array_keys($members), $reviveInput, $reviveWant, $report, 'Coupon '.$coupon->code.' holds only L30 = 0 products again and was REACTIVATED');
                }

                // 3b. every product on the coupon sold and nothing can replace them: do NOT send an empty list
                if ($remaining === []) {
                    $report['coupon_state'] = $activeNow ? 'deactivated_no_eligible_products' : 'inactive_no_eligible_products';
                    $report['held_sold'] = array_values($remove);
                    $report['removed'] = $removedEarlier;
                    if (! $activeNow) {
                        $this->applyVerified($coupon, $pre);

                        return $report + ['ok' => true, 'message' => 'Coupon '.$coupon->code.' is already inactive and holds only sold SKU(s) ('.implode(', ', $remove).'). They were not removed, because Shopify documents no behaviour for a discount with an empty product list. Add an L30 = 0 SKU and run the sync again.', 'coupon' => $this->present($coupon->refresh()), 'dry_run' => false];
                    }
                    $report['original_ends_at'] = $pre['ends_at']?->toIso8601String();
                    $lost = $pre['ends_at'] ? ' Its end date ('.$pre['ends_at']->toDateTimeString().' UTC) is recorded and restored if the coupon is reactivated.' : ' It had no end date.';
                    if (! $this->liveWrites()) {
                        return $report + ['ok' => true, 'dry_run' => true, 'planned' => ['mutation' => 'discountCodeDeactivate', 'id' => $coupon->discount_id], 'message' => 'DRY RUN: every product on '.$coupon->code.' has sold, so the coupon would be DEACTIVATED (the products cannot be removed without leaving an empty list).'.$lost.' Live writes are disabled.', 'coupon' => $this->present($coupon)];
                    }
                    // Shopify overwrites endsAt with "now" when it deactivates. The ORIGINAL end date is therefore written to our own
                    // record BEFORE the request is sent (a crash right after the call can no longer lose it). If the request definitely
                    // did not apply, the marker is withdrawn; if its outcome is unknown (timeout / 5xx) it stays, and the next run
                    // clears it when it finds the coupon still active, or uses it when it finds the coupon inactive.
                    $coupon->update(['auto_deactivated_at' => now(), 'auto_deactivated_ends_at' => self::local($pre['ends_at'])]);
                    try {
                        $data = $this->mutateOn($client, $coupon, self::M_DEACTIVATE, ['id' => $coupon->discount_id]);
                        $this->throwUserErrors((array) ($data['discountCodeDeactivate'] ?? []), $coupon);
                    } catch (ShopifyCouponException $e) {
                        if (! in_array($e->kind, [ShopifyCouponException::TIMEOUT, ShopifyCouponException::API_ERROR], true)) {
                            $coupon->update(['auto_deactivated_at' => null, 'auto_deactivated_ends_at' => null]);
                        }

                        throw $e;
                    }
                    $r = $this->verifyAndFinish($client, $coupon->refresh(), ['code' => $coupon->code, 'variants' => array_keys($members), 'state' => 'inactive'], 'Every product on coupon '.$coupon->code.' has sold: the coupon was DEACTIVATED and verified (its sold SKU(s) stay listed on the inactive coupon until an L30 = 0 SKU is added).'.$lost);
                    if ($r['ok']) {
                        $r['coupon'] = $this->present($coupon->refresh());
                    }

                    return $r + $report;
                }

                // 3c. one combined update: remove the sold, add the re-eligible, touch nothing else
                $products = [];
                if ($add !== []) {
                    $products['productVariantsToAdd'] = array_keys($add);
                }
                if ($remove !== []) {
                    $products['productVariantsToRemove'] = array_keys($remove);
                }
                $input = ['customerGets' => ['items' => ['products' => $products]]] + $reviveInput;
                $summary = ($remove !== [] ? 'removed '.count($remove).' sold SKU(s) ('.implode(', ', array_slice($remove, 0, 8)).')' : '').($remove !== [] && $add !== [] ? ' and ' : '').($add !== [] ? 'added '.count($add).' SKU(s) that are L30 = 0 again' : '');
                if (! $this->liveWrites()) {
                    return $report + ['ok' => true, 'dry_run' => true, 'planned' => $input + ($revive ? ['reactivate' => true] : []), 'message' => 'DRY RUN: coupon '.$coupon->code.' would have '.$summary.($revive ? ' and be REACTIVATED' : '').' (live Shopify writes are disabled).'.$stale, 'coupon' => $this->present($coupon)];
                }

                $data = $this->mutateOn($client, $coupon, self::M_UPDATE, ['id' => $coupon->discount_id, 'd' => $input]);
                $this->throwUserErrors((array) ($data['discountCodeBasicUpdate'] ?? []), $coupon);
                $want = ['code' => $coupon->code, 'variants' => array_keys($remaining)] + $reviveWant;
                $r = $this->verifyAndFinish($client, $coupon->refresh(), $want, 'Coupon '.$coupon->code.': '.$summary.', verified by reading it back from Shopify');
                if ($r['ok']) {
                    foreach ($remove as $gid => $sku) {
                        ShopifyCouponItem::query()->updateOrCreate(
                            ['shopify_coupon_id' => $coupon->id, 'variant_gid' => $gid],
                            ['account' => $account, 'sku' => $sku, 'state' => self::ITEM_REMOVED_SOLD, 'verified_at' => now()]
                        );
                    }
                    $report['changed'] = true;
                    if ($revive && ! in_array($coupon->refresh()->shopify_status, ['ACTIVE', 'SCHEDULED'], true)) {
                        $rv = $this->reviveCoupon($client, $coupon, null, array_keys($remaining), [], $reviveWant, $report, $r['message']);
                        $report['changed'] = true;

                        return $rv;
                    }
                    if ($revive) {
                        $coupon->update(['auto_deactivated_at' => null, 'auto_deactivated_ends_at' => null]);
                        $report['reactivated'] = true;
                        $r['message'] .= ' The coupon is active again.';
                    }
                    $r['coupon'] = $this->present($coupon->refresh());
                    $r['message'] .= $stale;
                }

                return $r + $report;
            });
        }, null, $couponId);
    }

    /**
     * Switch a coupon the automation deactivated back on. Used only after every remaining product was proven L30 = 0.
     * With $input it first writes the original end date back (a plain update), then activates if Shopify still reports it inactive;
     * everything is verified by reading the discount again, including that the end date is the original one.
     *
     * @param  array<string, mixed>|null  $pre  readRemote() when no product change preceded (null: the coupon was just verified)
     * @param  list<string>  $variants
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $want
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function reviveCoupon(ShopifyCouponClient $client, ShopifyCoupon $coupon, ?array $pre, array $variants, array $input, array $want, array $report, string $okMessage): array
    {
        if ($input !== []) {
            $data = $this->mutateOn($client, $coupon, self::M_UPDATE, ['id' => $coupon->discount_id, 'd' => $input]);
            $this->throwUserErrors((array) ($data['discountCodeBasicUpdate'] ?? []), $coupon);
            $r = $this->verifyAndFinish($client, $coupon->refresh(), ['code' => $coupon->code, 'variants' => $variants] + $want, 'end date restored');
            if (! $r['ok']) {
                return $r + $report;
            }
        }
        if (! in_array($coupon->refresh()->shopify_status, ['ACTIVE', 'SCHEDULED'], true)) {
            $data = $this->mutateOn($client, $coupon, self::M_ACTIVATE, ['id' => $coupon->discount_id]);
            $this->throwUserErrors((array) ($data['discountCodeActivate'] ?? []), $coupon);
            $r = $this->verifyAndFinish($client, $coupon->refresh(), ['code' => $coupon->code, 'variants' => $variants, 'state' => 'active'] + $want, $okMessage.' (activated and verified)');
            if (! $r['ok'] && ($r['verification'] ?? null) === ['end date differs'] && array_key_exists('ends_at', $want)) {
                // Activation itself moved the end date (undocumented): put the original back once and verify again.
                $fix = ['endsAt' => $want['ends_at'] !== null ? self::iso($want['ends_at']) : null];
                $data = $this->mutateOn($client, $coupon, self::M_UPDATE, ['id' => $coupon->discount_id, 'd' => $fix]);
                $this->throwUserErrors((array) ($data['discountCodeBasicUpdate'] ?? []), $coupon);
                $r = $this->verifyAndFinish($client, $coupon->refresh(), ['code' => $coupon->code, 'variants' => $variants, 'state' => 'active'] + $want, $okMessage.' (activated, original end date restored and verified)');
            }
            if (! $r['ok']) {
                return $r + $report;
            }
        } else {
            $r = ['ok' => true, 'message' => $okMessage.' (verified)', 'dry_run' => false];
        }
        $coupon->update(['auto_deactivated_at' => null, 'auto_deactivated_ends_at' => null]);
        $r['coupon'] = $this->present($coupon->refresh());
        $r['message'] .= '.';

        return $r + ['changed' => true, 'reactivated' => true] + $report;
    }

    /**
     * Run the L30 sync over every managed, confirmed coupon of ONE account. Same safety as the single sync (dry run
     * unless live writes are on). Never scheduled by this app.
     *
     * @param  array{reenroll?: bool}  $opts
     * @return array<string, mixed>
     */
    public function syncAllEligibility(string $account, array $opts = [], ?string $actor = null): array
    {
        ShopifyCouponAccounts::assertValid($account);
        $results = [];
        $coupons = ShopifyCoupon::query()->where('account', $account)->whereNotNull('discount_id')->whereIn('sync_status', ['verified', 'drift'])->orderBy('id')->get();
        foreach ($coupons as $c) {
            $results[] = $this->syncEligibility($account, (int) $c->id, ['reenroll' => ! empty($opts['reenroll'])], $actor);
        }
        $skipped = ShopifyCoupon::query()->where('account', $account)->where(fn ($q) => $q->whereNull('discount_id')->orWhereNotIn('sync_status', ['verified', 'drift']))->count();

        return [
            'ok' => collect($results)->every(fn ($r) => $r['ok']), 'account' => $account, 'coupons' => count($results), 'skipped_unconfirmed' => $skipped,
            'results' => $results, 'data_health' => $this->salesHealth($account),
        ];
    }

    // ------------------------------------------------------------------------------------------------------------
    // read status / usage (read-only on Shopify; updates our own status columns)
    // ------------------------------------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function refresh(string $account, int $couponId, ?string $actor = null): array
    {
        return $this->guard($account, 'refresh', $actor, function () use ($account, $couponId) {
            $coupon = $this->findCoupon($account, $couponId);
            $client = $this->client($account);
            $this->guardDomain($coupon, $client);
            $this->assertScopes($client, $this->neededScopes(false));

            $got = $this->readRemote($client, $this->discountIdOf($coupon));
            $problems = $this->diff(['code' => $coupon->code, 'percentage' => $coupon->percentage, 'variants' => ShopifyCouponItem::query()->where('shopify_coupon_id', $coupon->id)->where('state', '!=', self::ITEM_REMOVED_SOLD)->pluck('variant_gid')->all()], $got);
            if ($problems === []) {
                $this->applyVerified($coupon, $got);
            } else {
                $coupon->update(['sync_status' => 'drift', 'shopify_status' => $got['status'], 'usage_count' => $got['usage_count'], 'usage_checked_at' => now(), 'last_error' => mb_substr(implode('; ', $problems), 0, 1000), 'last_error_kind' => ShopifyCouponException::VERIFICATION_FAILED]);
            }

            return [
                'ok' => $problems === [],
                'kind' => $problems === [] ? null : ShopifyCouponException::VERIFICATION_FAILED,
                'message' => $problems === [] ? 'Coupon '.$coupon->code.' matches Shopify (status '.$got['status'].', used '.($got['usage_count'] ?? '?').' times).' : 'Coupon '.$coupon->code.' differs from Shopify: '.implode('; ', $problems),
                'verification' => $problems,
                'remote' => ['status' => $got['status'], 'usage_count' => $got['usage_count'], 'total_sales' => $got['total_sales'], 'percentage' => $got['percentage'], 'variants' => $got['variants'], 'starts_at' => $got['starts_at']?->toIso8601String(), 'ends_at' => $got['ends_at']?->toIso8601String()],
                'coupon' => $this->present($coupon->refresh()),
            ];
        }, null, $couponId);
    }

    /** Our own records for one account (no Shopify call). @return list<array<string, mixed>> */
    public function list(string $account): array
    {
        ShopifyCouponAccounts::assertValid($account);

        return ShopifyCoupon::query()->where('account', $account)->with('items')->orderByDesc('id')->get()->map(fn ($c) => $this->present($c))->all();
    }

    // ------------------------------------------------------------------------------------------------------------
    // helpers
    // ------------------------------------------------------------------------------------------------------------

    private function findCoupon(string $account, int $id): ShopifyCoupon
    {
        $c = ShopifyCoupon::query()->where('account', $account)->find($id);
        if (! $c) {
            throw new ShopifyCouponException(ShopifyCouponException::NOT_FOUND, 'No '.ShopifyCouponAccounts::label($account).' coupon with id '.$id.'.');
        }

        return $c;
    }

    private function guardDomain(ShopifyCoupon $c, ShopifyCouponClient $client): void
    {
        if ($c->shop_domain !== $client->domain()) {
            throw new ShopifyCouponException(ShopifyCouponException::ACCOUNT_MISMATCH, 'Coupon '.$c->code.' belongs to store '.$c->shop_domain.', but the '.ShopifyCouponAccounts::label($client->account).' credentials point to '.$client->domain().'. Not touched.');
        }
    }

    private function discountIdOf(ShopifyCoupon $c): string
    {
        if (! $c->discount_id || ! preg_match('#^gid://shopify/DiscountCodeNode/\d+$#', (string) $c->discount_id)) {
            throw new ShopifyCouponException(ShopifyCouponException::NOT_FOUND, 'Coupon '.$c->code.' has no confirmed Shopify discount id (it was never created successfully).');
        }

        return (string) $c->discount_id;
    }

    /** @return array<string, mixed> */
    public function present(ShopifyCoupon $c): array
    {
        $c->loadMissing('items');

        return [
            'id' => $c->id,
            'type' => 'real_coupon',          // a customer-facing discount CODE, never a price reduction
            'account' => $c->account,
            'account_label' => ShopifyCouponAccounts::label($c->account),
            'shop_domain' => $c->shop_domain,
            'code' => $c->code,
            'title' => $c->title,
            'discount_id' => $c->discount_id,
            'percentage' => $c->percentage,
            'starts_at' => $c->starts_at?->toIso8601String(),
            'ends_at' => $c->ends_at?->toIso8601String(),
            'usage_limit' => $c->usage_limit,
            'applies_once_per_customer' => (bool) $c->applies_once_per_customer,
            'desired_state' => $c->desired_state,
            'shopify_status' => $c->shopify_status,
            'sync_status' => $c->sync_status,
            'confirmed' => $c->sync_status === 'verified' && $c->discount_id !== null,
            'last_verified_at' => $c->last_verified_at?->toIso8601String(),
            'last_error' => $c->last_error,
            'last_error_kind' => $c->last_error_kind,
            'usage_count' => $c->usage_count,
            'usage_checked_at' => $c->usage_checked_at?->toIso8601String(),
            'skus' => $c->items->where('state', '!=', self::ITEM_REMOVED_SOLD)->pluck('sku')->values()->all(),
            'removed_sold_skus' => $c->items->where('state', self::ITEM_REMOVED_SOLD)->pluck('sku')->values()->all(),
        ];
    }
}
