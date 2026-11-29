<?php

namespace App\Services;

use App\Models\DobaMetric;
use App\Models\MarketplacePercentage;
use App\Models\ProductMaster;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Doba: Dil% slab → PRMT% → a Doba sale, per SPU.
 *
 * A Doba promotion belongs to a SPU (all its items share the dates) and has hard rules: 30–180 days, PST dates, and once it has
 * started the price cannot be changed (and it cannot be closed in the first 5 days). So this job:
 *   - works on whole SPUs: SPU Dil = Σ Shopify OV L30 ÷ Σ INV of the SPU's SKUs × 100 (same Dil the other channels use),
 *     PRMT% = the shared slab for that Dil (no stock → 0);
 *   - saves that PRMT% on every SKU of the SPU (Doba data view, like the Prmt% button on the other channels);
 *   - with $apply, for SPUs whose PRMT% > 0 and that have NO sale running or booked on Doba, creates a sale of PRMT% off
 *     for $days days (min 30) on every item that stays above cost. salePriceAnticipated = anticipated_income × (1 − pct/100).
 *   - never touches an SPU that already has a sale (Doba would refuse, and it may be a campaign you set up by hand).
 * Doba itself is the record of what is running (GET /goods/sale/detail), nothing is stored locally.
 */
class DobaSlabPromoService
{
    public const MIN_DAYS = 30;

    public const MAX_DAYS = 180;

    public function __construct(
        private readonly PefDilPrmtAutoApplyService $rules,
        private readonly ChannelPromoPricingService $promo,
        private readonly TemuDilPrmtApplyService $dil,
        private readonly DobaApiService $doba,
    ) {
    }

    private static function norm(string $sku): string
    {
        $sku = str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', trim($sku));

        return strtoupper(trim(preg_replace('/\s+/u', ' ', $sku)));
    }

    /**
     * One entry per SPU that has items on Doba.
     *
     * @return array<string, array{spu: string, items: list<array<string, mixed>>, inv: float, l30: float, dil: float}>
     */
    public function spus(): array
    {
        $sku = [];
        foreach ($this->dil->skuRows() as $r) {
            $sku[self::norm($r['sku'])] = $r;
        }
        $pm = [];
        foreach (ProductMaster::query()->get(['sku', 'Values']) as $p) {
            $v = is_array($p->Values) ? $p->Values : (json_decode((string) $p->Values, true) ?: []);
            $ci = [];
            foreach ($v as $k => $x) {
                $ci[strtolower((string) $k)] = $x;
            }
            $pm[self::norm((string) $p->sku)] = ['lp' => (float) ($ci['lp'] ?? 0), 'ship' => (float) ($ci['ship'] ?? 0)];
        }

        $spus = [];
        foreach (DobaMetric::query()->whereNotNull('goods_id')->whereNotNull('item_id')->get(['sku', 'item_id', 'goods_id', 'anticipated_income']) as $m) {
            $spu = (string) $m->goods_id;
            $n = self::norm((string) $m->sku);
            $spus[$spu] ??= ['spu' => $spu, 'items' => [], 'inv' => 0.0, 'l30' => 0.0, 'dil' => 0.0];
            $row = $sku[$n] ?? null;
            if ($row) {
                $spus[$spu]['inv'] += (float) $row['inv'];
                $spus[$spu]['l30'] += (float) ($row['l30'] ?? 0);
            }
            $spus[$spu]['items'][] = [
                'sku' => (string) $m->sku, 'item_no' => (string) $m->item_id, 'price' => (float) $m->anticipated_income,
                'lp' => $pm[$n]['lp'] ?? 0.0, 'ship' => $pm[$n]['ship'] ?? 0.0, 'known' => $row !== null,
            ];
        }
        foreach ($spus as &$s) {
            $s['dil'] = $s['inv'] > 0 ? round($s['l30'] / $s['inv'] * 100, 2) : 0.0;
        }
        unset($s);

        return $spus;
    }

    /**
     * Dil of every SPU with stock (feeds the Prmt% modal's Count column; here a "row" is one SPU).
     *
     * @return list<float>
     */
    public function spuDils(): array
    {
        $out = [];
        foreach ($this->spus() as $s) {
            if ($s['inv'] > 0) {
                $out[] = $s['dil'];
            }
        }

        return $out;
    }

    /**
     * @param  callable(string):void|null  $logger
     * @return array<string, mixed>
     */
    public function run(bool $dryRun = true, bool $apply = false, int $days = self::MIN_DAYS, ?int $limit = null, ?string $onlySpu = null, ?callable $logger = null): array
    {
        @set_time_limit(0);
        $log = $logger ?? static function (string $msg): void {};
        $days = max(self::MIN_DAYS, min(self::MAX_DAYS, $days));
        $stats = [
            'spus' => 0, 'prmt_spus_saved' => 0, 'prmt_skus_saved' => 0, 'candidates' => 0, 'has_sale' => 0, 'no_slab' => 0,
            'below_cost_items' => 0, 'created' => 0, 'failed' => 0, 'errors' => [], 'by_pct' => [], 'items_in_sales' => 0, 'plan' => [],
        ];

        $lock = Cache::lock('doba-slab-promo-run', 7200);
        if (! $lock->get()) {
            $log('Doba slab promo already running — skipped.');
            $stats['errors'][] = 'lock: already running';

            return $stats;
        }

        try {
            $rules = $this->rules->loadRules('doba');
            $spus = $this->spus();
            if ($onlySpu !== null) {
                $spus = array_intersect_key($spus, [$onlySpu => true]);
            }
            if ($limit !== null) {
                $spus = array_slice($spus, 0, max(1, $limit), true);
            }
            $stats['spus'] = count($spus);
            $takeHome = ((float) (MarketplacePercentage::query()->where('marketplace', 'Doba')->value('percentage') ?? 100)) / 100;
            $log(sprintf('Doba: %d SPUs, %d Dil vs PRMT rules%s%s', $stats['spus'], count($rules),
                $dryRun ? ' [DRY RUN]' : '', $apply ? ' [create sales]' : ' [PRMT% only]'));

            // 1. PRMT% for every SPU, saved on all its SKUs.
            $pctBySpu = [];
            $current = [];
            $allSkus = [];
            foreach ($spus as $s) {
                foreach ($s['items'] as $it) {
                    $allSkus[] = $it['sku'];
                }
            }
            foreach (array_chunk(array_values(array_unique($allSkus)), 400) as $chunk) {
                foreach ($this->promo->mapForSkus('doba', $chunk) as $key => $mapped) {
                    $current[$key] = is_numeric($mapped['prmt_pct'] ?? null) ? (float) $mapped['prmt_pct'] : 0.0;
                }
            }
            foreach ($spus as $spu => $s) {
                $pct = $s['inv'] > 0 ? $this->rules->prmtForDil($s['dil'], $rules) : 0.0;
                $pctBySpu[$spu] = $pct;
                $changed = false;
                foreach ($s['items'] as $it) {
                    if (abs(($current[strtoupper(trim($it['sku']))] ?? 0.0) - $pct) < 0.005) {
                        continue;
                    }
                    $changed = true;
                    $stats['prmt_skus_saved']++;
                    if (! $dryRun) {
                        try {
                            $this->promo->upsert('doba', $it['sku'], ['prmt_pct' => $pct]);
                        } catch (\Throwable $e) {
                            $stats['prmt_skus_saved']--;
                            $stats['errors'][] = $it['sku'].': '.$e->getMessage();
                        }
                    }
                }
                if ($changed) {
                    $stats['prmt_spus_saved']++;
                }
            }
            $log(sprintf('  PRMT%%: %d SPUs / %d SKUs %s', $stats['prmt_spus_saved'], $stats['prmt_skus_saved'], $dryRun ? 'would change' : 'saved'));

            if (! $apply && ! $dryRun) {
                return $stats;
            }

            // 2. SPUs that qualify for a sale.
            $tz = new \DateTimeZone('America/Los_Angeles');
            $today = new \DateTimeImmutable('today', $tz);
            $start = $today->modify('+1 day')->format('Y/m/d');          // Doba: a sale cannot start today, earliest is tomorrow (PST)
            $end = $today->modify('+'.($days + 1).' days')->format('Y/m/d');
            foreach ($spus as $spu => $s) {
                $pct = $pctBySpu[$spu];
                if ($pct < 1) {
                    $stats['no_slab']++;

                    continue;
                }
                $stats['candidates']++;
                $existing = $this->doba->saleDetail($spu);
                usleep(400000);
                if (! $existing['ok']) {
                    $stats['failed']++;
                    $stats['errors'][] = $spu.': '.$existing['error'];

                    continue;
                }
                if ($existing['has_sale'] && ! $this->ended((string) $existing['end'], $today)) {
                    $stats['has_sale']++;

                    continue;
                }
                $prices = [];
                foreach ($s['items'] as $it) {
                    $sale = round($it['price'] * (1 - $pct / 100), 2);
                    if (! ($it['price'] > 0) || ! ($sale >= 0.01)) {
                        continue;
                    }
                    if (! ($it['lp'] > 0) || ($sale * $takeHome - $it['lp'] - $it['ship']) < 0) {
                        $stats['below_cost_items']++;      // no LP or sold below cost at this price → stays out of the sale

                        continue;
                    }
                    $prices[$it['item_no']] = $sale;
                }
                if ($prices === []) {
                    continue;
                }
                $key = rtrim(rtrim(number_format($pct, 2), '0'), '.');
                $stats['by_pct'][$key] = ($stats['by_pct'][$key] ?? 0) + 1;
                $stats['items_in_sales'] += count($prices);
                $stats['plan'][] = ['spu' => $spu, 'pct' => $pct, 'dil' => $s['dil'], 'items' => count($prices)];
                if ($dryRun) {
                    continue;
                }
                $res = $this->doba->createSale($spu, $prices, $start, $end);
                usleep(300000);
                if ($res['success']) {
                    $stats['created']++;
                    Log::info('Doba slab sale created', ['spu' => $spu, 'pct' => $pct, 'dil' => $s['dil'], 'items' => count($prices), 'start' => $start, 'end' => $end]);
                } else {
                    $stats['failed']++;
                    $stats['errors'][] = $spu.': '.$res['message'];
                    Log::warning('Doba slab sale failed', ['spu' => $spu, 'pct' => $pct, 'error' => $res['message']]);
                }
            }
            // "Progress" column on /promotions: SPUs (Doba slabs are per SPU) that have a Doba sale out of the SPUs in a slab of 1%+.
            if ($limit === null && $onlySpu === null && ! $dryRun) {
                \App\Support\PromoProgress::write('doba', [
                    'pushed' => min($stats['candidates'], $stats['has_sale'] + $stats['created']),
                    'total' => $stats['candidates'],
                    'state' => 'done',
                    'skipped' => $stats['candidates'] - $stats['has_sale'] - $stats['created'] - $stats['failed'],
                    'failed' => $stats['failed'],
                    'note' => 'counted in SPUs (one Doba sale per SPU)',
                    'sig' => \App\Support\PromoProgress::fingerprint($rules),
                ]);
            }
            $log(sprintf('  Sales (%s → %s, %d days): %d SPUs qualify at 1%%+, %d already have a sale, %d would be/are created, %d items below cost left out, %d failed',
                $start, $end, $days, $stats['candidates'], $stats['has_sale'], $dryRun ? array_sum($stats['by_pct']) : $stats['created'], $stats['below_cost_items'], $stats['failed']));

            return $stats;
        } finally {
            $lock->release();
        }
    }

    /** Doba reports "2026/12/03 (PST)"; true when that day is before today. */
    private function ended(string $endText, \DateTimeImmutable $today): bool
    {
        if (! preg_match('#(\d{4})/(\d{2})/(\d{2})#', $endText, $m)) {
            return false;       // unreadable: treat as still running, never overwrite
        }

        return $m[1].$m[2].$m[3] < $today->format('Ymd');
    }
}
