<?php

namespace App\Services;

use App\Models\MarketplacePercentage;
use App\Models\ProductMaster;
use App\Models\ReverbProduct;
use App\Models\ReverbViewData;
use App\Models\ShopifySku;
use App\Support\Marketplace\SoldWindows;
use App\Support\MiraklZeroSoldAutomation as Mz;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 0 Sold Automation for Reverb (a price cut, like AliExpress):
 *   no sale in the last 30 days and INV > 0  -> the listing price is cut by the configured % (the old price is remembered)
 *   it sells, INV runs out, it leaves the scope, or the switch goes OFF -> the old price is pushed back
 *
 * Reverb's seller-sale call has never been used here, so this uses the proven listing price call (ReverbApiService::updatePrice,
 * the same one the Sprc Dil push uses). A Reverb price has no end date of its own, so:
 *  - every cut SKU is remembered on reverb_view_data.values (ZS_PCT / ZS_BASE / ZS_PRICE / ZS_AT / ZS_PREV) and is put back when it sells;
 *  - switching the automation OFF puts every price back (config restore_when_off);
 *  - the S PRC of a cut SKU follows the cut price and is held as hand-set (SPRICE_MANUAL), so the Sprc Dil / blue-price pushes leave it
 *    alone; the put-back restores the S PRC it had before;
 *  - a price somebody else changed in the meantime is never overwritten: the SKU is released and left alone for a day.
 *
 * Safety:
 *  - needs the switch ON (default OFF) unless it is a dry run, which never writes anything;
 *  - "sold" = reverb_products.r_l30 (the page's RV L30) or an order line of the last 30 days; the price a cut starts from is the
 *    stored live price (reverb_products.price); if reverb_products was not refreshed for too long nothing new is cut (put-backs still run);
 *  - only live / active listings are cut; a SKU whose cut price x take-home would not cover LP + Ship, or without LP, is skipped;
 *  - put-backs are sent before cuts, and the number of SKUs per run is capped.
 */
class ReverbZeroSoldAutomationService
{
    private const EPS = 0.05;

    protected string $channel = 'reverb';

    public function channel(): string
    {
        return $this->channel;
    }

    public function label(): string
    {
        return 'Reverb';
    }

    // ---------------------------------------------------------------------------------------------------------------
    //  Seams (overridden by tests)
    // ---------------------------------------------------------------------------------------------------------------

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

    /** marketplace_percentages.Reverb / 100 (0.85 when missing), the same margin the page uses. */
    protected function takeHome(): float
    {
        try {
            $m = MarketplacePercentage::where('marketplace', 'Reverb')->first();
            $p = $m && $m->percentage !== null && $m->percentage !== '' ? (float) $m->percentage : 85.0;
        } catch (Throwable) {
            $p = 85.0;
        }
        $margin = $p / 100;

        return ($margin > 0 && $margin <= 1) ? $margin : 0.85;
    }

    /**
     * Product Master SKUs with what the cost check needs and what Reverb says about them (reverb_products).
     *
     * @return list<array{sku: string, key: string, inv: float, lp: float, ship: float, price: float, state: string, listing_id: string, r_l30: int}>
     */
    protected function loadRows(): array
    {
        $pms = ProductMaster::query()->whereNotNull('sku')->where('sku', '!=', '')->where('sku', 'not like', '%PARENT%')->get();
        $skus = $pms->pluck('sku')->map(fn ($s) => (string) $s)->unique()->values()->all();
        $inv = ShopifySku::mapByProductSkus($skus);
        $rv = ReverbProduct::buildLookupByNormalizedSku($skus);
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
            $item = $rv[ReverbProduct::normalizeSkuForLookup($sku)] ?? null;
            $out[] = [
                'sku' => $sku,
                'key' => $key,
                'inv' => (float) (optional($inv->get((string) $pm->sku))->inv ?? 0),
                'lp' => (float) ($ci['lp'] ?? ($pm->lp ?? 0)),
                'ship' => (float) ($ci['ship'] ?? ($pm->ship ?? 0)),
                'price' => $item ? (float) ($item->price ?? 0) : 0.0,
                'state' => $item ? strtolower(trim((string) ($item->listing_state ?? ''))) : '',
                'listing_id' => $item ? trim((string) ($item->reverb_listing_id ?? '')) : '',
                'r_l30' => $item ? (int) ($item->r_l30 ?? 0) : 0,
            ];
        }

        return $out;
    }

    /** @return array<string, int> SoldWindows::key SKU => units on order lines of the last 30 days */
    protected function soldMap(): array
    {
        return Mz::reverbSoldMap((int) Mz::cfg($this->channel, 'sold_days', 30));
    }

    /**
     * Hours since the Reverb fetch last refreshed reverb_products (it holds the live price, the listing state and RV L30); null when
     * unknown. last_synced_at is used because updated_at also moves when a price push writes the new price into the row.
     */
    protected function dataAgeHours(): ?float
    {
        $max = DB::table('reverb_products')->max('last_synced_at');

        return $max ? max(0.0, round((time() - strtotime((string) $max)) / 3600, 2)) : null;
    }

    /**
     * SKUs this automation has a cut on right now: KEY => {sku, pct, base (price before the cut), price (cut price), at, was_manual, prev}.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function loadMembers(): array
    {
        $out = [];
        foreach (ReverbViewData::query()->where('values', 'like', '%ZS_PCT%')->get(['sku', 'values']) as $v) {
            $val = is_array($v->values) ? $v->values : (json_decode((string) $v->values, true) ?: []);
            if (! isset($val['ZS_PCT'], $val['ZS_BASE'], $val['ZS_PRICE'])) {
                continue;
            }
            $out[Mz::key((string) $v->sku)] = [
                'sku' => (string) $v->sku,
                'pct' => (float) $val['ZS_PCT'],
                'base' => (float) $val['ZS_BASE'],
                'price' => (float) $val['ZS_PRICE'],
                'at' => (int) ($val['ZS_AT'] ?? 0),
                'was_manual' => (bool) ($val['ZS_WAS_MANUAL'] ?? false),
                'prev' => is_array($val['ZS_PREV'] ?? null) ? $val['ZS_PREV'] : [],
            ];
        }

        return $out;
    }

    /** @return array{success: bool, message: string} */
    protected function pushPrice(string $sku, float $price): array
    {
        try {
            $r = (new ReverbApiService())->updatePrice($sku, $price);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
        if (empty($r['success'])) {
            return ['success' => false, 'message' => (string) ($r['message'] ?? 'Reverb refused the price')];
        }
        try {
            ChannelLivePriceSync::writeLive('reverb', $sku, $price);     // RV Price follows the live listing right away
        } catch (Throwable $e) {
            Log::warning('[Reverb 0-sold] live price sync failed', ['sku' => $sku, 'error' => $e->getMessage()]);
        }

        return ['success' => true, 'message' => (string) ($r['message'] ?? 'Pushed')];
    }

    /**
     * Remember the cut and hold the S PRC at the cut price (hand-set), keeping what was there for the put-back.
     */
    protected function saveCut(string $sku, float $pct, float $base, float $cut, float $takeHome, float $lp, float $ship): void
    {
        $view = $this->findView($sku);
        $v = $this->decode($view->values);
        $already = isset($v['ZS_PCT']);
        $prev = $already ? (array) ($v['ZS_PREV'] ?? []) : [];
        $wasManual = $already ? (bool) ($v['ZS_WAS_MANUAL'] ?? false) : ! empty($v['SPRICE_MANUAL']);
        if (! $already) {
            foreach (['SPRICE', 'SGPFT', 'SPFT', 'SROI', 'SNROI', 'SPRICE_STATUS', 'SPRICE_PUSHED_VALUE'] as $f) {
                if (array_key_exists($f, $v)) {
                    $prev[$f] = $v[$f];
                }
            }
        }
        $profit = $cut * $takeHome - $lp - $ship;
        $now = now()->toDateTimeString();
        $v = array_merge($v, [
            'SPRICE' => $cut,
            'SPRICE_MANUAL' => true,
            'SGPFT' => $cut > 0 ? round(($profit / $cut) * 100, 0) : 0,
            'SROI' => ($lp > 0 ? round(($profit / $lp) * 100, 0) : 0).'%',
            'SPRICE_STATUS' => 'pushed',
            'SPRICE_STATUS_UPDATED_AT' => $now,
            'SPRICE_PUSHED_VALUE' => $cut,
            'SPRICE_PUSHED_AT' => $now,
            'SPRICE_PUSHED_BY' => 'Server (0 Sold automation)',
            'ZS_PCT' => $pct,
            'ZS_BASE' => $base,
            'ZS_PRICE' => $cut,
            'ZS_AT' => $already ? (int) ($v['ZS_AT'] ?? time()) : time(),
            'ZS_WAS_MANUAL' => $wasManual,
            'ZS_PREV' => $prev,
        ]);
        $view->values = $v;
        $view->save();
    }

    /**
     * The price is back (or the cut is forgotten): the S PRC fields go back to what they were, the hand-set flag to what it was,
     * and the memory of the cut is cleared. $base = the price just pushed back (null = nothing was pushed, leave the S PRC alone).
     */
    protected function saveRestore(string $sku, ?float $base): void
    {
        $view = $this->findView($sku);
        $v = $this->decode($view->values);
        if (! isset($v['ZS_PCT'])) {
            return;
        }
        $prev = (array) ($v['ZS_PREV'] ?? []);
        $stillOurs = isset($v['SPRICE']) && abs((float) $v['SPRICE'] - (float) ($v['ZS_PRICE'] ?? 0)) <= self::EPS;
        if ($stillOurs) {
            foreach (['SPRICE', 'SGPFT', 'SPFT', 'SROI', 'SNROI', 'SPRICE_STATUS', 'SPRICE_PUSHED_VALUE'] as $f) {
                if (array_key_exists($f, $prev)) {
                    $v[$f] = $prev[$f];
                } else {
                    unset($v[$f]);
                }
            }
            if (empty($v['ZS_WAS_MANUAL'])) {
                unset($v['SPRICE_MANUAL']);
            }
            if ($base !== null) {
                $v['SPRICE_PUSHED_VALUE'] = $base;
                $v['SPRICE_PUSHED_AT'] = now()->toDateTimeString();
                $v['SPRICE_PUSHED_BY'] = 'Server (0 Sold automation put-back)';
            }
        }
        foreach (['ZS_PCT', 'ZS_BASE', 'ZS_PRICE', 'ZS_AT', 'ZS_WAS_MANUAL', 'ZS_PREV'] as $k) {
            unset($v[$k]);
        }
        $view->values = $v;
        $view->save();
    }

    /** @param  array<string, mixed>  $data */
    protected function persistSnapshot(string $kind, array $data): void
    {
        try {
            Mz::saveSnapshot($this->channel, $kind, $data);
        } catch (Throwable $e) {
            Log::warning('[Reverb 0-sold] snapshot not saved', ['kind' => $kind, 'error' => $e->getMessage()]);
        }
    }

    protected function recordHistory(int $eligible, int $on): void
    {
        try {
            Mz::recordHistory($this->channel, $eligible, $on);
        } catch (Throwable $e) {
            Log::warning('[Reverb 0-sold] history not saved', ['error' => $e->getMessage()]);
        }
    }

    protected function pause(): void
    {
        $ms = (int) Mz::cfg($this->channel, 'sleep_ms', 300);
        if ($ms > 0) {
            usleep($ms * 1000);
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
        return 'reverb-zero-sold-automation:cooldown';
    }

    public static function lastRunCacheKey(string $channel = 'reverb'): string
    {
        return 'reverb-zero-sold-automation:last-run';
    }

    protected function findView(string $sku): ReverbViewData
    {
        return ReverbViewData::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first()
            ?? new ReverbViewData(['sku' => trim($sku)]);
    }

    /** @return array<string, mixed> */
    private function decode(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        return is_string($value) && $value !== '' ? (json_decode($value, true) ?: []) : [];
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
            // OFF: nothing is cut any more. Prices already cut are put back (a Reverb price has no end date of its own).
            if (! Mz::cfg($this->channel, 'restore_when_off', true) || $this->loadMembers() === []) {
                $stats['status'] = 'skipped';
                $stats['message'] = '0 Sold Automation is OFF for '.$this->label().'.';
                $say($this->label().': '.$stats['message']);

                return $stats;
            }
            $restoreAll = true;
            $removalsOnly = true;
        }

        $lock = Cache::lock('reverb-zero-sold-automation:run'.($dryRun ? ':dry' : ''), max(60, (int) Mz::cfg($this->channel, 'lock_seconds', 1800)));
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
            Log::error('[Reverb 0-sold] run failed', ['error' => $e->getMessage()]);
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
        Log::info('[Reverb 0-sold] run', array_diff_key($stats, ['planned' => 1]));
        $say(sprintf(
            '%s: %s%s rows=%d eligible=%d in_sync=%d cut=%d changed=%d taken_off=%d failed=%d deferred=%d skipped(not listed=%d below cost=%d no LP=%d cooldown=%d) released=%d%s',
            $this->label(), $stats['status'], $dryRun ? ' (dry run)' : '', $stats['rows'], $stats['eligible'], $stats['in_sync'],
            $stats['enrolled'], $stats['updated'], $stats['removed'], $stats['failed'], $stats['deferred'],
            $stats['skipped_not_listed'], $stats['skipped_below_cost'], $stats['skipped_no_cost'], $stats['skipped_cooldown'], $stats['released'],
            $stats['additions_blocked'] ? ' | cuts blocked: '.$stats['additions_blocked'] : ''
        ));

        return $stats;
    }

    /**
     * SKUs this automation has a cut on right now: KEY => {sku, pct, orig (price before the cut), cut (cut price), end, at}.
     *
     * @return array<string, array<string, mixed>>
     */
    public function members(): array
    {
        $out = [];
        foreach ($this->loadMembers() as $k => $m) {
            $out[$k] = [
                'sku' => $m['sku'], 'pct' => $m['pct'], 'orig' => $m['base'], 'cut' => $m['price'],
                'end' => null, 'at' => $m['at'] ? gmdate('c', (int) $m['at']) : null,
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

        // 1) Can new SKUs be cut this run? Only with fresh Reverb data.
        $block = null;
        $age = $this->dataAgeHours();
        $maxAge = (float) Mz::cfg($this->channel, 'max_data_age_hours', 36);
        if ($removalsOnly) {
            $block = $restoreAll ? 'switch is OFF: putting prices back' : 'removals-only run';
        } elseif ($age === null) {
            $block = 'no Reverb product data';
        } elseif ($age > $maxAge) {
            $block = 'Reverb product data is '.round($age).' h old (daily sync is behind)';
        }
        $stats['additions_blocked'] = $block;

        // 2) What the page says.
        $rows = $this->loadRows();
        $stats['rows'] = count($rows);
        $sold = $this->soldMap();
        $members = $this->loadMembers();
        $takeHome = $this->takeHome();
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

        // 3) Plan.
        $remove = [];     // put back
        $add = [];        // cut / change
        $forget = [];     // KEY => reason (nothing to send)
        $seen = [];
        foreach ($rows as $r) {
            $k = $r['key'];
            $seen[$k] = true;
            $member = $members[$k] ?? null;
            $inScope = $selSet === [] || isset($selSet[$k]);
            $l30 = max((int) $r['r_l30'], SoldWindows::lookup($sold, $r['sku']));
            $listed = $r['price'] > 0 && in_array($r['state'], ['', 'live', 'active'], true);
            $zero = $r['inv'] > 0 && $l30 <= 0;
            if ($zero && ($listed || $member !== null)) {
                $stats['zero_sold_total']++;
            }
            $eligible = ! $restoreAll && $zero && $inScope && $listed;
            if ($eligible) {
                $stats['eligible']++;
            }
            $base = ['sku' => $r['sku'], 'key' => $k, 'sold_l30' => $l30, 'inv' => $r['inv']];
            $cost = $r['lp'] > 0 ? $r['lp'] + $r['ship'] : 0.0;

            if ($member !== null) {
                // The live price is not the cut price: somebody changed it (on Reverb or on the page). Never overwrite that.
                if ($r['price'] > 0 && abs($r['price'] - $member['price']) > self::EPS) {
                    $forget[$k] = ['sku' => $r['sku'], 'why' => 'the price was changed after our cut'];
                    $cooldown[$k] = $now + $extHours * 3600;

                    continue;
                }
                if (! $eligible) {
                    $remove[] = $base + [
                        'action' => 'take off', 'price' => $member['price'], 'to' => round($member['base'], 2), 'base' => round($member['base'], 2),
                        'reason' => $restoreAll ? 'automation is OFF' : (! $inScope ? 'not in the selected SKUs' : ($r['inv'] <= 0 ? 'INV is 0' : ($l30 > 0 ? 'sold (L30 '.$l30.')' : 'not live on Reverb'))),
                    ];

                    continue;
                }
                $newCut = round($member['base'] * (1 - $pct / 100), 2);
                if (abs((float) $member['pct'] - $pct) < 0.01) {
                    $stats['in_sync']++;

                    continue;
                }
                if ($skipBelowCost && $cost > 0 && $newCut * $takeHome < $cost) {
                    $remove[] = $base + ['action' => 'take off', 'price' => $member['price'], 'to' => round($member['base'], 2), 'base' => round($member['base'], 2), 'reason' => 'new price would be below cost'];

                    continue;
                }
                $add[] = $base + [
                    'action' => 'change', 'price' => $member['price'], 'orig' => round($member['base'], 2), 'base' => round($member['base'], 2), 'cut' => $newCut,
                    'pct' => $pct, 'cost' => $cost, 'lp' => $r['lp'], 'ship' => $r['ship'], 'reason' => 'discount '.($member['pct']).'% -> '.$pct.'%',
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
            if (($cooldown[$k] ?? 0) > $now) {
                $stats['skipped_cooldown']++;

                continue;
            }
            if (! ($cost > 0)) {
                $stats['skipped_no_cost']++;

                continue;
            }
            $regular = round($r['price'], 2);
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
                'action' => 'cut', 'price' => $regular, 'orig' => $regular, 'base' => $regular, 'cut' => $cut, 'pct' => $pct,
                'cost' => $cost, 'lp' => $r['lp'], 'ship' => $r['ship'], 'reason' => 'no sale in 30 days',
            ];
        }
        // Cuts of ours on a SKU that is not in Product Master any more: nothing can be decided for them, forget them.
        foreach ($members as $k => $m) {
            if (! isset($seen[$k])) {
                $forget[$k] = ['sku' => $m['sku'], 'why' => 'SKU is not in Product Master any more'];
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
        $failCooldown = max(1, (int) Mz::cfg($this->channel, 'fail_cooldown_minutes', 30)) * 60;

        foreach ($forget as $f) {
            $this->saveRestore($f['sku'], null);
        }

        foreach ($remove as $a) {
            $res = $this->pushPrice($a['sku'], (float) $a['base']);
            if (! empty($res['success'])) {
                $this->saveRestore($a['sku'], (float) $a['base']);
                $stats['removed']++;
            } else {
                $stats['failed']++;
                $stats['errors'][] = $a['sku'].': putting the price back failed: '.($res['message'] ?? 'unknown');
                $cooldown[$a['key']] = $now + $failCooldown;
            }
            $this->pause();
        }

        foreach ($add as $a) {
            $res = $this->pushPrice($a['sku'], (float) $a['cut']);
            if (! empty($res['success'])) {
                $this->saveCut($a['sku'], $pct, (float) $a['base'], (float) $a['cut'], $takeHome, (float) $a['lp'], (float) $a['ship']);
                $a['action'] === 'cut' ? $stats['enrolled']++ : $stats['updated']++;
            } else {
                $stats['failed']++;
                $stats['errors'][] = $a['sku'].': price cut failed: '.($res['message'] ?? 'unknown');
                $cooldown[$a['key']] = $now + $failCooldown;
            }
            $this->pause();
        }

        $this->saveCooldown($cooldown);
        $this->recordHistory((int) $stats['zero_sold_total'], count($this->loadMembers()));

        if ($stats['failed'] > 0) {
            $stats['status'] = ($stats['enrolled'] + $stats['updated'] + $stats['removed']) > 0 ? 'partial' : 'failed';
        }
    }
}
