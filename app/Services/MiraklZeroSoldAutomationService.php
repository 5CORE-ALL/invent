<?php

namespace App\Services;

use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Support\MiraklZeroSoldAutomation as Mz;
use App\Support\ProductMasterShipBb;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 0 Sold Automation for the Mirakl channels (Best Buy, Macy's):
 *   no sale in the last 30 days, INV > 0 and a live offer  -> a Mirakl discount price of the configured % (strikethrough, start + end date)
 *   it sells, INV runs out, it leaves the scope, or the switch goes OFF -> the discount is taken off again
 *
 * Built on the existing promotion service (BestBuyPromotionService / MacysPromotionService): the discount is sent in one price
 * file, S PRC is held as hand-set so the Sprc Dil auto-push leaves it alone, and the SKU is remembered with PROMO_SOURCE
 * "zero_sold" on the channel's data view. Safety:
 *  - needs the switch ON (default OFF) unless it is a dry run, which never writes anything;
 *  - the regular price comes from a LIVE read of the marketplace offers (OF21), never from the uploaded price sheet, because
 *    a price file REPLACES the regular price; if that read fails nothing new is cut;
 *  - a discount that already exists on the marketplace and was not made by this automation is never touched, and a
 *    discount of ours that somebody changed or removed is released (the SKU is left alone for a day);
 *  - the discount has an end date a few days away and is extended while the SKU stays 0 sold, so a stopped job can never
 *    leave a discount behind for long;
 *  - "sold" = the order lines the pricing page uses (mirakl_daily_data, synced every 30 minutes); if the newest order line
 *    is too old, nothing new is cut (put-backs still run);
 *  - a SKU whose discount price x take-home would not cover LP + Ship is skipped; a SKU without LP is skipped;
 *  - put-backs are sent before cuts, and the number of SKUs per run is capped.
 */
class MiraklZeroSoldAutomationService
{
    private const EPS = 0.05;

    public function __construct(protected string $channel)
    {
    }

    public function channel(): string
    {
        return $this->channel;
    }

    public function label(): string
    {
        return Mz::CHANNELS[$this->channel]['label'] ?? $this->channel;
    }

    // ---------------------------------------------------------------------------------------------------------------
    //  Seams (overridden by tests)
    // ---------------------------------------------------------------------------------------------------------------

    protected function promo(): BestBuyPromotionService
    {
        /** @var BestBuyPromotionService $svc */
        $svc = app(Mz::CHANNELS[$this->channel]['promo']);

        return $svc;
    }

    /** @return array{enabled: bool, pct: int, scope: string, selected_skus: list<string>} */
    protected function settings(): array
    {
        return Mz::get($this->channel);
    }

    protected function isEnabled(): bool
    {
        return (bool) $this->settings()['enabled'];
    }

    protected function pct(): float
    {
        return (float) Mz::clampPct($this->settings()['pct'] ?? config('mirakl_zero_sold_automation.discount_pct', 5));
    }

    /**
     * Product Master SKUs with what the cost check needs.
     *
     * @return list<array{sku: string, key: string, inv: float, lp: float, ship: float}>
     */
    protected function loadRows(): array
    {
        $pms = ProductMaster::query()->whereNotNull('sku')->where('sku', '!=', '')->where('sku', 'not like', '%PARENT%')->get();
        $skus = $pms->pluck('sku')->map(fn ($s) => (string) $s)->unique()->values()->all();
        $inv = ShopifySku::mapByProductSkus($skus);
        $out = [];
        $seen = [];
        foreach ($pms as $pm) {
            $sku = trim((string) $pm->sku);
            $key = Mz::key($sku);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $values = is_array($pm->Values) ? $pm->Values : (json_decode((string) $pm->Values, true) ?: []);
            $ci = [];
            foreach ($values as $k => $v) {
                $ci[strtolower((string) $k)] = $v;
            }
            $lp = (float) ($ci['lp'] ?? ($pm->lp ?? 0));
            $ship = $this->channel === 'bestbuy'
                ? ProductMasterShipBb::forPricing(is_array($values) ? $values : [], $pm)
                : (float) ($ci['ship'] ?? ($pm->ship ?? 0));
            $out[] = [
                'sku' => $sku,
                'key' => $key,
                'inv' => (float) (optional($inv->get((string) $pm->sku))->inv ?? 0),
                'lp' => $lp,
                'ship' => (float) $ship,
            ];
        }

        return $out;
    }

    /**
     * Live read of every offer on the shop (Mirakl OF21, inactive ones included).
     *
     * @return array{ok: bool, message: string, offers: list<array{shop_sku: string, active: bool, price: float, regular: float, discount: ?float, disc_start: ?int, disc_end: ?int, quantity: int}>}
     */
    protected function readOffers(): array
    {
        $mcm = Mz::CHANNELS[$this->channel]['mcm'];
        $apiKey = trim((string) config('services.'.$mcm.'.mcm_api_key', ''));
        $baseUrl = rtrim((string) config('services.'.$mcm.'.mcm_base_url', ''), '/');
        if ($apiKey === '' || $baseUrl === '') {
            return ['ok' => false, 'message' => 'live offer read: Mirakl API key is not configured', 'offers' => []];
        }
        $shopId = config('services.'.$mcm.'.shop_id');
        $size = max(1, min(100, (int) config('mirakl_zero_sold_automation.offers_page_size', 100)));
        $maxPages = max(1, (int) config('mirakl_zero_sold_automation.offers_max_pages', 40));
        $offers = [];
        $offset = 0;
        try {
            for ($page = 1; $page <= $maxPages; $page++) {
                $params = ['max' => $size, 'offset' => $offset, 'include_inactive_offers' => 'true'];
                if ($shopId !== null && $shopId !== '') {
                    $params['shop_id'] = (int) $shopId;
                }
                $response = null;
                for ($attempt = 1; $attempt <= 4; $attempt++) {
                    $response = Http::withoutVerifying()
                        ->withHeaders(['Authorization' => $apiKey, 'Accept' => 'application/json'])
                        ->timeout(60)
                        ->get($baseUrl.'/api/offers', $params);
                    if ($response->status() !== 429) {
                        break;
                    }
                    sleep(min(20, 3 * $attempt));
                }
                if (! $response || ! $response->successful()) {
                    return ['ok' => false, 'message' => 'live offer read failed: HTTP '.($response?->status() ?? 0).' at offset '.$offset, 'offers' => []];
                }
                $list = $response->json('offers') ?? [];
                $total = (int) ($response->json('total_count') ?? 0);
                foreach (is_array($list) ? $list : [] as $o) {
                    if (! is_array($o) || trim((string) ($o['shop_sku'] ?? '')) === '') {
                        continue;
                    }
                    $price = (float) ($o['price'] ?? 0);
                    $d = is_array($o['discount'] ?? null) ? $o['discount'] : null;
                    $dp = $d !== null && isset($d['discount_price']) ? (float) $d['discount_price'] : null;
                    $origin = $d !== null && isset($d['origin_price']) ? (float) $d['origin_price'] : 0.0;
                    $offers[] = [
                        'shop_sku' => trim((string) $o['shop_sku']),
                        'active' => filter_var($o['active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'price' => $price,
                        'regular' => ($dp !== null && $origin > 0) ? $origin : $price,
                        'discount' => ($dp !== null && $dp > 0) ? $dp : null,
                        'disc_start' => ! empty($d['start_date']) ? (strtotime((string) $d['start_date']) ?: null) : null,
                        'disc_end' => ! empty($d['end_date']) ? (strtotime((string) $d['end_date']) ?: null) : null,
                        'quantity' => (int) ($o['quantity'] ?? 0),
                    ];
                }
                $offset += $size;
                if (count(is_array($list) ? $list : []) < $size || ($total > 0 && $offset >= $total)) {
                    return ['ok' => true, 'message' => 'OK', 'offers' => $offers];
                }
                usleep(300000);
            }
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'live offer read failed: '.$e->getMessage(), 'offers' => []];
        }

        return ['ok' => false, 'message' => 'live offer read stopped after '.$maxPages.' pages', 'offers' => []];
    }

    /** @return array<string, int> SoldWindows::key SKU => units */
    protected function soldMap(): array
    {
        return Mz::soldMap($this->channel, (int) config('mirakl_zero_sold_automation.sold_days', 30));
    }

    protected function orderDataAgeHours(): ?float
    {
        return Mz::orderDataAgeHours($this->channel);
    }

    /**
     * Promotions that are running now, by normalised SKU.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function promoState(): array
    {
        $out = [];
        foreach ($this->promo()->active(false) as $a) {
            $out[$this->promo()->normalizedSku((string) $a['sku'])] = $a;
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $ready
     * @return array{applied: int, failed: int, results: list<array<string, mixed>>}
     */
    protected function pushDiscounts(array $ready, float $pct, int $endTs): array
    {
        return $this->promo()->applyPlanned($ready, $pct, $endTs, null, Mz::SOURCE);
    }

    /**
     * @param  list<string>  $skus
     * @param  array<string, float>  $bases
     * @return array{removed: int, failed: int, results: list<array<string, mixed>>}
     */
    protected function pushRemovals(array $skus, array $bases): array
    {
        return $this->promo()->remove($skus, null, $bases);
    }

    /** @param  list<string>  $skus */
    protected function forgetPromos(array $skus): int
    {
        return $this->promo()->forget($skus);
    }

    protected function cleanupEndedPromos(): int
    {
        return $this->promo()->cleanupEnded();
    }

    /** @return array{take_home: float} */
    protected function channelInfo(): array
    {
        return $this->promo()->channelInfo();
    }

    /** @param  array<string, mixed>  $data */
    protected function persistSnapshot(string $kind, array $data): void
    {
        try {
            Mz::saveSnapshot($this->channel, $kind, $data);
        } catch (Throwable $e) {
            Log::warning('[Mirakl 0-sold] snapshot not saved', ['channel' => $this->channel, 'kind' => $kind, 'error' => $e->getMessage()]);
        }
    }

    protected function recordHistory(int $eligible, int $on): void
    {
        try {
            Mz::recordHistory($this->channel, $eligible, $on);
        } catch (Throwable $e) {
            Log::warning('[Mirakl 0-sold] history not saved', ['channel' => $this->channel, 'error' => $e->getMessage()]);
        }
    }

    /** @return array<string, int> */
    protected function loadCooldown(): array
    {
        return (array) Cache::get(self::cooldownKey($this->channel), []);
    }

    /** @param  array<string, int>  $cooldown */
    protected function saveCooldown(array $cooldown): void
    {
        $now = time();
        Cache::put(self::cooldownKey($this->channel), array_filter($cooldown, static fn ($t) => $t > $now), 86400 * 3);
    }

    public static function cooldownKey(string $channel): string
    {
        return 'mirakl-zero-sold-automation:'.$channel.':cooldown';
    }

    public static function lastRunCacheKey(string $channel): string
    {
        return 'mirakl-zero-sold-automation:'.$channel.':last-run';
    }

    // ---------------------------------------------------------------------------------------------------------------
    //  Run
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * @param  (callable(string): void)|null  $say
     * @return array<string, mixed>
     */
    public function run(bool $dryRun = false, bool $removalsOnly = false, ?int $max = null, ?callable $say = null): array
    {
        $stats = [
            'channel' => $this->channel, 'status' => 'ok', 'dry_run' => $dryRun, 'removals_only' => $removalsOnly, 'switch_on' => null,
            'started_at' => now()->toIso8601String(), 'finished_at' => null,
            'rows' => 0, 'eligible' => 0, 'zero_sold_total' => 0, 'in_sync' => 0,
            'enrolled' => 0, 'updated' => 0, 'removed' => 0, 'failed' => 0,
            'to_enrol' => 0, 'to_update' => 0, 'to_remove' => 0, 'deferred' => 0, 'released' => 0, 'orphans' => 0,
            'skipped_not_listed' => 0, 'skipped_no_stock' => 0, 'skipped_below_cost' => 0, 'skipped_cooldown' => 0,
            'skipped_other_promo' => 0, 'skipped_no_cost' => 0,
            'additions_blocked' => null, 'offers_read' => 0, 'scope' => 'all',
            'planned' => [], 'errors' => [], 'message' => '',
        ];
        $say ??= static function (string $m): void {};

        $on = $this->isEnabled();
        $stats['switch_on'] = $on;
        $restoreAll = false;
        if (! $dryRun && ! $on) {
            // OFF: nothing is cut any more. Discounts this automation made are taken off again.
            if (! config('mirakl_zero_sold_automation.restore_when_off', true) || ! $this->hasMembers()) {
                $stats['status'] = 'skipped';
                $stats['message'] = '0 Sold Automation is OFF for '.$this->label().'.';
                $say($this->label().': '.$stats['message']);

                return $stats;
            }
            $restoreAll = true;
            $removalsOnly = true;
        }

        $lock = Cache::lock('mirakl-zero-sold-automation:'.$this->channel.':run'.($dryRun ? ':dry' : ''), max(60, (int) config('mirakl_zero_sold_automation.lock_seconds', 900)));
        if (! $lock->get()) {
            $stats['status'] = 'locked';
            $stats['message'] = 'another run is still working';
            $say($this->label().': '.$stats['message']);

            return $stats;
        }

        try {
            $this->execute($stats, $dryRun, $removalsOnly, $restoreAll, $max);
        } catch (Throwable $e) {
            $stats['status'] = 'failed';
            $stats['errors'][] = $e->getMessage();
            $stats['message'] = $e->getMessage();
            Log::error('[Mirakl 0-sold] run failed', ['channel' => $this->channel, 'error' => $e->getMessage()]);
            $say($this->label().': FAILED '.$e->getMessage());
        } finally {
            optional($lock)->release();
        }

        $stats['finished_at'] = now()->toIso8601String();
        if (! $dryRun) {
            $lastRun = array_diff_key($stats, ['planned' => 1]);
            Cache::put(self::lastRunCacheKey($this->channel), $lastRun, 86400 * 7);
            $this->persistSnapshot('last_run', $lastRun);
        }
        Log::info('[Mirakl 0-sold] run', array_diff_key($stats, ['planned' => 1]) + ['label' => $this->label()]);
        $say(sprintf(
            '%s: %s%s rows=%d eligible=%d in_sync=%d cut=%d changed=%d taken_off=%d failed=%d deferred=%d skipped(not listed=%d no stock=%d below cost=%d no LP=%d cooldown=%d other promo=%d) released=%d%s',
            $this->label(), $stats['status'], $dryRun ? ' (dry run)' : '', $stats['rows'], $stats['eligible'], $stats['in_sync'],
            $stats['enrolled'], $stats['updated'], $stats['removed'], $stats['failed'], $stats['deferred'],
            $stats['skipped_not_listed'], $stats['skipped_no_stock'], $stats['skipped_below_cost'], $stats['skipped_no_cost'], $stats['skipped_cooldown'], $stats['skipped_other_promo'], $stats['released'],
            $stats['additions_blocked'] ? ' | cuts blocked: '.$stats['additions_blocked'] : ''
        ));

        return $stats;
    }

    protected function hasMembers(): bool
    {
        return $this->members() !== [];
    }

    /**
     * SKUs this automation has a discount on right now: KEY => {sku, pct, orig (regular price), cut (discount price), end, at}.
     *
     * @return array<string, array<string, mixed>>
     */
    public function members(): array
    {
        $out = [];
        foreach ($this->promoState() as $a) {
            if (($a['source'] ?? '') !== Mz::SOURCE) {
                continue;
            }
            $out[Mz::key((string) $a['sku'])] = [
                'sku' => (string) $a['sku'], 'pct' => (float) $a['pct'], 'orig' => (float) $a['base'], 'cut' => (float) $a['promo_price'],
                'end' => $a['end'] ? gmdate('c', (int) $a['end']) : null, 'at' => $a['applied_at'] ? gmdate('c', (int) $a['applied_at']) : null,
            ];
        }

        return $out;
    }

    /** @param  array<string, mixed>  $stats */
    private function execute(array &$stats, bool $dryRun, bool $removalsOnly, bool $restoreAll, ?int $max): void
    {
        $cap = $max ?? max(1, (int) config('mirakl_zero_sold_automation.max_per_run', 200));
        $pct = $this->pct();
        $promoSvc = $this->promo();
        $now = time();

        if (! $dryRun) {
            try {
                $this->cleanupEndedPromos();   // discounts whose end date passed: Mirakl already reverted the price
            } catch (Throwable $e) {
                Log::warning('[Mirakl 0-sold] cleanup of ended promotions failed', ['error' => $e->getMessage()]);
            }
        }

        // 1) Can new SKUs be cut this run? Only with a complete live offer read and fresh order data.
        $block = null;
        $offerRead = $this->readOffers();
        $offersOk = $offerRead['ok'];
        $offers = [];
        $compact = [];
        foreach ($offerRead['offers'] as $o) {
            $offers[$promoSvc->normalizedSku($o['shop_sku'])] = $o;
            $c = \App\Support\Marketplace\SoldWindows::key($o['shop_sku']);
            $compact[$c] = isset($compact[$c]) ? false : $o;     // two offers share a compact key: ambiguous, not used
        }
        $stats['offers_read'] = count($offerRead['offers']);
        $age = $this->orderDataAgeHours();
        $maxAge = (float) config('mirakl_zero_sold_automation.max_order_data_age_hours', 36);
        if ($removalsOnly) {
            $block = $restoreAll ? 'switch is OFF: taking discounts off' : 'removals-only run';
        } elseif (! $offersOk) {
            $block = $offerRead['message'];
        } elseif ($age === null) {
            $block = 'no order data for '.$this->label();
        } elseif ($age > $maxAge) {
            $block = 'order data is '.round($age).' h old (sync is behind)';
        }
        $stats['additions_blocked'] = $block;

        // 2) What the page says.
        $rows = $this->loadRows();
        $stats['rows'] = count($rows);
        $sold = $this->soldMap();
        $promos = $this->promoState();
        $takeHome = (float) ($this->channelInfo()['take_home'] ?? 1.0);
        $settings = $this->settings();
        $selSet = [];
        if (($settings['scope'] ?? 'all') === 'selected') {
            foreach ((array) ($settings['selected_skus'] ?? []) as $sel) {
                $selSet[Mz::key((string) $sel)] = true;
            }
        }
        $stats['scope'] = $selSet === [] ? 'all' : 'selected';

        $cooldown = $this->loadCooldown();
        $extHours = max(1, (int) config('mirakl_zero_sold_automation.external_change_hours', 24));
        $skipBelowCost = (bool) config('mirakl_zero_sold_automation.skip_below_cost', true);
        $renewSec = max(1, (int) config('mirakl_zero_sold_automation.renew_hours', 30)) * 3600;
        $days = max(1, (int) config('mirakl_zero_sold_automation.promo_days', 3));
        $endTs = (int) strtotime('today +'.$days.' days 23:59:59 UTC');

        // 3) Plan.
        $remove = [];     // put back: ['sku','base',...]
        $add = [];        // cut / change / renew
        $forget = [];     // KEY => reason (nothing to send)
        $seen = [];
        foreach ($rows as $r) {
            $k = $r['key'];
            $nk = $promoSvc->normalizedSku($r['sku']);
            $seen[$nk] = true;
            $offer = $offers[$nk] ?? null;
            if ($offer === null) {
                $c = \App\Support\Marketplace\SoldWindows::key($r['sku']);
                $offer = (isset($compact[$c]) && $compact[$c] !== false) ? $compact[$c] : null;
            }
            $promo = $promos[$nk] ?? null;
            $member = $promo !== null && ($promo['source'] ?? '') === Mz::SOURCE;
            $foreignPromo = $promo !== null && ! $member;
            $inScope = $selSet === [] || isset($selSet[$k]);
            $l30 = Mz::soldFor($sold, $r['sku'], $offer['shop_sku'] ?? null);
            // Without a live offer read nothing is known about the offer: do not take a running discount off because of that.
            $listed = ! $offersOk || ($offer !== null && $offer['active'] && $offer['price'] > 0);
            $stockOk = $offer !== null && $offer['quantity'] >= 1;
            $liveDisc = null;      // a discount that is on the marketplace now (not ended)
            if ($offer !== null && $offer['discount'] !== null && ($offer['disc_end'] === null || $offer['disc_end'] > $now)) {
                $liveDisc = $offer['discount'];
            }
            $zero = $r['inv'] > 0 && $l30 <= 0;
            if ($zero && ($listed || $member)) {
                $stats['zero_sold_total']++;
            }
            $eligible = ! $restoreAll && $zero && $inScope && $listed;
            if ($eligible && ! $foreignPromo) {
                $stats['eligible']++;
            }
            $base = ['sku' => $r['sku'], 'key' => $k, 'sold_l30' => $l30, 'inv' => $r['inv']];
            $cost = $r['lp'] > 0 ? $r['lp'] + $r['ship'] : 0.0;

            if ($member) {
                $pBase = (float) $promo['base'];
                $pPrice = (float) $promo['promo_price'];
                if ($offersOk) {
                    if ($offer === null || ! $listed) {
                        $forget[$nk] = ['sku' => $r['sku'], 'why' => 'offer is not active on '.$this->label().' any more'];

                        continue;
                    }
                    if ($liveDisc === null) {
                        $forget[$nk] = ['sku' => $r['sku'], 'why' => 'the discount was removed elsewhere'];
                        $cooldown[$nk] = $now + $extHours * 3600;

                        continue;
                    }
                    if (abs($liveDisc - $pPrice) > self::EPS) {
                        $forget[$nk] = ['sku' => $r['sku'], 'why' => 'the discount was changed elsewhere'];
                        $cooldown[$nk] = $now + $extHours * 3600;

                        continue;
                    }
                    $regular = $offer['regular'] > 0 ? $offer['regular'] : $pBase;
                } else {
                    $regular = $pBase;
                }
                if (! $eligible) {
                    $remove[] = $base + [
                        'action' => 'take off', 'price' => $pPrice, 'to' => round($regular, 2), 'base' => round($regular, 2),
                        'reason' => $restoreAll ? 'automation is OFF' : (! $inScope ? 'not in the selected SKUs' : ($r['inv'] <= 0 ? 'INV is 0' : ($l30 > 0 ? 'sold (L30 '.$l30.')' : 'offer is not active'))),
                    ];

                    continue;
                }
                if (! $offersOk) {
                    $stats['in_sync']++;     // cannot read the live price: leave the running discount as it is

                    continue;
                }
                $newCut = round($regular * (1 - $pct / 100), 2);
                $pctChanged = abs((float) $promo['pct'] - $pct) >= 0.01;
                $priceChanged = abs($newCut - $pPrice) > self::EPS;
                $renew = ! empty($promo['end']) && ((int) $promo['end'] - $now) < $renewSec;
                if (! $pctChanged && ! $priceChanged && ! $renew) {
                    $stats['in_sync']++;

                    continue;
                }
                if ($skipBelowCost && $cost > 0 && $newCut * $takeHome < $cost) {
                    $remove[] = $base + ['action' => 'take off', 'price' => $pPrice, 'to' => round($regular, 2), 'base' => round($regular, 2), 'reason' => 'new price would be below cost'];

                    continue;
                }
                $add[] = $base + [
                    'action' => $renew && ! $pctChanged && ! $priceChanged ? 'renew' : 'change', 'price' => $pPrice, 'orig' => round($regular, 2), 'base' => round($regular, 2),
                    'cut' => $newCut, 'pct' => $pct, 'offer_sku' => $offer['shop_sku'], 'cost' => $cost,
                    'reason' => $renew && ! $pctChanged && ! $priceChanged ? 'extend the end date' : 'discount '.($promo['pct'] ?? '?').'% -> '.$pct.'%',
                ];

                continue;
            }

            if (! $eligible) {
                if (! $restoreAll && $zero && $inScope && ! $listed) {
                    $stats['skipped_not_listed']++;
                } else {
                    $stats['in_sync']++;
                }

                continue;
            }
            if (! $offersOk) {
                $stats['deferred']++;      // cannot read the live offer: wait for a run that can

                continue;
            }
            if ($foreignPromo || $liveDisc !== null) {
                $stats['skipped_other_promo']++;

                continue;
            }
            if (($cooldown[$nk] ?? 0) > $now) {
                $stats['skipped_cooldown']++;

                continue;
            }
            if (! $stockOk) {
                $stats['skipped_no_stock']++;

                continue;
            }
            if (! ($cost > 0)) {
                $stats['skipped_no_cost']++;

                continue;
            }
            $regular = $offer['regular'];
            $cut = round($regular * (1 - $pct / 100), 2);
            if ($cut < 0.01 || $cut >= $regular) {
                $stats['skipped_not_listed']++;

                continue;
            }
            if ($skipBelowCost && $cut * $takeHome < $cost) {
                $stats['skipped_below_cost']++;

                continue;
            }
            $add[] = $base + [
                'action' => 'cut', 'price' => $regular, 'orig' => round($regular, 2), 'base' => round($regular, 2), 'cut' => $cut, 'pct' => $pct,
                'offer_sku' => $offer['shop_sku'], 'cost' => $cost, 'reason' => 'no sale in 30 days',
            ];
        }
        // Discounts of ours on a SKU that is not in Product Master any more: nothing can be decided for them, forget them.
        foreach ($promos as $nk => $a) {
            if (($a['source'] ?? '') === Mz::SOURCE && ! isset($seen[$nk])) {
                $forget[$nk] = ['sku' => (string) $a['sku'], 'why' => 'SKU is not in Product Master any more'];
                $stats['orphans']++;
            }
        }

        $stats['released'] = count($forget);
        $stats['to_remove'] = count($remove);
        $stats['to_enrol'] = count(array_filter($add, static fn ($a) => $a['action'] === 'cut'));
        $stats['to_update'] = count($add) - $stats['to_enrol'];
        if ($block !== null) {
            $stats['deferred'] += count($add);
            $add = [];
        }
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
            return;
        }

        // 4) Act.
        $chunkSize = max(1, (int) config('mirakl_zero_sold_automation.push_chunk', 300));
        $failCooldown = max(1, (int) config('mirakl_zero_sold_automation.fail_cooldown_minutes', 30)) * 60;

        if ($forget !== []) {
            $this->forgetPromos(array_values(array_map(static fn ($f) => $f['sku'], $forget)));
        }

        foreach (array_chunk($remove, $chunkSize) as $chunk) {
            $bases = [];
            foreach ($chunk as $a) {
                $bases[$promoSvc->normalizedSku($a['sku'])] = (float) $a['base'];
            }
            $res = $this->pushRemovals(array_map(static fn ($a) => $a['sku'], $chunk), $bases);
            $byKey = [];
            foreach ($res['results'] ?? [] as $x) {
                $byKey[$promoSvc->normalizedSku((string) ($x['sku'] ?? ''))] = $x;
            }
            foreach ($chunk as $a) {
                $nk = $promoSvc->normalizedSku($a['sku']);
                $x = $byKey[$nk] ?? ['status' => 'failed', 'message' => 'no result'];
                if (($x['status'] ?? '') === 'ok') {
                    $stats['removed']++;
                } else {
                    $stats['failed']++;
                    $stats['errors'][] = $a['sku'].': taking the discount off failed: '.($x['message'] ?? 'unknown');
                    $cooldown[$nk] = $now + $failCooldown;
                }
            }
        }

        foreach (array_chunk($add, $chunkSize) as $chunk) {
            $ready = array_map(static fn ($a) => [
                'sku' => $a['sku'], 'offer_sku' => $a['offer_sku'], 'base' => $a['base'], 'new_price' => $a['cut'], 'cost' => $a['cost'],
            ], $chunk);
            $res = $this->pushDiscounts($ready, $pct, $endTs);
            $byKey = [];
            foreach ($res['results'] ?? [] as $x) {
                $byKey[$promoSvc->normalizedSku((string) ($x['sku'] ?? ''))] = $x;
            }
            foreach ($chunk as $a) {
                $nk = $promoSvc->normalizedSku($a['sku']);
                $x = $byKey[$nk] ?? ['status' => 'failed', 'message' => 'no result'];
                if (($x['status'] ?? '') === 'ok') {
                    $a['action'] === 'cut' ? $stats['enrolled']++ : $stats['updated']++;
                } else {
                    $stats['failed']++;
                    $stats['errors'][] = $a['sku'].': discount failed: '.($x['message'] ?? 'unknown');
                    $cooldown[$nk] = $now + $failCooldown;
                }
            }
        }

        $this->saveCooldown($cooldown);
        $onNow = count(array_filter($this->promoState(), static fn ($a) => ($a['source'] ?? '') === Mz::SOURCE));
        $this->recordHistory((int) $stats['zero_sold_total'], $onNow);

        if ($stats['failed'] > 0) {
            $stats['status'] = ($stats['enrolled'] + $stats['updated'] + $stats['removed']) > 0 ? 'partial' : 'failed';
        }
    }
}
