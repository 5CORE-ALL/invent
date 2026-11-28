<?php

namespace App\Services;

use App\Models\ProductMaster;
use App\Models\TikTokProduct;
use App\Models\TikTokProductTwo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * TikTok 1 / TikTok 2: the Dil-slab percentage as a live TikTok discount.
 *
 * TikTok discounts are "activities" with a start and an end. This job keeps ONE activity of its own per run window
 * (title "Slab promo ..."): every SKU is put in it at its slab %, a SKU whose slab changes just gets the new % in the same
 * activity (same PUT), and a SKU that falls to 0% is taken out of it. Discounts typed by hand on /promotions (any other
 * activity) are never touched, and a SKU that is already in one is left alone.
 * The activity runs DAYS days; once it has ended the next run creates a new one.
 */
class TikTokSlabPromoService
{
    public const TITLE_PREFIX = 'Slab promo';

    public const DAYS = 30;

    /** TikTok: at most 300 SKUs per request. */
    public const CHUNK = 300;

    private TikTokPromotionApiService $api;

    /** @var array<string, mixed>|null */
    private ?array $slabActivity = null;

    /** @var class-string<\Illuminate\Database\Eloquent\Model> */
    private string $productModel;

    public function __construct(private readonly string $channel = 'tiktok2')
    {
        if ($channel === 'tiktok') {
            $this->api = new TikTokPromotionApiService(app(TikTokShopService::class));
            $this->productModel = TikTokProduct::class;
        } else {
            $this->api = new TikTokPromotionApiService(app(TikTok2ShopService::class));
            $this->productModel = TikTokProductTwo::class;
        }
    }

    private function label(): string
    {
        return $this->channel === 'tiktok' ? 'TikTok 1' : 'TikTok 2';
    }

    /** @return list<array<string, mixed>> */
    private function searchOrFail(string $status): array
    {
        $res = $this->api->searchActivities('DIRECT_DISCOUNT', $status);
        if (empty($res['success'])) {
            throw new \RuntimeException($this->label().' promotion API: '.($res['message'] ?? 'request failed'));
        }

        return (array) ($res['activities'] ?? []);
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

    /** Our unended slab activity (ONGOING or NOT_START), or null. @return array{id: string, begin: int, end: int}|null */
    private function findSlabActivity(): ?array
    {
        if ($this->slabActivity !== null) {
            return $this->slabActivity ?: null;
        }
        foreach (['ONGOING', 'NOT_START'] as $status) {
            foreach ($this->searchOrFail($status) as $a) {
                if (str_starts_with((string) ($a['title'] ?? ''), self::TITLE_PREFIX)) {
                    return $this->slabActivity = [
                        'id' => (string) ($a['id'] ?? $a['activity_id'] ?? ''),
                        'begin' => (int) ($a['begin_time'] ?? 0),
                        'end' => (int) ($a['end_time'] ?? 0),
                    ];
                }
            }
        }
        $this->slabActivity = [];

        return null;
    }

    /** @return array{success: bool, message: string, id?: string} */
    private function ensureActivity(): array
    {
        $a = $this->findSlabActivity();
        if ($a) {
            return ['success' => true, 'message' => 'exists', 'id' => $a['id']];
        }
        $begin = time() + 300;
        $end = $begin + self::DAYS * 86400;
        $res = $this->api->createDirectDiscount(self::TITLE_PREFIX.' '.date('md-Hi'), $begin, $end);
        if (! $res['success']) {
            return ['success' => false, 'message' => 'Create failed: '.$res['message']];
        }
        $this->slabActivity = ['id' => (string) $res['activity_id'], 'begin' => $begin, 'end' => $end];
        Log::info('Slab promo '.$this->label().' activity created', $this->slabActivity);

        return ['success' => true, 'message' => 'created', 'id' => (string) $res['activity_id']];
    }

    /**
     * Every SKU in a running/scheduled direct discount: sku, pct, source (slab = ours), ids.
     *
     * @return list<array<string, mixed>>
     */
    public function active(): array
    {
        $acts = [];
        foreach (['ONGOING', 'NOT_START'] as $status) {
            foreach ($this->searchOrFail($status) as $a) {
                $acts[(string) ($a['id'] ?? $a['activity_id'] ?? '')] = $a;
            }
        }
        $found = [];
        foreach ($acts as $id => $a) {
            $full = $this->api->getActivity((string) $id);
            if (empty($full['success'])) {
                continue;
            }
            $source = str_starts_with((string) ($a['title'] ?? ''), self::TITLE_PREFIX) ? 'slab' : 'manual';
            foreach ((array) ($full['data']['products'] ?? []) as $p) {
                foreach ((array) ($p['skus'] ?? []) as $s) {
                    $found[(string) $s['id']] = [
                        'activity_id' => (string) $id, 'product_id' => (string) ($p['id'] ?? ''),
                        'sku_id' => (string) $s['id'], 'pct' => (float) ($s['discount'] ?? 0), 'source' => $source,
                        'end' => (int) ($a['end_time'] ?? 0),
                    ];
                }
            }
        }
        if ($found === []) {
            return [];
        }
        $out = [];
        foreach (array_chunk(array_keys($found), 400) as $ids) {
            foreach (($this->productModel)::query()->whereIn('sku_id', $ids)->get(['sku', 'sku_id']) as $row) {
                $f = $found[(string) $row->sku_id] ?? null;
                if ($f) {
                    $out[] = ['sku' => (string) $row->sku] + $f;
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $skus
     * @return list<array<string, mixed>>
     */
    public function plan(array $skus, float $pct, bool $allowBelowCost = false): array
    {
        $found = [];
        foreach (array_chunk($skus, 400) as $chunk) {
            foreach (($this->productModel)::query()->whereIn(DB::raw('UPPER(TRIM(sku))'), array_map('strtoupper', $chunk))->get() as $row) {
                $found[strtoupper(trim((string) $row->sku))][] = $row;
            }
        }
        $rows = [];
        foreach ($skus as $sku) {
            $hit = ($found[strtoupper($sku)] ?? [])[0] ?? null;
            $row = ['sku' => $sku, 'status' => 'ready', 'reason' => null, 'product_id' => null, 'sku_id' => null,
                'price' => null, 'new_price' => null, 'cost' => null, 'margin' => null];
            if (! $hit) {
                $rows[] = ['status' => 'skip', 'reason' => 'SKU not found in '.$this->label().' listings'] + $row;

                continue;
            }
            $price = (float) $hit->price;
            $new = round($price * (1 - $pct / 100), 2);
            $cost = $this->costFor($sku);
            $margin = $cost !== null ? round($new - $cost, 2) : null;
            $row = ['product_id' => (string) $hit->product_id, 'sku_id' => (string) $hit->sku_id, 'price' => $price,
                'new_price' => $new, 'cost' => $cost, 'margin' => $margin] + $row;
            if (trim((string) $hit->product_id) === '' || trim((string) $hit->sku_id) === '') {
                $row['status'] = 'skip';
                $row['reason'] = 'No TikTok product/SKU id';
            } elseif (! ($price > 0)) {
                $row['status'] = 'skip';
                $row['reason'] = 'No current price';
            } elseif ((int) $hit->stock < 1) {
                $row['status'] = 'skip';
                $row['reason'] = 'Out of stock';
            } elseif ($margin !== null && $margin < 0 && ! $allowBelowCost) {
                $row['status'] = 'skip';
                $row['reason'] = 'Below cost ('.number_format($margin, 2).' per unit)';
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Put the SKUs in the slab activity at pct%.
     *
     * @param  list<string>  $skus
     * @return array{success: bool, message: string, applied: int, failed: int, results: list<array<string, mixed>>}
     */
    public function apply(array $skus, float $pct): array
    {
        $rows = $this->plan($skus, $pct);
        $ready = array_values(array_filter($rows, static fn ($r) => $r['status'] === 'ready'));
        $results = [];
        foreach ($rows as $r) {
            if ($r['status'] !== 'ready') {
                $results[] = ['sku' => $r['sku'], 'status' => 'skipped', 'message' => (string) $r['reason']];
            }
        }
        if ($ready === []) {
            return ['success' => false, 'message' => 'No SKU is ready.', 'applied' => 0, 'failed' => 0, 'results' => $results];
        }
        $act = $this->ensureActivity();
        if (! $act['success']) {
            foreach ($ready as $r) {
                $results[] = ['sku' => $r['sku'], 'status' => 'failed', 'message' => $act['message']];
            }

            return ['success' => false, 'message' => $act['message'], 'applied' => 0, 'failed' => count($ready), 'results' => $results];
        }
        $set = $this->api->setSkuDiscounts($act['id'], array_map(static fn ($r) => [
            'product_id' => $r['product_id'], 'sku_id' => $r['sku_id'], 'discount' => $pct,
        ], $ready));
        Log::info('Slab promo '.$this->label().' apply', ['activity_id' => $act['id'], 'pct' => $pct, 'skus' => count($ready), 'ok' => $set['success'], 'msg' => $set['message']]);
        foreach ($ready as $r) {
            $results[] = $set['success']
                ? ['sku' => $r['sku'], 'status' => 'ok', 'price' => $r['new_price'], 'base' => $r['price'], 'message' => $pct.'% off in activity '.$act['id']]
                : ['sku' => $r['sku'], 'status' => 'failed', 'message' => $set['message']];
        }

        return [
            'success' => $set['success'],
            'message' => $set['success'] ? count($ready).' SKU(s) at '.$pct.'% off' : $set['message'],
            'applied' => $set['success'] ? count($ready) : 0,
            'failed' => $set['success'] ? 0 : count($ready),
            'results' => $results,
        ];
    }

    /**
     * Take slab discounts off the SKUs (only SKUs that are in our slab activity).
     *
     * @param  list<string>  $skus
     * @return array{success: bool, message: string, removed: int, failed: int, results: list<array<string, mixed>>}
     */
    public function remove(array $skus): array
    {
        $want = array_flip(array_map(static fn ($s) => strtoupper(trim($s)), $skus));
        $byActivity = [];
        foreach ($this->active() as $a) {
            if ($a['source'] === 'slab' && isset($want[strtoupper(trim($a['sku']))])) {
                $byActivity[$a['activity_id']][] = $a;
            }
        }
        $removed = 0;
        $failed = 0;
        $results = [];
        foreach ($byActivity as $activityId => $list) {
            foreach (array_chunk($list, self::CHUNK) as $chunk) {
                $res = $this->api->removeSkus((string) $activityId, array_column($chunk, 'product_id'), array_column($chunk, 'sku_id'));
                foreach ($chunk as $a) {
                    if ($res['success']) {
                        $removed++;
                        $results[] = ['sku' => $a['sku'], 'status' => 'ok', 'message' => 'Removed from slab activity'];
                    } else {
                        $failed++;
                        $results[] = ['sku' => $a['sku'], 'status' => 'failed', 'message' => $res['message']];
                    }
                }
            }
        }

        return ['success' => $failed === 0, 'message' => $removed.' removed', 'removed' => $removed, 'failed' => $failed, 'results' => $results];
    }
}
