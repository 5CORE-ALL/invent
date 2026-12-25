<?php

namespace App\Services;

use App\Support\Business5CoreZeroSoldCoupon;
use App\Support\EbayDilCoupon;
use Illuminate\Support\Facades\Log;

/**
 * Puts the Business 5 Core EL30 Dil % coupon onto business5core.com as SAVE percent codes.
 * Same slabs as eBay 1. Dil % = B2B L30 ÷ INV × 100. INV must be above 0.
 */
class Business5CoreZeroSoldCouponApplyService
{
    public function __construct(
        private readonly Business5CoreB2bApiService $api,
        private readonly Business5CoreVolumePricingService $listings,
    ) {
    }

    /** @return array<string, mixed> */
    public function settingPayload(): array
    {
        $cfg = Business5CoreZeroSoldCoupon::get();
        $codes = [];
        foreach ($cfg['slabs'] as $slab) {
            $pct = EbayDilCoupon::couponPercent($slab['pct'] ?? 0);
            $codes[] = $pct >= 5 ? EbayDilCoupon::zeroSoldCode($pct) : '';
        }

        return $cfg + [
            'ok' => true,
            'channel' => 'business5core',
            'codes' => $codes,
            'running' => $this->running()['campaigns'],
        ];
    }

    /**
     * Coupon code for one SKU from the saved Dil % slabs. Empty when the coupon is off or the slab percent is 0.
     *
     * @param  array<string, mixed>  $cfg
     */
    public function codeForSku(string $sku, float $l30, float $inv, array $cfg): string
    {
        if (empty($cfg['enabled']) || $inv <= 0) {
            return '';
        }
        $scopeSet = EbayDilCoupon::skuSet($cfg['selected_skus'] ?? []);
        if (! EbayDilCoupon::skuInScope($cfg['scope'] ?? 'all', $scopeSet, $sku)) {
            return '';
        }
        $pct = EbayDilCoupon::percentFor($l30, $inv, $cfg['slabs'] ?? []);

        return $pct >= 5 ? EbayDilCoupon::zeroSoldCode($pct) : '';
    }

    /**
     * @return array<string, mixed>
     */
    public function apply(?string $actor = null): array
    {
        $cfg = Business5CoreZeroSoldCoupon::get();
        $plan = $this->plan($cfg);
        if (! $this->api->isConfigured()) {
            return ['ok' => false, 'message' => 'Business 5 Core store API is not configured.'] + $this->settingPayload();
        }

        $results = [];
        $ok = true;
        $existing = $this->managedCoupons();
        $idsBySku = $this->productIdsBySku();

        foreach ($plan['by_pct'] as $pct => $skus) {
            $code = EbayDilCoupon::zeroSoldCode((int) $pct);
            $current = $existing[$code] ?? null;
            $productIds = [];
            foreach ($skus as $sku) {
                $id = $idsBySku[strtoupper($sku)] ?? null;
                if ($id) {
                    $productIds[] = $id;
                }
            }
            $payload = [
                'name' => 'Business 5 Core '.$code,
                'code' => $code,
                'coupon_type' => 'percent',
                'value' => (int) $pct,
                'applies_to' => 'products',
                'products' => $productIds,
                'categories' => [],
                'exclude_products' => [],
                'exclude_categories' => [],
                'usage_type' => 'unlimited',
                'once_per_customer' => false,
                'minimum_spend' => 0,
                'is_active' => $cfg['enabled'] && $skus !== [],
            ];
            if ($current) {
                $payload['id'] = (int) $current['id'];
            }
            try {
                $saved = $this->api->saveCoupon($payload);
                $results[] = ['ok' => ($saved['status'] ?? '') !== 'failed', 'code' => $code, 'skus' => count($skus), 'saved' => $saved];
                if (($saved['status'] ?? '') === 'failed') {
                    $ok = false;
                }
            } catch (\Throwable $e) {
                $ok = false;
                $results[] = ['ok' => false, 'code' => $code, 'message' => $e->getMessage()];
            }
        }

        foreach ($existing as $code => $coupon) {
            $pct = EbayDilCoupon::zeroSoldCodePercent($code);
            if ($pct === null) {
                continue;
            }
            if ($cfg['enabled'] && isset($plan['by_pct'][$pct])) {
                continue;
            }
            try {
                $this->api->saveCoupon([
                    'id' => (int) $coupon['id'],
                    'name' => (string) ($coupon['name'] ?? $code),
                    'code' => $code,
                    'coupon_type' => 'percent',
                    'value' => $pct,
                    'applies_to' => 'products',
                    'products' => [],
                    'usage_type' => 'unlimited',
                    'is_active' => false,
                ]);
                $results[] = ['ok' => true, 'code' => $code, 'deactivated' => true];
            } catch (\Throwable $e) {
                $ok = false;
                $results[] = ['ok' => false, 'code' => $code, 'message' => $e->getMessage()];
            }
        }

        $wanted = count($plan['wanted']);
        $message = $cfg['enabled']
            ? 'Business 5 Core coupon On: '.$wanted.' SKU'.($wanted === 1 ? '' : 's').' on the Dil % coupon.'
            : 'Business 5 Core coupon Off: SAVE coupons were taken off the store.';

        $boxes = ['set' => 0, 'cleared' => 0, 'unchanged' => 0, 'failed' => 0];
        try {
            $boxes = $this->syncProductBoxes();
            if (($boxes['failed'] ?? 0) > 0) {
                $ok = false;
            }
        } catch (\Throwable $e) {
            $ok = false;
            $results[] = ['ok' => false, 'message' => 'Coupon box sync failed: '.$e->getMessage()];
        }

        Log::info('[B5C coupon] apply', [
            'actor' => $actor,
            'enabled' => $cfg['enabled'],
            'wanted' => $wanted,
            'ok' => $ok,
            'boxes' => $boxes,
        ]);

        return [
            'ok' => $ok,
            'enabled' => $cfg['enabled'],
            'wanted' => $plan['wanted'],
            'held' => $plan['held'],
            'results' => $results,
            'boxes' => $boxes,
            'message' => $message,
        ] + $this->settingPayload();
    }

    /**
     * Product-page coupon box HTML. No script tag: the store copies short_description into JSON-LD.
     */
    public function couponBoxHtml(int $productId, string $code, float $pct, float $couponPrice): string
    {
        $code = strtoupper(trim($code));
        $price = number_format($couponPrice, 2, '.', '');
        $pctLabel = rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.');
        $safeCode = htmlspecialchars($code, ENT_QUOTES);
        $html = '<!-- b5c-coupon-box -->'."\n"
            .'<div class="b5c-coupon" data-code="'.$safeCode.'" data-product-id="'.$productId.'" style="border:1px dashed #0a7d33;background:#f1faf3;border-radius:6px;padding:10px 12px;margin:8px 0;">'."\n"
            .'  <div style="font-weight:700;color:#0a7d33;">'.$pctLabel.'% off coupon: $'.$price.' with code '.$safeCode.'</div>'."\n"
            .'  <button type="button" class="b5c-coupon-apply" style="display:inline-block;margin-top:6px;background:#0a7d33;color:#fff;padding:6px 16px;border-radius:4px;border:0;font-weight:600;cursor:pointer;" onclick="(function(btn){if(btn.disabled)return;var productId='.$productId.';var qtyEl=document.querySelector(&quot;#qty&quot;);var qty=Math.max(1,parseInt((qtyEl&&qtyEl.value)||&quot;1&quot;,10)||1);if(qty>=2){alert(&quot;Coupon cannot be used with volume pricing.&quot;);return;}btn.disabled=true;btn.textContent=&quot;Applying...&quot;;var token=(window.FleetCart&&FleetCart.csrfToken)?FleetCart.csrfToken:&quot;&quot;;var headers={&quot;Content-Type&quot;:&quot;application/json&quot;,&quot;Accept&quot;:&quot;application/json&quot;,&quot;X-CSRF-TOKEN&quot;:token,&quot;X-Requested-With&quot;:&quot;XMLHttpRequest&quot;};fetch(&quot;/cart/get&quot;,{headers:{&quot;Accept&quot;:&quot;application/json&quot;,&quot;X-Requested-With&quot;:&quot;XMLHttpRequest&quot;},credentials:&quot;same-origin&quot;}).then(function(r){return r.json();}).then(function(cart){var items=cart&&cart.items?Object.values(cart.items):[];if(items.some(function(it){return Number(it.qty||0)>=2;}))throw new Error(&quot;Coupon cannot be used with volume pricing.&quot;);var has=items.some(function(it){return Number(it.product_id||(it.product&&it.product.id)||0)===productId;});if(has)return null;return fetch(&quot;/cart/items&quot;,{method:&quot;POST&quot;,headers:headers,credentials:&quot;same-origin&quot;,body:JSON.stringify({product_id:productId,qty:qty})}).then(function(r){if(!r.ok)throw new Error(&quot;Could not add this product to the cart.&quot;);return r.json();});}).then(function(){return fetch(&quot;/cart/coupon&quot;,{method:&quot;POST&quot;,headers:headers,credentials:&quot;same-origin&quot;,body:JSON.stringify({coupon:&quot;'.$safeCode.'&quot;})});}).then(function(r){return r.json().then(function(j){return {ok:r.ok,j:j};});}).then(function(res){if(!res.ok){var msg=(res.j&&(res.j.message||(res.j.errors&&res.j.errors.coupon&&res.j.errors.coupon[0])))||&quot;Could not apply coupon.&quot;;throw new Error(msg);}window.location.href=&quot;/cart&quot;;}).catch(function(err){btn.disabled=false;btn.textContent=&quot;Apply coupon&quot;;alert(err.message||&quot;Could not apply coupon.&quot;);});})(this)">Apply coupon</button>'."\n"
            .'  <span style="font-size:12px;color:#555;margin-left:8px;">Quantity 1 only. Not valid with volume pricing.</span>'."\n"
            .'</div>'."\n"
            .'<img alt="" src="data:," style="display:none" onerror="(function(){var box=document.querySelector(&quot;.b5c-coupon&quot;);var price=document.querySelector(&quot;.details-info-middle .product-price&quot;);if(box&&price)price.insertAdjacentElement(&quot;afterend&quot;,box);})()">';

        return $html;
    }

    /**
     * Sitewide cart/checkout guard. Volume pricing starts at quantity 2, so SAVE coupons cannot stay on that cart.
     */
    public function cartGuardHtml(): string
    {
        return <<<'HTML'
<script>
(function () {
    if (window.__b5cNoStack) return;
    window.__b5cNoStack = true;
    var MSG = "Coupon cannot be used with volume pricing.";
    function itemsOf(cart) { return cart && cart.items ? Object.values(cart.items) : []; }
    function hasVolume(cart) { return itemsOf(cart).some(function (it) { return Number(it.qty || 0) >= 2; }); }
    function token() { return (window.FleetCart && FleetCart.csrfToken) ? FleetCart.csrfToken : ""; }
    function headers() { return { "Content-Type": "application/json", "Accept": "application/json", "X-CSRF-TOKEN": token(), "X-Requested-With": "XMLHttpRequest" }; }
    function getCart() { return fetch("/cart/get", { headers: { "Accept": "application/json", "X-Requested-With": "XMLHttpRequest" }, credentials: "same-origin" }).then(function (r) { return r.json(); }); }
    function dropCoupon() { return fetch("/cart/coupon", { method: "DELETE", headers: headers(), credentials: "same-origin" }).then(function (r) { return r.json(); }); }
    function guardCart(cart) {
        if (cart && cart.coupon && cart.coupon.code && hasVolume(cart)) {
            return dropCoupon().then(function () { alert(MSG); window.location.reload(); });
        }
    }
    function isCouponPost(url, method) {
        return String(method || "GET").toUpperCase() === "POST" && /\/cart\/coupon\/?$/.test(String(url || "").split("?")[0]);
    }
    getCart().then(guardCart).catch(function () {});
    var origFetch = window.fetch;
    window.fetch = function (input, init) {
        var url = typeof input === "string" ? input : ((input && input.url) || "");
        var method = (init && init.method) || (input && input.method) || "GET";
        if (isCouponPost(url, method)) {
            return getCart().then(function (cart) {
                if (hasVolume(cart)) {
                    alert(MSG);
                    return new Response(JSON.stringify({ message: MSG, errors: { coupon: [MSG] } }), { status: 422, headers: { "Content-Type": "application/json" } });
                }
                return origFetch.apply(window, [input, init]);
            });
        }
        return origFetch.apply(window, [input, init]).then(function (res) {
            if (/\/cart\//.test(url) && String(method).toUpperCase() !== "GET") {
                getCart().then(guardCart).catch(function () {});
            }
            return res;
        });
    };
    if (window.axios && axios.interceptors) {
        axios.interceptors.request.use(function (config) {
            if (!isCouponPost(config.url, config.method)) return config;
            return getCart().then(function (cart) {
                if (hasVolume(cart)) {
                    alert(MSG);
                    return Promise.reject({ response: { data: { message: MSG, errors: { coupon: [MSG] } } } });
                }
                return config;
            });
        });
        axios.interceptors.response.use(function (res) {
            var url = String((res.config && res.config.url) || "");
            if (/\/cart\//.test(url)) getCart().then(guardCart).catch(function () {});
            return res;
        });
    }
})();
</script>
HTML;
    }

    /**
     * Keep the product-page coupon box in step with the active SAVE coupons.
     *
     * @return array{set: int, cleared: int, unchanged: int, failed: int}
     */
    public function syncProductBoxes(): array
    {
        $want = [];
        foreach ($this->managedCoupons() as $code => $coupon) {
            if (empty($coupon['is_active'])) {
                continue;
            }
            $detail = $coupon;
            $id = (int) ($coupon['id'] ?? 0);
            if ($id > 0) {
                try {
                    $detail = $this->api->fetchCoupon($id);
                } catch (\Throwable $e) {
                    Log::warning('[B5C coupon] could not read coupon '.$code.': '.$e->getMessage());
                }
            }
            $pct = (float) ($detail['value'] ?? EbayDilCoupon::zeroSoldCodePercent($code) ?? 0);
            foreach ((array) ($detail['products'] ?? []) as $product) {
                if (! is_array($product)) {
                    continue;
                }
                $productId = (int) ($product['id'] ?? 0);
                if ($productId > 0 && $pct >= 5) {
                    $want[$productId] = ['code' => $code, 'pct' => $pct];
                }
            }
        }

        $set = 0;
        $cleared = 0;
        $unchanged = 0;
        $failed = 0;
        foreach ($this->api->fetchAllListings() as $row) {
            if (! is_array($row)) {
                continue;
            }
            $productId = (int) ($row['id'] ?? 0);
            $sku = trim((string) ($row['sku'] ?? ''));
            $current = (string) ($row['short_description'] ?? '');
            $hasBox = str_contains($current, 'b5c-coupon-box');
            if ($productId < 1 || $sku === '') {
                continue;
            }
            if (isset($want[$productId])) {
                $sell = $this->listingAmount($row['selling_price'] ?? 0);
                if ($sell <= 0) {
                    $sell = $this->listingAmount($row['special_price'] ?? 0);
                }
                if ($sell <= 0) {
                    $sell = $this->listingAmount($row['price'] ?? 0);
                }
                if ($sell <= 0) {
                    continue;
                }
                $pct = (float) $want[$productId]['pct'];
                $html = $this->couponBoxHtml($productId, (string) $want[$productId]['code'], $pct, round($sell * (100 - $pct) / 100, 2));
                if ($current === $html) {
                    $unchanged++;
                    continue;
                }
                try {
                    $this->api->saveListing(['sku' => $sku, 'short_description' => $html]);
                    $set++;
                } catch (\Throwable $e) {
                    $failed++;
                    Log::warning('[B5C coupon] box write failed', ['sku' => $sku, 'error' => $e->getMessage()]);
                }
            } elseif ($hasBox) {
                try {
                    $this->api->saveListing(['sku' => $sku, 'short_description' => '']);
                    $cleared++;
                } catch (\Throwable $e) {
                    $failed++;
                    Log::warning('[B5C coupon] box clear failed', ['sku' => $sku, 'error' => $e->getMessage()]);
                }
            }
        }

        return ['set' => $set, 'cleared' => $cleared, 'unchanged' => $unchanged, 'failed' => $failed];
    }

    private function listingAmount(mixed $value): float
    {
        if (is_array($value)) {
            $value = $value['amount'] ?? ($value['inCurrentCurrency']['amount'] ?? 0);
        }

        return (float) $value;
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @return array{wanted: array<string, int>, held: list<array{sku: string, reason: string}>, by_pct: array<int, list<string>>}
     */
    public function plan(array $cfg): array
    {
        $wanted = [];
        $held = [];
        $scopeSet = EbayDilCoupon::skuSet($cfg['selected_skus'] ?? []);
        foreach ($this->listings->listedProducts() as $row) {
            $sku = (string) $row['sku'];
            $inv = (float) ($row['INV'] ?? 0);
            $l30 = (float) ($row['B2B L30'] ?? 0);
            if (! $cfg['enabled'] || $inv <= 0) {
                continue;
            }
            if (! EbayDilCoupon::skuInScope($cfg['scope'] ?? 'all', $scopeSet, $sku)) {
                continue;
            }
            $pct = EbayDilCoupon::percentFor($l30, $inv, $cfg['slabs'] ?? []);
            if ($pct >= 5) {
                $wanted[$sku] = $pct;
            }
        }

        $byPct = [];
        foreach ($wanted as $sku => $pct) {
            $byPct[$pct][] = $sku;
        }

        return ['wanted' => $wanted, 'held' => $held, 'by_pct' => $byPct];
    }

    /**
     * The store keeps coupon products only when they are sent as store product ids.
     *
     * @return array<string, int>
     */
    private function productIdsBySku(): array
    {
        $out = [];
        foreach ($this->listings->listedProducts() as $row) {
            $sku = strtoupper(trim((string) ($row['sku'] ?? '')));
            $id = (int) ($row['id'] ?? 0);
            if ($sku !== '' && $id > 0) {
                $out[$sku] = $id;
            }
        }

        return $out;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function managedCoupons(): array
    {
        $out = [];
        try {
            foreach ($this->api->fetchCoupons() as $coupon) {
                if (! is_array($coupon)) {
                    continue;
                }
                $code = strtoupper(trim((string) ($coupon['code'] ?? '')));
                if (! EbayDilCoupon::isZeroSoldCode($code)) {
                    continue;
                }
                $out[$code] = $coupon;
            }
        } catch (\Throwable $e) {
            Log::warning('[B5C coupon] could not read store coupons: '.$e->getMessage());
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function running(): array
    {
        $campaigns = [];
        foreach ($this->managedCoupons() as $code => $coupon) {
            if (empty($coupon['is_active'])) {
                continue;
            }
            $products = is_array($coupon['products'] ?? null) ? $coupon['products'] : [];
            $campaigns[] = [
                'code' => $code,
                'pct' => EbayDilCoupon::zeroSoldCodePercent($code),
                'skus' => count($products),
                'id' => $coupon['id'] ?? null,
            ];
        }

        return ['ok' => true, 'campaigns' => $campaigns];
    }
}
