<?php

namespace App\Services;

use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Models\SheinPricingPrice;
use App\Support\MiraklZeroSoldAutomation as Mz;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 0 Sold Automation for SHEIN:
 *   no sale in the last 30 days and INV > 0  -> a lower SHEIN sale price (product/price/save; the list price stays as the crossed-out price)
 *   it sells, INV runs out, it leaves the scope, or the switch goes OFF -> the old sale price is put back
 *
 * SHEIN has no seller coupon API, so this is a price cut through the promotion service the /promotions page uses
 * (SheinPromotionService): S PRC is held as hand-set so the Sprc Dil auto-push and the blue-price catch-up leave the SKU alone, and
 * the SKU is remembered with PROMO_SOURCE "zero_sold" on shein_data_views. Safety:
 *  - needs the switch ON (default OFF) unless it is a dry run, which never writes anything;
 *  - the price a cut starts from is the stored live price (shein_pricing_prices, synced daily); if that sync or the order data is
 *    too old, nothing new is cut (put-backs still run);
 *  - a promotion that was not made by this automation (Slab / manual) is never touched, and a price somebody saved after our cut is
 *    never overwritten (the SKU is released and left alone for a day);
 *  - the cut has an end time a few days away and is extended while the SKU stays 0 sold; shein:promo-expire puts the price back
 *    after the end time, so a stopped job can never leave a cut behind for long;
 *  - "sold" = the order lines the pricing page counts (shein_daily_data); a SKU whose cut price x take-home would not cover
 *    LP + Ship, or without LP, is skipped; put-backs are sent before cuts and the number of SKUs per run is capped.
 * SHEIN reviews price changes, so the Price column on the page only moves when a live pull reads the new price.
 */
class SheinZeroSoldAutomationService
{
    protected string $channel = 'shein';

    public function channel(): string
    {
        return $this->channel;
    }

    public function label(): string
    {
        return 'Shein';
    }

    // ---------------------------------------------------------------------------------------------------------------
    //  Seams (overridden by tests)
    // ---------------------------------------------------------------------------------------------------------------

    protected function promo(): SheinPromotionService
    {
        /** @var SheinPromotionService $svc */
        $svc = app(SheinPromotionService::class);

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
        return (float) Mz::clampPct($this->settings()['pct'] ?? Mz::cfg($this->channel, 'discount_pct', 5));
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
            $out[] = [
                'sku' => $sku,
                'key' => $key,
                'inv' => (float) (optional($inv->get((string) $pm->sku))->inv ?? 0),
                'lp' => (float) ($ci['lp'] ?? 0),
                'ship' => (float) ($ci['ship'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * What is on SHEIN now, as last synced: KEY => ['shop' list price, 'special' sale price (0 = none), 'live' the selling price].
     *
     * @return array<string, array{shop: float, special: float, live: float}>
     */
    protected function loadPrices(): array
    {
        $out = [];
        foreach (SheinPricingPrice::query()->get(['sku', 'price', 'original_price', 'special_offer_price']) as $r) {
            $k = Mz::key((string) $r->sku);
            if ($k === '' || isset($out[$k])) {
                continue;
            }
            $shop = max((float) $r->original_price, (float) $r->price);
            $special = (float) $r->special_offer_price;
            $out[$k] = ['shop' => $shop, 'special' => $special, 'live' => round($special > 0 ? $special : $shop, 2)];
        }

        return $out;
    }

    /** Hours since shein_pricing_prices was last written; null when it is empty. */
    protected function priceDataAgeHours(): ?float
    {
        $max = DB::table('shein_pricing_prices')->max('updated_at');

        return $max ? max(0.0, round((time() - strtotime((string) $max)) / 3600, 2)) : null;
    }

    /** @return array<string, int> KEY => units sold in the last 30 days */
    protected function soldMap(): array
    {
        return Mz::soldMap($this->channel);
    }

    protected function orderDataAgeHours(): ?float
    {
        return Mz::orderDataAgeHours($this->channel);
    }

    /**
     * Promotions that are running now, by key.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function promoState(): array
    {
        $out = [];
        foreach ($this->promo()->active() as $a) {
            $out[Mz::key((string) $a['sku'])] = $a;
        }

        return $out;
    }

    /**
     * @param  list<string>  $skus
     * @return array{applied: int, failed: int, results: list<array<string, mixed>>}
     */
    protected function pushCuts(array $skus, float $pct, int $endTs): array
    {
        return $this->promo()->apply($skus, $pct, $endTs, false, null, Mz::SOURCE);
    }

    /**
     * @param  list<string>  $skus
     * @return array{removed: int, failed: int, results: list<array<string, mixed>>}
     */
    protected function pushRemovals(array $skus): array
    {
        return $this->promo()->remove($skus);
    }

    /** @param  list<string>  $skus */
    protected function forgetPromos(array $skus): int
    {
        return $this->promo()->forget($skus);
    }

    /** @param  list<string>  $skus */
    protected function extendPromos(array $skus, int $endTs): int
    {
        return $this->promo()->extend($skus, $endTs);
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
            Log::warning('[Shein 0-sold] snapshot not saved', ['kind' => $kind, 'error' => $e->getMessage()]);
        }
    }

    protected function recordHistory(int $eligible, int $on): void
    {
        try {
            Mz::recordHistory($this->channel, $eligible, $on);
        } catch (Throwable $e) {
            Log::warning('[Shein 0-sold] history not saved', ['error' => $e->getMessage()]);
        }
    }

    /** @return array<string, int> */
    protected function loadCooldown(): array
    {
        return (array) Cache::get(self::cooldownKey(), []);
    }

    /** @param  array<string, int>  $cooldown */
    protected function saveCooldown(array $cooldown): void
    {
        $now = time();
        Cache::put(self::cooldownKey(), array_filter($cooldown, static fn ($t) => $t > $now), 86400 * 3);
    }

    public static function cooldownKey(): string
    {
        return 'shein-zero-sold-automation:cooldown';
    }

    public static function lastRunCacheKey(string $channel = 'shein'): string
    {
        return 'shein-zero-sold-automation:last-run';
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
            // OFF: nothing is cut any more. Prices this automation cut are put back.
            if (! Mz::cfg($this->channel, 'restore_when_off', true) || ! $this->hasMembers()) {
                $stats['status'] = 'skipped';
                $stats['message'] = '0 Sold Automation is OFF for '.$this->label().'.';
                $say($this->label().': '.$stats['message']);

                return $stats;
            }
            $restoreAll = true;
            $removalsOnly = true;
        }

        $lock = Cache::lock('shein-zero-sold-automation:run'.($dryRun ? ':dry' : ''), max(60, (int) Mz::cfg($this->channel, 'lock_seconds', 1800)));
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
            Log::error('[Shein 0-sold] run failed', ['error' => $e->getMessage()]);
            $say($this->label().': FAILED '.$e->getMessage());
        } finally {
            optional($lock)->release();
        }

        $stats['finished_at'] = now()->toIso8601String();
        if (! $dryRun) {
            $lastRun = array_diff_key($stats, ['planned' => 1]);
            Cache::put(self::lastRunCacheKey(), $lastRun, 86400 * 7);
            $this->persistSnapshot('last_run', $lastRun);
        }
        Log::info('[Shein 0-sold] run', array_diff_key($stats, ['planned' => 1]));
        $say(sprintf(
            '%s: %s%s rows=%d eligible=%d in_sync=%d cut=%d changed=%d taken_off=%d failed=%d deferred=%d skipped(not listed=%d below cost=%d no LP=%d cooldown=%d other promo=%d) released=%d%s',
            $this->label(), $stats['status'], $dryRun ? ' (dry run)' : '', $stats['rows'], $stats['eligible'], $stats['in_sync'],
            $stats['enrolled'], $stats['updated'], $stats['removed'], $stats['failed'], $stats['deferred'],
            $stats['skipped_not_listed'], $stats['skipped_below_cost'], $stats['skipped_no_cost'], $stats['skipped_cooldown'], $stats['skipped_other_promo'], $stats['released'],
            $stats['additions_blocked'] ? ' | cuts blocked: '.$stats['additions_blocked'] : ''
        ));

        return $stats;
    }

    protected function hasMembers(): bool
    {
        return $this->members() !== [];
    }

    /**
     * SKUs this automation has a cut on right now: KEY => {sku, pct, orig (price before the cut), cut (cut price), end, at}.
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
        $cap = $max ?? max(1, (int) Mz::cfg($this->channel, 'max_per_run', 100));
        $pct = $this->pct();
        $now = time();

        // 1) Can new SKUs be cut this run? Only with fresh order data and a fresh price sync.
        $block = null;
        $orderAge = $this->orderDataAgeHours();
        $priceAge = $this->priceDataAgeHours();
        $maxOrderAge = (float) Mz::cfg($this->channel, 'max_order_data_age_hours', 36);
        $maxPriceAge = (float) Mz::cfg($this->channel, 'max_price_data_age_hours', 30);
        if ($removalsOnly) {
            $block = $restoreAll ? 'switch is OFF: putting prices back' : 'removals-only run';
        } elseif ($orderAge === null) {
            $block = 'no order data for '.$this->label();
        } elseif ($orderAge > $maxOrderAge) {
            $block = 'order data is '.round($orderAge).' h old (sync is behind)';
        } elseif ($priceAge === null) {
            $block = 'no synced SHEIN prices';
        } elseif ($priceAge > $maxPriceAge) {
            $block = 'SHEIN price sync is '.round($priceAge).' h old';
        }
        $stats['additions_blocked'] = $block;

        // 2) What the page says.
        $rows = $this->loadRows();
        $stats['rows'] = count($rows);
        $prices = $this->loadPrices();
        $stats['offers_read'] = count($prices);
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
        $extHours = max(1, (int) Mz::cfg($this->channel, 'external_change_hours', 24));
        $skipBelowCost = (bool) Mz::cfg($this->channel, 'skip_below_cost', true);
        $renewSec = max(1, (int) Mz::cfg($this->channel, 'renew_hours', 30)) * 3600;
        $days = max(1, (int) Mz::cfg($this->channel, 'promo_days', 3));
        $endTs = (int) strtotime('today +'.$days.' days 23:59:59 UTC');

        // 3) Plan.
        $remove = [];     // put back
        $add = [];        // cut / change (a price call) or renew (only the end time moves)
        $forget = [];     // KEY => reason (nothing to send)
        $seen = [];
        foreach ($rows as $r) {
            $k = $r['key'];
            $seen[$k] = true;
            $price = $prices[$k] ?? null;
            $promo = $promos[$k] ?? null;
            $member = $promo !== null && ($promo['source'] ?? '') === Mz::SOURCE;
            $foreignPromo = $promo !== null && ! $member;
            $inScope = $selSet === [] || isset($selSet[$k]);
            $l30 = (int) ($sold[$k] ?? 0);
            $listed = $price !== null && $price['live'] > 0;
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
                if (! empty($promo['changed_outside'])) {
                    $forget[$k] = ['sku' => $r['sku'], 'why' => 'the price was changed after our cut'];
                    $cooldown[$k] = $now + $extHours * 3600;

                    continue;
                }
                if (! $eligible) {
                    $remove[] = $base + [
                        'action' => 'take off', 'price' => $pPrice, 'to' => round($pBase, 2),
                        'reason' => $restoreAll ? 'automation is OFF' : (! $inScope ? 'not in the selected SKUs' : ($r['inv'] <= 0 ? 'INV is 0' : ($l30 > 0 ? 'sold (L30 '.$l30.')' : 'not listed on SHEIN'))),
                    ];

                    continue;
                }
                $newCut = round($pBase * (1 - $pct / 100), 2);
                $pctChanged = abs((float) $promo['pct'] - $pct) >= 0.01;
                $renew = empty($promo['end']) || ((int) $promo['end'] - $now) < $renewSec;
                if (! $pctChanged && ! $renew) {
                    $stats['in_sync']++;

                    continue;
                }
                if ($pctChanged && $skipBelowCost && $cost > 0 && $newCut * $takeHome < $cost) {
                    $remove[] = $base + ['action' => 'take off', 'price' => $pPrice, 'to' => round($pBase, 2), 'reason' => 'new price would be below cost'];

                    continue;
                }
                $add[] = $base + [
                    'action' => $pctChanged ? 'change' : 'renew', 'price' => $pPrice, 'orig' => round($pBase, 2), 'cut' => $pctChanged ? $newCut : $pPrice, 'pct' => $pct, 'cost' => $cost,
                    'reason' => $pctChanged ? 'discount '.($promo['pct'] ?? '?').'% -> '.$pct.'%' : 'extend the end time',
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
            if ($foreignPromo) {
                $stats['skipped_other_promo']++;

                continue;
            }
            if (($cooldown[$k] ?? 0) > $now) {
                $stats['skipped_cooldown']++;

                continue;
            }
            if (! ($cost > 0)) {
                $stats['skipped_no_cost']++;

                continue;
            }
            $regular = $price['live'];
            $cut = round($regular * (1 - $pct / 100), 2);
            if ($cut < 0.01 || $cut >= $regular) {
                $stats['skipped_not_listed']++;

                continue;
            }
            if ($skipBelowCost && $cut * $takeHome < $cost) {
                $stats['skipped_below_cost']++;

                continue;
            }
            $add[] = $base + ['action' => 'cut', 'price' => $regular, 'orig' => round($regular, 2), 'cut' => $cut, 'pct' => $pct, 'cost' => $cost, 'reason' => 'no sale in 30 days'];
        }
        // Cuts of ours on a SKU that is not in Product Master any more: nothing can be decided for them, forget them.
        foreach ($promos as $k => $a) {
            if (($a['source'] ?? '') === Mz::SOURCE && ! isset($seen[$k])) {
                $forget[$k] = ['sku' => (string) $a['sku'], 'why' => 'SKU is not in Product Master any more'];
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
        // Renewals only move a date (no SHEIN call), so they do not use the per-run room.
        $renewals = array_values(array_filter($add, static fn ($a) => $a['action'] === 'renew'));
        $priced = array_values(array_filter($add, static fn ($a) => $a['action'] !== 'renew'));
        $room = $cap;
        if (count($remove) > $room) {
            $stats['deferred'] += count($remove) - $room;
            $remove = array_slice($remove, 0, $room);
        }
        $room -= count($remove);
        if (count($priced) > $room) {
            $stats['deferred'] += count($priced) - $room;
            $priced = array_slice($priced, 0, max(0, $room));
        }
        $stats['planned'] = array_merge($remove, $priced, $renewals);

        if ($dryRun) {
            return;
        }

        // 4) Act.
        $chunkSize = max(1, (int) Mz::cfg($this->channel, 'push_chunk', 25));
        $failCooldown = max(1, (int) Mz::cfg($this->channel, 'fail_cooldown_minutes', 30)) * 60;

        if ($forget !== []) {
            $this->forgetPromos(array_values(array_map(static fn ($f) => $f['sku'], $forget)));
        }

        foreach (array_chunk($remove, $chunkSize) as $chunk) {
            $res = $this->pushRemovals(array_map(static fn ($a) => $a['sku'], $chunk));
            $byKey = $this->resultsByKey($res);
            foreach ($chunk as $a) {
                $x = $byKey[$a['key']] ?? ['status' => 'failed', 'message' => 'no result'];
                if (($x['status'] ?? '') === 'ok') {
                    $stats['removed']++;
                } else {
                    $stats['failed']++;
                    $stats['errors'][] = $a['sku'].': putting the price back failed: '.($x['message'] ?? 'unknown');
                    $cooldown[$a['key']] = $now + $failCooldown;
                }
            }
        }

        foreach (array_chunk($priced, $chunkSize) as $chunk) {
            $res = $this->pushCuts(array_map(static fn ($a) => $a['sku'], $chunk), $pct, $endTs);
            $byKey = $this->resultsByKey($res);
            foreach ($chunk as $a) {
                $x = $byKey[$a['key']] ?? ['status' => 'failed', 'message' => 'no result'];
                if (($x['status'] ?? '') === 'ok') {
                    $a['action'] === 'cut' ? $stats['enrolled']++ : $stats['updated']++;
                } else {
                    $stats['failed']++;
                    $stats['errors'][] = $a['sku'].': price cut not applied: '.($x['message'] ?? 'unknown');
                    $cooldown[$a['key']] = $now + $failCooldown;
                }
            }
        }

        if ($renewals !== []) {
            $stats['updated'] += $this->extendPromos(array_map(static fn ($a) => $a['sku'], $renewals), $endTs);
        }

        $this->saveCooldown($cooldown);
        $onNow = count(array_filter($this->promoState(), static fn ($a) => ($a['source'] ?? '') === Mz::SOURCE));
        $this->recordHistory((int) $stats['zero_sold_total'], $onNow);

        if ($stats['failed'] > 0) {
            $stats['status'] = ($stats['enrolled'] + $stats['updated'] + $stats['removed']) > 0 ? 'partial' : 'failed';
        }
    }

    /**
     * @param  array<string, mixed>  $res
     * @return array<string, array<string, mixed>>
     */
    private function resultsByKey(array $res): array
    {
        $byKey = [];
        foreach ($res['results'] ?? [] as $x) {
            $byKey[Mz::key((string) ($x['sku'] ?? ''))] = $x;
        }

        return $byKey;
    }
}
