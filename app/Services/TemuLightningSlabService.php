<?php

namespace App\Services;

use App\Models\ProductMaster;
use App\Models\ShopifySku;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Temu 1 / 2 / 3: enroll the SKUs of the Dil slabs in Lightning deals, automatically when the slab % is saved.
 *
 * Temu has no "create a discount" API, a seller joins deals Temu publishes (and the deal price is capped by Temu).
 * Every run:
 *   1. RECONCILE what this job enrolled earlier (table temu_lightning_enrollments): a goods whose SKU lost stock (INV 0) or
 *      its slab % (0%) becomes `needs_withdrawal` (Temu has no withdraw API, remove it in Seller Center); a goods whose
 *      SKU moved to another slab keeps its row with the new slab %; a goods that became eligible again flips back to `enrolled`;
 *      deals that ended become `ended`;
 *   2. ENROLL: every Lightning deal (activityType 2) that has NOT started yet and still has goods Temu lets us enroll,
 *      earliest start first (or only --activity); a goods is enrolled once, in the earliest deal where it qualifies;
 *      a goods is enrolled only when ALL of its SKUs are eligible = stock (INV > 0) and a Dil slab above 0%;
 *   3. price of every SKU = Temu's own recommended deal price (the existing Temu pricing); a SKU whose deal price is below
 *      cost (LP + ship) keeps the goods out of the deal; quantity = min(Temu recommended quantity, our INV).
 * Goods already enrolled (by us or by hand) are not Temu candidates any more, so running it again only adds the rest.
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
     * Re-check the goods this job enrolled earlier against today's stock and slab.
     *
     * @param  array<string, array<string, mixed>>  $dil  upper(sku) => skuRows() row
     * @param  list<array<string, mixed>>  $rules
     * @param  array<string, mixed>  $stats
     * @param  callable(string):void  $log
     */
    private function reconcile(string $channel, array $dil, array $rules, bool $dryRun, array &$stats, callable $log): void
    {
        if (! Schema::hasTable('temu_lightning_enrollments')) {
            return;
        }
        $rows = DB::table('temu_lightning_enrollments')->where('channel', $channel)->whereIn('status', ['enrolled', 'needs_withdrawal'])->get();
        $now = time();
        foreach ($rows as $row) {
            $update = ['checked_at' => now(), 'updated_at' => now()];
            if ($row->activity_end_ts && (int) $row->activity_end_ts <= $now) {
                $update += ['status' => 'ended', 'message' => 'Deal ended'];
                $stats['reconcile']['ended']++;
            } else {
                $skus = json_decode((string) $row->skus, true) ?: [];
                $why = null;
                $moved = [];
                foreach ($skus as $i => $k) {
                    $d = $dil[strtoupper(trim((string) ($k['sku'] ?? '')))] ?? null;
                    $pct = $d && $d['inv'] > 0 ? (float) $this->rules->prmtForDil($d['dil'], $rules) : 0.0;
                    if (! $d || $d['inv'] < 1) {
                        $why = ($k['sku'] ?? '?').': INV is 0';

                        break;
                    }
                    if ($pct <= 0) {
                        $why = ($k['sku'] ?? '?').': no slab discount any more (0%)';

                        break;
                    }
                    if (abs($pct - (float) ($k['slab_pct'] ?? 0)) > 0.0001) {
                        $moved[] = ($k['sku'] ?? '?').' '.rtrim(rtrim(number_format((float) ($k['slab_pct'] ?? 0), 2), '0'), '.').'% → '.rtrim(rtrim(number_format($pct, 2), '0'), '.').'%';
                        $skus[$i]['slab_pct'] = $pct;
                    }
                }
                if ($why !== null) {
                    $update += ['status' => 'needs_withdrawal', 'message' => 'No longer eligible — '.$why.'. Temu has no withdraw API: remove it from the deal in Seller Center.'];
                    if ($row->status !== 'needs_withdrawal') {
                        $stats['reconcile']['needs_withdrawal']++;
                    }
                    $stats['reconcile']['needs_withdrawal_goods'][] = $row->goods_id.' (deal '.$row->activity_id.'): '.$why;
                    $log(sprintf('  ineligible now: goods %s (deal %s) — %s', $row->goods_id, $row->activity_id, $why));
                } else {
                    $update += ['status' => 'enrolled', 'message' => $moved === [] ? null : 'Slab changed: '.implode(', ', $moved), 'skus' => json_encode($skus)];
                    if ($row->status === 'needs_withdrawal') {
                        $stats['reconcile']['eligible_again']++;
                    }
                    if ($moved !== []) {
                        $stats['reconcile']['slab_changed']++;
                        $log(sprintf('  slab changed: goods %s — %s', $row->goods_id, implode(', ', $moved)));
                    }
                }
            }
            if (! $dryRun) {
                DB::table('temu_lightning_enrollments')->where('id', $row->id)->update($update);
            }
        }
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
        $stats = [
            'activity_id' => null, 'activity' => null, 'candidates' => 0, 'eligible' => 0, 'enrolled' => 0, 'failed' => 0, 'skipped' => 0,
            'skip_reasons' => [], 'errors' => [], 'rows' => [],
            'reconcile' => ['ended' => 0, 'needs_withdrawal' => 0, 'eligible_again' => 0, 'slab_changed' => 0, 'needs_withdrawal_goods' => []],
        ];

        // A second save while a run is in progress waits for it, so the newest slab % is always applied.
        $lock = Cache::lock('temu-lightning-slab-'.$channel, 3600);
        try {
            $lock->block(1800);
        } catch (LockTimeoutException) {
            $log('Temu Lightning slab still running for '.$channel.' after 30 min — skipped.');
            $stats['errors'][] = 'lock: already running';

            return $stats;
        }

        try {
            $api = new TemuPromotionApiService(app(self::CHANNELS[$channel]));
            $rules = $this->rules->loadRules($channel);
            $dil = [];
            foreach ($this->dil->skuRows() as $r) {
                $dil[strtoupper(trim($r['sku']))] = $r;
            }

            $this->reconcile($channel, $dil, $rules, $dryRun, $stats, $log);

            $pick = $this->pickActivities($api, $activityId);
            if ($pick['deals'] === []) {
                $log($channel.': '.$pick['message']);
                $stats['errors'][] = $pick['message'];

                return $stats;
            }
            $metricClass = TemuSlabSheetService::CHANNELS[$channel];
            $done = [];          // goodsId => true: already enrolled (or planned) in an earlier deal of this run / earlier runs
            if (Schema::hasTable('temu_lightning_enrollments')) {
                foreach (DB::table('temu_lightning_enrollments')->where('channel', $channel)->whereIn('status', ['enrolled', 'needs_withdrawal'])->where(function ($q) {
                    $q->whereNull('activity_end_ts')->orWhere('activity_end_ts', '>', time());
                })->pluck('goods_id') as $gid) {
                    $done[(string) $gid] = true;
                }
            }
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
                        continue;        // already in a deal
                    }
                    if (! $g['allowed']) {
                        $skipReason('Temu does not allow enrolling this goods');

                        continue;
                    }
                    $prices = [];
                    $detail = [];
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
                        // Existing Temu pricing: the deal price is Temu's own recommended activity price.
                        $price = (float) $rec;
                        if (! ($price > 0)) {
                            $problem = 'Temu gave no deal price for a SKU';

                            break;
                        }
                        $cost = $this->costFor($sku);
                        if ($cost !== null && $price < $cost) {
                            $problem = 'Below cost';

                            break;
                        }
                        $prices[(string) $skuId] = $price;
                        $detail[] = ['sku_id' => (string) $skuId, 'sku' => $sku, 'price' => $price, 'slab_pct' => $pct];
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
                    $plan[] = ['goods_id' => $goodsId, 'sku' => $label, 'prices' => $prices, 'qty' => $qty, 'activity_id' => $aid, 'detail' => $detail];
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
                    $this->record($channel, $act, $aid, $row, $res['success'], (string) $res['message']);
                    usleep(400_000);
                }
                $stats['deals'][] = ['activity_id' => $aid, 'name' => (string) ($act['activityName'] ?? ''), 'eligible' => count($plan), 'enrolled' => $dealEnrolled];
            }
            $stats['activity_id'] = implode(',', array_column($stats['deals'], 'activity_id'));
            $log(sprintf('  Lightning deal: enrolled %d, failed %d', $stats['enrolled'], $stats['failed']));
            Log::info('Temu Lightning slab run', ['channel' => $channel] + array_diff_key($stats, ['errors' => 1, 'rows' => 1]));

            return $stats;
        } finally {
            if (! $dryRun) {
                $this->writeProgress($channel);       // a dry run must not look like an apply
            }
            $lock->release();
        }
    }

    /**
     * "Progress" column on /promotions: SKUs in goods we enrolled in a Lightning deal (deal not ended)
     * out of the listed SKUs that are in stock and in a slab above 0%.
     */
    private function writeProgress(string $channel): void
    {
        try {
            $total = count(app(TemuSlabSheetService::class)->rows($channel));
            $pushed = 0;
            $goods = 0;
            if (Schema::hasTable('temu_lightning_enrollments')) {
                foreach (DB::table('temu_lightning_enrollments')->where('channel', $channel)->where('status', 'enrolled')->where(function ($q) {
                    $q->whereNull('activity_end_ts')->orWhere('activity_end_ts', '>', time());
                })->get(['goods_id', 'skus']) as $r) {
                    $goods++;
                    $pushed += count(json_decode((string) $r->skus, true) ?: []);
                }
            }
            \App\Support\PromoProgress::write($channel, [
                'pushed' => $pushed,
                'total' => $total,
                'state' => 'done',
                'note' => $goods.' goods enrolled in Lightning deals',
                'sig' => \App\Support\PromoProgress::fingerprint($this->rules->loadRules($channel)),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Temu Lightning progress failed: '.$e->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $act
     * @param  array<string, mixed>  $row
     */
    private function record(string $channel, array $act, string $aid, array $row, bool $ok, string $message): void
    {
        if (! Schema::hasTable('temu_lightning_enrollments')) {
            return;
        }
        $values = [
            'activity_name' => (string) ($act['activityName'] ?? ''),
            'activity_end_ts' => isset($act['activityEndTime']) ? (int) $act['activityEndTime'] : null,
            'skus' => json_encode(array_map(static fn ($d) => $d + ['qty' => $row['qty']], $row['detail'])),
            'status' => $ok ? 'enrolled' : 'failed',
            'message' => $ok ? null : mb_substr($message, 0, 500),
            'checked_at' => now(),
            'updated_at' => now(),
        ];
        if ($ok) {
            $values['enrolled_at'] = now();
        }
        DB::table('temu_lightning_enrollments')->updateOrInsert(
            ['channel' => $channel, 'goods_id' => $row['goods_id'], 'activity_id' => $aid],
            $values + ['created_at' => now()]
        );
    }
}
