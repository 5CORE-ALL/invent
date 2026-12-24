<?php

namespace App\Services;

use App\Models\PLSProduct;
use App\Models\ProductMaster;
use App\Models\ShopifyCoupon;
use App\Models\ShopifySku;
use App\Services\ShopifyCoupons\ShopifyCouponAccounts;
use App\Services\ShopifyCoupons\ShopifyCouponAutomation;
use App\Services\ShopifyCoupons\ShopifyCouponException;
use App\Services\ShopifyCoupons\ShopifyCouponSales;
use App\Services\ShopifyCoupons\ShopifyCouponService;
use App\Support\EbayDilCoupon;
use App\Support\PlsZeroSoldCoupon;
use App\Support\ShopifyCouponRowPcts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Puts the /pls-pricing EL30 Dil % coupon onto the PLS Shopify store as real discount codes (SAVE05OFF, …).
 *
 * Shopify coupons in this app may hold only SKUs whose PLS L30 is exactly 0, so a slab whose SKUs have sold
 * cannot be enrolled even when its Coupon % is set. INV must be above 0. Writes follow shopify_coupons.live_writes.
 */
class PlsZeroSoldCouponApplyService
{
    private const ACCOUNT = ShopifyCouponAccounts::PLS;

    /** @var list<array{sku: string, inv: int, listed: bool, l30: ?int, state: string}>|null */
    private ?array $forcedCandidates = null;

    public function __construct(
        private readonly ShopifyCouponService $coupons,
        private readonly ShopifyCouponSales $sales,
        private readonly ShopifyCouponAutomation $automation,
    ) {
    }

    /** @param  list<array{sku: string, inv: int, listed: bool, l30: ?int, state: string}>  $rows */
    public function useCandidates(array $rows): void
    {
        $this->forcedCandidates = $rows;
    }

    /** @return array<string, mixed> */
    public function settingPayload(): array
    {
        $cfg = PlsZeroSoldCoupon::get();
        $auto = $this->automation->status(self::ACCOUNT);

        return $cfg + [
            'ok' => true,
            'channel' => 'pls',
            'live_writes' => $this->coupons->liveWrites(),
            'automation' => (bool) ($auto['automation_enabled'] ?? false),
            'sales_fresh' => (bool) ($auto['ledger']['fresh'] ?? false),
            'sales_problems' => $auto['ledger']['problems'] ?? [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function apply(?string $actor = null, bool $enrol = true): array
    {
        $cfg = PlsZeroSoldCoupon::get();
        $plan = $this->plan($cfg, $enrol);
        $results = [];
        $ok = true;

        foreach ($plan['remove'] as $code => $skus) {
            $coupon = $this->managedByCode($code);
            if (! $coupon || $skus === []) {
                continue;
            }
            try {
                $results[] = $this->coupons->removeItems(self::ACCOUNT, (int) $coupon->id, $skus, $actor);
            } catch (ShopifyCouponException $e) {
                $ok = false;
                $results[] = ['ok' => false, 'kind' => $e->kind, 'message' => $e->getMessage(), 'code' => $code];
            }
        }

        foreach ($plan['deactivate'] as $code) {
            $coupon = $this->managedByCode($code);
            if (! $coupon) {
                continue;
            }
            try {
                $results[] = $this->coupons->deactivate(self::ACCOUNT, (int) $coupon->id, $actor);
            } catch (ShopifyCouponException $e) {
                $ok = false;
                $results[] = ['ok' => false, 'kind' => $e->kind, 'message' => $e->getMessage(), 'code' => $code];
            }
        }

        if ($enrol && $cfg['enabled']) {
            foreach ($plan['add'] as $code => $chunk) {
                if ($chunk['skus'] === []) {
                    continue;
                }
                try {
                    $existing = $this->managedByCode($code);
                    if ($existing) {
                        $results[] = $this->coupons->addItems(self::ACCOUNT, (int) $existing->id, $chunk['skus'], $actor);
                    } else {
                        $results[] = $this->coupons->create(self::ACCOUNT, [
                            'code' => $code,
                            'percentage' => $chunk['pct'],
                            'skus' => $chunk['skus'],
                            'title' => ShopifyCouponService::TITLE_PREFIX.' '.$code,
                        ], $actor);
                    }
                } catch (ShopifyCouponException $e) {
                    $ok = false;
                    $results[] = ['ok' => false, 'kind' => $e->kind, 'message' => $e->getMessage(), 'code' => $code];
                }
            }
        }

        foreach ($results as $r) {
            if (empty($r['ok'])) {
                $ok = false;
            }
        }

        $dry = false;
        foreach ($results as $r) {
            if (! empty($r['dry_run'])) {
                $dry = true;
            }
        }

        Log::info('[PLS coupon] apply', [
            'enabled' => $cfg['enabled'],
            'enrol' => $enrol,
            'wanted' => count($plan['wanted']),
            'ok' => $ok,
            'dry_run' => $dry || ! $this->coupons->liveWrites(),
        ]);

        return [
            'ok' => $ok,
            'dry_run' => $dry || ! $this->coupons->liveWrites(),
            'enabled' => $cfg['enabled'],
            'wanted' => $plan['wanted'],
            'held' => $plan['held'],
            'results' => $results,
            'message' => $this->summaryMessage($cfg['enabled'], $plan, $ok, $dry || ! $this->coupons->liveWrites()),
        ] + $this->settingPayload();
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @return array{wanted: array<string, int>, held: list<array{sku: string, reason: string}>, add: array<string, array{pct: int, skus: list<string>}>, remove: array<string, list<string>>, deactivate: list<string>}
     */
    public function plan(array $cfg, bool $enrol = true): array
    {
        $wanted = [];
        $held = [];
        $scopeSet = EbayDilCoupon::skuSet($cfg['selected_skus'] ?? []);
        foreach ($this->candidates() as $row) {
            $sku = $row['sku'];
            if (! $cfg['enabled'] || ! $row['listed'] || $row['inv'] <= 0) {
                continue;
            }
            if (! EbayDilCoupon::skuInScope($cfg['scope'] ?? 'all', $scopeSet, $sku)) {
                continue;
            }
            if ($row['state'] !== ShopifyCouponSales::ZERO) {
                if (($row['state'] ?? '') !== ShopifyCouponSales::SOLD) {
                    $held[] = ['sku' => $sku, 'reason' => $row['state']];
                }
                continue;
            }
            $pct = EbayDilCoupon::percentFor(0, (float) $row['inv'], $cfg['slabs'] ?? []);
            // Shopify may only enrol L30 = 0. A slab above 0 never applies here.
            if ($pct >= 5 && (int) ($row['l30'] ?? 0) === 0) {
                $wanted[$sku] = $pct;
            }
        }

        $byPct = [];
        foreach ($wanted as $sku => $pct) {
            $byPct[$pct][] = $sku;
        }

        $managed = $this->managedCoupons();
        $current = [];
        foreach ($managed as $coupon) {
            foreach ($coupon['skus'] as $sku) {
                $current[strtoupper($sku)] = ['sku' => $sku, 'code' => $coupon['code'], 'pct' => $coupon['pct']];
            }
        }

        $remove = [];
        $deactivate = [];
        foreach ($managed as $coupon) {
            $keep = [];
            foreach ($coupon['skus'] as $sku) {
                $wantPct = $this->wantedPct($wanted, $sku);
                if ($wantPct === null || (int) $wantPct !== (int) $coupon['pct'] || ! $cfg['enabled']) {
                    $remove[$coupon['code']][] = $sku;
                } else {
                    $keep[] = $sku;
                }
            }
            if ($keep === [] && ($coupon['skus'] !== [] || ! $cfg['enabled'])) {
                $deactivate[] = $coupon['code'];
            }
        }

        $add = [];
        if ($enrol && $cfg['enabled']) {
            $already = [];
            foreach ($current as $key => $info) {
                $wantPct = $this->wantedPct($wanted, $info['sku']);
                if ($wantPct !== null && (int) $wantPct === (int) $info['pct']) {
                    $already[$key] = true;
                }
            }
            foreach ($byPct as $pct => $skus) {
                $need = [];
                foreach ($skus as $sku) {
                    if (! isset($already[strtoupper($sku)])) {
                        $need[] = $sku;
                    }
                }
                if ($need === []) {
                    continue;
                }
                $slots = $this->openSlots((int) $pct, $managed, $remove);
                foreach ($need as $sku) {
                    $placed = false;
                    foreach ($slots as $i => $slot) {
                        if ($slot['free'] > 0) {
                            $add[$slot['code']]['pct'] = (int) $pct;
                            $add[$slot['code']]['skus'][] = $sku;
                            $slots[$i]['free']--;
                            $placed = true;
                            break;
                        }
                    }
                    if (! $placed) {
                        $code = $this->nextCode((int) $pct, $managed, $add);
                        $add[$code]['pct'] = (int) $pct;
                        $add[$code]['skus'][] = $sku;
                        $slots[] = ['code' => $code, 'free' => ((int) config('shopify_coupons.max_items_per_coupon', 100)) - 1];
                        $managed[] = ['code' => $code, 'pct' => (int) $pct, 'skus' => []];
                    }
                }
            }
        }

        return [
            'wanted' => $wanted,
            'held' => $held,
            'add' => $add,
            'remove' => $remove,
            'deactivate' => array_values(array_unique($deactivate)),
        ];
    }

    /** @return list<array{sku: string, inv: int, listed: bool, l30: ?int, state: string}> */
    public function candidates(): array
    {
        if ($this->forcedCandidates !== null) {
            return $this->forcedCandidates;
        }

        $masters = ProductMaster::query()
            ->orderBy('sku')
            ->get(['sku'])
            ->filter(fn ($item) => stripos((string) $item->sku, 'PARENT') === false)
            ->values();
        $skus = $masters->pluck('sku')->filter()->unique()->values()->all();
        $shopify = ShopifySku::mapByProductSkus($skus);

        $listed = [];
        if (Schema::hasTable('pls_products')) {
            foreach (PLSProduct::query()->whereNotNull('sku')->where('sku', '!=', '')->get(['sku', 'price']) as $p) {
                if (floatval($p->price) > 0) {
                    $listed[ShopifySku::normalizeSkuForShopifyLookup($p->sku)] = true;
                }
            }
        }
        if (Schema::hasTable('shopify_catalog_variants')) {
            foreach (DB::table('shopify_catalog_variants')->where('store', 'pls')->whereNotNull('sku')->where('sku', '!=', '')->get(['sku', 'price']) as $v) {
                $listed[ShopifySku::normalizeSkuForShopifyLookup($v->sku)] = true;
            }
        }

        $cls = $this->sales->classify(self::ACCOUNT, $skus);
        $out = [];
        foreach ($masters as $pm) {
            $sku = (string) $pm->sku;
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            $shop = $shopify->get($sku);
            $state = $cls[$sku]['state'] ?? ShopifyCouponSales::UNAVAILABLE;
            $out[] = [
                'sku' => $sku,
                'inv' => $shop ? (int) ($shop->inv ?? 0) : 0,
                'listed' => isset($listed[$norm]),
                'l30' => $cls[$sku]['l30'] ?? null,
                'state' => $state,
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function running(): array
    {
        $pcts = ShopifyCouponRowPcts::forAccount(self::ACCOUNT);
        $campaigns = [];
        foreach ($this->managedCoupons() as $c) {
            $campaigns[] = $c;
        }

        return [
            'ok' => true,
            'channel' => 'pls',
            'live_writes' => $this->coupons->liveWrites(),
            'campaigns' => $campaigns,
            'sku_pcts' => $pcts,
        ];
    }

    /** @return list<array{id: int, code: string, pct: int, status: ?string, skus: list<string>}> */
    private function managedCoupons(): array
    {
        try {
            $rows = ShopifyCoupon::query()->where('account', self::ACCOUNT)->with('items')->orderBy('id')->get();
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows as $c) {
            $pct = EbayDilCoupon::zeroSoldCodePercent($c->code);
            if ($pct === null) {
                continue;
            }
            if (! str_starts_with((string) $c->title, ShopifyCouponService::TITLE_PREFIX)) {
                continue;
            }
            $skus = $c->items->where('state', '!=', ShopifyCouponService::ITEM_REMOVED_SOLD)->pluck('sku')->values()->all();
            $out[] = [
                'id' => (int) $c->id,
                'code' => (string) $c->code,
                'pct' => $pct,
                'status' => $c->shopify_status,
                'skus' => $skus,
            ];
        }

        return $out;
    }

    /** @param  array<string, int>  $wanted */
    private function wantedPct(array $wanted, string $sku): ?int
    {
        if (isset($wanted[$sku])) {
            return (int) $wanted[$sku];
        }
        $up = strtoupper($sku);
        foreach ($wanted as $wantSku => $pct) {
            if (strtoupper((string) $wantSku) === $up) {
                return (int) $pct;
            }
        }

        return null;
    }

    private function managedByCode(string $code): ?ShopifyCoupon
    {
        return ShopifyCoupon::query()->where('account', self::ACCOUNT)->where('code', strtoupper($code))->first();
    }

    /**
     * @param  list<array{id?: int, code: string, pct: int, status: ?string, skus: list<string>}>  $managed
     * @param  array<string, list<string>>  $remove
     * @return list<array{code: string, free: int}>
     */
    private function openSlots(int $pct, array $managed, array $remove): array
    {
        $max = (int) config('shopify_coupons.max_items_per_coupon', 100);
        $slots = [];
        foreach ($managed as $c) {
            if ((int) $c['pct'] !== $pct) {
                continue;
            }
            $left = count($c['skus']) - count($remove[$c['code']] ?? []);
            $slots[] = ['code' => $c['code'], 'free' => max(0, $max - max(0, $left))];
        }

        return $slots;
    }

    /**
     * @param  list<array{code: string, pct: int}>  $managed
     * @param  array<string, array{pct: int, skus: list<string>}>  $add
     */
    private function nextCode(int $pct, array $managed, array $add): string
    {
        $used = [];
        foreach ($managed as $c) {
            $used[strtoupper($c['code'])] = true;
        }
        foreach (array_keys($add) as $code) {
            $used[strtoupper($code)] = true;
        }
        try {
            foreach (ShopifyCoupon::query()->where('account', self::ACCOUNT)->pluck('code') as $code) {
                $used[strtoupper((string) $code)] = true;
            }
        } catch (\Throwable) {
        }
        for ($gen = 1; $gen <= 200; $gen++) {
            $code = EbayDilCoupon::zeroSoldCode($pct, $gen);
            if (! isset($used[$code])) {
                return $code;
            }
        }

        return EbayDilCoupon::zeroSoldCode($pct, 201);
    }

    /**
     * @param  array{wanted: array<string, int>, held: list<array{sku: string, reason: string}>}  $plan
     */
    private function summaryMessage(bool $enabled, array $plan, bool $ok, bool $dry): string
    {
        if (! $enabled) {
            return $ok
                ? ($dry ? 'Coupon is Off. Dry run: Shopify writes are disabled, so live coupons were not changed.' : 'Coupon is Off. SKUs were taken off the PLS coupons.')
                : 'Coupon is Off, but some Shopify updates failed.';
        }
        $n = count($plan['wanted']);
        $held = count($plan['held']);
        $base = $n.' SKU(s) with PLS L30 = 0 belong on the coupon.';
        if ($held > 0) {
            $base .= ' '.$held.' SKU(s) were left alone because sales data is not trustworthy.';
        }
        if ($dry) {
            $base .= ' Dry run: live Shopify writes are disabled.';
        }

        return $ok ? $base : ($base.' Some Shopify updates failed.');
    }
}
