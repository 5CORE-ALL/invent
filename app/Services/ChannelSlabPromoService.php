<?php

namespace App\Services;

use App\Support\NeweggPromoGuard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Dil% slab → PRMT% → promotion, for the channels that have a percentage-off promotion on /promotions
 * (the same "Dil vs PRMT" slabs Amazon and eBay use; Save & Apply on the Prmt% modal).
 *
 *   Dil   = SKU-wise Shopify OV L30 ÷ INV × 100 (same Dil Temu uses)
 *   PRMT% = shared slab for that Dil (INV = 0 → 0)
 *
 * Every run:
 *  1. saves PRMT% on each SKU (PEF_PRMT_PCT in the channel's data view), like the Temu apply;
 *  2. with $push, for Shopify B2B / Shopify B2C / SHEIN also makes the live price follow it:
 *       - PRMT% > 0: apply that % as a promotion (B2B special price, B2C page price with the old price crossed out,
 *         SHEIN sale price). SKUs that fail the usual checks (out of stock, no LP, below cost, not listed) are skipped.
 *       - PRMT% = 0: end a promotion this job started (its original price is put back).
 *       - Promotions typed by hand on /promotions (PROMO_SOURCE != slab) are never touched.
 *       - Slab promotions have no end date: the next run moves them to the new slab or removes them.
 *  TikTok 1 / TikTok 2: the % goes live as one "Slab promo" TikTok activity (30 days; see TikTokSlabPromoService). Discount
 *  activities made by hand on /promotions are never touched. TikTok 1 needs the Promotion scope on its token (re-authorize the
 *  shop); without it the push stops with the TikTok error and only PRMT% is saved.
 */
class ChannelSlabPromoService
{
    /** Channels whose live price follows the slab. Key = ChannelPromoPricingService key. */
    public const PUSH_CHANNELS = ['shopify_b2b', 'shopify_b2c', 'shein', 'bestbuy', 'macys', 'newegg', 'tiktok', 'tiktok2'];

    /** Channels where only the PRMT% is saved. */
    public const SAVE_ONLY_CHANNELS = [];

    public const SOURCE = 'slab';

    /** SKUs sent to one promotion call. */
    private const CHUNK = 30;

    public function __construct(
        private readonly PefDilPrmtAutoApplyService $rules,
        private readonly ChannelPromoPricingService $promo,
        private readonly TemuDilPrmtApplyService $dil,
        private readonly ShopifyB2bPromotionService $b2b,
        private readonly ShopifyB2cPromotionService $b2c,
        private readonly SheinPromotionService $shein,
        private readonly BestBuyPromotionService $bestbuy,
        private readonly MacysPromotionService $macys,
        private readonly NeweggPromotionService $newegg,
    ) {
    }

    /** @return list<string> */
    public static function channels(): array
    {
        return array_merge(self::PUSH_CHANNELS, self::SAVE_ONLY_CHANNELS);
    }

    public static function isSupported(string $channel): bool
    {
        return in_array($channel, self::channels(), true);
    }

    public static function pushes(string $channel): bool
    {
        return in_array($channel, self::PUSH_CHANNELS, true);
    }

    /** Can a live (non dry-run) push really run on this channel right now? Newegg is off unless NeweggPromoGuard allows it. */
    public static function livePushAllowed(string $channel): bool
    {
        if (! self::pushes($channel)) {
            return false;
        }

        return $channel !== 'newegg' || NeweggPromoGuard::enabled();
    }

    /**
     * Dil of every SKU with INV > 0 (one entry per SKU). Read-only; feeds the Prmt% modal's Count column.
     *
     * @return list<float>
     */
    public function skuDils(): array
    {
        return $this->dil->skuDils();
    }

    /**
     * @param  callable(string):void|null  $logger
     * @return array<string, mixed>
     */
    public function run(string $channel, bool $dryRun = false, bool $push = false, ?int $limit = null, ?callable $logger = null): array
    {
        $channel = strtolower(trim($channel));
        if (! self::isSupported($channel)) {
            throw new \InvalidArgumentException('channel must be one of: '.implode(', ', self::channels()));
        }
        @set_time_limit(0);
        $log = $logger ?? static function (string $msg): void {};
        $push = $push && self::pushes($channel);
        $stats = [
            'skus' => 0, 'prmt_saved' => 0, 'prmt_unchanged' => 0,
            'apply' => 0, 'applied' => 0, 'remove' => 0, 'removed' => 0, 'unchanged' => 0,
            'skipped_manual' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => [], 'skip_reasons' => [],
            'blocked' => false,
        ];
        // Newegg: a live push is blocked (PRMT% is still saved). A dry run never sends anything, so it keeps working.
        if ($push && ! $dryRun && ! self::livePushAllowed($channel)) {
            $push = false;
            $stats['blocked'] = true;
            $log(NeweggPromoGuard::logBlocked('ChannelSlabPromoService::run', ['channel' => $channel, 'limit' => $limit]));
        }

        // Promotions page "Promo" switch: OFF = nothing is saved or pushed for this channel (a dry run still works).
        if (! $dryRun && ! \App\Http\Controllers\MarketPlace\PromotionsController::isChannelPromoEnabled($channel)) {
            $log('Promotion is switched OFF for '.$channel.' — skipped.');
            $stats['errors'][] = 'promotion switched off';

            return $stats;
        }

        $lock = Cache::lock('channel-slab-promo-run-'.$channel, 7200);
        if (! $lock->get()) {
            $log('Slab promo already running for '.$channel.' — skipped.');
            $stats['errors'][] = 'lock: already running';

            return $stats;
        }

        try {
            $rules = $this->rules->loadRules($channel);
            $rows = $this->dil->skuRows();
            if ($limit !== null) {
                $rows = array_slice($rows, 0, max(1, $limit));
            }
            $stats['skus'] = count($rows);
            $log(sprintf('%s: %d SKUs, %d Dil vs PRMT rules%s%s', $channel, $stats['skus'], count($rules),
                $dryRun ? ' [DRY RUN]' : '', $push ? ' [push live]' : ' [PRMT% only]'));

            // 1. PRMT% on every SKU.
            $target = [];
            $current = [];
            foreach (array_chunk(array_column($rows, 'sku'), 400) as $chunk) {
                foreach ($this->promo->mapForSkus($channel, $chunk) as $key => $mapped) {
                    $current[$key] = is_numeric($mapped['prmt_pct'] ?? null) ? (float) $mapped['prmt_pct'] : 0.0;
                }
            }
            foreach ($rows as $row) {
                $key = strtoupper(trim($row['sku']));
                $prmt = $row['inv'] > 0 ? $this->rules->prmtForDil($row['dil'], $rules) : 0.0;
                $target[$key] = ['sku' => $row['sku'], 'prmt' => $prmt, 'dil' => $row['dil']];
                $have = $current[$key] ?? 0.0;
                if (abs($have - $prmt) < 0.005) {
                    $stats['prmt_unchanged']++;

                    continue;
                }
                $stats['prmt_saved']++;
                if ($dryRun) {
                    continue;
                }
                try {
                    $this->promo->upsert($channel, $row['sku'], ['prmt_pct' => $prmt]);
                } catch (\Throwable $e) {
                    $stats['prmt_saved']--;
                    $stats['errors'][] = $row['sku'].': '.$e->getMessage();
                    Log::warning('Slab promo PRMT save failed', ['channel' => $channel, 'sku' => $row['sku'], 'error' => $e->getMessage()]);
                }
            }
            $log(sprintf('  PRMT%%: saved %d, unchanged %d', $stats['prmt_saved'], $stats['prmt_unchanged']));

            if (! $push) {
                return $stats;
            }

            // 2. Live promotion follows PRMT%.
            $active = [];
            foreach ($this->activePromos($channel) as $a) {
                $active[strtoupper(trim($a['sku']))] = $a;
            }
            $applyBy = [];    // pct => [sku, ...]
            $removeSkus = [];
            foreach ($target as $key => $t) {
                $a = $active[$key] ?? null;
                if ($a !== null && ($a['source'] ?? 'manual') !== self::SOURCE) {
                    $stats['skipped_manual']++;           // a hand-made promotion wins

                    continue;
                }
                if ($t['prmt'] > 0) {
                    if ($a !== null && abs((float) $a['pct'] - $t['prmt']) < 0.005) {
                        $stats['unchanged']++;

                        continue;
                    }
                    $applyBy[(string) $t['prmt']][] = $t['sku'];
                    $stats['apply']++;
                } elseif ($a !== null) {
                    $removeSkus[] = $t['sku'];
                    $stats['remove']++;
                }
            }
            // A slab promotion on a SKU that is no longer in the Dil list is ended too.
            foreach ($active as $key => $a) {
                if (! isset($target[$key]) && ($a['source'] ?? 'manual') === self::SOURCE && $limit === null) {
                    $removeSkus[] = (string) $a['sku'];
                    $stats['remove']++;
                }
            }
            $log(sprintf('  Promotions: apply %d, end %d, unchanged %d, hand-made left alone %d',
                $stats['apply'], $stats['remove'], $stats['unchanged'], $stats['skipped_manual']));

            // "Progress" column: pushed (already live + applied now) out of the SKUs whose slab has a discount.
            $progressTotal = count(array_filter($target, static fn ($t) => $t['prmt'] > 0));
            $slabSig = \App\Support\PromoProgress::fingerprint($rules);
            $writeProgress = function (string $state) use ($channel, $limit, $dryRun, $progressTotal, $slabSig, &$stats): void {
                if ($limit !== null || $dryRun) {
                    return;          // test run on a few SKUs / dry run: do not overwrite the real progress
                }
                \App\Support\PromoProgress::write($channel, [
                    'pushed' => min($progressTotal, (int) $stats['unchanged'] + (int) $stats['applied']),
                    'total' => $progressTotal,
                    'state' => $state,
                    'skipped' => (int) $stats['skipped'],
                    'failed' => (int) $stats['failed'],
                    'sig' => $slabSig,
                ]);
            };
            $writeProgress($dryRun ? 'done' : 'running');

            if ($dryRun) {
                foreach ($applyBy as $pct => $skus) {
                    foreach (array_chunk($skus, 200) as $chunk) {
                        foreach ($this->plan($channel, $chunk, (float) $pct) as $p) {
                            if (($p['status'] ?? '') !== 'ready') {
                                $why = (string) ($p['reason'] ?? 'skipped');
                                $why = preg_replace('/\(.*$/', '', $why);
                                $stats['skip_reasons'][trim($why)] = ($stats['skip_reasons'][trim($why)] ?? 0) + 1;
                                $stats['skipped']++;
                            }
                        }
                    }
                    $log(sprintf('  DRY %s%% → %d SKUs', rtrim(rtrim(number_format((float) $pct, 2), '0'), '.'), count($skus)));
                }
                $writeProgress('done');

                return $stats;
            }

            foreach ($applyBy as $pct => $skus) {
                foreach (array_chunk($skus, $this->chunkSize($channel)) as $chunk) {
                    $res = $this->applyChunk($channel, $chunk, (float) $pct);
                    $stats['applied'] += (int) ($res['applied'] ?? 0);
                    $stats['failed'] += (int) ($res['failed'] ?? 0);
                    foreach ((array) ($res['results'] ?? []) as $r) {
                        if (($r['status'] ?? '') === 'skipped') {
                            $stats['skipped']++;
                            $why = trim(preg_replace('/\(.*$/', '', (string) ($r['message'] ?? 'skipped')));
                            $stats['skip_reasons'][$why] = ($stats['skip_reasons'][$why] ?? 0) + 1;
                        } elseif (($r['status'] ?? '') === 'failed') {
                            $stats['errors'][] = ($r['sku'] ?? '?').': '.($r['message'] ?? 'failed');
                        }
                    }
                    $writeProgress('running');
                }
            }
            foreach (array_chunk($removeSkus, $this->chunkSize($channel)) as $chunk) {
                $res = $this->removeChunk($channel, $chunk);
                $stats['removed'] += (int) ($res['removed'] ?? 0);
                $stats['failed'] += (int) ($res['failed'] ?? 0);
                foreach ((array) ($res['results'] ?? []) as $r) {
                    if (($r['status'] ?? '') === 'failed') {
                        $stats['errors'][] = ($r['sku'] ?? '?').': '.($r['message'] ?? 'failed');
                    }
                }
            }
            $writeProgress('done');
            $log(sprintf('  Live: applied %d, ended %d, skipped %d, failed %d',
                $stats['applied'], $stats['removed'], $stats['skipped'], $stats['failed']));
            Log::info('Slab promo run', ['channel' => $channel] + array_diff_key($stats, ['errors' => 1]));

            return $stats;
        } finally {
            $lock->release();
        }
    }

    /**
     * Promo switch turned OFF: end every promotion this job created (source "slab") so the regular price is back on the
     * channel. Hand-made promotions are left alone. Works even while the switch is OFF (that is its purpose).
     *
     * @param  callable(string):void|null  $logger
     * @return array{found: int, removed: int, failed: int, errors: list<string>}
     */
    public function endAll(string $channel, ?callable $logger = null): array
    {
        $channel = strtolower(trim($channel));
        if (! self::isSupported($channel)) {
            throw new \InvalidArgumentException('channel must be one of: '.implode(', ', self::channels()));
        }
        @set_time_limit(0);
        $log = $logger ?? static function (string $msg): void {};
        $stats = ['found' => 0, 'removed' => 0, 'failed' => 0, 'errors' => []];

        $lock = Cache::lock('channel-slab-promo-run-'.$channel, 7200);
        if (! $lock->get()) {
            $log('Slab promo already running for '.$channel.' — skipped.');
            $stats['errors'][] = 'lock: already running';

            return $stats;
        }

        try {
            $skus = [];
            foreach ($this->activePromos($channel) as $a) {
                if (($a['source'] ?? 'manual') === self::SOURCE) {
                    $skus[] = (string) $a['sku'];
                }
            }
            $stats['found'] = count($skus);
            $log('  Live slab promotions to end on '.$channel.': '.$stats['found']);
            foreach (array_chunk($skus, $this->chunkSize($channel)) as $chunk) {
                $res = $this->removeChunk($channel, $chunk);
                $stats['removed'] += (int) ($res['removed'] ?? 0);
                $stats['failed'] += (int) ($res['failed'] ?? 0);
                foreach ((array) ($res['results'] ?? []) as $r) {
                    if (($r['status'] ?? '') === 'failed') {
                        $stats['errors'][] = ($r['sku'] ?? '?').': '.($r['message'] ?? 'failed');
                    }
                }
            }
            $log(sprintf('  Ended %d, failed %d', $stats['removed'], $stats['failed']));
            Log::info('Slab promo end-all', ['channel' => $channel] + array_diff_key($stats, ['errors' => 1]));

            return $stats;
        } finally {
            $lock->release();
        }
    }

    /** @var array<string, TikTokSlabPromoService> */
    private array $tiktokSvc = [];

    private function tiktok(string $channel): TikTokSlabPromoService
    {
        return $this->tiktokSvc[$channel] ??= new TikTokSlabPromoService($channel);
    }

    /** @return list<array<string, mixed>> */
    private function activePromos(string $channel): array
    {
        return match ($channel) {
            'shopify_b2b' => $this->b2b->active(),
            'shopify_b2c' => $this->b2c->activePrice(),
            'shein' => $this->shein->active(),
            'bestbuy' => $this->bestbuyActive($this->bestbuy),
            'macys' => $this->bestbuyActive($this->macys),
            'newegg' => $this->neweggActive(),
            'tiktok', 'tiktok2' => $this->tiktok($channel)->active(),
            default => [],
        };
    }

    /** Promotions Newegg already ended on their own are cleaned up first, so they count as "none" and can be re-applied. */

    private function neweggActive(): array
    {
        // cleanupEnded() deletes promotion records; it is a no-op while Newegg promotions are disabled (history is kept).
        if (NeweggPromoGuard::enabled()) {
            $this->newegg->cleanupEnded();
        }

        return $this->newegg->active();
    }

    /** SKUs per promotion call. */
    private function chunkSize(string $channel): int
    {
        return match ($channel) {
            'bestbuy', 'macys' => BestBuyPromotionService::CHUNK,
            'newegg' => NeweggPromotionService::CHUNK,
            default => self::CHUNK,
        };
    }

    /** Promotions Best Buy already ended on its own are cleaned up first, so they count as "none" and can be re-applied. */
    private function bestbuyActive(BestBuyPromotionService $svc): array
    {
        $svc->cleanupEnded();

        return $svc->active();
    }

    /**
     * @param  list<string>  $skus
     * @return list<array<string, mixed>>
     */
    private function plan(string $channel, array $skus, float $pct): array
    {
        return match ($channel) {
            'shopify_b2b' => $this->b2b->plan($skus, $pct, false),
            'shopify_b2c' => $this->b2c->plan($skus, $pct, false),
            'shein' => $this->shein->plan($skus, $pct, false),
            'bestbuy' => $this->bestbuy->plan($skus, $pct, false),
            'macys' => $this->macys->plan($skus, $pct, false),
            'newegg' => $this->newegg->plan($skus, $pct, false),
            'tiktok', 'tiktok2' => $this->tiktok($channel)->plan($skus, $pct),
            default => [],
        };
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, mixed>
     */
    
    private function applyChunk(string $channel, array $skus, float $pct): array
    {
        if ($channel === 'newegg' && ! NeweggPromoGuard::enabled()) {
            NeweggPromoGuard::logBlocked('ChannelSlabPromoService::applyChunk', ['skus' => count($skus), 'pct' => $pct]);

            return ['applied' => 0, 'failed' => 0, 'blocked' => true, 'results' => []];
        }
        try {
            return match ($channel) {
                'shopify_b2b' => $this->b2b->apply($skus, $pct, null, false, 'slab', self::SOURCE),
                'shein' => $this->shein->apply($skus, $pct, null, false, 'slab', self::SOURCE),
                'bestbuy' => $this->bestbuy->apply($skus, $pct, null, false, 'slab', self::SOURCE),
                'macys' => $this->macys->apply($skus, $pct, null, false, 'slab', self::SOURCE),
                'newegg' => $this->newegg->apply($skus, $pct, null, false, 'slab', self::SOURCE),
                'tiktok', 'tiktok2' => $this->tiktok($channel)->apply($skus, $pct),
                'shopify_b2c' => $this->applyB2c($skus, $pct),
                default => [],
            };
        } catch (\Throwable $e) {
            Log::error('Slab promo apply chunk failed', ['channel' => $channel, 'pct' => $pct, 'error' => $e->getMessage()]);

            return ['applied' => 0, 'failed' => count($skus), 'results' => [['sku' => $skus[0] ?? '?', 'status' => 'failed', 'message' => $e->getMessage()]]];
        }
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, mixed>
     */
    private function applyB2c(array $skus, float $pct): array
    {
        $rows = $this->b2c->plan($skus, $pct, false);
        $ready = array_values(array_filter($rows, static fn ($r) => ($r['status'] ?? '') === 'ready'));
        $out = ['applied' => 0, 'failed' => 0, 'results' => []];
        foreach ($rows as $r) {
            if (($r['status'] ?? '') !== 'ready') {
                $out['results'][] = ['sku' => $r['sku'], 'status' => 'skipped', 'message' => (string) ($r['reason'] ?? 'skipped')];
            }
        }
        if ($ready !== []) {
            $res = $this->b2c->applyPrice($ready, $pct, null, 'slab', self::SOURCE);
            $out['applied'] = (int) $res['applied'];
            $out['failed'] = (int) $res['failed'];
            $out['results'] = array_merge($out['results'], $res['results']);
        }

        return $out;
    }

    
    /**
     * @param  list<string>  $skus
     * @return array<string, mixed>
     */
    private function removeChunk(string $channel, array $skus): array
    {
        if ($channel === 'newegg' && ! NeweggPromoGuard::enabled()) {
            NeweggPromoGuard::logBlocked('ChannelSlabPromoService::removeChunk', ['skus' => count($skus)]);

            return ['removed' => 0, 'failed' => 0, 'blocked' => true, 'results' => []];
        }
        try {
            return match ($channel) {
                'shopify_b2b' => $this->b2b->remove($skus, 'slab'),
                'shopify_b2c' => $this->b2c->removePrice($skus, 'slab'),
                'shein' => $this->shein->remove($skus, 'slab'),
                'bestbuy' => $this->bestbuy->remove($skus, 'slab'),
                'macys' => $this->macys->remove($skus, 'slab'),
                'newegg' => $this->newegg->remove($skus, 'slab'),
                'tiktok', 'tiktok2' => $this->tiktok($channel)->remove($skus),
                default => [],
            };
        } catch (\Throwable $e) {
            Log::error('Slab promo remove chunk failed', ['channel' => $channel, 'error' => $e->getMessage()]);

            return ['removed' => 0, 'failed' => count($skus), 'results' => [['sku' => $skus[0] ?? '?', 'status' => 'failed', 'message' => $e->getMessage()]]];
        }
    }
}
