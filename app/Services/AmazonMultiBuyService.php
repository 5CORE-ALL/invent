<?php

namespace App\Services;

use App\Models\AmazonDatasheet;
use App\Support\AmazonMultiBuyRule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends the Amazon Multi Buy rule (Buy 2 / 3 / 4 %) to listings as purchasable_offer.quantity_discount_plan.
 *
 * Only the quantity_discount_plan of the ALL-audience offer is changed. The current offers are read from Amazon and
 * sent back with just that plan added or removed (price, sale, min, max and the B2B offer exactly as returned).
 * With $preview = true Amazon only validates the same request (mode=VALIDATION_PREVIEW) and nothing is written.
 */
class AmazonMultiBuyService
{
    private const MARKETPLACE = 'ATVPDKIKX0DER';

    private const HOST = 'https://sellingpartnerapi-na.amazon.com';

    public function __construct(private readonly AmazonSpApiService $amazon)
    {
    }

    /**
     * @param  list<array<string, mixed>>|null  $plan  null removes the plan
     * @return array{ok: bool, status: string, message: string, changed: bool}
     */
    public function applyToSku(string $sku, ?array $plan, bool $preview = false): array
    {
        $sku = trim(str_replace("\xC2\xA0", ' ', $sku));
        if ($sku === '') {
            return $this->result(false, 'error', 'Enter a SKU.');
        }
        $sellerId = config('services.amazon_sp.seller_id');
        if (! config('services.amazon_sp.refresh_token') || ! config('services.amazon_sp.client_id') || empty($sellerId)) {
            return $this->result(false, 'error', 'Amazon SP-API credentials are not set on this server.');
        }

        $token = $this->amazon->getAccessToken();
        if (empty($token)) {
            return $this->result(false, 'error', 'Could not get an Amazon access token.');
        }

        $amazonSku = $this->amazon->resolveExistingSellerSku($sku);
        if ($amazonSku === null) {
            return $this->result(false, 'error', 'SKU not found in the Amazon US listings.');
        }

        $url = self::HOST.'/listings/2021-08-01/items/'.$sellerId.'/'.rawurlencode($amazonSku);
        $get = Http::withHeaders(['x-amz-access-token' => $token, 'accept' => 'application/json'])
            ->timeout(30)
            ->get($url, ['marketplaceIds' => self::MARKETPLACE, 'includedData' => 'attributes,productTypes']);
        if ($get->status() === 429) {
            return $this->result(false, 'throttled', 'Amazon rate limit (429), try again in a minute.');
        }
        if (! $get->successful()) {
            return $this->result(false, 'error', 'Could not read the listing from Amazon (HTTP '.$get->status().').');
        }
        $body = $get->json();
        $offers = $body['attributes']['purchasable_offer'] ?? null;
        if (! is_array($offers) || $offers === []) {
            return $this->result(false, 'error', 'The listing has no offer (price) on Amazon yet.');
        }

        $productType = $body['productTypes'][0]['productType'] ?? null;
        if (empty($productType)) {
            $productType = $this->amazon->getAmazonProductType($sku, $amazonSku, $token);
        }
        if (empty($productType)) {
            return $this->result(false, 'error', 'Product type not found for this SKU.');
        }

        [$newOffers, $changed] = self::withPlan(self::writableOffers($offers), $plan);
        if ($newOffers === null) {
            return $this->result(false, 'error', 'The listing has no "everyone" (ALL audience) offer to attach the discount to.');
        }
        if (! $changed) {
            return $this->result(true, 'unchanged', $plan === null ? 'No Multi Buy on this listing already.' : 'Already has this Multi Buy.', false);
        }

        $query = ['marketplaceIds' => self::MARKETPLACE];
        if ($preview) {
            $query['mode'] = 'VALIDATION_PREVIEW';
        }
        // Always the same request for the test and the real send: the current offers as Amazon returned them, with only
        // the plan changed. (Amazon refuses "merge" in VALIDATION_PREVIEW, so merge could not be tested first.)
        $patchOp = ['op' => 'replace', 'path' => '/attributes/purchasable_offer', 'value' => $newOffers];
        $patch = Http::withHeaders(['x-amz-access-token' => $token, 'content-type' => 'application/json', 'accept' => 'application/json'])
            ->timeout(30)
            ->patch($url.'?'.http_build_query($query), [
                'productType' => $productType,
                'patches' => [$patchOp],
            ]);
        if ($patch->status() === 429) {
            return $this->result(false, 'throttled', 'Amazon rate limit (429), try again in a minute.');
        }

        $data = $patch->json();
        $data = is_array($data) ? $data : [];
        $error = self::failureFromPatchResponse($data, $patch->failed());
        if ($error !== null) {
            Log::warning('[AmazonMultiBuy] rejected', ['sku' => $sku, 'amazon_sku' => $amazonSku, 'preview' => $preview, 'error' => $error]);

            return $this->result(false, 'rejected', $error);
        }

        return $this->result(true, $preview ? 'validated' : 'applied', $preview ? 'Amazon accepts this Multi Buy for the SKU (preview only, nothing was changed).' : 'Sent to Amazon.');
    }

    /**
     * Apply (or, when the rule is off, remove) the plan on every Amazon listing with a price.
     *
     * @return array{status: string, message: string, total: int, applied: int, unchanged: int, failed: int, errors: list<string>}
     */
    public function applyToAll(?callable $log = null, int $sleepMs = 400, ?int $limit = null): array
    {
        $rule = AmazonMultiBuyRule::load();
        $plan = AmazonMultiBuyRule::plan($rule);

        $query = AmazonDatasheet::query()
            ->whereNotNull('sku')->where('sku', '!=', '')->where('price', '>', 0)
            ->where('sku', 'not like', '%PARENT%')
            ->orderBy('sku');
        if ($limit !== null) {
            $query->limit($limit);
        }
        $skus = $query->pluck('sku')->map(fn ($s) => trim((string) $s))->unique()->values()->all();

        $stats = ['total' => count($skus), 'applied' => 0, 'unchanged' => 0, 'failed' => 0];
        $errors = [];
        $verb = $plan === null ? 'Removing Multi Buy from' : 'Applying Multi Buy to';
        $log && $log($verb.' '.$stats['total'].' listings');

        foreach ($skus as $i => $sku) {
            $r = $this->applyToSku($sku, $plan);
            if ($r['status'] === 'throttled') {
                sleep(20);
                $r = $this->applyToSku($sku, $plan);
            }
            if ($r['ok'] && ! $r['changed']) {
                $stats['unchanged']++;
            } elseif ($r['ok']) {
                $stats['applied']++;
            } else {
                $stats['failed']++;
                if (count($errors) < 50) {
                    $errors[] = $sku.': '.$r['message'];
                }
            }
            if (($i + 1) % 20 === 0 || $i + 1 === $stats['total']) {
                $msg = sprintf('%d / %d done (%d sent, %d unchanged, %d failed)', $i + 1, $stats['total'], $stats['applied'], $stats['unchanged'], $stats['failed']);
                $log && $log($msg);
                Cache::put(AmazonMultiBuyRule::RESULT_KEY, ['status' => 'running', 'message' => $msg, 'at' => now()->toDateTimeString()], 7 * 86400);
            }
            if ($sleepMs > 0) {
                usleep($sleepMs * 1000);
            }
        }

        $status = $stats['failed'] === 0 ? 'done' : ($stats['applied'] + $stats['unchanged'] > 0 ? 'partial' : 'failed');

        return $stats + [
            'status' => $status,
            'message' => sprintf('%s: %d sent, %d unchanged, %d failed of %d listings.', $plan === null ? 'Removed' : 'Applied', $stats['applied'], $stats['unchanged'], $stats['failed'], $stats['total']),
            'errors' => $errors,
        ];
    }

    /**
     * Set or remove quantity_discount_plan on the ALL-audience offer; every other field is kept.
     *
     * @param  list<array<string, mixed>>  $offers  purchasable_offer as read from Amazon
     * @param  list<array<string, mixed>>|null  $plan
     * @return array{0: list<array<string, mixed>>|null, 1: bool}  [new offers (null if there is no ALL offer), changed?]
     */
    public static function withPlan(array $offers, ?array $plan): array
    {
        $found = false;
        $changed = false;
        $out = [];
        foreach ($offers as $offer) {
            if (! is_array($offer)) {
                continue;
            }
            $audience = strtoupper((string) ($offer['audience'] ?? 'ALL'));
            if ($audience === 'ALL') {
                $found = true;
                $current = $offer['quantity_discount_plan'] ?? null;
                if ($plan === null) {
                    if ($current !== null) {
                        unset($offer['quantity_discount_plan']);
                        $changed = true;
                    }
                } elseif (self::normalizePlan($current) !== self::normalizePlan($plan)) {
                    $offer['quantity_discount_plan'] = $plan;
                    $changed = true;
                }
            }
            $out[] = $offer;
        }

        return [$found ? $out : null, $changed];
    }

    /**
     * Amazon's read response carries fields its update refuses (start_at, map_price, key...). Keep only what the
     * regular price push sends: price, sale, min, max, audience, currency, marketplace and the quantity plan.
     *
     * @param  list<array<string, mixed>>  $offers
     * @return list<array<string, mixed>>
     */
    public static function writableOffers(array $offers): array
    {
        $keep = ['marketplace_id', 'currency', 'audience', 'our_price', 'discounted_price',
            'minimum_seller_allowed_price', 'maximum_seller_allowed_price', 'quantity_discount_plan'];
        $out = [];
        foreach ($offers as $offer) {
            if (is_array($offer)) {
                $out[] = array_intersect_key($offer, array_flip($keep));
            }
        }

        return $out;
    }

    /** Comparable form of a plan: [[lower_bound, percent value], ...] (null when empty). */
    public static function normalizePlan(mixed $plan): ?array
    {
        if (! is_array($plan)) {
            return null;
        }
        $rows = [];
        foreach ($plan as $entry) {
            foreach (($entry['schedule'] ?? []) as $sched) {
                foreach (($sched['levels'] ?? []) as $level) {
                    $rows[] = [(int) ($level['lower_bound'] ?? 0), round((float) ($level['value'] ?? 0), 2)];
                }
            }
        }
        sort($rows);

        return $rows === [] ? null : $rows;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public static function failureFromPatchResponse(array $body, bool $httpFailed): ?string
    {
        $messages = [];
        foreach (($body['errors'] ?? []) as $e) {
            $messages[] = trim((string) ($e['message'] ?? $e['code'] ?? 'error'));
        }
        foreach (($body['issues'] ?? []) as $issue) {
            if (strtoupper((string) ($issue['severity'] ?? '')) === 'ERROR') {
                $messages[] = trim((string) ($issue['message'] ?? $issue['code'] ?? 'error'));
            }
        }
        if (strtoupper((string) ($body['status'] ?? '')) === 'INVALID' && $messages === []) {
            $messages[] = 'Amazon marked the update INVALID.';
        }
        if ($messages === [] && $httpFailed) {
            $messages[] = 'Amazon rejected the update.';
        }

        return $messages === [] ? null : mb_substr(implode(' | ', array_unique($messages)), 0, 600);
    }

    /**
     * @return array{ok: bool, status: string, message: string, changed: bool}
     */
    private function result(bool $ok, string $status, string $message, bool $changed = true): array
    {
        return ['ok' => $ok, 'status' => $status, 'message' => $message, 'changed' => $ok && $changed];
    }
}
