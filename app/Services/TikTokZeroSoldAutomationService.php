<?php

namespace App\Services;

use App\Http\Controllers\MarketPlace\TikTokPricingController;
use App\Models\Tiktok2Order;
use App\Models\TiktokOrder;
use App\Models\TikTokProduct;
use App\Models\TikTokProductTwo;
use App\Support\TikTokZeroSoldAutomation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 0 Sold Automation for TikTok 1 / TikTok 2 (same behaviour as the eBay strict 0-sold coupon):
 *   TT L30 = 0 and INV > 0  -> the SKU is put in our "Zero sold" Product Discount activity at the configured % off
 *   TT L30 >= 1 or INV <= 0 -> the SKU is taken out of that activity
 * Every other SKU and every other TikTok activity is left alone. The truth is read live from TikTok each run (which
 * SKUs are in our activity), so there is no local state to drift and a run is safe to repeat.
 *
 * Safety:
 *  - needs the account's own switch ON (default OFF) unless it is a dry run, which never writes anything;
 *  - TT L30 comes from the stored orders, which are refreshed once a day, so recent orders are also read live from
 *    TikTok (read-only) and the higher of the two counts wins; if that read fails, or the stored order data is stale,
 *    nothing is ADDED this run (removals still run);
 *  - a SKU that is in another discount activity (e.g. a manual one or Slab promo) is never touched or added;
 *  - removals are sent before additions and the number of SKUs per run is capped.
 */
class TikTokZeroSoldAutomationService
{
    /** Activity title prefix. Different from Slab promo, so the two never touch each other's SKUs. */
    public const TITLE_PREFIX = 'Zero sold';

    /** TikTok: at most 300 SKUs per request. */
    public const CHUNK = 300;

    private ?TikTokPromotionApiService $api = null;

    /** @var array{id: string, begin: int, end: int}|array{}|null */
    private $activity = null;

    /** @var array<string, string> our sku_id => the "Zero sold" activity it is in */
    private array $oursActivity = [];

    public function __construct(private readonly string $channel)
    {
        if (! in_array($channel, TikTokZeroSoldAutomation::CHANNELS, true)) {
            throw new \InvalidArgumentException('channel must be tiktok or tiktok2');
        }
    }

    public function channel(): string
    {
        return $this->channel;
    }

    public function label(): string
    {
        return $this->channel === 'tiktok' ? 'TikTok 1' : 'TikTok 2';
    }

    // ---------------------------------------------------------------------------------------------------------------
    //  Seams (overridden by tests)
    // ---------------------------------------------------------------------------------------------------------------

    protected function shop(): TikTokShopService
    {
        return $this->channel === 'tiktok2' ? app(TikTok2ShopService::class) : app(TikTokShopService::class);
    }

    protected function api(): TikTokPromotionApiService
    {
        return $this->api ??= new TikTokPromotionApiService($this->shop());
    }

    /** @return array{enabled: bool, pct: int, scope: string, selected_skus: list<string>} */
    protected function settings(): array
    {
        return TikTokZeroSoldAutomation::get($this->channel);
    }

    protected function isEnabled(): bool
    {
        return (bool) $this->settings()['enabled'];
    }

    protected function pct(): float
    {
        return (float) TikTokZeroSoldAutomation::clampPct($this->settings()['pct'] ?? config('tiktok_zero_sold_automation.discount_pct', 5));
    }

    /** @param  array<string, mixed>  $data */
    protected function persistSnapshot(string $kind, array $data): void
    {
        try {
            TikTokZeroSoldAutomation::saveSnapshot($this->channel, $kind, $data);
        } catch (Throwable $e) {
            Log::warning('[TikTok 0-sold] snapshot not saved', ['kind' => $kind, 'error' => $e->getMessage()]);
        }
    }

    /** Minutes since the page snapshot was last read from TikTok (null = never). */
    protected function snapshotAgeMinutes(): ?float
    {
        $m = TikTokZeroSoldAutomation::snapshot($this->channel, 'members') ?? Cache::get(self::membersCacheKey($this->channel));
        $at = is_array($m) ? ($m['at'] ?? null) : null;

        return $at ? max(0.0, (now()->timestamp - \Carbon\Carbon::parse($at)->timestamp) / 60) : null;
    }

    /** One point per day for the page graph: 0-sold SKUs with stock, and SKUs on the discount. */
    protected function recordHistory(int $eligible, int $on): void
    {
        try {
            TikTokZeroSoldAutomation::recordHistory($this->channel, $eligible, $on);
        } catch (Throwable $e) {
            Log::warning('[TikTok 0-sold] history not saved', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Same rows as the /tiktok-pricing (or /tiktok-2-pricing) page: child SKUs listed on TikTok.
     *
     * @return list<array{sku: string, inv: float, price: float, tt_l30: float, lp: float, ship: float}>
     */
    protected function loadRows(): array
    {
        $res = app(TikTokPricingController::class)->getViewTikTokTabularData(
            new Request(),
            $this->channel === 'tiktok2' ? 'v2' : 'v1'
        );
        $payload = method_exists($res, 'getData') ? $res->getData(true) : [];
        $pageRows = is_array($payload) ? ($payload['data'] ?? null) : null;
        if (! is_array($pageRows)) {
            throw new \RuntimeException($this->label().' pricing data load failed');
        }

        $out = [];
        $seen = [];
        foreach ($pageRows as $r) {
            if (! is_array($r) || ! empty($r['is_parent'])) {
                continue;
            }
            $sku = trim((string) ($r['(Child) sku'] ?? ''));
            $key = self::key($sku);
            if ($sku === '' || isset($seen[$key]) || str_contains($key, 'PARENT') || (string) ($r['Missing'] ?? '') === 'M') {
                continue;
            }
            $seen[$key] = true;
            $out[] = [
                'sku' => $sku,
                'inv' => (float) ($r['INV'] ?? 0),
                'price' => (float) ($r['TT Price'] ?? 0),
                'tt_l30' => (float) ($r['TT L30'] ?? 0),
                'lp' => (float) ($r['LP_productmaster'] ?? 0),
                'ship' => (float) ($r['Ship_productmaster'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * TikTok product / SKU ids for the given (normalised) SKUs.
     *
     * @param  list<string>  $keys
     * @return array<string, array{product_id: string, sku_id: string, stock: int}>
     */
    protected function productMap(array $keys): array
    {
        $model = $this->channel === 'tiktok2' ? TikTokProductTwo::class : TikTokProduct::class;
        $out = [];
        // A listing SKU may use a no-break space where Product Master has a normal one, so ask for both spellings.
        $variants = [];
        foreach ($keys as $k) {
            $variants[$k] = true;
            $variants[str_replace(' ', "\u{00a0}", $k)] = true;
        }
        foreach (array_chunk(array_keys($variants), 400) as $chunk) {
            foreach ($model::query()->whereIn(DB::raw('UPPER(TRIM(sku))'), $chunk)->get(['sku', 'product_id', 'sku_id', 'stock']) as $p) {
                $k = self::key((string) $p->sku);
                if (isset($out[$k]) || trim((string) $p->product_id) === '' || trim((string) $p->sku_id) === '') {
                    continue;
                }
                $out[$k] = ['product_id' => (string) $p->product_id, 'sku_id' => (string) $p->sku_id, 'stock' => (int) $p->stock];
            }
        }

        return $out;
    }

    /** Hours since the stored order data was last fetched (null = unknown / no data). */
    protected function orderDataAgeHours(): ?float
    {
        $model = $this->channel === 'tiktok2' ? Tiktok2Order::class : TiktokOrder::class;
        try {
            if (! $model::tableReady()) {
                return null;
            }
            $raw = $model::query()->max('fetched_at');
        } catch (Throwable) {
            return null;
        }
        if (! $raw) {
            return null;
        }

        return max(0.0, (now()->timestamp - \Carbon\Carbon::parse($raw)->timestamp) / 3600);
    }

    /**
     * Read-only live read of the recent orders: units sold per seller SKU and per TikTok SKU id (cancelled orders
     * ignored, as on the page). 'ok' is false when TikTok did not answer cleanly, so a failed read is never mistaken
     * for "nothing sold".
     *
     * @return array{ok: bool, orders: int, message: string, by_sku: array<string, int>, by_sku_id: array<string, int>}
     */
    protected function recentSales(): array
    {
        $shop = $this->shop();
        $days = max(1, (int) config('tiktok_zero_sold_automation.probe_days', 3));
        $attempts = max(1, (int) config('tiktok_zero_sold_automation.probe_attempts', 2));
        $last = 'no answer';

        for ($try = 1; $try <= $attempts; $try++) {
            $errors = [];
            $shop->setOutputCallback(function (string $type, string $message) use (&$errors) {
                if ($type === 'error') {
                    $errors[] = $message;
                }
            });
            try {
                if (! $shop->isAuthenticated()) {
                    $configKey = $this->channel === 'tiktok2' ? 'tiktok2' : 'tiktok';
                    $access = config("services.{$configKey}.access_token");
                    if ($access) {
                        $shop->setTokens((string) $access, config("services.{$configKey}.refresh_token"));
                    }
                }
                if (! $shop->isAuthenticated()) {
                    return ['ok' => false, 'orders' => 0, 'message' => 'no TikTok access token', 'by_sku' => [], 'by_sku_id' => []];
                }
                $to = time();
                $orders = $shop->getAllOrders($to - $days * 86400, $to, null, 50);
            } catch (Throwable $e) {
                $last = $e->getMessage();

                continue;
            }
            if ($errors !== []) {
                $last = $errors[0];

                continue;
            }

            $bySku = [];
            $bySkuId = [];
            foreach ($orders as $order) {
                if (! is_array($order) || in_array(strtoupper((string) ($order['status'] ?? '')), ['CANCELLED', 'CANCELED'], true)) {
                    continue;
                }
                foreach ((array) ($order['line_items'] ?? []) as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $qty = max(1, (int) ($item['quantity'] ?? $item['sku_quantity'] ?? 1));
                    $sku = self::key((string) ($item['seller_sku'] ?? $item['sku'] ?? ''));
                    if ($sku !== '') {
                        $bySku[$sku] = ($bySku[$sku] ?? 0) + $qty;
                    }
                    $skuId = trim((string) ($item['sku_id'] ?? ''));
                    if ($skuId !== '') {
                        $bySkuId[$skuId] = ($bySkuId[$skuId] ?? 0) + $qty;
                    }
                }
            }

            return ['ok' => true, 'orders' => count($orders), 'message' => 'OK', 'by_sku' => $bySku, 'by_sku_id' => $bySkuId];
        }

        return ['ok' => false, 'orders' => 0, 'message' => 'live order read failed: '.$last, 'by_sku' => [], 'by_sku_id' => []];
    }

    // ---------------------------------------------------------------------------------------------------------------
    //  Run
    // ---------------------------------------------------------------------------------------------------------------

    public static function key(string $sku): string
    {
        return strtoupper(trim(str_replace("\u{00a0}", ' ', $sku)));
    }

    /**
     * @param  (callable(string): void)|null  $say
     * @return array<string, mixed>
     */
    public function run(bool $dryRun = false, bool $removalsOnly = false, ?int $max = null, ?callable $say = null): array
    {
        $stats = [
            'channel' => $this->channel, 'status' => 'ok', 'dry_run' => $dryRun, 'removals_only' => $removalsOnly,
            'started_at' => now()->toIso8601String(), 'finished_at' => null,
            'rows' => 0, 'eligible' => 0, 'zero_sold_total' => 0, 'in_sync' => 0, 'enrolled' => 0, 'removed' => 0, 'failed' => 0,
            'to_enrol' => 0, 'to_remove' => 0, 'deferred' => 0,
            'skipped_other_promo' => 0, 'skipped_no_listing' => 0, 'skipped_no_stock' => 0, 'skipped_no_price' => 0,
            'skipped_below_cost' => 0, 'skipped_cooldown' => 0, 'orphans' => 0,
            'additions_blocked' => null, 'probe_orders' => 0, 'order_data_age_hours' => null,
            'activity_id' => null, 'planned' => [], 'errors' => [], 'message' => '',
        ];
        $say ??= static function (string $m): void {};

        if (! $dryRun && ! $this->isEnabled()) {
            $stats['status'] = 'skipped';
            $stats['message'] = '0 Sold Automation is OFF for '.$this->channel.'.';
            // OFF changes nothing on TikTok, but the page still shows what is on the discount: refresh that snapshot
            // (read-only) when it is missing or an hour old, e.g. after a cache clear.
            $age = $this->snapshotAgeMinutes();
            if ($age === null || $age > 60) {
                $this->run(true, true, null, $say);
                $stats['message'] .= ' Page snapshot refreshed (read-only).';
            }
            $say($this->label().': '.$stats['message']);

            return $stats;
        }

        $lock = Cache::lock('tiktok-zero-sold-automation:run:'.$this->channel.($dryRun ? ':dry' : ''), max(60, (int) config('tiktok_zero_sold_automation.lock_seconds', 600)));
        if (! $lock->get()) {
            $stats['status'] = 'locked';
            $stats['message'] = 'another run is still working on '.$this->channel;
            $say($this->label().': '.$stats['message']);

            return $stats;
        }

        try {
            $this->execute($stats, $dryRun, $removalsOnly, $max, $say);
        } catch (Throwable $e) {
            $stats['status'] = 'failed';
            $stats['errors'][] = $e->getMessage();
            $stats['message'] = $e->getMessage();
            Log::error('[TikTok 0-sold] '.$this->label().' run failed', ['error' => $e->getMessage()]);
            $say($this->label().': FAILED '.$e->getMessage());
        } finally {
            optional($lock)->release();
        }

        $stats['finished_at'] = now()->toIso8601String();
        if (! $dryRun) {
            $lastRun = array_diff_key($stats, ['planned' => 1]);
            Cache::put('tiktok-zero-sold-automation:last-run:'.$this->channel, $lastRun, 86400 * 7);
            $this->persistSnapshot('last_run', $lastRun);
        }
        Log::info('[TikTok 0-sold] '.$this->label().' run', array_diff_key($stats, ['planned' => 1]));
        $say(sprintf(
            '%s: %s%s rows=%d eligible=%d in_sync=%d enrolled=%d removed=%d failed=%d deferred=%d skipped(other promo=%d no listing=%d no stock=%d below cost=%d)%s',
            $this->label(), $stats['status'], $dryRun ? ' (dry run)' : '', $stats['rows'], $stats['eligible'], $stats['in_sync'],
            $stats['enrolled'], $stats['removed'], $stats['failed'], $stats['deferred'],
            $stats['skipped_other_promo'], $stats['skipped_no_listing'], $stats['skipped_no_stock'], $stats['skipped_below_cost'],
            $stats['additions_blocked'] ? ' | additions blocked: '.$stats['additions_blocked'] : ''
        ));

        return $stats;
    }

    /** @param  array<string, mixed>  $stats */
    private function execute(array &$stats, bool $dryRun, bool $removalsOnly, ?int $max, callable $say): void
    {
        $cap = $max ?? max(1, (int) config('tiktok_zero_sold_automation.max_per_run', 300));
        $pct = $this->pct();

        // 1) Can new SKUs be added this run? Only when the stored orders are fresh and the live order read worked.
        $block = null;
        $sales = ['by_sku' => [], 'by_sku_id' => []];
        if ($removalsOnly) {
            $block = 'removals-only run';
        } else {
            $age = $this->orderDataAgeHours();
            $stats['order_data_age_hours'] = $age === null ? null : round($age, 1);
            $maxAge = (int) config('tiktok_zero_sold_automation.max_order_data_age_hours', 36);
            if ($age === null) {
                $block = 'no stored order data';
            } elseif ($age > $maxAge) {
                $block = 'stored order data is '.round($age).'h old (limit '.$maxAge.'h)';
            }
        }
        // The live read is also used to REMOVE a SKU that just sold, so it runs on every non-removals run, and on a
        // removals-only run too (it is read-only and cheap).
        $probe = $this->recentSales();
        $stats['probe_orders'] = $probe['orders'];
        if ($probe['ok']) {
            $sales = $probe;
        } elseif ($block === null) {
            $block = $probe['message'];
        }
        $stats['additions_blocked'] = $block;

        // 2) What the page says + TikTok ids.
        $rows = $this->loadRows();
        $stats['rows'] = count($rows);
        $ids = $this->productMap(array_map(static fn ($r) => self::key($r['sku']), $rows));

        // 3) What TikTok says: SKUs in our activity, and SKUs in anyone else's.
        [$ours, $others] = $this->readActivities();
        $stats['activity_id'] = $this->activity['id'] ?? null;

        // What the pricing page shows in its 0 Sold column: sku => pct, as TikTok has it right now (updated below
        // after every successful write). A dry run refreshes it too, since it only reads.
        $keyBySkuId = [];
        foreach ($ids as $k => $hit) {
            $keyBySkuId[$hit['sku_id']] = $k;
        }
        $members = [];
        foreach ($ours as $skuId => $p) {
            if (isset($keyBySkuId[$skuId])) {
                $members[$keyBySkuId[$skuId]] = $p;
            }
        }

        $settings = $this->settings();
        $selSet = [];
        if (($settings['scope'] ?? 'all') === 'selected') {
            foreach ((array) ($settings['selected_skus'] ?? []) as $sel) {
                $selSet[self::key((string) $sel)] = true;
            }
        }
        $stats['scope'] = $selSet === [] ? 'all' : 'selected';

        $cooldown = [];
        if (! $dryRun) {
            $cooldown = (array) Cache::get('tiktok-zero-sold-automation:cooldown:'.$this->channel, []);
        }
        $now = time();

        // 4) Plan.
        $remove = [];
        $add = [];
        $seenSkuIds = [];
        foreach ($rows as $r) {
            $k = self::key($r['sku']);
            $hit = $ids[$k] ?? null;
            if ($hit === null) {
                $stats['skipped_no_listing']++;

                continue;
            }
            $skuId = $hit['sku_id'];
            $seenSkuIds[$skuId] = true;
            $live = max((int) ($sales['by_sku'][$k] ?? 0), (int) ($sales['by_sku_id'][$skuId] ?? 0));
            $l30 = max($r['tt_l30'], (float) $live);
            $inScope = $selSet === [] || isset($selSet[$k]);
            if ($r['inv'] > 0 && $l30 <= 0) {
                $stats['zero_sold_total']++;
            }
            $eligible = $r['inv'] > 0 && $l30 <= 0 && $inScope;
            $enrolled = $ours[$skuId] ?? null;
            if ($eligible) {
                $stats['eligible']++;
            }
            $base = ['sku' => $r['sku'], 'tt_l30' => $l30, 'inv' => $r['inv'], 'product_id' => $hit['product_id'], 'sku_id' => $skuId];

            if (! $eligible) {
                if ($enrolled !== null) {
                    $remove[] = $base + ['action' => 'remove', 'reason' => ! $inScope ? 'not in the selected SKUs' : ($r['inv'] <= 0 ? 'INV is 0' : 'sold (TT L30 '.($l30 + 0).')')];
                } else {
                    $stats['in_sync']++;
                }

                continue;
            }

            if ($enrolled !== null && abs($enrolled - $pct) < 0.01) {
                $stats['in_sync']++;

                continue;
            }
            if ($enrolled === null && isset($others[$skuId])) {
                $stats['skipped_other_promo']++;

                continue;
            }
            if (! ($r['price'] > 0)) {
                $stats['skipped_no_price']++;

                continue;
            }
            if ($hit['stock'] < 1) {
                $stats['skipped_no_stock']++;

                continue;
            }
            $cost = $r['lp'] > 0 ? $r['lp'] + $r['ship'] : null;
            if ($cost !== null && config('tiktok_zero_sold_automation.skip_below_cost', true) && round($r['price'] * (1 - $pct / 100), 2) < $cost) {
                $stats['skipped_below_cost']++;

                continue;
            }
            if (($cooldown[$skuId] ?? 0) > $now) {
                $stats['skipped_cooldown']++;

                continue;
            }
            $add[] = $base + ['action' => $enrolled === null ? 'enrol' : 'update', 'reason' => $enrolled === null ? 'TT L30 = 0' : 'discount '.$enrolled.'% -> '.$pct.'%'];
        }
        // Our SKUs that no longer have a row (listing gone / not on the page): reported, never guessed at.
        $stats['orphans'] = count(array_diff_key($ours, $seenSkuIds));

        $stats['to_remove'] = count($remove);
        $stats['to_enrol'] = count($add);
        if ($block !== null) {
            $stats['deferred'] += count($add);
            $add = [];
        }
        // Removals first, then additions, inside the per-run cap.
        $room = $cap;
        if (count($remove) > $room) {
            $stats['deferred'] += count($remove) - $room;
            $remove = array_slice($remove, 0, $room);
        }
        $room -= count($remove);
        if (count($add) > $room) {
            $stats['deferred'] += count($add) - $room;
            $add = array_slice($add, 0, max(0, $room));
        }
        $stats['planned'] = array_merge($remove, $add);

        if ($dryRun) {
            $this->saveMembers($members);

            return;
        }

        // 5) Send. Removals need our activity (they are in it); additions create one when none is running.
        $attempts = max(1, (int) config('tiktok_zero_sold_automation.write_attempts', 2));
        $byActivity = [];
        foreach ($remove as $a) {
            $byActivity[$this->oursActivity[$a['sku_id']] ?? ''][] = $a;
        }
        foreach ($byActivity as $activityId => $list) {
            foreach (array_chunk($list, self::CHUNK) as $chunk) {
                $res = $this->withRetry($attempts, fn () => $this->api()->removeSkus((string) $activityId, array_column($chunk, 'product_id'), array_column($chunk, 'sku_id')));
                if ($res['success']) {
                    $stats['removed'] += count($chunk);
                    foreach ($chunk as $a) {
                        unset($members[self::key($a['sku'])]);
                    }
                } else {
                    $stats['failed'] += count($chunk);
                    $stats['errors'][] = 'remove: '.$res['message'];
                }
            }
        }
        if ($add !== []) {
            $act = $this->ensureActivity();
            if (! $act['success']) {
                $stats['failed'] += count($add);
                $stats['errors'][] = $act['message'];
            } else {
                $stats['activity_id'] = $act['id'];
                foreach (array_chunk($add, self::CHUNK) as $chunk) {
                    $payload = array_map(static fn ($a) => ['product_id' => $a['product_id'], 'sku_id' => $a['sku_id'], 'discount' => $pct], $chunk);
                    $res = $this->withRetry($attempts, fn () => $this->api()->setSkuDiscounts($act['id'], $payload));
                    if ($res['success']) {
                        $stats['enrolled'] += count($chunk);
                        foreach ($chunk as $a) {
                            $members[self::key($a['sku'])] = $pct;
                        }
                    } else {
                        $stats['failed'] += count($chunk);
                        $stats['errors'][] = 'enrol: '.$res['message'];
                        foreach ($chunk as $a) {
                            $cooldown[$a['sku_id']] = $now + max(1, (int) config('tiktok_zero_sold_automation.fail_cooldown_minutes', 30)) * 60;
                        }
                    }
                }
            }
        }
        Cache::put('tiktok-zero-sold-automation:cooldown:'.$this->channel, array_filter($cooldown, static fn ($t) => $t > $now), 86400);
        $this->saveMembers($members);
        $this->recordHistory((int) $stats['zero_sold_total'], count($members));

        if ($stats['failed'] > 0) {
            $stats['status'] = ($stats['enrolled'] + $stats['removed']) > 0 ? 'partial' : 'failed';
        }
    }

    /** @param  array<string, float>  $members  normalised SKU => % off, for the pricing page column */
    private function saveMembers(array $members): void
    {
        $snap = [
            'at' => now()->toIso8601String(),
            'activity_id' => $this->activity['id'] ?? null,
            'activity_end' => ! empty($this->activity['end']) ? date('c', (int) $this->activity['end']) : null,
            'items' => $members,
        ];
        Cache::put(self::membersCacheKey($this->channel), $snap, 86400 * 14);
        $this->persistSnapshot('members', $snap);
    }

    public static function membersCacheKey(string $channel): string
    {
        return 'tiktok-zero-sold-automation:members:'.$channel;
    }

    /**
     * @param  callable(): array{success: bool, message: string}  $fn
     * @return array{success: bool, message: string}
     */
    private function withRetry(int $attempts, callable $fn): array
    {
        $res = ['success' => false, 'message' => 'not run'];
        for ($i = 1; $i <= $attempts; $i++) {
            $res = $fn();
            if (! empty($res['success'])) {
                return $res;
            }
            if ($i < $attempts) {
                usleep(500000);
            }
        }

        return $res;
    }

    /**
     * Reads every running / scheduled Product Discount activity. Throws when TikTok cannot be read, so a run never
     * plans from a guess.
     *
     * @return array{0: array<string, float>, 1: array<string, true>}  [our sku_id => pct, other-activity sku_id => true]
     */
    private function readActivities(): array
    {
        $acts = [];
        foreach (['ONGOING', 'NOT_START'] as $status) {
            $res = $this->api()->searchActivities('DIRECT_DISCOUNT', $status);
            if (empty($res['success'])) {
                throw new \RuntimeException($this->label().' promotion API: '.($res['message'] ?? 'request failed'));
            }
            foreach ((array) ($res['activities'] ?? []) as $a) {
                $id = (string) ($a['id'] ?? $a['activity_id'] ?? '');
                if ($id !== '') {
                    $acts[$id] = $a;
                }
            }
        }

        $ours = [];
        $others = [];
        $this->activity = [];
        $this->oursActivity = [];
        foreach ($acts as $id => $a) {
            $mine = str_starts_with((string) ($a['title'] ?? ''), self::TITLE_PREFIX);
            if ($mine && $this->activity === []) {
                $this->activity = ['id' => (string) $id, 'begin' => (int) ($a['begin_time'] ?? 0), 'end' => (int) ($a['end_time'] ?? 0)];
            }
            $full = $this->api()->getActivity((string) $id);
            if (empty($full['success'])) {
                throw new \RuntimeException($this->label().' could not read activity '.$id.': '.($full['message'] ?? 'request failed'));
            }
            foreach ((array) ($full['data']['products'] ?? []) as $p) {
                foreach ((array) ($p['skus'] ?? []) as $s) {
                    $skuId = (string) ($s['id'] ?? '');
                    if ($skuId === '') {
                        continue;
                    }
                    if ($mine) {
                        $ours[$skuId] = (float) ($s['discount'] ?? 0);
                        $this->oursActivity[$skuId] = (string) $id;
                    } else {
                        $others[$skuId] = true;
                    }
                }
            }
        }

        return [$ours, $others];
    }

    /** @return array{success: bool, message: string, id?: string} */
    private function ensureActivity(): array
    {
        if (! empty($this->activity['id'])) {
            return ['success' => true, 'message' => 'exists', 'id' => (string) $this->activity['id']];
        }
        $begin = time() + 300;
        $end = $begin + max(1, (int) config('tiktok_zero_sold_automation.activity_days', 30)) * 86400;
        $res = $this->api()->createDirectDiscount(self::TITLE_PREFIX.' '.date('md-Hi'), $begin, $end);
        if (empty($res['success'])) {
            return ['success' => false, 'message' => 'Create activity failed: '.($res['message'] ?? 'unknown')];
        }
        $this->activity = ['id' => (string) $res['activity_id'], 'begin' => $begin, 'end' => $end];
        Log::info('[TikTok 0-sold] '.$this->label().' activity created', $this->activity);

        return ['success' => true, 'message' => 'created', 'id' => (string) $res['activity_id']];
    }
}
