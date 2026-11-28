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
 *   1. the deals = every Lightning deal (activityType 2) that has NOT started yet and still has goods Temu lets us enroll,
 *      earliest start first (or only the one given by --activity); a goods is enrolled once, in the earliest deal where it qualifies;
 *   2. Temu's candidate goods of that deal are matched with our SKUs; a goods is enrolled only when ALL of its SKUs are
 *      eligible: stock (INV > 0) and a Dil slab above 0%;
 *   3. deal price of every SKU = the SKU's Temu price x (1 - slab% / 100); a SKU that would sell below cost (LP + ship)
 *      keeps the goods out of the deal;
 *   4. quantity = Temu's recommended deal quantity, capped to our INV.
 * Goods that are already in a deal are not candidates any more, so running it again only adds the rest.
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
     * Not-started Lightning deals (earliest start first) that still have enrollable goods, each with Temu's candidate goods.
     * With $activityId only that deal.
     *
     * @return array{deals: list<array{activity: array<string, mixed>, goods: array<string, mixed>}>, message: string}
     */
    private function pickActivities(TemuPromotionApiService $api, ?string $activityId): array
    {
        if ($activityId !== null && $activityId !== '') {
            $c = $api->candidateGoods($activityId);
            if (! $c['success']) {
                return ['deals' => [], 'message' => $c['message']];
            }

            return ['deals' => [['activity' => ['activityId' => $activityId, 'activityName' => 'activity '.$activityId], 'goods' => $c['goods']]], 'message' => 'OK'];
        }

        $res = $api->queryActivities(TemuPromotionApiService::TYPE_LIGHTNING_DEAL, TemuPromotionApiService::STATUS_NOT_STARTED, 1, 100);
        if (! $res['success']) {
            return ['deals' => [], 'message' => $res['message']];
        }
        $open = array_values(array_filter($res['activities'], static fn ($a) => ! empty($a['activityId']) && (int) ($a['activityEndTime'] ?? 0) > time()));
        usort($open, static fn ($x, $y) => ((int) ($x['activityStartTime'] ?? 0)) <=> ((int) ($y['activityStartTime'] ?? 0)));
        $deals = [];
        foreach ($open as $a) {
            $c = $api->candidateGoods($a['activityId']);
            if ($c['success'] && array_filter($c['goods'], static fn ($g) => $g['allowed'])) {
                $deals[] = ['activity' => $a, 'goods' => $c['goods']];
            }
        }

        return $deals === []
            ? ['deals' => [], 'message' => 'No Lightning deal that has not started yet has goods we can enroll.']
            : ['deals' => $deals, 'message' => 'OK'];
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
            $pick = $this->pickActivities($api, $activityId);
            if ($pick['deals'] === []) {
                $log($channel.': '.$pick['message']);
                $stats['errors'][] = $pick['message'];

                return $stats;
            }
            $rules = $this->rules->loadRules();
            $dil = [];
            foreach ($this->dil->skuRows() as $r) {
                $dil[strtoupper(trim($r['sku']))] = $r;
            }
            $metricClass = TemuSlabSheetService::CHANNELS[$channel];
            $done = [];          // goodsId => true: already enrolled (or planned) in an earlier deal of this run
            $remaining = $limit;
            $stats['deals'] = [];

            $skipReason = function (string $why) use (&$stats): void {
                $stats['skipped']++;
                $stats['skip_reasons'][$why] = ($stats['skip_reasons'][$why] ?? 0) + 1;
            };

            foreach ($pick['deals'] as $deal) {
                if ($remaining !== null && $remaining <= 0) {
                    break;
                }
                $act = $deal['activity'];
                $goods = $deal['goods'];
                $aid = (string) $act['activityId'];
                $stats['candidates'] += count($goods);
                $log(sprintf('%s: Lightning deal #%s "%s"%s — %d candidate goods%s', $channel, $aid, (string) ($act['activityName'] ?? ''),
                    isset($act['activityStartTime']) ? ' ('.date('Y-m-d', (int) $act['activityStartTime']).' → '.date('Y-m-d', (int) ($act['activityEndTime'] ?? 0)).')' : '',
                    count($goods), $dryRun ? ' [DRY RUN]' : ''));

                $local = [];     // goodsId => skuId => metric row
                foreach (array_chunk(array_map('strval', array_keys($goods)), 400) as $chunk) {
                    foreach ($metricClass::query()->whereIn('goods_id', $chunk)->get(['goods_id', 'sku_id', 'sku', 'base_price']) as $m) {
                        $local[(string) $m->goods_id][trim((string) $m->sku_id)] = $m;
                    }
                }
                $names = [];
                foreach ($local as $skus) {
                    foreach ($skus as $m) {
                        $names[trim((string) $m->sku)] = true;
                    }
                }
                $inventory = $names === [] ? collect() : ShopifySku::mapByProductSkus(array_keys($names));

                $plan = [];
                foreach ($goods as $goodsId => $g) {
                    $goodsId = (string) $goodsId;
                    if (isset($done[$goodsId])) {
                        continue;        // already in an earlier deal of this run
                    }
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
                    $plan[] = ['goods_id' => $goodsId, 'sku' => $label, 'prices' => $prices, 'qty' => $qty, 'activity_id' => $aid];
                }
                if ($remaining !== null) {
                    $plan = array_slice($plan, 0, max(0, $remaining));
                }
                $stats['eligible'] += count($plan);
                $log(sprintf('  Eligible goods in this deal: %d', count($plan)));
                $dealEnrolled = 0;

                foreach ($plan as $row) {
                    $done[$row['goods_id']] = true;
                    $stats['rows'][] = $row;
                    if ($remaining !== null) {
                        $remaining--;
                    }
                    if ($dryRun) {
                        $log(sprintf('  DRY goods %s (%s): %s, qty %d', $row['goods_id'], $row['sku'], json_encode($row['prices']), $row['qty']));

                        continue;
                    }
                    $res = $api->enrollGoods(
                        $aid,
                        $row['goods_id'],
                        $row['prices'],
                        $row['qty'],
                        'sl'.$channel.substr(md5($row['goods_id'].$aid.json_encode($row['prices']).$row['qty']), 0, 24)
                    );
                    Log::info('Temu Lightning slab enroll', ['channel' => $channel, 'activity_id' => $aid, 'goods_id' => $row['goods_id'], 'prices' => $row['prices'], 'qty' => $row['qty'], 'ok' => $res['success'], 'msg' => $res['message']]);
                    if ($res['success']) {
                        $stats['enrolled']++;
                        $dealEnrolled++;
                    } else {
                        $stats['failed']++;
                        $stats['errors'][] = $row['sku'].' (goods '.$row['goods_id'].', deal '.$aid.'): '.$res['message'];
                    }
                    usleep(400_000);
                }
                $stats['deals'][] = ['activity_id' => $aid, 'name' => (string) ($act['activityName'] ?? ''), 'eligible' => count($plan), 'enrolled' => $dealEnrolled];
            }
            $stats['activity_id'] = implode(',', array_column($stats['deals'], 'activity_id'));
            $log(sprintf('  Lightning deal: enrolled %d, failed %d', $stats['enrolled'], $stats['failed']));
            Log::info('Temu Lightning slab run', ['channel' => $channel] + array_diff_key($stats, ['errors' => 1, 'rows' => 1]));

            return $stats;
        } finally {
            $lock->release();
        }
    }
}
