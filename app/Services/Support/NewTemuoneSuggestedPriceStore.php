<?php

namespace App\Services\Support;

use App\Models\TemuDataView;
use App\Services\TemuShopifySalesService;
use App\Support\AmazonDilGroiRule;
use App\Support\PushedListingPrice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Persist New Temu One suggested S PRC (Dil + CVR Target NROI) on temu_data_view
 * without touching Temu 1/2/3 SPRICE keys. Recalculate only when Dil/CVR rules
 * or pricing inputs change (fingerprint). Saved SGROI is live SPFT ÷ LP.
 */
class NewTemuoneSuggestedPriceStore
{
    public const KEY_SGROI = 'NTO_SGROI';

    public const KEY_SPRICE = 'NTO_SPRICE';

    public const KEY_S_BASE = 'NTO_S_BASE';

    public const KEY_SPRICE_DIL = 'NTO_SPRICE_DIL';

    public const KEY_FINGERPRINT = 'NTO_FINGERPRINT';

    public const KEY_CAPPED = 'NTO_CAPPED';

    public const KEY_LABELS = 'NTO_LABELS';

    public const KEY_LMP_ALERT = 'NTO_LMP_ALERT';

    /**
     * The S PRC was typed / matched by hand (Price Alerts modal). A manual S PRC stays as it is: the Dil / Std rules and the
     * LMP cap do not recompute it. Any normal save or clear of the SKU's S PRC removes the mark.
     */
    public const KEY_MANUAL = 'NTO_MANUAL_SPRICE';

    /**
     * The Clear S PRC button was used on this SKU: S PRC stays blank across reloads (the Dil / Std rules do not refill it)
     * until a price is saved for the SKU again (hand-set, match, rule switch / Save and Apply).
     */
    public const KEY_CLEARED = 'NTO_CLEARED';

    /** The page's inventory-eligible base. Never send it if it no longer matches S PRC. */
    public const KEY_S_PROMO_BASE = 'NTO_S_PROMO_BASE';

    public const KEY_S_PROMO_AT = 'NTO_S_PROMO_AT';

    public const KEY_PUSHED_BASE = 'NTO_PUSHED_BASE';

    public const KEY_PUSHED_SPRICE = 'NTO_PUSHED_SPRICE';

    public const KEY_PUSHED_AT = 'NTO_PUSHED_AT';

    public const KEY_PUSH_STATUS = 'NTO_PUSH_STATUS';

    /** S Promo Base Prc the push runner looked at but did not send (negative SNROI, already live, or failed). */
    public const KEY_SKIPPED_BASE = 'NTO_SKIPPED_BASE';

    public const KEY_SKIPPED_REASON = 'NTO_SKIPPED_REASON';

    public const KEY_SKIPPED_AT = 'NTO_SKIPPED_AT';

    /** A failed push at the same price is not retried by the 10-minute job for this many minutes. */
    public const FAILED_RETRY_MINUTES = 360;

    /** @var array<string, TemuDataView> */
    private array $views = [];

    /** @var array<string, array<string, mixed>> */
    private array $dirty = [];

    /**
     * @param  list<string>  $skus
     */
    public function loadForSkus(array $skus): void
    {
        $this->views = [];
        $this->dirty = [];
        $unique = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku !== '') {
                $unique[$this->skuKey($sku)] = $sku;
            }
        }
        if ($unique === []) {
            return;
        }
        foreach (array_chunk(array_values($unique), 500) as $chunk) {
            $rows = TemuDataView::query()->whereIn('sku', $chunk)->get();
            foreach ($rows as $row) {
                $this->indexView($row);
            }
        }
        $missing = [];
        foreach ($unique as $key => $sku) {
            if (! isset($this->views[$key])) {
                $missing[] = $sku;
            }
        }
        foreach (array_chunk($missing, 200) as $chunk) {
            $bind = implode(',', array_fill(0, count($chunk), '?'));
            $uppers = array_map(fn (string $sku) => $this->skuKey($sku), $chunk);
            $rows = TemuDataView::query()
                ->whereRaw('UPPER(TRIM(sku)) IN ('.$bind.')', $uppers)
                ->get();
            foreach ($rows as $row) {
                $this->indexView($row);
            }
        }
    }

    /**
     * @param  array{
     *     inv: float,
     *     lp: float,
     *     ship: float,
     *     dil: float,
     *     temu_l30?: float|int,
     *     sold?: float|int,
     *     cvr: float,
     *     cvr60: float,
     *     lmp: float|int|string|null
     * }  $inputs
     * @param  list<array<string, mixed>>  $dilRules
     * @param  array<string, mixed>|null  $cvrAdj
     * @return array{
     *     sgroi: float|null,
     *     sprice: float,
     *     s_base: float,
     *     sprc_dil: float,
     *     labels: list<string>,
     *     lmp_alert: bool,
     *     capped: bool,
     *     use_saved: bool
     * }
     */
    public function resolve(string $sku, array $inputs, array $dilRules, ?array $cvrAdj): array
    {
        $fp = $this->fingerprint($inputs, $dilRules, $cvrAdj);
        $saved = $this->savedValue($sku);
        if (! empty($saved[self::KEY_MANUAL]) && is_numeric($saved[self::KEY_SPRICE] ?? null) && (float) $saved[self::KEY_SPRICE] > 0) {
            $manual = $this->hydrateSaved($saved);
            $manual['use_saved'] = true;
            $manual['manual'] = true;

            return $this->withPushMeta($manual, $saved);
        }
        if (! empty($saved[self::KEY_CLEARED])) {
            // Cleared by hand: stays blank, no rule recompute. The queued write is skipped on purpose.
            return $this->withPushMeta([
                'sgroi' => null,
                'sprice' => 0.0,
                's_base' => 0.0,
                'sprc_dil' => 0.0,
                'labels' => [],
                'lmp_alert' => false,
                'capped' => false,
                'use_saved' => false,
                'cleared' => true,
            ], $saved);
        }
        if ($this->isReusable($saved, $fp)) {
            return $this->withPushMeta($this->hydrateSaved($saved), $saved);
        }

        $computed = $this->compute($inputs, $dilRules, $cvrAdj);
        $this->queueWrite($sku, $computed, $fp);

        return $this->withPushMeta($computed, $saved);
    }

    public static function matchesSprice(mixed $sprice, mixed $base): bool
    {
        return is_numeric($sprice) && PushedListingPrice::same(
            TemuShopifySalesService::newTemuoneSBasePrice(round((float) $sprice, 2)), $base
        );
    }

    /** A new rule, manual edit or clear takes precedence over an older queue entry. */
    public static function canSubmit(string $sku, float $sprice, float $base): bool
    {
        if (! self::matchesSprice($sprice, $base)) {
            return false;
        }
        $saved = TemuDataView::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first()?->value ?? [];

        return empty($saved[self::KEY_CLEARED]) && PushedListingPrice::same($saved[self::KEY_SPRICE] ?? null, $sprice);
    }

    /** Keep the actual source S PRC. Reversing a rounded supplier base can lose cents. */
    public static function markPushed(string $sku, float $base, ?float $sprice = null): void
    {
        $sku = trim($sku);
        if ($sku === '' || ! ($base > 0)) {
            return;
        }
        self::patchPushFields($sku, [
            self::KEY_PUSHED_BASE => round($base, 2),
            self::KEY_PUSHED_SPRICE => $sprice,
            self::KEY_PUSHED_AT => now()->toDateTimeString(),
            self::KEY_PUSH_STATUS => 'pushed',
            self::KEY_SKIPPED_BASE => null,
            self::KEY_SKIPPED_REASON => null,
            self::KEY_SKIPPED_AT => null,
        ]);
    }

    /**
     * Remember that the push runner looked at this S Promo Base Prc and did not send it, so the 10-minute job
     * does not queue the same SKU at the same price again and again. A new price clears the effect.
     *
     * @param  string  $reason  negative_snroi | already_live | failed | pending_review
     */
    public static function markSkipped(string $sku, float $base, string $reason): void
    {
        $sku = trim($sku);
        if ($sku === '' || ! ($base > 0)) {
            return;
        }
        self::patchPushFields($sku, [
            self::KEY_SKIPPED_BASE => round($base, 2),
            self::KEY_SKIPPED_REASON => $reason,
            self::KEY_SKIPPED_AT => now()->toDateTimeString(),
        ]);
    }

    // Page saves and worker results share one JSON column. Always merge into the latest row.
    private static function patchPushFields(string $sku, array $patch): void
    {
        DB::transaction(function () use ($sku, $patch) {
            $view = TemuDataView::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])
                ->lockForUpdate()->first() ?? new TemuDataView(['sku' => $sku]);
            $value = is_array($view->value) ? $view->value : [];
            $view->value = array_replace(array_diff_key($value, $patch), array_filter($patch, static fn ($v) => $v !== null));
            $view->save();
        });
    }

    /**
     * True when the push runner already skipped (or recently failed) this exact price for the SKU.
     *
     * @param  array<string, mixed>  $value  temu_data_view.value
     */
    public static function wasSkippedAtBase(array $value, float $base): bool
    {
        $skipped = $value[self::KEY_SKIPPED_BASE] ?? null;
        if (! PushedListingPrice::same($skipped, $base)) {
            return false;
        }
        if (! in_array(($value[self::KEY_SKIPPED_REASON] ?? ''), ['failed', 'pending_review'], true)) {
            return true;
        }
        $at = $value[self::KEY_SKIPPED_AT] ?? null;
        try {
            return $at && \Illuminate\Support\Carbon::parse((string) $at)->greaterThan(now()->subMinutes(self::FAILED_RETRY_MINUTES));
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Save the S Promo Base Prc the page shows (0 clears it). Other keys on the row are kept.
     *
     * @param  list<array{sku: string, promo_base: float|int|string}>  $items
     * @return int rows written
     */
    public static function savePromoBases(array $items): int
    {
        $bySku = [];
        foreach ($items as $item) {
            $sku = trim((string) ($item['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $bySku[strtoupper($sku)] = ['sku' => $sku, 'promo_base' => round((float) ($item['promo_base'] ?? 0), 2)];
        }
        if ($bySku === []) {
            return 0;
        }
        $written = 0;
        foreach (array_chunk($bySku, 200, true) as $chunk) {
            DB::transaction(function () use ($chunk, &$written) {
                $views = self::lockedViews(array_keys($chunk));
                foreach ($chunk as $key => $item) {
                    $view = $views[$key] ?? new TemuDataView(['sku' => $item['sku']]);
                    $value = is_array($view->value) ? $view->value : [];
                    if ($item['promo_base'] > 0) {
                        $value[self::KEY_S_PROMO_BASE] = $item['promo_base'];
                        $value[self::KEY_S_PROMO_AT] = now()->toDateTimeString();
                    } else {
                        unset($value[self::KEY_S_PROMO_BASE], $value[self::KEY_S_PROMO_AT]);
                    }
                    $view->sku = $view->sku ?: $item['sku'];
                    $view->value = $value;
                    $view->save();
                    $written++;
                }
            });
        }

        return $written;
    }

    private static function lockedViews(array $keys): array
    {
        return TemuDataView::query()->whereIn(DB::raw('UPPER(TRIM(sku))'), $keys)
            ->lockForUpdate()->get()->keyBy(static fn ($row) => strtoupper(trim((string) $row->sku)))->all();
    }

    public function pendingWriteCount(): int
    {
        return count($this->dirty);
    }

    public function flush(): void
    {
        if ($this->dirty === []) {
            return;
        }
        try {
            foreach (array_chunk($this->dirty, 50, true) as $chunk) {
                DB::transaction(function () use ($chunk) {
                    $views = self::lockedViews(array_keys($chunk));
                    foreach ($chunk as $key => $patch) {
                        $view = $views[$key] ?? null;
                        $sku = (string) ($patch['_sku'] ?? $key);
                        unset($patch['_sku']);
                        if (! $view) {
                            $view = new TemuDataView(['sku' => $sku]);
                        }
                        $this->views[$key] = $view;
                        $value = is_array($view->value) ? $view->value : [];
                        foreach ($patch as $field => $val) {
                            if ($val === null) {
                                unset($value[$field]);
                            } else {
                                $value[$field] = $val;
                            }
                        }
                        $view->sku = $view->sku ?: $sku;
                        $view->value = $value;
                        $view->save();
                    }
                });
            }
        } catch (\Throwable $e) {
            Log::error('New Temu One suggested price persist failed: '.$e->getMessage());
        }
        $this->dirty = [];
    }

    /**
     * Wipe stored New Temu One S PRC so the next resolve() back-solves SNROI again.
     */
    public function clearSprice(string $sku, bool $hold = false): void
    {
        $sku = trim($sku);
        if ($sku === '') {
            return;
        }
        // $hold = the Clear S PRC button: keep it blank across reloads (KEY_CLEARED). Without it the rules refill on the next load.
        $this->queueWrite($sku, [
            'sgroi' => null,
            'sprice' => 0.0,
            's_base' => 0.0,
            'sprc_dil' => 0.0,
            'labels' => [],
            'lmp_alert' => false,
            'capped' => false,
            'use_saved' => false,
            'cleared' => $hold,
        ], '');
    }

    /**
     * Persist the painted S PRC cell. Keep the current fingerprint so the next
     * load returns this same dollar until Dil / CVR / ads inputs change.
     * $sprcDil is the uncapped Dil $; $labels are kept for old callers (Amz/EB caps no longer exist).
     *
     * @param  list<string>  $labels
     */
    public function writeExactSprice(
        string $sku,
        float $sprice,
        float $lp = 0.0,
        float $ship = 0.0,
        float $sprcDil = 0.0,
        array $labels = [],
        bool $manual = false
    ): void {
        $sku = trim($sku);
        $sprice = round($sprice, 2);
        if ($sku === '' || ! ($sprice > 0)) {
            $this->clearSprice($sku);

            return;
        }
        $inverted = ($lp > 0)
            ? TemuShopifySalesService::newTemuoneSgroiAtSprice($sprice, $lp, $ship, TemuShopifySalesService::temuMarginDecimal())
            : null;
        $sBase = TemuShopifySalesService::newTemuoneSBasePrice($sprice);
        $uncapped = $sprcDil > 0 ? round($sprcDil, 2) : $sprice;
        $cleanLabels = [];
        foreach ($labels as $label) {
            $label = trim((string) $label);
            if ($label !== '' && ! in_array($label, $cleanLabels, true)) {
                $cleanLabels[] = $label;
            }
        }
        $saved = $this->savedValue($sku);
        $fp = (string) ($saved[self::KEY_FINGERPRINT] ?? '');
        $this->queueWrite($sku, [
            'sgroi' => $inverted !== null ? round($inverted, 2) : null,
            'sprice' => $sprice,
            's_base' => $sBase > 0 ? $sBase : 0.0,
            'sprc_dil' => $uncapped,
            'labels' => $cleanLabels,
            'lmp_alert' => false,
            'capped' => abs($uncapped - $sprice) > 0.01,
            'use_saved' => true,
            'manual' => $manual,
        ], $fp);
    }

    /**
     * S PRC from Dil + CVR Target NROI (SNROI), including channel Ads%.
     */
    public static function priceFromExactSgroi(float $lp, float $ship, float $sgroi, float $adsPercent = 0.0, ?float $margin = null): float
    {
        // S R = S PRC × 0.88, S Profit = S R × margin − ship − LP, SNROI = (S Profit − S PRC × Ads%) ÷ LP (same as Amazon).
        $margin = ($margin !== null && $margin > 0) ? $margin : TemuShopifySalesService::temuMarginDecimal();
        $raw = TemuShopifySalesService::newTemuoneSpriceFromTarget($lp, $ship, $sgroi, $margin, $adsPercent);
        if (! is_finite($raw) || $raw < 0.01) {
            return 0.0;
        }

        return round($raw, 2);
    }

    /**
     * Dil slab + CVR overlay. Dil 100 + CVR +10 → 110 exactly.
     * Temu L30 = 0 (0 Sold) uses the lowest Target NROI in the table, same as Temu 1.
     */
    public static function targetSgroi(
        float $inv,
        float $dil,
        float $cvr,
        float $cvrPrior,
        array $dilRules,
        ?array $cvrAdj,
        bool $zeroSold = false,
        float $agePoints = 0.0
    ): ?float {
        if (! ($inv > 0)) {
            return null;
        }
        if ($zeroSold) {
            $slabGroi = AmazonDilGroiRule::minTarget($dilRules);
            if ($slabGroi === null) {
                return null;
            }
        } else {
            $rule = AmazonDilGroiRule::matchOrNearest($dil, $dilRules);
            if ($rule === null) {
                return null;
            }
            $slabGroi = (float) $rule['groi'];
        }
        $groi = AmazonDilGroiRule::adjustGroiForCvrArrow($slabGroi, $cvr, $cvrPrior, $cvrAdj);
        // Ageing Rule: the SKU's age band points (resolved by the caller), added after the CVR overlay, floored at 0.
        if ($agePoints != 0.0 && is_finite($groi)) {
            $groi = max(0.0, round((float) $groi + $agePoints, 2));
        }

        return is_finite($groi) ? (float) $groi : null;
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @param  list<array<string, mixed>>  $dilRules
     * @param  array<string, mixed>|null  $cvrAdj
     * @return array{
     *     sgroi: float|null,
     *     sprice: float,
     *     s_base: float,
     *     sprc_dil: float,
     *     labels: list<string>,
     *     lmp_alert: bool,
     *     capped: bool,
     *     use_saved: bool
     * }
     */
    private function compute(array $inputs, array $dilRules, ?array $cvrAdj): array
    {
        $empty = [
            'sgroi' => null,
            'sprice' => 0.0,
            's_base' => 0.0,
            'sprc_dil' => 0.0,
            'labels' => [],
            'lmp_alert' => false,
            'capped' => false,
            'use_saved' => false,
        ];
        $inv = (float) ($inputs['inv'] ?? 0);
        $lp = (float) ($inputs['lp'] ?? 0);
        $ship = (float) ($inputs['ship'] ?? 0);
        $dil = (float) ($inputs['dil'] ?? 0);
        $cvr = (float) ($inputs['cvr'] ?? 0);
        $cvr60 = (float) ($inputs['cvr60'] ?? 0);
        $sold = (float) ($inputs['temu_l30'] ?? $inputs['sold'] ?? 0);
        if (! ($inv > 0) || ! ($lp > 0)) {
            return $empty;
        }
        $ruleSgroi = self::targetSgroi($inv, $dil, $cvr, $cvr60, $dilRules, $cvrAdj, $sold <= 0, (float) ($inputs['age_points'] ?? 0));
        if ($ruleSgroi === null) {
            return $empty;
        }
        $ads = (float) ($inputs['ads'] ?? 0);
        $margin = (float) ($inputs['margin'] ?? 0);
        $sprcDil = self::priceFromExactSgroi($lp, $ship, $ruleSgroi, $ads, $margin > 0 ? $margin : null);
        $cap = $this->capSprice($sprcDil, $inputs['lmp'] ?? 0);
        $sprice = (float) $cap['sprice'];
        if (! ($sprice > 0)) {
            return $empty;
        }
        $capped = $sprcDil > 0 && round($sprice, 2) !== round($sprcDil, 2);
        $inverted = TemuShopifySalesService::newTemuoneSgroiAtSprice($sprice, $lp, $ship, $margin > 0 ? $margin : TemuShopifySalesService::temuMarginDecimal());
        $sgroi = $inverted !== null ? round($inverted, 2) : $ruleSgroi;
        $sBase = TemuShopifySalesService::newTemuoneSBasePrice($sprice);

        return [
            'sgroi' => $sgroi,
            'sprice' => round($sprice, 2),
            's_base' => $sBase > 0 ? $sBase : 0.0,
            'sprc_dil' => $sprcDil > 0 ? $sprcDil : 0.0,
            'labels' => $cap['labels'],
            'lmp_alert' => (bool) $cap['lmpAlert'],
            'capped' => $capped,
            'use_saved' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $saved
     * @return array{
     *     sgroi: float|null,
     *     sprice: float,
     *     s_base: float,
     *     sprc_dil: float,
     *     labels: list<string>,
     *     lmp_alert: bool,
     *     capped: bool,
     *     use_saved: bool
     * }
     */
    private function hydrateSaved(array $saved): array
    {
        $sprice = is_numeric($saved[self::KEY_SPRICE] ?? null) ? round((float) $saved[self::KEY_SPRICE], 2) : 0.0;
        $sgroi = is_numeric($saved[self::KEY_SGROI] ?? null) ? (float) $saved[self::KEY_SGROI] : null;
        $sBase = TemuShopifySalesService::newTemuoneSBasePrice($sprice);
        $sprcDil = is_numeric($saved[self::KEY_SPRICE_DIL] ?? null)
            ? round((float) $saved[self::KEY_SPRICE_DIL], 2)
            : $sprice;
        $labels = $saved[self::KEY_LABELS] ?? [];
        if (! is_array($labels)) {
            $labels = [];
        }

        return [
            'sgroi' => $sgroi,
            'sprice' => $sprice,
            's_base' => $sBase > 0 ? $sBase : 0.0,
            'sprc_dil' => $sprcDil > 0 ? $sprcDil : 0.0,
            'labels' => array_values(array_map('strval', $labels)),
            'lmp_alert' => (bool) ($saved[self::KEY_LMP_ALERT] ?? false),
            'capped' => (bool) ($saved[self::KEY_CAPPED] ?? false),
            'use_saved' => $sprice > 0 && $sgroi !== null,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $saved
     * @return array<string, mixed>
     */
    private function withPushMeta(array $row, array $saved): array
    {
        $sBase = (float) ($row['s_base'] ?? 0);
        $pushedBase = is_numeric($saved[self::KEY_PUSHED_BASE] ?? null)
            ? round((float) $saved[self::KEY_PUSHED_BASE], 2)
            : 0.0;
        // Legacy SPRICE_PUSHED_VALUE mixes retail and supplier amounts. It cannot confirm a Temu 1 base.
        $matched = PushedListingPrice::same($pushedBase, $sBase);
        $row['s_promo_base'] = is_numeric($saved[self::KEY_S_PROMO_BASE] ?? null) ? round((float) $saved[self::KEY_S_PROMO_BASE], 2) : null;
        $row['pushed_base'] = $pushedBase > 0 ? $pushedBase : null;
        $row['pushed_at'] = $saved[self::KEY_PUSHED_AT] ?? null;
        $row['push_status'] = $matched ? 'pushed' : null;
        // A temporary hold at this exact price (Temu still reviewing the last change, or a recent failure): the page
        // keeps the SKU out of its push queue until the retry window passes. The 10-minute job honours the same hold.
        $holdReason = (string) ($saved[self::KEY_SKIPPED_REASON] ?? '');
        $row['push_hold'] = (! $matched && in_array($holdReason, ['failed', 'pending_review'], true) && self::wasSkippedAtBase($saved, $sBase))
            ? $holdReason
            : null;

        return $row;
    }

    /**
     * @param  array<string, mixed>  $saved
     */
    private function isReusable(array $saved, string $fp): bool
    {
        if ($fp === '' || ($saved[self::KEY_FINGERPRINT] ?? null) !== $fp) {
            return false;
        }
        if (! isset($saved[self::KEY_SGROI], $saved[self::KEY_SPRICE])) {
            return false;
        }
        if (! is_numeric($saved[self::KEY_SGROI]) || ! is_numeric($saved[self::KEY_SPRICE])) {
            return false;
        }

        return true;
    }

    /**
     * @param  array{
     *     sgroi: float|null,
     *     sprice: float,
     *     s_base: float,
     *     sprc_dil: float,
     *     labels: list<string>,
     *     lmp_alert: bool,
     *     capped: bool,
     *     use_saved: bool
     * }  $computed
     */
    private function queueWrite(string $sku, array $computed, string $fp): void
    {
        $key = $this->skuKey($sku);
        $saved = $this->savedValue($sku);
        $patch = [
            '_sku' => $sku,
            self::KEY_SGROI => $computed['sgroi'],
            self::KEY_SPRICE => $computed['sprice'] > 0 ? $computed['sprice'] : null,
            self::KEY_S_BASE => $computed['s_base'] > 0 ? $computed['s_base'] : null,
            self::KEY_SPRICE_DIL => $computed['sprc_dil'] > 0 ? $computed['sprc_dil'] : null,
            self::KEY_FINGERPRINT => $fp,
            self::KEY_CAPPED => $computed['capped'] ? true : null,
            self::KEY_LABELS => $computed['labels'] !== [] ? $computed['labels'] : null,
            self::KEY_LMP_ALERT => $computed['lmp_alert'] ? true : null,
            self::KEY_MANUAL => ! empty($computed['manual']) ? true : null,
            self::KEY_CLEARED => ! empty($computed['cleared']) ? true : null,
        ];
        if ($this->samePersisted($saved, $patch, $fp)) {
            return;
        }
        $this->dirty[$key] = $patch;
    }

    /**
     * @param  array<string, mixed>  $saved
     * @param  array<string, mixed>  $patch
     */
    private function samePersisted(array $saved, array $patch, string $fp): bool
    {
        if (($saved[self::KEY_FINGERPRINT] ?? null) !== $fp) {
            return false;
        }
        if (! empty($saved[self::KEY_MANUAL]) !== ! empty($patch[self::KEY_MANUAL])) {
            return false;
        }
        if (! empty($saved[self::KEY_CLEARED]) !== ! empty($patch[self::KEY_CLEARED])) {
            return false;
        }
        foreach ([self::KEY_SGROI, self::KEY_SPRICE, self::KEY_S_BASE, self::KEY_SPRICE_DIL] as $field) {
            $a = $saved[$field] ?? null;
            $b = $patch[$field] ?? null;
            if ($a === null && $b === null) {
                continue;
            }
            if (! is_numeric($a) || ! is_numeric($b) || abs((float) $a - (float) $b) > 0.001) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @param  list<array<string, mixed>>  $dilRules
     * @param  array<string, mixed>|null  $cvrAdj
     */
    private function fingerprint(array $inputs, array $dilRules, ?array $cvrAdj): string
    {
        $normRules = [];
        foreach (AmazonDilGroiRule::normalizeList($dilRules) as $rule) {
            $normRules[] = [
                'min' => round((float) $rule['min'], 2),
                'max' => round((float) $rule['max'], 2),
                'groi' => round((float) $rule['groi'], 2),
            ];
        }
        $cvr = AmazonDilGroiRule::normalizeCvrAdj($cvrAdj);
        $lmp = $inputs['lmp'] ?? 0;
        $payload = [
            // v9: Amazon / eBay caps removed. Rows saved under v8 may be capped to those prices.
            // v10: S R Prc = S PRC × 0.88, S Base = S R (− $2.99 under $30). Saved NTO_S_BASE / SGROI used the old inversion.
            // v11: S PRC inverts SNROI with the Temu margin (S Profit = S R × margin − ship − LP), same as /temu3-decrease.
            'v' => 11,
            'margin' => round((float) ($inputs['margin'] ?? 0), 4),
            'ads' => round((float) ($inputs['ads'] ?? 0), 2),
            'rules' => $normRules,
            'temu_l30' => (int) ($inputs['temu_l30'] ?? $inputs['sold'] ?? 0),
            'cvr_adj' => [
                'down_lt' => round((float) $cvr['down_lt'], 2),
                'down_adj' => round((float) $cvr['down_adj'], 2),
                'up_gt' => round((float) $cvr['up_gt'], 2),
                'up_adj' => round((float) $cvr['up_adj'], 2),
            ],
            'dil' => round((float) ($inputs['dil'] ?? 0), 2),
            'cvr' => round((float) ($inputs['cvr'] ?? 0), 2),
            'cvr60' => round((float) ($inputs['cvr60'] ?? 0), 2),
            'lp' => round((float) ($inputs['lp'] ?? 0), 2),
            'ship' => round((float) ($inputs['ship'] ?? 0), 2),
            'inv' => round((float) ($inputs['inv'] ?? 0), 2),
            'lmp' => (is_numeric($lmp) && (float) $lmp > 0) ? round((float) $lmp, 2) : 0.0,
        ];
        // Only when the Ageing Rule adds points, so rows priced without it keep their saved fingerprint.
        $agePoints = (float) ($inputs['age_points'] ?? 0);
        if ($agePoints != 0.0) {
            $payload['age_points'] = round($agePoints, 2);
        }
        // Only when the CVR slabs differ from the four keys above (extra / edited slabs), so default rows keep their saved fingerprint.
        if ($cvr['slabs'] !== AmazonDilGroiRule::cvrSlabsFromLegacy($cvr)) {
            $payload['cvr_slabs'] = $cvr['slabs'];
        }

        return hash('sha1', (string) json_encode($payload, JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * @return array{sprice: float, labels: list<string>, lmpAlert: bool}
     */
    private function capSprice(float $discounted, $lmp): array
    {
        $sprice = $discounted > 0 ? $discounted : 0.0;
        if (! ($sprice > 0)) {
            return ['sprice' => 0.0, 'labels' => [], 'lmpAlert' => false];
        }
        // Only LMP caps S PRC. Amazon / eBay prices no longer do.
        $lmp = (is_numeric($lmp) && (float) $lmp > 0) ? round((float) $lmp, 2) : 0.0;
        if ($lmp > 0 && $sprice > $lmp) {
            $sprice = round($lmp, 2);
        }

        return [
            'sprice' => round($sprice, 2),
            'labels' => [],
            'lmpAlert' => $lmp > 0 && round($sprice, 2) === $lmp && $discounted > $lmp,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function savedValue(string $sku): array
    {
        $view = $this->views[$this->skuKey($sku)] ?? null;
        if (! $view) {
            return [];
        }
        $value = $view->value;

        return is_array($value) ? $value : [];
    }

    private function indexView(TemuDataView $row): void
    {
        $key = $this->skuKey((string) $row->sku);
        if ($key === '' || isset($this->views[$key])) {
            return;
        }
        $this->views[$key] = $row;
    }

    private function skuKey(string $sku): string
    {
        return strtoupper(trim($sku));
    }
}
