<?php

namespace App\Services;

use App\Models\ProductMaster;
use App\Models\ShopifySku;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Temu 1 / 2 / 3: enroll the SKUs of the Dil slabs in a Lightning deal.
 *
 * Temu has no "create a discount" API, a seller joins deals Temu publishes. So when the slab % is saved:
 *   1. the deal = the earliest Lightning deal (activityType 2) that has NOT started yet and still has goods Temu lets us
 *      enroll (or the one given by --activity);
 *   2. Temu's candidate goods of that deal are matched with our SKUs; a goods is enrolled only when ALL of its SKUs are
 *      eligible: stock (INV > 0) and a Dil slab above 0%;
 *   3. deal price of every SKU = the SKU's Temu price x (1 - slab% / 100); a SKU that would sell below cost (LP + ship)
 *      keeps the goods out of the deal;
 *   4. quantity = Temu's recommended deal quantity, capped to our INV.
 * Goods that are already in the deal are not candidates any more, so running it again only adds the rest.
 */
class TemuLightningSlabService
{
    public const CHANNELS = [
        'temu' => TemuApiService::class,
        'temu2' => Temu2ApiService::class,
        'temu3' => Temu3ApiService::class,
    ];

    public function __construct(
        private readonly PefDilPrmtAutoApplyService $rules,
        private readonly TemuDilPrmtApplyService $dil,
    ) {
    }

    public static function isSupported(string $channel): bool
    {
        return isset(self::CHANNELS[strtolower(trim($channel))]);
    }

    private function costFor(string $sku): ?float
    {
        $pm = ProductMaster::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim($sku))])->first();
        if (! $pm) {
            return null;
        }
        $v = is_array($pm->Values) ? $pm->Values : (json_decode((string) $pm->Values, true) ?: []);
        $lp = (float) ($v['lp'] ?? 0);

        return $lp > 0 ? round($lp + (float) ($v['ship'] ?? 0), 2) : null;
    }

    /**
     * Earliest not-started Lightning deal that still has enrollable goods.
     *
     * @return array{activity: array<string, mixed>|null, goods: array<string, mixed>, message: string}
     */
    private function pickActivity(TemuPromotionApiService $api, ?string $activityId): array
    {
        if ($activityId !== null && $activityId !== '') {
            $c = $api->candidateGoods($activityId);
            if (! $c['success']) {
                return ['activity' => null, 'goods' => [], 'message' => $c['message']];
            }

            return ['activity' => ['activityId' => $activityId, 'activityName' => 'activity '.$activityId], 'goods' => $c['goods'], 'message' => 'OK'];
        }

        $res = $api->queryActivities(TemuPromotionApiService::TYPE_LIGHTNING_DEAL, TemuPromotionApiService::STATUS_NOT_STARTED, 1, 100);
        if (! $res['success']) {
            return ['activity' => null, 'goods' => [], 'message' => $res['message']];
        }
        $open = array_values(array_filter($res['activities'], static fn ($a) => ! empty($a['activityId']) && (int) ($a['activityEndTime'] ?? 0) > time()));
        usort($open, static fn ($x, $y) => ((int) ($x['activityStartTime'] ?? 0)) <=> ((int) ($y['activityStartTime'] ?? 0)));
        foreach ($open as $a) {
            $c = $api->candidateGoods($a['activityId']);
            if ($c['success'] && array_filter($c['goods'], static fn ($g) => $g['allowed'])) {
                return ['activity' => $a, 'goods' => $c['goods'], 'message' => 'OK'];
            }
        }

        return ['activity' => null, 'goods' => [], 'message' => 'No Lightning deal that has not started yet has goods we can enroll.'];
    }

    /**
     * @param  callable(string):void|null  $logger
     * @return array<string, mixed>
     */
    public function run(string $channel, bool $dryRun = false, ?string $activityId = null, ?int $limit = null, ?callable $logger = null): array
    {
        $channel = strtolower(trim($channel));
        if (! self::isSupported($channel)) {
            throw new \InvalidArgumentException('channel must be one of: '.implode(', ', array_keys(self::CHANNELS)));
        }
        @set_time_limit(0);
        $log = $logger ?? static function (string $msg): void {};
        $stats = ['activity_id' => null, 'activity' => null, 'candidates' => 0, 'eligible' => 0, 'enrolled' => 0, 'failed' => 0, 'skipped' => 0, 'skip_reasons' => [], 'errors' => [], 'rows' => []];

        $lock = Cache::lock('temu-lightning-slab-'.$channel, 3600);
        if (! $lock->get()) {
            $log('Temu Lightning slab already running for '.$channel.' — skipped.');
            $stats['errors'][] = 'lock: already running';

            return $stats;
        }

        try {
            $api = new TemuPromotionApiService(app(self::CHANNELS[$channel]));
            $pick = $this->pickActivity($api, $activityId);
            if ($pick['activity'] === null) {
                $log($channel.': '.$pick['message']);
                $stats['errors'][] = $pick['message'];

                return $stats;
            }
            $act = $pick['activity'];
            $goods = $pick['goods'];
            $stats['activity_id'] = (string) $act['activityId'];
            $stats['activity'] = (string) ($act['activityName'] ?? '');
            $stats['candidates'] = count($goods);
            $log(sprintf('%s: Lightning deal #%s "%s"%s — %d candidate goods%s', $channel, $stats['activity_id'], $stats['activity'],
                isset($act['activityStartTime']) ? ' ('.date('Y-m-d', (int) $act['activityStartTime']).' → '.date('Y-m-d', (int) ($act['activityEndTime'] ?? 0)).')' : '',
                $stats['candidates'], $dryRun ? ' [DRY RUN]' : ''));

            $metricClass = TemuSlabSheetService::CHANNELS[$channel];
            $local = [];     // goodsId => skuId => metric row
            foreach (array_chunk(array_map('strval', array_keys($goods)), 400) as $chunk) {
                foreach ($metricClass::query()->whereIn('goods_id', $chunk)->get(['goods_id', 'sku_id', 'sku', 'base_price']) as $m) {
                    $local[(string) $m->goods_id][trim((string) $m->sku_id)] = $m;
                }
            }
            $rules = $this->rules->loadRules();
            $dil = [];
            foreach ($this->dil->skuRows() as $r) {
                $dil[strtoupper(trim($r['sku']))] = $r;
            }
            $names = [];
            foreach ($local as $skus) {
                foreach ($skus as $m) {
                    $names[trim((string) $m->sku)] = true;
                }
            }
            $inventory = $names === [] ? collect() : ShopifySku::mapByProductSkus(array_keys($names));

            $skipReason = function (string $why) use (&$stats): void {
                $stats['skipped']++;
                $stats['skip_reasons'][$why] = ($stats['skip_reasons'][$why] ?? 0) + 1;
            };

            $plan = [];
            foreach ($goods as $goodsId => $g) {
                $goodsId = (string) $goodsId;
                if (! $g['allowed']) {
                    $skipReason('Temu does not allow enrolling this goods');

                    continue;
                }
                $prices = [];
                $invTotal = 0;
                $label = '';
                $problem = null;
                foreach ($g['skus'] as $skuId => $rec) {
                    $m = $local[$goodsId][(string) $skuId] ?? null;
                    if (! $m) {
                        $problem = 'SKU not found in our Temu data';

                        break;
                    }
                    $sku = trim((string) $m->sku);
                    $label = $label !== '' ? $label : $sku;
                    $d = $dil[strtoupper($sku)] ?? null;
                    $inv = (int) floor((float) ($inventory->get($sku)->inv ?? 0));
                    $pct = $d && $d['inv'] > 0 ? (float) $this->rules->prmtForDil($d['dil'], $rules) : 0.0;
                    if ($inv < 1) {
                        $problem = 'INV is 0';

                        break;
                    }
                    if ($pct <= 0) {
                        $problem = 'A SKU of the goods has no slab discount (0%)';

                        break;
                    }
                    $base = (float) $m->base_price;
                    if (! ($base > 0)) {
                        $problem = 'No Temu price for a SKU';

                        break;
                    }
                    $price = round($base * (1 - $pct / 100), 2);
                    $cost = $this->costFor($sku);
                    if ($cost !== null && $price < $cost) {
                        $problem = 'Below cost';

                        break;
                    }
                    $prices[(string) $skuId] = $price;
                    $invTotal += $inv;
                }
                if ($problem === null && $prices === []) {
                    $problem = 'No SKUs returned by Temu';
                }
                $qty = min((int) $g['qty'], $invTotal);
                if ($problem === null && $qty < 1) {
                    $problem = 'Temu recommended quantity is 0';
                }
                if ($problem !== null) {
                    $skipReason($problem);

                    continue;
                }
                $plan[] = ['goods_id' => $goodsId, 'sku' => $label, 'prices' => $prices, 'qty' => $qty];
            }
            $stats['eligible'] = count($plan);
            if ($limit !== null) {
                $plan = array_slice($plan, 0, max(1, $limit));
            }
            $log(sprintf('  Eligible goods: %d of %d (skipped %d)', $stats['eligible'], $stats['candidates'], $stats['skipped']));

            foreach ($plan as $row) {
                $stats['rows'][] = $row;
                if ($dryRun) {
                    $log(sprintf('  DRY goods %s (%s): %s, qty %d', $row['goods_id'], $row['sku'], json_encode($row['prices']), $row['qty']));

                    continue;
                }
                $res = $api->enrollGoods(
                    $stats['activity_id'],
                    $row['goods_id'],
                    $row['prices'],
                    $row['qty'],
                    'sl'.$channel.substr(md5($row['goods_id'].$stats['activity_id'].json_encode($row['prices']).$row['qty']), 0, 24)
                );
                Log::info('Temu Lightning slab enroll', ['channel' => $channel, 'activity_id' => $stats['activity_id'], 'goods_id' => $row['goods_id'], 'prices' => $row['prices'], 'qty' => $row['qty'], 'ok' => $res['success'], 'msg' => $res['message']]);
                if ($res['success']) {
                    $stats['enrolled']++;
                } else {
                    $stats['failed']++;
                    $stats['errors'][] = $row['sku'].' (goods '.$row['goods_id'].'): '.$res['message'];
                }
                usleep(400_000);
            }
            $log(sprintf('  Lightning deal: enrolled %d, failed %d', $stats['enrolled'], $stats['failed']));
            Log::info('Temu Lightning slab run', ['channel' => $channel] + array_diff_key($stats, ['errors' => 1, 'rows' => 1]));

            return $stats;
        } finally {
            $lock->release();
        }
    }
}
