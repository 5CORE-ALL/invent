<?php

namespace App\Services;

use App\Models\Ebay2Metric;
use App\Models\Ebay3Metric;
use App\Models\EbayDataView;
use App\Models\EbayMetric;
use App\Models\EbayThreeDataView;
use App\Models\EbayTwoDataView;
use App\Support\EbayDilCoupon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Public coded coupons via Sell Marketing API (item_promotion / CODED_COUPON).
 * eBay1, eBay2, eBay3 (Ebay1CouponService::for($channel)).
 *
 * Rules (product):
 * - All coupons are PUBLIC_SINGLE_SELLER_COUPON
 * - Coupon code auto-generated from % (e.g. 5 → SAVE05PCT)
 * - Starts immediately; duration = 30 days from creation
 * - Same CPN % → add SKU to the existing campaign for that % (do not create a second one)
 * - percent = 0 → remove SKU from coupon campaign(s)
 */
class Ebay1CouponService
{
    private const MARKETPLACE = 'EBAY_US';

    private const DURATION_DAYS = 30;

    private const DV_PROMO_ID = 'PEF_COUPON_PROMOTION_ID';

    private const DV_COUPON_PCT = 'PEF_COUPON_PCT';

    private const DV_COUPON_CODE = 'PEF_COUPON_CODE';

    /** @var object */
    private $ebay;

    /** HTTP status of the last getItemPromotion() call (404 = campaign gone, anything else = eBay not readable). */
    private int $lastPromotionStatus = 0;

    private readonly string $channel;

    private readonly string $label;

    public function __construct(?EbayApiService $ebay = null, string $channel = 'ebay1')
    {
        $this->channel = strtolower(trim($channel)) ?: 'ebay1';
        $this->label = match (true) {
            $this->isEbay3() => 'eBay3',
            $this->isEbay2() => 'eBay2',
            default => 'eBay1',
        };
        $this->ebay = $ebay ?? match (true) {
            $this->isEbay3() => app(EbayThreeApiService::class),
            $this->isEbay2() => app(Ebay2ApiService::class),
            default => app(EbayApiService::class),
        };
    }

    public static function for(string $channel): self
    {
        $channel = strtolower(trim($channel)) ?: 'ebay1';

        return new self(null, $channel);
    }

    private function isEbay2(): bool
    {
        return in_array($this->channel, ['ebay2', 'ebay2op'], true);
    }

    private function isEbay3(): bool
    {
        return $this->channel === 'ebay3';
    }

    private function findMetric(string $sku): ?object
    {
        if ($this->isEbay3()) {
            return Ebay3Metric::query()->where('sku', $sku)->first()
                ?: Ebay3Metric::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first();
        }
        if ($this->isEbay2()) {
            return Ebay2Metric::query()->where('sku', $sku)->first()
                ?: Ebay2Metric::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first();
        }

        return EbayMetric::query()->where('sku', $sku)->first()
            ?: EbayMetric::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first();
    }

    private function findOrNewDataView(string $sku): Model
    {
        if ($this->isEbay3()) {
            return EbayThreeDataView::query()->where('sku', $sku)->first()
                ?: EbayThreeDataView::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                ?: new EbayThreeDataView(['sku' => $sku]);
        }
        if ($this->isEbay2()) {
            return EbayTwoDataView::query()->where('sku', $sku)->first()
                ?: EbayTwoDataView::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
                ?: new EbayTwoDataView(['sku' => $sku]);
        }

        return EbayDataView::query()->where('sku', $sku)->first()
            ?: EbayDataView::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first()
            ?: new EbayDataView(['sku' => $sku]);
    }

    /**
     * Sync CPN % to eBay1 public coded coupon for a SKU.
     *
     * @return array{success:bool,message:string,promotion_id:?string,coupon_code?:?string,paused?:bool,percent?:float}
     */
    public function syncSkuCouponPercent(string $sku, float $percent): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return ['success' => false, 'message' => 'SKU required', 'promotion_id' => null];
        }

        $metric = $this->findMetric($sku);
        $itemId = $metric?->item_id ? trim((string) $metric->item_id) : '';
        if ($itemId === '') {
            return ['success' => false, 'message' => $this->label.' item_id not found for SKU', 'promotion_id' => null];
        }

        $dv = $this->findOrNewDataView($sku);
        $val = is_array($dv->value) ? $dv->value : [];
        $storedPromoId = isset($val[self::DV_PROMO_ID]) ? trim((string) $val[self::DV_PROMO_ID]) : '';
        $apiSku = trim((string) ($metric->sku ?: $sku));

        try {
            $token = $this->ebay->generateBearerToken();
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $this->label.' token: '.$e->getMessage(), 'promotion_id' => $storedPromoId ?: null];
        }

        if ($percent <= 0) {
            return $this->removeSkuFromCodedCoupons($token, $apiSku, $itemId, $dv, $val, $storedPromoId);
        }

        $pctInt = (int) round($percent);
        if ($pctInt < 5 || $pctInt > 80) {
            return [
                'success' => false,
                'message' => 'eBay coupon % must be 5–80 (or 0 to remove). Got '.$pctInt,
                'promotion_id' => $storedPromoId ?: null,
            ];
        }

        $imageUrl = $this->resolvePromotionImageUrl($itemId);
        if ($imageUrl === '') {
            return [
                'success' => false,
                'message' => 'eBay listing image required for coded coupon (promotionImageUrl)',
                'promotion_id' => $storedPromoId ?: null,
            ];
        }

        // Leave other %-tier coded coupons first (keep target %)
        $pre = $this->removeSkuFromCodedCoupons(
            $token,
            $apiSku,
            $itemId,
            $dv,
            $val,
            $storedPromoId,
            keepPercent: $pctInt,
            persist: false
        );
        if (empty($pre['success'])) {
            return [
                'success' => false,
                'message' => $pre['message'] ?? 'Failed removing SKU from other coupon tier(s)',
                'promotion_id' => $storedPromoId ?: null,
            ];
        }

        $existing = $this->findCodedCouponForPercent($token, $pctInt, $apiSku, $itemId);
        if ($existing !== null) {
            $promoId = (string) $existing['promotion_id'];
            $code = (string) ($existing['coupon_code'] ?? $this->couponCodeForPercent($pctInt));

            if (! empty($existing['already_has_sku'])) {
                $this->persistDv($dv, $val, $promoId, $pctInt, $code);

                return [
                    'success' => true,
                    'message' => 'SKU already on public '.$pctInt.'% coupon ('.$code.')',
                    'promotion_id' => $promoId,
                    'coupon_code' => $code,
                    'percent' => (float) $pctInt,
                ];
            }

            $added = $this->addSkuToCodedCoupon($token, $promoId, $apiSku, $itemId, $imageUrl);
            if (! $added['success']) {
                return [
                    'success' => false,
                    'message' => $added['message'],
                    'promotion_id' => $promoId,
                    'coupon_code' => $code,
                ];
            }

            $this->persistDv($dv, $val, $promoId, $pctInt, $code);

            return [
                'success' => true,
                'message' => 'SKU added to existing public '.$pctInt.'% coupon ('.$code.')',
                'promotion_id' => $promoId,
                'coupon_code' => $code,
                'percent' => (float) $pctInt,
            ];
        }

        $created = $this->createCodedCoupon($token, $apiSku, $itemId, $pctInt, $imageUrl);
        if (! $created['success']) {
            return $created;
        }

        $promoId = (string) ($created['promotion_id'] ?? '');
        $code = (string) ($created['coupon_code'] ?? $this->couponCodeForPercent($pctInt));
        $this->persistDv($dv, $val, $promoId, $pctInt, $code);

        return [
            'success' => true,
            'message' => 'Created public '.$pctInt.'% coupon '.$code.' and added SKU',
            'promotion_id' => $promoId,
            'coupon_code' => $code,
            'percent' => (float) $pctInt,
        ];
    }

    /**
     * Pause/end every active coded coupon campaign.
     *
     * @return array{success:bool,ended:int,failed:int,skipped:int,errors:list<string>}
     */
    public function endAllCoupons(): array
    {
        try {
            $token = $this->ebay->generateBearerToken();
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'ended' => 0,
                'failed' => 1,
                'skipped' => 0,
                'errors' => [$this->label.' token: '.$e->getMessage()],
            ];
        }

        $ended = 0;
        $failed = 0;
        $skipped = 0;
        $errors = [];
        foreach ($this->listCodedCouponIds($token) as $promoId) {
            $detail = $this->getItemPromotion($token, $promoId);
            $status = strtoupper((string) ($detail['promotionStatus'] ?? ''));
            if (in_array($status, ['ENDED', 'EXPIRED'], true)) {
                $skipped++;

                continue;
            }
            if ($status === 'PAUSED') {
                $ended++;

                continue;
            }

            $url = 'https://api.ebay.com/sell/marketing/v1/promotion/'.rawurlencode($this->couponApiId($promoId)).'/pause';
            $resp = $this->http($token)->post($url);
            $after = $this->getItemPromotion($token, $promoId);
            $now = strtoupper((string) ($after['promotionStatus'] ?? ''));
            $ok = in_array($now, ['PAUSED', 'ENDED', 'EXPIRED'], true);
            Log::info($this->label.' coupon pause', [
                'promotion_id' => $promoId,
                'http' => $resp->status(),
                'status' => $now ?: $status,
                'body' => mb_substr((string) $resp->body(), 0, 400),
            ]);
            if ($ok) {
                $ended++;
            } else {
                $failed++;
                $errors[] = $promoId.': '.($this->ebayErrorMessage($resp).' status='.($now ?: $status));
            }
        }

        $this->forgetLiveCouponCache();

        return [
            'success' => $failed === 0,
            'ended' => $ended,
            'failed' => $failed,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * Autogenerate public coupon code from percent: 5 → SAVE05PCT (8–15 chars).
     */
    public function couponCodeForPercent(int $percent): string
    {
        $pct = max(1, min(99, $percent));

        return 'SAVE'.str_pad((string) $pct, 2, '0', STR_PAD_LEFT).'PCT';
    }

    /**
     * Buyer code for the 0-sold coupon. eBay allows 8–15 letters and digits only.
     * The percent is always two digits: 5% is SAVE05OFF. SAVE5OFF is 8 characters
     * and eBay rejects that code.
     */
    public function zeroSoldCouponCode(int $percent): string
    {
        return EbayDilCoupon::zeroSoldCode($percent, 1);
    }

    public function zeroSoldCampaignName(int $percent, ?string $code = null): string
    {
        $code = $code !== null && trim($code) !== '' ? trim($code) : $this->zeroSoldCouponCode($percent);

        return 'Dil '.$code;
    }

    /** Most renewal codes tried for one percent in a single call (SAVE05OFF, SAVE05OFF2 ... SAVE05OFF7). */
    private const ZERO_SOLD_MAX_CODE_GENERATIONS = 7;

    /** Seconds one 0-sold coupon change may wait for another one on the same eBay account to finish. */
    private const ZERO_SOLD_LOCK_WAIT = 150;

    /**
     * Add or remove SKUs on the 0-sold public coded coupon only.
     * Does not touch PEF CPN campaigns (SAVE{nn}PCT) or any other campaign: only campaigns whose code is a 0-sold
     * code (SAVE05OFF, SAVE05OFF2, ...) are ever edited.
     *
     * Every change of a 0-sold campaign's SKU list is a read, change, write of the WHOLE list. The page (4 SKUs per
     * request) and the scheduled job can run at the same time, so one lock per eBay account makes them take turns.
     * Otherwise two writers could overwrite each other and silently drop SKUs from the campaign.
     *
     * @param  list<array{sku?:string,on?:bool}>  $items
     * @return array{success:bool,message?:string,coupon_code:string,promotion_id:?string,results:list<array<string,mixed>>,busy?:bool}
     */
    public function syncZeroSoldCoupons(array $items, int $percent, ?string $knownPromoId = null): array
    {
        $store = Cache::getStore();
        if (! $store instanceof \Illuminate\Contracts\Cache\LockProvider) {
            return $this->syncZeroSoldCouponsLocked($items, $percent, $knownPromoId);
        }

        $lock = Cache::lock('ebay-zero-sold-coupon-edit:'.$this->channelKey(), 300);
        try {
            $lock->block(self::ZERO_SOLD_LOCK_WAIT);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            $this->zsLog('warning', 'lock_busy', ['percent' => $percent, 'skus' => $this->skusOf($items)]);

            return [
                'success' => false,
                'busy' => true,
                'message' => 'coupon update busy, try again',
                'coupon_code' => $percent >= 5 ? $this->zeroSoldCouponCode($percent) : '',
                'promotion_id' => $knownPromoId !== null && trim($knownPromoId) !== '' ? trim($knownPromoId) : null,
                'results' => [],
            ];
        }

        try {
            return $this->syncZeroSoldCouponsLocked($items, $percent, $knownPromoId);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  list<mixed>  $items
     * @return list<string>
     */
    private function skusOf(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            if (is_array($item) && trim((string) ($item['sku'] ?? '')) !== '') {
                $out[] = trim((string) $item['sku']);
            }
        }

        return $out;
    }

    private function channelKey(): string
    {
        return $this->isEbay3() ? 'ebay3' : ($this->isEbay2() ? 'ebay2' : 'ebay1');
    }

    /**
     * One log line for the 0-sold coupon: eligibility changes, removal requests, eBay answers.
     * Written to storage/logs/ebay-zero-sold-coupon-YYYY-MM-DD.log (channel "ebay_zero_sold_coupon").
     *
     * @param  array<string, mixed>  $context
     */
    public function zsLog(string $level, string $event, array $context = []): void
    {
        $context = ['channel' => $this->channelKey()] + $context;
        try {
            Log::channel('ebay_zero_sold_coupon')->{$level}('[0-sold coupon] '.$event, $context);
        } catch (\Throwable $e) {
            // A missing / unwritable log channel must never stop a coupon change.
            try {
                Log::{$level}('[0-sold coupon] '.$event, $context);
            } catch (\Throwable) {
            }
        }
    }

    private function syncZeroSoldCouponsLocked(array $items, int $percent, ?string $knownPromoId = null): array
    {
        $pctInt = max(0, min(80, (int) $percent));
        $code = $pctInt >= 5 ? $this->zeroSoldCouponCode($pctInt) : '';
        $promoId = trim((string) $knownPromoId);
        $results = [];

        $clean = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $sku = trim((string) ($item['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $clean[] = [
                'sku' => $sku,
                'on' => ! empty($item['on']) && $pctInt >= 5,
            ];
        }
        if ($clean === []) {
            return [
                'success' => true,
                'coupon_code' => $code,
                'promotion_id' => $promoId !== '' ? $promoId : null,
                'results' => [],
            ];
        }

        try {
            $token = $this->ebay->generateBearerToken();
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => $this->label.' token: '.$e->getMessage(),
                'coupon_code' => $code,
                'promotion_id' => $promoId !== '' ? $promoId : null,
                'results' => [],
            ];
        }

        // Look for the live campaign only when a SKU is being ADDED. A removal reads the campaign the SKU is on
        // itself, so it needs no lookup (and no extra eBay calls).
        $anyOn = false;
        foreach ($clean as $row) {
            if ($row['on']) {
                $anyOn = true;
                break;
            }
        }

        $campaignDetail = null;
        if ($anyOn && $promoId !== '') {
            $detail = $this->getItemPromotion($token, $promoId);
            $status = strtoupper((string) ($detail['promotionStatus'] ?? ''));
            // Same percent counts: a renewed campaign has a new code (SAVE05OFF2) but is still the 5% coupon.
            if ($detail !== null
                && EbayDilCoupon::zeroSoldCodePercent($this->promotionCouponCode($detail)) === $pctInt
                && in_array($status, ['RUNNING', 'SCHEDULED', 'PAUSED'], true)) {
                $campaignDetail = $detail;
            } else {
                $promoId = '';
            }
        }
        if ($anyOn && $campaignDetail === null) {
            $found = $this->findLiveZeroSoldCouponForPercent($token, $pctInt);
            if ($found !== null) {
                $promoId = $found['promotion_id'];
                $campaignDetail = $found['detail'];
            }
        }
        // The code of the campaign the SKUs are on (SAVE05OFF, or SAVE05OFF2 after a renewal).
        $activeCode = $campaignDetail !== null ? ($this->promotionCouponCode($campaignDetail) ?: $code) : $code;

        $createFailed = null;
        $createdNow = false;
        foreach ($clean as $row) {
            $sku = $row['sku'];
            $metric = $this->findMetric($sku);
            $itemId = $metric?->item_id ? trim((string) $metric->item_id) : '';
            // A SKU with no metric row (not listed on this eBay account) must fail alone.
            // Reading $metric->sku on null threw a 500 that dropped the whole chunk of SKUs.
            if ($itemId === '') {
                $results[] = ['sku' => $sku, 'success' => false, 'on' => false, 'message' => 'item_id not found'];

                continue;
            }
            $dv = $this->findOrNewDataView($sku);
            $val = is_array($dv->value) ? $dv->value : [];
            $apiSku = trim((string) ($metric?->sku ?: $sku));

            if (! $row['on']) {
                $removed = $this->removeSkuFromZeroSoldCoupons($token, $apiSku, $itemId, $val, $promoId);
                if ($removed['success']) {
                    $this->persistZeroSold($dv, $val, '', 0, '', false);
                }
                $results[] = [
                    'sku' => $sku,
                    'success' => $removed['success'],
                    'on' => false,
                    'coupon_code' => null,
                    'message' => $removed['message'],
                ];

                continue;
            }

            if ($campaignDetail === null) {
                if ($createFailed !== null) {
                    $results[] = ['sku' => $sku, 'success' => false, 'on' => false, 'message' => $createFailed];

                    continue;
                }
                $imageUrl = $this->resolvePromotionImageUrl($itemId);
                if ($imageUrl === '') {
                    $results[] = ['sku' => $sku, 'success' => false, 'on' => false, 'message' => 'listing image required'];

                    continue;
                }
                $created = $this->createZeroSoldCampaign($token, $apiSku, $itemId, $pctInt, $imageUrl);
                if (empty($created['success'])) {
                    $createFailedMsg = (string) ($created['message'] ?? 'Could not create coupon');
                    $results[] = ['sku' => $sku, 'success' => false, 'on' => false, 'message' => $createFailedMsg];
                    // One ended listing is invalid. Keep trying the next SKU.
                    if (! str_contains(strtolower($createFailedMsg), 'listing id is invalid')) {
                        $createFailed = $createFailedMsg;
                    }

                    continue;
                }
                $promoId = (string) ($created['promotion_id'] ?? '');
                $campaignDetail = $promoId !== '' ? $this->getItemPromotion($token, $promoId) : null;
                if ($campaignDetail === null) {
                    $createFailed = 'Coupon created but campaign could not be read';
                    $results[] = ['sku' => $sku, 'success' => false, 'on' => false, 'message' => $createFailed];

                    continue;
                }
                $activeCode = $this->promotionCouponCode($campaignDetail) ?: (string) ($created['coupon_code'] ?? $code);
                $createdNow = true; // this SKU started the campaign: it is a new enrolment, not an "already on"
            }

            $storedPromo = trim((string) ($val['PEF_ZERO_SOLD_COUPON_PROMO_ID'] ?? ''));
            if ($storedPromo !== '' && $storedPromo !== $promoId) {
                $this->removeSkuFromZeroSoldCoupons($token, $apiSku, $itemId, $val, $storedPromo);
                $val = is_array($dv->value) ? $dv->value : $val;
            }

            if ($this->couponContainsSku($campaignDetail, $apiSku, $itemId)) {
                // A campaign paused after its last SKU left still lists that SKU. Resume it, or the SKU would be
                // saved as "on the coupon" while eBay gives no discount.
                $resumed = false;
                if (strtoupper((string) ($campaignDetail['promotionStatus'] ?? '')) === 'PAUSED') {
                    $this->resumeCoupon($token, $promoId);
                    $campaignDetail = $this->getItemPromotion($token, $promoId) ?? $campaignDetail;
                    $this->zsLog('info', 'campaign_resumed', ['promotion_id' => $promoId, 'sku' => $sku]);
                    $resumed = true;
                }
                $this->persistZeroSold($dv, $val, $promoId, $pctInt, $activeCode, true);
                $how = $createdNow ? 'new campaign' : ($resumed ? 'campaign resumed' : 'already on campaign');
                $this->zsLog('info', 'enrolled', ['sku' => $sku, 'item_id' => $itemId, 'promotion_id' => $promoId, 'coupon_code' => $activeCode, 'how' => $how]);
                $results[] = [
                    'sku' => $sku,
                    'success' => true,
                    'on' => true,
                    'coupon_code' => $activeCode,
                    'message' => $createdNow || $resumed ? 'added to '.$activeCode.' ('.$how.')' : 'already on '.$activeCode,
                ];
                $createdNow = false;

                continue;
            }

            $imageUrl = $this->resolvePromotionImageUrl($itemId);
            $before = $this->couponMembers($campaignDetail);
            $added = $this->addSkuToCodedCoupon($token, $promoId, $apiSku, $itemId, $imageUrl);
            if (empty($added['success'])) {
                $this->zsLog('error', 'enroll_failed', ['sku' => $sku, 'item_id' => $itemId, 'promotion_id' => $promoId, 'message' => (string) ($added['message'] ?? 'add failed')]);
                $results[] = [
                    'sku' => $sku,
                    'success' => false,
                    'on' => false,
                    'message' => (string) ($added['message'] ?? 'add failed'),
                ];

                continue;
            }

            // Re-read the campaign and check it: the SKU must be on it and every listing that was there before must
            // still be there. An unverified add is reported as failed (the next run sees "already on" and saves it).
            $reread = $this->getItemPromotion($token, $promoId);
            $problem = $this->verifyEnrolment($reread, $before, $apiSku, $itemId);
            if ($problem !== null) {
                $this->zsLog('error', 'enrol_unverified', ['sku' => $sku, 'item_id' => $itemId, 'promotion_id' => $promoId, 'problem' => $problem]);
                $results[] = ['sku' => $sku, 'success' => false, 'on' => false, 'message' => $problem];

                continue;
            }
            $campaignDetail = $reread;
            $this->persistZeroSold($dv, $val, $promoId, $pctInt, $activeCode, true);
            $this->zsLog('info', 'enrolled', [
                'sku' => $sku,
                'item_id' => $itemId,
                'promotion_id' => $promoId,
                'coupon_code' => $activeCode,
                'listings_before' => count($before),
                'listings_after' => count($this->couponMembers($campaignDetail)),
                'others_kept' => count($before),
            ]);
            $results[] = [
                'sku' => $sku,
                'success' => true,
                'on' => true,
                'coupon_code' => $activeCode,
                'message' => 'added to '.$activeCode,
            ];
        }

        $failed = count(array_filter($results, static fn ($r) => empty($r['success'])));
        $this->forgetLiveCouponCache();

        return [
            'success' => $failed === 0,
            'coupon_code' => $activeCode,
            'promotion_id' => $promoId !== '' ? $promoId : null,
            'results' => $results,
        ];
    }

    /**
     * Create the 0-sold campaign for a percent. eBay reserves a coupon code for good, even after the campaign ENDED
     * (error 345145). So when SAVE05OFF is taken by an ended campaign the campaign is created with the next free
     * renewal code (SAVE05OFF2, SAVE05OFF3, ...). A code is only ever created, never re-used or edited, so no other
     * campaign (live or ended) is touched.
     *
     * @return array{success:bool,message:string,promotion_id:?string,coupon_code?:string}
     */
    private function createZeroSoldCampaign(string $token, string $sku, string $itemId, int $pctInt, string $imageUrl): array
    {
        // Start at the newest generation used before, so the codes that eBay already refused are not tried again.
        $genKey = 'ebay-zero-sold-code-gen:'.$this->channelKey().':'.$pctInt;
        $gen = max(1, (int) Cache::get($genKey, 1));
        $last = ['success' => false, 'message' => 'Could not create coupon', 'promotion_id' => null];

        for ($tries = 0; $tries < self::ZERO_SOLD_MAX_CODE_GENERATIONS && $gen <= 99; $tries++, $gen++) {
            $code = EbayDilCoupon::zeroSoldCode($pctInt, $gen);
            $created = $this->createCodedCoupon(
                $token,
                $sku,
                $itemId,
                $pctInt,
                $imageUrl,
                $code,
                $this->zeroSoldCampaignName($pctInt, $code)
            );
            if (! empty($created['success'])) {
                Cache::forever($genKey, $gen);
                $this->zsLog('info', 'campaign_created', [
                    'coupon_code' => $code,
                    'generation' => $gen,
                    'promotion_id' => $created['promotion_id'] ?? null,
                    'first_sku' => $sku,
                    'percent' => $pctInt,
                ]);

                return $created + ['coupon_code' => $code];
            }
            $last = $created;
            if (empty($created['code_taken'])) {
                break;
            }
            // Taken: by an ENDED campaign (reserved for good) or by a live one created a moment ago.
            $found = $this->findLiveZeroSoldCouponForPercent($token, $pctInt);
            if ($found !== null) {
                return [
                    'success' => true,
                    'message' => 'live campaign found',
                    'promotion_id' => $found['promotion_id'],
                    'coupon_code' => $this->promotionCouponCode($found['detail']),
                ];
            }
            $this->zsLog('warning', 'code_reserved_by_ended_campaign', ['coupon_code' => $code, 'generation' => $gen, 'next' => EbayDilCoupon::zeroSoldCode($pctInt, $gen + 1)]);
        }

        $this->zsLog('error', 'campaign_create_failed', ['percent' => $pctInt, 'message' => (string) ($last['message'] ?? '')]);

        return $last;
    }

    /**
     * The live (RUNNING / SCHEDULED / PAUSED) 0-sold campaign of a percent, whatever generation its code is.
     * Other campaigns (SAVE05PCT, CORE5SAVE09, ...) never match.
     *
     * @return array{promotion_id:string,detail:array<string,mixed>}|null
     */
    private function findLiveZeroSoldCouponForPercent(string $token, int $pctInt): ?array
    {
        $fallback = null;
        foreach ($this->listCodedCouponIds($token) as $promoId) {
            $detail = $this->getItemPromotion($token, $promoId);
            if ($detail === null) {
                continue;
            }
            $status = strtoupper((string) ($detail['promotionStatus'] ?? ''));
            if (! in_array($status, ['RUNNING', 'SCHEDULED', 'PAUSED'], true)) {
                continue;
            }
            if (EbayDilCoupon::zeroSoldCodePercent($this->promotionCouponCode($detail)) !== $pctInt) {
                continue;
            }
            $hit = ['promotion_id' => $promoId, 'detail' => $detail];
            if ($status === 'RUNNING') {
                return $hit;
            }
            $fallback ??= $hit;
        }

        return $fallback;
    }

    /**
     * Who is on a coupon: listing ids ("L:123") and SKU references ("S:ABC"), so a removal can be checked.
     *
     * @param  array<string, mixed>  $detail
     * @return array<string, true>
     */
    private function couponMembers(array $detail): array
    {
        $crit = $detail['inventoryCriterion']
            ?? $detail['selectedInventoryDiscounts'][0]['inventoryCriterion']
            ?? [];
        $out = [];
        if (! is_array($crit)) {
            return $out;
        }
        foreach (is_array($crit['listingIds'] ?? null) ? $crit['listingIds'] : [] as $lid) {
            $lid = $this->couponListingId((string) $lid);
            if ($lid !== '') {
                $out['L:'.$lid] = true;
            }
        }
        foreach (is_array($crit['inventoryItems'] ?? null) ? $crit['inventoryItems'] : [] as $it) {
            $ref = is_array($it) ? strtoupper(trim((string) ($it['inventoryReferenceId'] ?? ''))) : '';
            if ($ref !== '') {
                $out['S:'.$ref] = true;
            }
        }

        return $out;
    }

    /**
     * Campaign display name (stable per %) so we can recognize our campaigns.
     */
    public function campaignNameForPercent(int $percent): string
    {
        return 'PEF CPN '.$percent.'%';
    }

    /**
     * @param  array<string, mixed>  $val
     * @return array{success:bool,message:string,promotion_id:?string,paused?:bool}
     */
    private function removeSkuFromCodedCoupons(
        string $token,
        string $sku,
        string $itemId,
        Model $dv,
        array $val,
        string $storedPromoId,
        ?int $keepPercent = null,
        bool $persist = true
    ): array {
        $candidates = $this->listCodedCouponIds($token);
        if ($storedPromoId !== '' && ! in_array($storedPromoId, $candidates, true)) {
            array_unshift($candidates, $storedPromoId);
        }

        $removedFrom = [];
        $errors = [];
        $foundOn = 0;

        foreach ($candidates as $promoId) {
            $detail = $this->getItemPromotion($token, $promoId);
            if ($detail === null) {
                continue;
            }
            $type = strtoupper((string) ($detail['promotionType'] ?? ''));
            $hasCouponCfg = isset($detail['couponConfiguration']) || isset($detail['coupon_configuration']);
            if ($type !== 'CODED_COUPON' && ! $hasCouponCfg) {
                continue;
            }
            $status = (string) ($detail['promotionStatus'] ?? '');
            if (! in_array($status, ['RUNNING', 'SCHEDULED', 'PAUSED', 'DRAFT'], true)) {
                continue;
            }
            if (! $this->couponContainsSku($detail, $sku, $itemId)) {
                continue;
            }
            $pct = $this->couponPercent($detail);
            if ($keepPercent !== null && $pct === $keepPercent) {
                continue;
            }

            $foundOn++;
            $rm = $this->removeSkuFromCodedCoupon($token, $promoId, $sku, $itemId, $detail);
            if ($rm['success']) {
                $removedFrom[] = $promoId;
            } else {
                $errors[] = $rm['message'];
            }
        }

        if ($errors !== []) {
            return [
                'success' => false,
                'message' => implode(' | ', array_values(array_unique($errors))),
                'promotion_id' => $storedPromoId ?: null,
            ];
        }

        if ($persist) {
            $this->persistDv($dv, $val, '', 0, '');
        }

        if (! $persist) {
            return ['success' => true, 'message' => 'pre-remove done', 'promotion_id' => null];
        }

        return [
            'success' => true,
            'message' => $foundOn === 0
                ? 'SKU not on any active '.$this->label.' coded coupon'
                : 'SKU removed from '.$this->label.' coded coupon'.($foundOn > 1 ? 's' : ''),
            'promotion_id' => $removedFrom[0] ?? null,
            'paused' => true,
        ];
    }

    /**
     * @return array{promotion_id:string,coupon_code:string,already_has_sku:bool}|null
     */
    private function findCodedCouponForPercent(string $token, int $pctInt, string $sku, string $itemId): ?array
    {
        $ids = $this->listCodedCouponIds($token);
        $matchRunning = null;
        $matchOther = null;
        $matchWithSku = null;
        $wantName = strtoupper($this->campaignNameForPercent($pctInt));

        foreach ($ids as $promoId) {
            $detail = $this->getItemPromotion($token, $promoId);
            if ($detail === null) {
                continue;
            }
            $status = (string) ($detail['promotionStatus'] ?? '');
            if (! in_array($status, ['RUNNING', 'SCHEDULED', 'PAUSED'], true)) {
                continue;
            }
            if ($this->couponPercent($detail) !== $pctInt) {
                continue;
            }

            // Prefer our PEF CPN {n}% campaigns when multiple exist at same %
            $name = strtoupper(trim((string) ($detail['name'] ?? '')));
            $isOurs = $name === $wantName || str_starts_with($name, 'PEF CPN '.$pctInt);

            $code = trim((string) ($detail['couponConfiguration']['couponCode']
                ?? $detail['couponConfiguration']['coupon_code']
                ?? ''));
            if ($code === '') {
                $code = $this->couponCodeForPercent($pctInt);
            }
            $wantCode = strtoupper($this->couponCodeForPercent($pctInt));
            $isOurs = $isOurs || strtoupper($code) === $wantCode;

            $has = $this->couponContainsSku($detail, $sku, $itemId);
            $entry = [
                'promotion_id' => $promoId,
                'coupon_code' => $code,
                'already_has_sku' => $has,
            ];

            if ($has) {
                $matchWithSku = $entry;
                break;
            }
            if ($isOurs && $status === 'RUNNING') {
                $matchRunning ??= $entry;
            } elseif ($isOurs) {
                $matchOther ??= $entry;
            } elseif ($status === 'RUNNING') {
                $matchRunning ??= $entry;
            } else {
                $matchOther ??= $entry;
            }
        }

        return $matchWithSku ?? $matchRunning ?? $matchOther;
    }

    /**
     * @return list<string>
     */
    private function listCodedCouponIds(string $token): array
    {
        $ids = [];
        $offset = 0;
        $limit = 50;

        for ($page = 0; $page < 20; $page++) {
            $resp = $this->http($token)->get('https://api.ebay.com/sell/marketing/v1/promotion', [
                'marketplace_id' => self::MARKETPLACE,
                'promotion_type' => 'CODED_COUPON',
                'limit' => $limit,
                'offset' => $offset,
            ]);
            if (! $resp->successful()) {
                Log::warning('eBay1 coded coupon list failed', [
                    'status' => $resp->status(),
                    'body' => mb_substr($resp->body(), 0, 400),
                ]);
                break;
            }
            $json = $resp->json();
            $promos = is_array($json) ? ($json['promotions'] ?? []) : [];
            if (! is_array($promos) || $promos === []) {
                break;
            }
            foreach ($promos as $p) {
                if (! is_array($p)) {
                    continue;
                }
                $status = (string) ($p['promotionStatus'] ?? '');
                if (! in_array($status, ['RUNNING', 'SCHEDULED', 'PAUSED', 'DRAFT'], true)) {
                    continue;
                }
                $id = trim((string) ($p['promotionId'] ?? ''));
                if ($id !== '') {
                    $ids[] = $id;
                }
            }
            $total = (int) ($json['total'] ?? count($ids));
            $offset += $limit;
            if ($offset >= $total) {
                break;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getItemPromotion(string $token, string $promoId): ?array
    {
        $resp = $this->http($token)
            ->get('https://api.ebay.com/sell/marketing/v1/item_promotion/'.rawurlencode($this->couponApiId($promoId)));
        $this->lastPromotionStatus = $resp->status();
        if (! $resp->successful()) {
            return null;
        }
        $json = $resp->json();

        return is_array($json) ? $json : null;
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    private function couponPercent(array $detail): ?int
    {
        $rule = $detail['discountRules'][0]['discountBenefit']
            ?? $detail['selectedInventoryDiscounts'][0]['discountBenefit']
            ?? null;
        if (! is_array($rule)) {
            return null;
        }
        $raw = $rule['percentageOffOrder'] ?? $rule['percentageOffItem'] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }

        return (int) round((float) $raw);
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    private function couponContainsSku(array $detail, string $sku, string $itemId = ''): bool
    {
        $want = strtoupper(trim($sku));
        $crit = $detail['inventoryCriterion']
            ?? $detail['selectedInventoryDiscounts'][0]['inventoryCriterion']
            ?? [];
        if (! is_array($crit)) {
            return false;
        }
        $items = $crit['inventoryItems'] ?? [];
        if (is_array($items)) {
            foreach ($items as $it) {
                if (! is_array($it)) {
                    continue;
                }
                $id = strtoupper(trim((string) ($it['inventoryReferenceId'] ?? '')));
                if ($id !== '' && $id === $want) {
                    return true;
                }
            }
        }
        if ($itemId !== '') {
            $wantListing = $this->couponListingId($itemId);
            $listingIds = $crit['listingIds'] ?? [];
            if (is_array($listingIds) && $wantListing !== '') {
                foreach ($listingIds as $lid) {
                    if ($this->couponListingId((string) $lid) === $wantListing) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @return array{success:bool,message:string,promotion_id:?string,coupon_code?:string}
     */
    private function createCodedCoupon(
        string $token,
        string $sku,
        string $itemId,
        int $pctInt,
        string $imageUrl,
        ?string $codeOverride = null,
        ?string $campaignName = null
    ): array {
        $code = ($codeOverride !== null && $codeOverride !== '')
            ? $codeOverride
            : $this->couponCodeForPercent($pctInt);
        $lastMsg = 'unknown';
        $listingId = $this->couponListingId($itemId);
        $maxAttempts = ($codeOverride !== null && $codeOverride !== '') ? 1 : 4;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $tryCode = $attempt === 1
                ? $code
                : $this->couponCodeWithSuffix($pctInt);

            foreach ([false, true] as $withMaxDiscount) {
                $payload = $this->codedCouponPayload(
                    $sku,
                    $itemId,
                    $pctInt,
                    $imageUrl,
                    $tryCode,
                    inventoryItems: $listingId === '' ? [['inventoryReferenceId' => $sku]] : null,
                    listingIds: $listingId !== '' ? [$listingId] : null,
                    startDate: null,
                    endDate: null,
                    existingDetail: null,
                    includeMaxDiscount: $withMaxDiscount,
                    campaignName: $campaignName
                );

                $resp = $this->http($token)
                    ->post('https://api.ebay.com/sell/marketing/v1/item_promotion', $payload);

                if ($resp->successful() || $resp->status() === 201) {
                    $promoId = $this->extractPromotionId($resp);
                    if ($promoId === '') {
                        return [
                            'success' => false,
                            'message' => 'Create ok but promotion id missing',
                            'promotion_id' => null,
                        ];
                    }

                    return [
                        'success' => true,
                        'message' => 'created',
                        'promotion_id' => $promoId,
                        'coupon_code' => $tryCode,
                    ];
                }

                $lastMsg = $this->ebayErrorMessage($resp);

                // 345145 means this code already exists. Its message also mentions
                // maxDiscountAmount, so that check must not swallow it.
                if ($this->isCouponCodeTakenError($resp)) {
                    if ($codeOverride !== null && $codeOverride !== '') {
                        return [
                            'success' => false,
                            'message' => 'Coupon code '.$tryCode.' is already in use',
                            'promotion_id' => null,
                            'code_taken' => true,
                        ];
                    }
                    $attached = $this->attachSkuToExistingCodedCoupon(
                        $token,
                        $pctInt,
                        $sku,
                        $itemId,
                        $imageUrl
                    );
                    if ($attached !== null) {
                        return $attached;
                    }
                    break;
                }

                if (! $withMaxDiscount && $this->isMaxDiscountRequiredError($resp)) {
                    continue;
                }
                if ($withMaxDiscount && $this->isMaxDiscountForbiddenError($resp)) {
                    continue;
                }

                Log::error('eBay1 coded coupon create failed', [
                    'sku' => $sku,
                    'percent' => $pctInt,
                    'code' => $tryCode,
                    'status' => $resp->status(),
                    'body' => mb_substr($resp->body(), 0, 500),
                ]);

                return [
                    'success' => false,
                    'message' => 'Create failed: '.$lastMsg,
                    'promotion_id' => null,
                ];
            }
        }

        return [
            'success' => false,
            'message' => 'Create failed after code retries: '.$lastMsg,
            'promotion_id' => null,
        ];
    }

    /**
     * @return array{success:bool,message:string,promotion_id:?string,coupon_code?:string}|null
     */
    private function attachSkuToExistingCodedCoupon(
        string $token,
        int $pctInt,
        string $sku,
        string $itemId,
        string $imageUrl
    ): ?array {
        $existing = $this->findCodedCouponForPercent($token, $pctInt, $sku, $itemId);
        if ($existing === null) {
            return null;
        }
        $promoId = (string) $existing['promotion_id'];
        $code = (string) ($existing['coupon_code'] ?? $this->couponCodeForPercent($pctInt));
        if (! empty($existing['already_has_sku'])) {
            return [
                'success' => true,
                'message' => 'SKU already on public '.$pctInt.'% coupon ('.$code.')',
                'promotion_id' => $promoId,
                'coupon_code' => $code,
            ];
        }
        $added = $this->addSkuToCodedCoupon($token, $promoId, $sku, $itemId, $imageUrl);
        if (! $added['success']) {
            return [
                'success' => false,
                'message' => $added['message'],
                'promotion_id' => $promoId,
                'coupon_code' => $code,
            ];
        }

        return [
            'success' => true,
            'message' => 'SKU added to existing public '.$pctInt.'% coupon ('.$code.')',
            'promotion_id' => $promoId,
            'coupon_code' => $code,
        ];
    }

    private function couponCodeWithSuffix(int $percent): string
    {
        $base = 'SAVE'.str_pad((string) max(1, min(99, $percent)), 2, '0', STR_PAD_LEFT);
        $suffix = strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

        // Keep 8–15 chars: SAVE05 + 5 = 10
        return substr($base.$suffix, 0, 15);
    }

    /**
     * @return array{success:bool,message:string}
     */
    private function addSkuToCodedCoupon(
        string $token,
        string $promoId,
        string $sku,
        string $itemId,
        string $imageUrl
    ): array {
        $detail = $this->getItemPromotion($token, $promoId);
        if ($detail === null) {
            return ['success' => false, 'message' => 'Coupon campaign not found: '.$promoId];
        }
        if ($this->couponContainsSku($detail, $sku, $itemId)) {
            return ['success' => true, 'message' => 'already present'];
        }

        $pct = $this->couponPercent($detail);
        if ($pct === null) {
            return ['success' => false, 'message' => 'Campaign has no discount %'];
        }

        $crit = is_array($detail['inventoryCriterion'] ?? null) ? $detail['inventoryCriterion'] : [];
        $listingIds = $crit['listingIds'] ?? null;
        $usesListingIds = is_array($listingIds) && $listingIds !== [];
        $listingId = $this->couponListingId($itemId);

        if ($usesListingIds) {
            if ($listingId === '') {
                return ['success' => false, 'message' => 'Listing id required to add SKU'];
            }
            $listingIds[] = $listingId;
            $items = null;
            $listings = array_values(array_unique(array_filter(array_map(
                fn ($lid) => $this->couponListingId((string) $lid),
                $listingIds
            ))));
        } else {
            $items = $crit['inventoryItems'] ?? [];
            if (! is_array($items)) {
                $items = [];
            }
            $items[] = ['inventoryReferenceId' => $sku];
            $listings = null;
        }

        $code = trim((string) ($detail['couponConfiguration']['couponCode']
            ?? $detail['couponConfiguration']['coupon_code']
            ?? $this->couponCodeForPercent($pct)));

        $img = trim((string) ($detail['promotionImageUrl'] ?? ''));
        if ($img === '' || ! filter_var($img, FILTER_VALIDATE_URL)) {
            $img = $imageUrl;
        }

        $payload = $this->codedCouponPayload(
            $sku,
            $itemId,
            $pct,
            $img,
            $code,
            inventoryItems: $items,
            listingIds: $listings,
            startDate: (string) ($detail['startDate'] ?? ''),
            endDate: (string) ($detail['endDate'] ?? ''),
            existingDetail: $detail
        );

        $wasRunning = strtoupper(trim((string) ($detail['promotionStatus'] ?? ''))) === 'RUNNING';
        $wasPaused = strtoupper(trim((string) ($detail['promotionStatus'] ?? ''))) === 'PAUSED';
        $resp = $this->putCodedCouponWithDiscountRetry($token, $promoId, $payload);

        if ($resp->successful() || $resp->status() === 204) {
            if ($wasPaused) {
                $this->resumeCoupon($token, $promoId);
            }

            return ['success' => true, 'message' => 'add SKU ok'];
        }

        // RUNNING Hub coupons often require pause → update inventory → resume.
        if ($wasRunning) {
            $this->pauseCoupon($token, $promoId);
            $pausedDetail = $this->getItemPromotion($token, $promoId) ?? $detail;
            $payload = $this->codedCouponPayload(
                $sku,
                $itemId,
                $pct,
                $img,
                $code,
                inventoryItems: $items,
                listingIds: $listings,
                startDate: (string) ($pausedDetail['startDate'] ?? $detail['startDate'] ?? ''),
                endDate: (string) ($pausedDetail['endDate'] ?? $detail['endDate'] ?? ''),
                existingDetail: $pausedDetail
            );
            $resp = $this->putCodedCouponWithDiscountRetry($token, $promoId, $payload);
            if ($resp->successful() || $resp->status() === 204) {
                $this->resumeCoupon($token, $promoId);

                return ['success' => true, 'message' => 'add SKU ok'];
            }
            $this->resumeCoupon($token, $promoId);
        }

        // Child variation SKU on an inventoryItems campaign → convert to listing ids and retry.
        if ($listings === null && $listingId !== '' && $this->isVariationSkuCouponError($resp)) {
            $fromItems = $this->listingIdsFromCouponInventory($crit);
            $listings = array_values(array_unique(array_filter(array_merge($fromItems, [$listingId]))));
            $payload = $this->codedCouponPayload(
                $sku,
                $itemId,
                $pct,
                $img,
                $code,
                inventoryItems: null,
                listingIds: $listings,
                startDate: (string) ($detail['startDate'] ?? ''),
                endDate: (string) ($detail['endDate'] ?? ''),
                existingDetail: $detail
            );
            if ($wasRunning) {
                $this->pauseCoupon($token, $promoId);
            }
            $retry = $this->putCodedCouponWithDiscountRetry($token, $promoId, $payload);
            if ($retry->successful() || $retry->status() === 204) {
                if ($wasRunning || $wasPaused) {
                    $this->resumeCoupon($token, $promoId);
                }

                return ['success' => true, 'message' => 'add SKU ok'];
            }
            if ($wasRunning) {
                $this->resumeCoupon($token, $promoId);
            }
            $resp = $retry;
        }

        Log::error('eBay1 coded coupon add SKU failed', [
            'promotion_id' => $promoId,
            'sku' => $sku,
            'status' => $resp->status(),
            'body' => mb_substr($resp->body(), 0, 500),
            'payload_keys' => array_keys($payload),
            'coupon_code' => $payload['couponConfiguration']['couponCode'] ?? null,
        ]);

        return ['success' => false, 'message' => 'Add SKU failed: '.$this->ebayErrorMessage($resp)];
    }

    /**
     * @param  array<string, mixed>  $detail
     * @return array{success:bool,message:string}
     */
    private function removeSkuFromCodedCoupon(
        string $token,
        string $promoId,
        string $sku,
        string $itemId,
        array $detail
    ): array {
        $pct = $this->couponPercent($detail) ?? 0;
        $crit = is_array($detail['inventoryCriterion'] ?? null) ? $detail['inventoryCriterion'] : [];
        $listingIds = $crit['listingIds'] ?? null;
        $usesListingIds = is_array($listingIds) && $listingIds !== [];

        if ($usesListingIds) {
            $wantListing = $this->couponListingId($itemId);
            $keptListings = [];
            foreach ($listingIds as $lid) {
                $lid = $this->couponListingId((string) $lid);
                if ($lid === '' || ($wantListing !== '' && $lid === $wantListing)) {
                    continue;
                }
                $keptListings[] = $lid;
            }
            $keptItems = null;
            $isEmpty = $keptListings === [];
        } else {
            $items = $crit['inventoryItems'] ?? [];
            if (! is_array($items)) {
                $items = [];
            }
            $want = strtoupper(trim($sku));
            $keptItems = [];
            foreach ($items as $it) {
                if (! is_array($it)) {
                    continue;
                }
                $id = strtoupper(trim((string) ($it['inventoryReferenceId'] ?? '')));
                if ($id !== '' && $id === $want) {
                    continue;
                }
                $keptItems[] = $it;
            }
            $keptListings = null;
            $isEmpty = $keptItems === [];
        }

        // Last SKU → pause campaign (keep campaign for future SKUs at this %)
        if ($isEmpty) {
            $url = 'https://api.ebay.com/sell/marketing/v1/promotion/'.rawurlencode($promoId).'/pause';
            $resp = $this->http($token)->post($url);
            if ($resp->successful() || in_array($resp->status(), [204, 400, 409], true)) {
                return ['success' => true, 'message' => 'SKU removed; empty campaign paused'];
            }

            return ['success' => false, 'message' => 'Pause empty campaign failed: '.$this->ebayErrorMessage($resp)];
        }

        $code = trim((string) ($detail['couponConfiguration']['couponCode']
            ?? $detail['couponConfiguration']['coupon_code']
            ?? $this->couponCodeForPercent($pct)));
        $img = trim((string) ($detail['promotionImageUrl'] ?? ''));

        $imgForPut = $img !== '' ? $img : 'https://i.ebayimg.com/images/g/placeholder/s-l1600.jpg';
        $payload = $this->codedCouponPayload(
            $sku,
            $itemId,
            $pct,
            $imgForPut,
            $code,
            inventoryItems: $keptItems,
            listingIds: $keptListings,
            startDate: (string) ($detail['startDate'] ?? ''),
            endDate: (string) ($detail['endDate'] ?? ''),
            existingDetail: $detail
        );

        $wasRunning = strtoupper(trim((string) ($detail['promotionStatus'] ?? ''))) === 'RUNNING';
        $resp = $this->putCodedCouponWithDiscountRetry($token, $promoId, $payload);

        if ($resp->successful() || $resp->status() === 204) {
            return ['success' => true, 'message' => 'remove SKU ok'];
        }

        // RUNNING Hub coupons often require pause → update inventory → resume.
        if ($wasRunning) {
            $this->pauseCoupon($token, $promoId);
            $pausedDetail = $this->getItemPromotion($token, $promoId) ?? $detail;
            $payload = $this->codedCouponPayload(
                $sku,
                $itemId,
                $pct,
                $imgForPut,
                $code,
                inventoryItems: $keptItems,
                listingIds: $keptListings,
                startDate: (string) ($pausedDetail['startDate'] ?? $detail['startDate'] ?? ''),
                endDate: (string) ($pausedDetail['endDate'] ?? $detail['endDate'] ?? ''),
                existingDetail: $pausedDetail
            );
            $resp = $this->putCodedCouponWithDiscountRetry($token, $promoId, $payload);
            if ($resp->successful() || $resp->status() === 204) {
                $this->resumeCoupon($token, $promoId);

                return ['success' => true, 'message' => 'remove SKU ok'];
            }
            $this->resumeCoupon($token, $promoId);
        }

        Log::error('eBay1 coded coupon remove SKU failed', [
            'promotion_id' => $promoId,
            'sku' => $sku,
            'status' => $resp->status(),
            'body' => mb_substr($resp->body(), 0, 500),
        ]);

        return ['success' => false, 'message' => 'Remove SKU failed: '.$this->ebayErrorMessage($resp)];
    }

    /**
     * @param  list<array<string, mixed>>|null  $inventoryItems
     * @param  list<string>|null  $listingIds
     * @param  array<string, mixed>|null  $existingDetail
     * @return array<string, mixed>
     */
    private function codedCouponPayload(
        string $sku,
        string $itemId,
        int $pctInt,
        string $imageUrl,
        string $couponCode,
        ?array $inventoryItems = null,
        ?array $listingIds = null,
        ?string $startDate = null,
        ?string $endDate = null,
        ?array $existingDetail = null,
        bool $includeMaxDiscount = true,
        ?string $campaignName = null
    ): array {
        $start = ($startDate !== null && $startDate !== '')
            ? $startDate
            : now('UTC')->addSeconds(30)->format('Y-m-d\TH:i:s.000\Z');
        $end = ($endDate !== null && $endDate !== '')
            ? $endDate
            : now('UTC')->addDays(self::DURATION_DAYS)->format('Y-m-d\TH:i:s.000\Z');

        $criterion = [
            'inventoryCriterionType' => 'INVENTORY_BY_VALUE',
        ];
        if ($listingIds !== null) {
            $criterion['listingIds'] = array_values($listingIds);
        } else {
            $criterion['inventoryItems'] = array_values($inventoryItems ?? [
                ['inventoryReferenceId' => $sku],
            ]);
        }

        if (is_array($existingDetail)) {
            return $this->liveCouponInventoryPayload(
                $existingDetail,
                $listingIds !== null ? null : ($inventoryItems ?? [['inventoryReferenceId' => $sku]]),
                $listingIds,
                $imageUrl
            );
        }

        $couponConfig = [
            'couponCode' => $couponCode,
            'couponType' => 'PUBLIC_SINGLE_SELLER_COUPON',
            'maxCouponRedemptionPerUser' => 1,
        ];
        $rule = [
            'discountSpecification' => ['minQuantity' => 1],
            'discountBenefit' => ['percentageOffOrder' => (string) $pctInt],
            'ruleOrder' => 1,
        ];
        if ($includeMaxDiscount) {
            $rule['maxDiscountAmount'] = ['currency' => 'USD', 'value' => '50'];
        }

        return [
            'name' => ($campaignName !== null && trim($campaignName) !== '')
                ? trim($campaignName)
                : $this->campaignNameForPercent($pctInt),
            'description' => $this->clipDescription($pctInt.'% off with code '.$couponCode),
            'marketplaceId' => self::MARKETPLACE,
            'startDate' => $start,
            'endDate' => $end,
            'promotionStatus' => 'SCHEDULED',
            'promotionType' => 'CODED_COUPON',
            'promotionImageUrl' => $imageUrl,
            'budget' => ['currency' => 'USD', 'value' => '500'],
            'couponConfiguration' => $couponConfig,
            'inventoryCriterion' => $criterion,
            'discountRules' => [$rule],
        ];
    }

    /**
     * RUNNING/PAUSED coupon PUTs may only change inventoryCriterion and endDate.
     * couponConfiguration must be echoed unchanged (couponCode is required; dropping
     * maxCouponRedemptionPerUser is treated as changing it to unlimited → 345142).
     *
     * @param  array<string, mixed>  $detail
     * @param  list<array<string, mixed>>|null  $inventoryItems
     * @param  list<string>|null  $listingIds
     * @return array<string, mixed>
     */
    private function liveCouponInventoryPayload(
        array $detail,
        ?array $inventoryItems,
        ?array $listingIds,
        string $imageUrl = ''
    ): array {
        $pct = $this->couponPercent($detail) ?? 0;
        $code = trim((string) ($detail['couponConfiguration']['couponCode']
            ?? $detail['couponConfiguration']['coupon_code']
            ?? $this->couponCodeForPercent($pct)));
        $existingRule = is_array($detail['discountRules'][0] ?? null) ? $detail['discountRules'][0] : [];
        $spec = is_array($existingRule['discountSpecification'] ?? null)
            ? $existingRule['discountSpecification']
            : ['minQuantity' => 1];
        $benefit = is_array($existingRule['discountBenefit'] ?? null)
            ? $existingRule['discountBenefit']
            : ['percentageOffOrder' => (string) $pct];

        $criterion = [
            'inventoryCriterionType' => 'INVENTORY_BY_VALUE',
        ];
        if ($listingIds !== null) {
            $criterion['listingIds'] = array_values($listingIds);
        } else {
            $criterion['inventoryItems'] = array_values($inventoryItems ?? []);
        }

        $rule = [
            'discountSpecification' => [
                'minQuantity' => $spec['minQuantity'] ?? $spec['min_quantity'] ?? 1,
            ],
            'discountBenefit' => [
                'percentageOffOrder' => (string) ($benefit['percentageOffOrder']
                    ?? $benefit['percentage_off_order']
                    ?? $pct),
            ],
            'ruleOrder' => $existingRule['ruleOrder'] ?? $existingRule['rule_order'] ?? 1,
        ];
        $discountId = trim((string) ($existingRule['discountId'] ?? $existingRule['discount_id'] ?? ''));
        if ($discountId !== '') {
            $rule['discountId'] = $discountId;
        }
        $maxDisc = $existingRule['maxDiscountAmount']
            ?? $existingRule['max_discount_amount']
            ?? $benefit['maxDiscountAmount']
            ?? $benefit['max_discount_amount']
            ?? null;
        // Echo or default. Omitting it on this campaign returns "valid entry is required".
        $rule['maxDiscountAmount'] = $this->couponWholeDollarAmount(is_array($maxDisc) ? $maxDisc : null);

        $img = trim((string) ($detail['promotionImageUrl'] ?? $detail['promotion_image_url'] ?? ''));
        if ($img === '' || ! filter_var($img, FILTER_VALIDATE_URL)) {
            $img = $imageUrl;
        }

        $payload = [
            'name' => (string) ($detail['name'] ?? $this->campaignNameForPercent($pct)),
            'description' => $this->clipDescription(trim((string) ($detail['description'] ?? '')) !== ''
                ? (string) $detail['description']
                : $pct.'% off with code '.$code),
            'marketplaceId' => self::MARKETPLACE,
            'startDate' => (string) ($detail['startDate'] ?? $detail['start_date'] ?? ''),
            'endDate' => (string) ($detail['endDate'] ?? $detail['end_date'] ?? ''),
            'promotionStatus' => 'SCHEDULED',
            'promotionType' => 'CODED_COUPON',
            // Echo existing coupon config. Omitting couponCode → required error.
            // Omitting maxCouponRedemptionPerUser → eBay treats it as "unlimited" (345142).
            'couponConfiguration' => $this->couponConfigurationForUpdate($detail, $code),
            'inventoryCriterion' => $criterion,
            'discountRules' => [$rule],
        ];
        if ($img !== '' && filter_var($img, FILTER_VALIDATE_URL)) {
            $payload['promotionImageUrl'] = $img;
        }

        // eBay replaces the promotion with the PUT body. Omitting budget is treated
        // as lowering it → "The 'budget' value cannot be decreased."
        $payload['budget'] = $this->couponBudgetFromDetail($detail)
            ?? ['currency' => 'USD', 'value' => '500'];

        return $payload;
    }

    private function resolvePromotionImageUrl(string $itemId): string
    {
        try {
            $details = $this->ebay->getItem($itemId);
            $item = is_array($details) ? ($details['Item'] ?? null) : null;
            if (! is_array($item)) {
                return '';
            }
            $pic = $item['PictureDetails']['GalleryURL']
                ?? $item['PictureDetails']['PictureURL']
                ?? null;
            if (is_array($pic)) {
                $pic = $pic[0] ?? reset($pic);
            }
            $url = is_string($pic) ? trim($pic) : '';

            return $url !== '' && filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
        } catch (\Throwable $e) {
            Log::warning('eBay1 coupon image resolve failed', [
                'item_id' => $itemId,
                'error' => $e->getMessage(),
            ]);

            return '';
        }
    }

    private function couponListingId(string $itemId): string
    {
        $id = trim($itemId);
        if (preg_match('/^v1\\|([^|]+)/', $id, $m)) {
            return trim((string) $m[1]);
        }

        return $id;
    }

    /**
     * @param  array<string, mixed>  $crit
     * @return list<string>
     */
    private function listingIdsFromCouponInventory(array $crit): array
    {
        $ids = [];
        $items = $crit['inventoryItems'] ?? [];
        if (! is_array($items)) {
            return $ids;
        }
        foreach ($items as $it) {
            if (! is_array($it)) {
                continue;
            }
            $ref = trim((string) ($it['inventoryReferenceId'] ?? ''));
            if ($ref === '') {
                continue;
            }
            $metric = $this->findMetric($ref);
            $lid = $metric?->item_id ? $this->couponListingId((string) $metric->item_id) : '';
            if ($lid !== '') {
                $ids[] = $lid;
            }
        }

        return $ids;
    }

    /**
     * Promotion ids of coded coupons that are still live on this eBay account
     * (RUNNING / SCHEDULED / PAUSED). Ended and expired coupons are left out.
     * Returns null when eBay could not be read, so callers never treat a failed call as "no coupons".
     * Cached for 5 minutes; the cache is cleared whenever this service changes a coupon.
     *
     * @return array<string, true>|null keyed by the numeric promotion id
     */
    public function liveCouponPromotionIds(): ?array
    {
        $key = $this->liveCouponCacheKey();
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $token = $this->ebay->generateBearerToken();
        } catch (\Throwable $e) {
            return null;
        }
        if (! is_string($token) || $token === '') {
            return null;
        }

        $ids = [];
        $offset = 0;
        $limit = 50;
        for ($page = 0; $page < 40; $page++) {
            try {
                $resp = $this->http($token)->get('https://api.ebay.com/sell/marketing/v1/promotion', [
                    'marketplace_id' => self::MARKETPLACE,
                    'promotion_type' => 'CODED_COUPON',
                    'limit' => $limit,
                    'offset' => $offset,
                ]);
            } catch (\Throwable $e) {
                return null;
            }
            if (! $resp->successful()) {
                return null;
            }
            $json = $resp->json();
            $promos = is_array($json) ? ($json['promotions'] ?? []) : [];
            if (! is_array($promos) || $promos === []) {
                break;
            }
            foreach ($promos as $p) {
                if (! is_array($p)) {
                    continue;
                }
                $status = strtoupper((string) ($p['promotionStatus'] ?? ''));
                if (! in_array($status, ['RUNNING', 'SCHEDULED', 'PAUSED'], true)) {
                    continue;
                }
                $id = strtok(trim((string) ($p['promotionId'] ?? '')), '@');
                if ($id !== false && $id !== '') {
                    $ids[$id] = true;
                }
            }
            $offset += $limit;
            if ($offset >= (int) ($json['total'] ?? 0)) {
                break;
            }
        }

        Cache::put($key, $ids, 300);

        return $ids;
    }

    public function forgetLiveCouponCache(): void
    {
        Cache::forget($this->liveCouponCacheKey());
        Cache::forget($this->runningCouponsCacheKey());
    }

    private function runningCouponsCacheKey(): string
    {
        return 'ebay-zs-running:'.$this->channelKey();
    }

    /**
     * The 0-sold coupons that are RUNNING on this eBay account right now, and the listings / SKUs on each.
     *
     * READ-ONLY: only GET calls to eBay. Only campaigns whose code is a 0-sold code (SAVE05OFF, SAVE05OFF2, ...) are
     * listed; the account's other coupons are not. A campaign that is paused, scheduled or ended is not "running".
     * Cached for 5 minutes (and cleared whenever this service changes a coupon). A failed read is never cached.
     *
     * @return array{ok:bool,message:?string,channel:string,campaigns:list<array{promotion_id:string,name:string,code:string,pct:?int,start:?string,end:?string,listings:int,skus:int,items:list<array{item_id:string,url:string,skus:list<string>}>}>,warnings:list<string>}
     */
    public function runningZeroSoldCoupons(bool $fresh = false): array
    {
        $key = $this->runningCouponsCacheKey();
        if (! $fresh) {
            $cached = Cache::get($key);
            if (is_array($cached)) {
                return $cached;
            }
        }
        $fail = fn (string $msg): array => ['ok' => false, 'message' => $msg, 'channel' => $this->channelKey(), 'campaigns' => [], 'warnings' => []];

        try {
            $token = $this->ebay->generateBearerToken();
        } catch (\Throwable $e) {
            return $fail('Could not get an eBay token: '.$e->getMessage());
        }
        if (! is_string($token) || $token === '') {
            return $fail('Could not get an eBay token.');
        }

        $running = [];
        $offset = 0;
        $limit = 200;
        for ($page = 0; $page < 20; $page++) {
            try {
                $resp = $this->http($token)->get('https://api.ebay.com/sell/marketing/v1/promotion', [
                    'marketplace_id' => self::MARKETPLACE,
                    'promotion_type' => 'CODED_COUPON',
                    'limit' => $limit,
                    'offset' => $offset,
                ]);
            } catch (\Throwable $e) {
                return $fail('eBay could not be read: '.$e->getMessage());
            }
            if (! $resp->successful()) {
                return $fail('eBay could not be read (HTTP '.$resp->status().').');
            }
            $json = $resp->json();
            $promos = is_array($json) ? ($json['promotions'] ?? []) : [];
            if (! is_array($promos) || $promos === []) {
                break;
            }
            foreach ($promos as $p) {
                if (is_array($p) && strtoupper((string) ($p['promotionStatus'] ?? '')) === 'RUNNING' && trim((string) ($p['promotionId'] ?? '')) !== '') {
                    $running[] = $p;
                }
            }
            $offset += $limit;
            if ($offset >= (int) ($json['total'] ?? 0)) {
                break;
            }
        }

        $warnings = [];
        $campaigns = [];
        $allItemIds = [];
        foreach ($running as $p) {
            $id = trim((string) $p['promotionId']);
            $detail = $this->getItemPromotion($token, $id);
            if ($detail === null) {
                $warnings[] = 'Could not read campaign '.$id.' (HTTP '.$this->lastPromotionStatus.').';

                continue;
            }
            $code = $this->promotionCouponCode($detail);
            if (! $this->isZeroSoldCouponCode($code)) {
                continue; // one of the account's other coupons
            }
            $crit = $detail['inventoryCriterion'] ?? $detail['selectedInventoryDiscounts'][0]['inventoryCriterion'] ?? [];
            $crit = is_array($crit) ? $crit : [];
            $itemIds = array_map('strval', is_array($crit['listingIds'] ?? null) ? $crit['listingIds'] : []);
            $itemIds = array_values(array_unique(array_merge($itemIds, $this->listingIdsFromCouponInventory($crit))));
            $allItemIds = array_merge($allItemIds, $itemIds);
            $campaigns[] = [
                'promotion_id' => $id,
                'name' => (string) ($p['name'] ?? $detail['name'] ?? ''),
                'code' => $code,
                'pct' => $this->couponPercent($detail),
                'start' => $p['startDate'] ?? $detail['startDate'] ?? null,
                'end' => $p['endDate'] ?? $detail['endDate'] ?? null,
                '_item_ids' => $itemIds,
            ];
        }

        $skuMap = $this->skusByItemId(array_values(array_unique($allItemIds)));
        foreach ($campaigns as &$c) {
            $items = [];
            $skuSeen = [];
            foreach ($c['_item_ids'] as $itemId) {
                $skus = $skuMap[$itemId] ?? [];
                foreach ($skus as $s) {
                    $skuSeen[$s] = true;
                }
                $items[] = ['item_id' => $itemId, 'url' => 'https://www.ebay.com/itm/'.$itemId, 'skus' => $skus];
            }
            usort($items, static fn (array $a, array $b): int => strcasecmp($a['skus'][0] ?? 'zzzz'.$a['item_id'], $b['skus'][0] ?? 'zzzz'.$b['item_id']));
            $c['items'] = $items;
            $c['listings'] = count($items);
            $c['skus'] = count($skuSeen);
            unset($c['_item_ids']);
        }
        unset($c);

        $out = ['ok' => true, 'message' => null, 'channel' => $this->channelKey(), 'campaigns' => $campaigns, 'warnings' => $warnings];
        if ($warnings === []) {
            Cache::put($key, $out, 300);
        }

        return $out;
    }

    /**
     * Live membership of this account's 0-sold campaigns, read fresh from eBay (GET only, never cached).
     * Used by the Coupon Automation to see what is REALLY on eBay: a listing that is on a RUNNING 0-sold campaign but
     * has no saved coupon code is an "orphan", and a saved coupon code whose listing is not on any RUNNING campaign
     * is a "ghost". Only campaigns whose code is a 0-sold code are listed; every other coupon (KCUBEXMAS26 ...) is
     * skipped. A campaign that cannot be read makes the whole answer ok=false: callers must then not act on it.
     *
     * @return array{ok:bool,message:?string,campaigns:list<array{promotion_id:string,code:string,pct:?int,status:string,item_ids:list<string>}>}
     */
    public function liveZeroSoldCampaigns(): array
    {
        $fail = static fn (string $msg): array => ['ok' => false, 'message' => $msg, 'campaigns' => []];
        try {
            $token = $this->ebay->generateBearerToken();
        } catch (\Throwable $e) {
            return $fail('eBay token: '.$e->getMessage());
        }
        if (! is_string($token) || $token === '') {
            return $fail('eBay token missing');
        }

        $campaigns = [];
        $offset = 0;
        $limit = 200;
        for ($page = 0; $page < 20; $page++) {
            try {
                $resp = $this->http($token)->get('https://api.ebay.com/sell/marketing/v1/promotion', [
                    'marketplace_id' => self::MARKETPLACE,
                    'promotion_type' => 'CODED_COUPON',
                    'limit' => $limit,
                    'offset' => $offset,
                ]);
            } catch (\Throwable $e) {
                return $fail('eBay campaigns could not be read: '.$e->getMessage());
            }
            if (! $resp->successful()) {
                return $fail('eBay campaigns could not be read (HTTP '.$resp->status().')');
            }
            $json = $resp->json();
            $promos = is_array($json) ? ($json['promotions'] ?? []) : [];
            if (! is_array($promos) || $promos === []) {
                break;
            }
            foreach ($promos as $p) {
                if (! is_array($p) || ! in_array(strtoupper((string) ($p['promotionStatus'] ?? '')), ['RUNNING', 'SCHEDULED', 'PAUSED'], true)) {
                    continue;
                }
                $id = trim((string) ($p['promotionId'] ?? ''));
                if ($id === '') {
                    continue;
                }
                $detail = $this->getItemPromotion($token, $id);
                if ($detail === null) {
                    return $fail('campaign '.$id.' could not be read (HTTP '.$this->lastPromotionStatus.')');
                }
                $code = $this->promotionCouponCode($detail);
                if (! $this->isZeroSoldCouponCode($code)) {
                    continue;
                }
                $crit = $detail['inventoryCriterion'] ?? $detail['selectedInventoryDiscounts'][0]['inventoryCriterion'] ?? [];
                $crit = is_array($crit) ? $crit : [];
                $itemIds = array_map('strval', is_array($crit['listingIds'] ?? null) ? $crit['listingIds'] : []);
                $campaigns[] = [
                    'promotion_id' => $id,
                    'code' => $code,
                    'pct' => $this->couponPercent($detail),
                    'status' => strtoupper((string) ($detail['promotionStatus'] ?? $p['promotionStatus'] ?? '')),
                    'item_ids' => array_values(array_unique(array_merge($itemIds, $this->listingIdsFromCouponInventory($crit)))),
                ];
            }
            $offset += $limit;
            if ($offset >= (int) ($json['total'] ?? 0)) {
                break;
            }
        }

        return ['ok' => true, 'message' => null, 'campaigns' => $campaigns];
    }

    /**
     * SKUs of each eBay listing, from this account's metrics table (several SKUs can share one listing).
     *
     * @param  list<string>  $itemIds
     * @return array<string, list<string>>
     */
    private function skusByItemId(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }
        $model = $this->isEbay3() ? Ebay3Metric::class : ($this->isEbay2() ? Ebay2Metric::class : EbayMetric::class);
        $map = [];
        foreach (array_chunk($itemIds, 500) as $chunk) {
            foreach ($model::query()->whereIn('item_id', $chunk)->get(['item_id', 'sku']) as $m) {
                $sku = trim((string) $m->sku);
                if ($sku !== '') {
                    $map[(string) $m->item_id][$sku] = true;
                }
            }
        }
        $out = [];
        foreach ($map as $itemId => $skus) {
            $list = array_keys($skus);
            sort($list, SORT_NATURAL | SORT_FLAG_CASE);
            $out[(string) $itemId] = $list;
        }

        return $out;
    }

    private function liveCouponCacheKey(): string
    {
        return 'ebay_live_coupon_ids:'.($this->isEbay3() ? 'ebay3' : ($this->isEbay2() ? 'ebay2' : 'ebay1'));
    }

    private function couponApiId(string $promoId): string
    {
        $id = trim($promoId);
        if ($id !== '' && ! str_contains($id, '@')) {
            return $id.'@'.self::MARKETPLACE;
        }

        return $id;
    }

    private function isMaxRedemptionForbiddenError(Response $resp): bool
    {
        $body = strtolower($this->ebayErrorMessage($resp).' '.$resp->body());

        return str_contains($body, 'maxcouponredemptionperuser');
    }

    private function isMaxDiscountRequiredError(Response $resp): bool
    {
        $body = strtolower($this->ebayErrorMessage($resp).' '.$resp->body());

        return str_contains($body, 'maxdiscountamount')
            && (str_contains($body, 'required') || str_contains($body, 'valid entry'));
    }

    private function isMaxDiscountForbiddenError(Response $resp): bool
    {
        $body = strtolower($this->ebayErrorMessage($resp).' '.$resp->body());

        return str_contains($body, 'maxdiscountamount')
            && (str_contains($body, 'can not be set')
                || str_contains($body, 'cannot be set')
                || str_contains($body, 'not valid')
                || str_contains($body, 'promotion type'));
    }

    private function isBudgetDecreaseError(Response $resp): bool
    {
        $body = strtolower($this->ebayErrorMessage($resp).' '.$resp->body());

        return str_contains($body, 'budget')
            && (str_contains($body, 'cannot be decreased')
                || str_contains($body, 'can not be decreased')
                || str_contains($body, "can't be decreased"));
    }

    private function isCouponCodeTakenError(Response $resp): bool
    {
        $json = $resp->json();
        $errors = is_array($json) ? ($json['errors'] ?? []) : [];
        if (is_array($errors)) {
            foreach ($errors as $err) {
                if (! is_array($err)) {
                    continue;
                }
                $errMsg = strtolower((string) ($err['message'] ?? ''));
                if (str_contains($errMsg, 'maxdiscountamount')) {
                    continue;
                }
                if ((int) ($err['errorId'] ?? 0) === 345145) {
                    return true;
                }
                $params = $err['parameters'] ?? [];
                if (is_array($params)) {
                    foreach ($params as $p) {
                        if (! is_array($p)) {
                            continue;
                        }
                        if (strtolower((string) ($p['name'] ?? '')) === 'fieldname'
                            && strtolower((string) ($p['value'] ?? '')) === 'couponcode') {
                            return true;
                        }
                    }
                }
            }
        }
        $body = strtolower($this->ebayErrorMessage($resp).' '.$resp->body());

        return (str_contains($body, 'couponcode') || str_contains($body, 'coupon code'))
            && (str_contains($body, 'already') || str_contains($body, 'exist') || str_contains($body, 'unique'));
    }

    private function isVariationSkuCouponError(Response $resp): bool
    {
        $body = strtolower($this->ebayErrorMessage($resp).' '.$resp->body());

        return str_contains($body, 'listing with variations')
            || str_contains($body, 'parent, or main, sku')
            || str_contains($body, '"errorid":38275')
            || str_contains($body, 'errorid":38275');
    }

    private function putCodedCoupon(string $token, string $promoId, array $payload): Response
    {
        return $this->http($token)
            ->put('https://api.ebay.com/sell/marketing/v1/item_promotion/'.rawurlencode($this->couponApiId($promoId)), $payload);
    }

    /**
     * Some coded coupons require maxDiscountAmount; others reject it (345145).
     * RUNNING/PAUSED coupons also reject any budget decrease (omit = decrease).
     */
    private function putCodedCouponWithDiscountRetry(string $token, string $promoId, array $payload): Response
    {
        $resp = $this->putCodedCoupon($token, $promoId, $payload);
        if ($resp->successful() || $resp->status() === 204) {
            return $resp;
        }
        if ($this->isMaxDiscountRequiredError($resp) && ! isset($payload['discountRules'][0]['maxDiscountAmount'])) {
            $payload['discountRules'][0]['maxDiscountAmount'] = $this->couponWholeDollarAmount(null);
            $resp = $this->putCodedCoupon($token, $promoId, $payload);
            if ($resp->successful() || $resp->status() === 204) {
                return $resp;
            }
        }
        if ($this->isMaxDiscountForbiddenError($resp) && isset($payload['discountRules'][0]['maxDiscountAmount'])) {
            unset($payload['discountRules'][0]['maxDiscountAmount']);
            $resp = $this->putCodedCoupon($token, $promoId, $payload);
            if ($resp->successful() || $resp->status() === 204) {
                return $resp;
            }
        }
        if ($this->isBudgetDecreaseError($resp)) {
            $resp = $this->putCodedCouponWithBudgetBump($token, $promoId, $payload, $resp);
        }

        return $resp;
    }

    /**
     * Echo the live coupon budget. Never round down — eBay forbids decreasing
     * budget on RUNNING/PAUSED coded coupons.
     *
     * @param  array<string, mixed>  $detail
     * @return array{currency:string,value:string}|null
     */
    private function couponBudgetFromDetail(array $detail): ?array
    {
        $budget = $detail['budget'] ?? $detail['promotionBudget'] ?? $detail['promotion_budget'] ?? null;
        if (! is_array($budget)) {
            return null;
        }
        $currency = trim((string) ($budget['currency'] ?? $budget['currencyId'] ?? $budget['currency_id'] ?? 'USD'));
        $raw = $budget['value'] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }
        $numeric = (float) $raw;
        if ($numeric <= 0) {
            return null;
        }

        return [
            'currency' => $currency !== '' ? $currency : 'USD',
            'value' => (string) max(100, (int) ceil($numeric)),
        ];
    }

    /**
     * If GET returned remaining spend (lower than committed) or budget was omitted,
     * retry with a higher whole-dollar budget. Increases are allowed.
     *
     * @param  array<string, mixed>  $payload
     */
    private function putCodedCouponWithBudgetBump(string $token, string $promoId, array $payload, Response $fallback): Response
    {
        $currency = trim((string) ($payload['budget']['currency'] ?? 'USD')) ?: 'USD';
        $sent = (float) ($payload['budget']['value'] ?? 0);
        $resp = $fallback;

        foreach ([500, 1000, 5000, 10000, 50000] as $try) {
            if ($try <= $sent) {
                continue;
            }
            $payload['budget'] = ['currency' => $currency, 'value' => (string) $try];
            $resp = $this->putCodedCoupon($token, $promoId, $payload);
            if ($resp->successful() || $resp->status() === 204 || ! $this->isBudgetDecreaseError($resp)) {
                return $resp;
            }
        }

        return $resp;
    }

    /**
     * eBay Amount.value for coupons must be whole dollars.
     *
     * @param  array<string, mixed>|null  $amount
     * @return array{currency:string,value:string}
     */
    private function couponWholeDollarAmount(?array $amount, string $defaultValue = '50'): array
    {
        $currency = 'USD';
        $value = $defaultValue;
        if (is_array($amount)) {
            $currency = trim((string) ($amount['currency'] ?? $amount['currencyId'] ?? 'USD'));
            if (($amount['value'] ?? '') !== '' && $amount['value'] !== null) {
                $value = (string) $amount['value'];
            }
        }

        return [
            'currency' => $currency !== '' ? $currency : 'USD',
            'value' => (string) max(1, (int) round((float) $value)),
        ];
    }

    /**
     * Keep couponCode / couponType / max redemptions identical to the live campaign.
     *
     * @param  array<string, mixed>  $detail
     * @return array<string, mixed>
     */
    private function couponConfigurationForUpdate(array $detail, string $fallbackCode): array
    {
        $raw = $detail['couponConfiguration'] ?? $detail['coupon_configuration'] ?? [];
        if (! is_array($raw)) {
            $raw = [];
        }
        $code = trim((string) ($raw['couponCode'] ?? $raw['coupon_code'] ?? $fallbackCode));
        $type = trim((string) ($raw['couponType'] ?? $raw['coupon_type'] ?? 'PUBLIC_SINGLE_SELLER_COUPON'));
        $cfg = [
            'couponCode' => $code !== '' ? $code : $fallbackCode,
            'couponType' => $type !== '' ? $type : 'PUBLIC_SINGLE_SELLER_COUPON',
        ];
        $max = $raw['maxCouponRedemptionPerUser'] ?? $raw['max_coupon_redemption_per_user'] ?? null;
        // Always send the current limit. Leaving it off is treated as "unlimited" (345142).
        $cfg['maxCouponRedemptionPerUser'] = ($max !== null && $max !== '') ? (int) $max : 1;

        return $cfg;
    }

    private function pauseCoupon(string $token, string $promoId): bool
    {
        $url = 'https://api.ebay.com/sell/marketing/v1/promotion/'.rawurlencode($this->couponApiId($promoId)).'/pause';
        $resp = $this->http($token)->post($url);

        return $resp->successful() || in_array($resp->status(), [204, 400, 409], true);
    }

    private function resumeCoupon(string $token, string $promoId): void
    {
        $url = 'https://api.ebay.com/sell/marketing/v1/promotion/'.rawurlencode($this->couponApiId($promoId)).'/resume';
        try {
            $this->http($token)->timeout(30)->post($url);
        } catch (\Throwable $e) {
            // already RUNNING / SCHEDULED
        }
    }

    private function extractPromotionId(Response $resp): string
    {
        $loc = (string) ($resp->header('Location') ?? $resp->header('location') ?? '');
        if ($loc !== '') {
            if (preg_match('#(?:item_promotion|promotion)/([^/?]+)#', $loc, $m)) {
                return urldecode($m[1]);
            }
            $parts = explode('/', rtrim($loc, '/'));
            $last = (string) end($parts);
            if ($last !== '') {
                return urldecode($last);
            }
        }
        $json = $resp->json();
        if (is_array($json)) {
            foreach (['promotionId', 'promotion_id', 'id'] as $k) {
                if (! empty($json[$k])) {
                    return (string) $json[$k];
                }
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $val
     */
    private function promotionCouponCode(?array $detail): string
    {
        if ($detail === null) {
            return '';
        }

        return strtoupper(trim((string) ($detail['couponConfiguration']['couponCode']
            ?? $detail['couponConfiguration']['coupon_code']
            ?? '')));
    }

    private function isZeroSoldCouponCode(string $code): bool
    {
        return EbayDilCoupon::isZeroSoldCode($code);
    }

    /**
     * Remove ONE SKU from the 0-sold coupon it is on, and nothing else.
     *
     * - Only campaigns whose code is a 0-sold code (SAVE05OFF, SAVE05OFF2, ...) are edited. Any other campaign is skipped.
     * - The campaign is re-read from eBay right before the change, so the list that is written back is current.
     * - Afterwards the campaign is read again: the SKU must be gone AND every other listing must still be there.
     * - The campaign is never ended. When the last SKU leaves, it is only paused (and resumed on the next enrolment).
     * - eBay cannot be read -> the removal FAILS (the saved coupon code is kept and the job retries). It is never
     *   reported as "not on the coupon" just because a read failed.
     * - No promotion id saved for the SKU but a coupon code is -> the live 0-sold campaigns are searched for it.
     *
     * @param  array<string, mixed>  $val
     * @return array{success:bool,message:string}
     */
    private function removeSkuFromZeroSoldCoupons(
        string $token,
        string $sku,
        string $itemId,
        array $val,
        string $knownPromoId
    ): array {
        $storedCode = trim((string) ($val['PEF_ZERO_SOLD_COUPON_CODE'] ?? ''));
        $ids = [];
        foreach ([$knownPromoId, trim((string) ($val['PEF_ZERO_SOLD_COUPON_PROMO_ID'] ?? ''))] as $id) {
            if ($id !== '' && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        $searched = false;
        if ($ids === []) {
            if ($storedCode === '') {
                return ['success' => true, 'message' => 'not on 0-sold coupon'];
            }
            // A saved coupon code without its campaign id: find the campaign the SKU is really on.
            $searched = true;
            $ids = $this->listCodedCouponIds($token);
            $this->zsLog('warning', 'removal_searching_campaigns', ['sku' => $sku, 'stored_code' => $storedCode, 'campaigns' => count($ids)]);
        }

        $errors = [];
        $removed = 0;
        foreach ($ids as $promoId) {
            $detail = $this->getItemPromotion($token, $promoId);
            if ($detail === null) {
                // 404 = the campaign is gone, nothing to remove. Any other answer means eBay could not be read.
                if ($this->lastPromotionStatus === 404 || $searched) {
                    continue;
                }
                $errors[] = 'could not read campaign '.$promoId.' (HTTP '.$this->lastPromotionStatus.')';

                continue;
            }
            if (! $this->isZeroSoldCouponCode($this->promotionCouponCode($detail))) {
                continue; // some other campaign: never touched
            }
            // An ended coupon cannot be edited ("You cannot update a promotion that has ended"),
            // and the SKU is no longer discounted by it. Treat it as already removed.
            if (in_array(strtoupper((string) ($detail['promotionStatus'] ?? '')), ['ENDED', 'EXPIRED'], true)) {
                continue;
            }
            if (! $this->couponContainsSku($detail, $sku, $itemId)) {
                continue;
            }

            $before = $this->couponMembers($detail);
            $this->zsLog('info', 'removal_requested', [
                'sku' => $sku,
                'item_id' => $itemId,
                'promotion_id' => $promoId,
                'coupon_code' => $this->promotionCouponCode($detail),
                'status' => $detail['promotionStatus'] ?? null,
                'listings_before' => count($before),
            ]);
            $rm = $this->removeSkuFromCodedCoupon($token, $promoId, $sku, $itemId, $detail);
            if (empty($rm['success'])) {
                $this->zsLog('error', 'removal_failed', ['sku' => $sku, 'promotion_id' => $promoId, 'ebay_message' => (string) ($rm['message'] ?? '')]);
                $errors[] = (string) ($rm['message'] ?? 'remove failed');

                continue;
            }

            $check = $this->verifyRemoval($token, $promoId, $sku, $itemId, $before);
            if ($check !== null) {
                $errors[] = $check;

                continue;
            }
            $removed++;
        }
        if ($errors !== []) {
            return ['success' => false, 'message' => implode(' | ', $errors)];
        }

        return [
            'success' => true,
            'message' => $removed > 0 ? 'removed from 0-sold coupon' : 'not on 0-sold coupon',
        ];
    }

    /**
     * After an enrolment: the campaign read again must list the SKU and still list everything it listed before.
     * Null = fine. A string = what went wrong.
     *
     * @param  array<string, mixed>|null  $detail  the campaign read AFTER the add (null = could not be read)
     * @param  array<string, true>  $before  couponMembers() read before the add
     */
    private function verifyEnrolment(?array $detail, array $before, string $sku, string $itemId): ?string
    {
        if ($detail === null) {
            return 'enrolment not verified: could not read the campaign afterwards (HTTP '.$this->lastPromotionStatus.')';
        }
        $after = $this->couponMembers($detail);
        $target = ['S:'.strtoupper(trim($sku)) => true];
        $lid = $this->couponListingId($itemId);
        if ($lid !== '') {
            $target['L:'.$lid] = true;
        }
        if (array_intersect_key($after, $target) === []) {
            return 'enrolment not applied: the SKU is not on the campaign afterwards';
        }
        $lost = array_keys(array_diff_key($before, $after));
        if ($lost !== []) {
            $this->zsLog('critical', 'enrol_dropped_other_skus', ['sku' => $sku, 'lost' => array_slice($lost, 0, 20)]);

            return 'enrolment dropped other listings: '.implode(', ', array_slice($lost, 0, 10));
        }

        return null;
    }

    /**
     * After a removal: read the campaign again. Null = fine. A string = what went wrong.
     * The SKU must be gone, every other listing must still be there, and the campaign must not have ended.
     *
     * @param  array<string, true>  $before  couponMembers() read before the removal
     */
    private function verifyRemoval(string $token, string $promoId, string $sku, string $itemId, array $before): ?string
    {
        $target = ['S:'.strtoupper(trim($sku)) => true];
        $lid = $this->couponListingId($itemId);
        if ($lid !== '') {
            $target['L:'.$lid] = true;
        }
        $expected = array_diff_key($before, $target);

        $after = null;
        $detail = null;
        for ($i = 0; $i < 3; $i++) {
            $detail = $this->getItemPromotion($token, $promoId);
            if ($detail === null) {
                break;
            }
            $after = $this->couponMembers($detail);
            if (array_intersect_key($after, $target) === []) {
                break; // the SKU is gone
            }
            if ($i < 2) {
                usleep(600000); // eBay can answer from a slightly old copy for a moment
            }
        }
        if ($detail === null || $after === null) {
            $this->zsLog('error', 'removal_unverified', ['sku' => $sku, 'promotion_id' => $promoId, 'http' => $this->lastPromotionStatus]);

            return 'removal not verified: could not read campaign '.$promoId.' afterwards';
        }

        $status = strtoupper((string) ($detail['promotionStatus'] ?? ''));
        if (in_array($status, ['ENDED', 'EXPIRED'], true)) {
            $this->zsLog('error', 'removal_ended_campaign', ['sku' => $sku, 'promotion_id' => $promoId, 'status' => $status]);

            return 'campaign '.$promoId.' is '.$status.' after the removal';
        }
        // Last SKU leaving: the campaign is only PAUSED (never ended), and eBay keeps that one SKU listed while it is
        // paused. A paused campaign gives no discount, so the SKU is off the coupon. The next enrolment resumes it.
        $lastSkuPaused = $status === 'PAUSED' && $expected === [];
        if (array_intersect_key($after, $target) !== [] && ! $lastSkuPaused) {
            $this->zsLog('error', 'removal_not_applied', ['sku' => $sku, 'promotion_id' => $promoId]);

            return 'SKU still on campaign '.$promoId.' after the removal';
        }
        $lost = array_keys(array_diff_key($expected, $after));
        if ($lost !== []) {
            $this->zsLog('critical', 'removal_dropped_other_skus', ['sku' => $sku, 'promotion_id' => $promoId, 'lost' => $lost]);

            return 'removal dropped other SKUs from '.$promoId.': '.implode(', ', array_slice($lost, 0, 10));
        }

        $this->zsLog('info', 'removal_done', [
            'sku' => $sku,
            'item_id' => $itemId,
            'promotion_id' => $promoId,
            'campaign_status' => $status,
            'listings_before' => count($before),
            'listings_after' => count($after),
            'others_kept' => count($expected),
        ]);

        return null;
    }

    /**
     * Orphan adoption: a SKU that is on a RUNNING 0-sold campaign on eBay but has no saved coupon code in our data.
     * Reads the campaign live and only when ALL of these hold does it save the coupon state (database only, nothing is
     * sent to eBay): the campaign's code is a 0-sold code, it is RUNNING, and it really lists this SKU / listing.
     *
     * @return array{success:bool,message:string}
     */
    public function adoptVerifiedEnrolment(string $sku, string $promoId): array
    {
        $promoId = trim($promoId);
        $metric = $this->findMetric($sku);
        $itemId = $metric?->item_id ? trim((string) $metric->item_id) : '';
        if ($promoId === '' || $itemId === '') {
            return ['success' => false, 'message' => 'no campaign id or no eBay item id'];
        }
        try {
            $token = $this->ebay->generateBearerToken();
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $this->label.' token: '.$e->getMessage()];
        }
        $detail = is_string($token) && $token !== '' ? $this->getItemPromotion($token, $promoId) : null;
        if ($detail === null) {
            return ['success' => false, 'message' => 'campaign '.$promoId.' could not be read (HTTP '.$this->lastPromotionStatus.')'];
        }
        $code = $this->promotionCouponCode($detail);
        $status = strtoupper((string) ($detail['promotionStatus'] ?? ''));
        $apiSku = trim((string) ($metric?->sku ?: $sku));
        if (! $this->isZeroSoldCouponCode($code) || $status !== 'RUNNING' || ! $this->couponContainsSku($detail, $apiSku, $itemId)) {
            return ['success' => false, 'message' => 'not verified: campaign '.$promoId.' is '.$status.' / code '.$code.' / SKU listed: '.($this->couponContainsSku($detail, $apiSku, $itemId) ? 'yes' : 'no')];
        }
        $pct = (int) ($this->couponPercent($detail) ?? EbayDilCoupon::zeroSoldCodePercent($code) ?? 0);
        $dv = $this->findOrNewDataView($sku);
        $this->persistZeroSold($dv, is_array($dv->value) ? $dv->value : [], $promoId, $pct, $code, true);
        $this->zsLog('info', 'orphan_adopted', ['sku' => $sku, 'item_id' => $itemId, 'promotion_id' => $promoId, 'coupon_code' => $code, 'pct' => $pct]);

        return ['success' => true, 'message' => 'saved as on '.$code];
    }

    /**
     * @param  array<string, mixed>  $val
     */
    private function persistZeroSold(Model $dv, array $val, string $promoId, int $pct, string $code, bool $on): void
    {
        if ($on && $code !== '') {
            $val['PEF_ZERO_SOLD_COUPON_CODE'] = $code;
            $val['PEF_ZERO_SOLD_COUPON_PCT'] = (float) $pct;
            if ($promoId !== '') {
                $val['PEF_ZERO_SOLD_COUPON_PROMO_ID'] = $promoId;
            }
        } else {
            unset(
                $val['PEF_ZERO_SOLD_COUPON_CODE'],
                $val['PEF_ZERO_SOLD_COUPON_PCT'],
                $val['PEF_ZERO_SOLD_COUPON_PROMO_ID']
            );
        }
        $dv->value = $val;
        $dv->save();
    }

    private function persistDv(Model $dv, array $val, string $promoId, int|float $pct, string $code): void
    {
        if ($promoId !== '') {
            $val[self::DV_PROMO_ID] = $promoId;
        } else {
            unset($val[self::DV_PROMO_ID]);
        }
        if ($code !== '') {
            $val[self::DV_COUPON_CODE] = $code;
        } else {
            unset($val[self::DV_COUPON_CODE]);
        }
        $val[self::DV_COUPON_PCT] = (float) $pct;
        // Keep channel promo CPN% in sync when coupon is pushed
        $val['PEF_CPN_PCT'] = (float) $pct;
        if (! $dv->exists) {
            $dv->sku = $dv->sku ?: null;
        }
        $dv->value = $val;
        $dv->save();
    }

    /** eBay promotion description max length is 50. */
    private function clipDescription(string $text): string
    {
        $text = trim($text);
        if (mb_strlen($text) <= 50) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, 50));
    }

    private function http(string $token): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withoutVerifying()
            ->withToken($token)
            ->asJson()
            ->acceptJson()
            ->withHeaders([
                'Content-Language' => 'en-US',
            ])
            ->timeout(60);
    }

    private function ebayErrorMessage(Response $resp): string
    {
        $json = $resp->json();
        if (is_array($json)) {
            if (! empty($json['errors'][0]['message'])) {
                return (string) $json['errors'][0]['message'];
            }
            if (! empty($json['message'])) {
                return (string) $json['message'];
            }
        }
        $body = trim((string) $resp->body());

        return $body !== '' ? mb_substr($body, 0, 240) : ('HTTP '.$resp->status());
    }
}
