<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Minimal in-memory eBay Sell Marketing API for coded coupons.
 */
final class FakeEbayCoupons
{
    /** @var array<string, array<string, mixed>> */
    public array $campaigns = [];

    /** @var list<string> "METHOD /path" of every request, in order */
    public array $calls = [];

    /** @var list<string> coupon codes a create request asked for */
    public array $createdCodesTried = [];

    public int $zeroSoldCampaignsCreated = 0;

    public bool $dropAnotherListingOnPut = false;

    public ?int $failReadsWith = null;

    private int $seq = 1716800000000;

    /** @param  list<string>  $listingIds */
    public function addCampaign(string $id, string $name, string $code, string $status, int $pct, array $listingIds): void
    {
        $this->campaigns[$id] = [
            'promotionId' => $id,
            'name' => $name,
            'description' => $pct.'% off with code '.$code,
            'marketplaceId' => 'EBAY_US',
            'promotionStatus' => $status,
            'promotionType' => 'CODED_COUPON',
            'startDate' => '2026-10-31T00:56:56.000Z',
            'endDate' => '2026-11-30T00:56:26.000Z',
            'promotionImageUrl' => 'https://i.ebayimg.com/images/g/test/s-l500.jpg',
            'budget' => ['currency' => 'USD', 'value' => '500'],
            'couponConfiguration' => ['couponCode' => $code, 'couponType' => 'PUBLIC_SINGLE_SELLER_COUPON', 'maxCouponRedemptionPerUser' => 1],
            'discountRules' => [[
                'discountSpecification' => ['minQuantity' => 1],
                'discountBenefit' => ['percentageOffOrder' => (string) $pct],
                'maxDiscountAmount' => ['currency' => 'USD', 'value' => '50'],
                'ruleOrder' => 1,
            ]],
            'inventoryCriterion' => ['inventoryCriterionType' => 'INVENTORY_BY_VALUE', 'listingIds' => array_values($listingIds)],
        ];
    }

    /** @return list<string> */
    public function listings(string $id): array
    {
        return array_values($this->campaigns[$id]['inventoryCriterion']['listingIds'] ?? []);
    }

    public function handle(Request $request)
    {
        $method = strtoupper($request->method());
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $this->calls[] = $method.' '.$path;
        $body = $request->data();

        // GET /promotion (list)
        if ($method === 'GET' && $path === '/sell/marketing/v1/promotion') {
            $list = [];
            foreach ($this->campaigns as $id => $c) {
                $list[] = ['promotionId' => $id, 'name' => $c['name'], 'promotionStatus' => $c['promotionStatus'], 'promotionType' => 'CODED_COUPON'];
            }

            return Http::response(['promotions' => $list, 'total' => count($list)], 200);
        }

        // POST /item_promotion (create)
        if ($method === 'POST' && $path === '/sell/marketing/v1/item_promotion') {
            $code = strtoupper((string) ($body['couponConfiguration']['couponCode'] ?? ''));
            $this->createdCodesTried[] = $code;
            foreach ($this->campaigns as $c) {
                if (strtoupper($c['couponConfiguration']['couponCode']) === $code) {
                    // eBay keeps a code reserved even when the campaign that used it has ENDED.
                    return Http::response(['errors' => [[
                        'errorId' => 345145,
                        'message' => 'The coupon code already exists. Provide a unique coupon code.',
                        'parameters' => [['name' => 'fieldName', 'value' => 'couponCode']],
                    ]]], 400);
                }
            }
            $id = (string) (++$this->seq).'@EBAY_US';
            $pct = (int) ($body['discountRules'][0]['discountBenefit']['percentageOffOrder'] ?? 0);
            $this->addCampaign($id, (string) ($body['name'] ?? ''), $code, 'RUNNING', $pct, array_map('strval', $body['inventoryCriterion']['listingIds'] ?? []));
            if (str_starts_with((string) ($body['name'] ?? ''), 'Dil ')) {
                $this->zeroSoldCampaignsCreated++;
            }

            return Http::response('', 201, ['Location' => 'https://api.ebay.com/sell/marketing/v1/item_promotion/'.$id]);
        }

        // GET /item_promotion/{id}
        if ($method === 'GET' && preg_match('#^/sell/marketing/v1/item_promotion/(.+)$#', $path, $m)) {
            if ($this->failReadsWith !== null) {
                return Http::response(['errors' => [['message' => 'internal error']]], $this->failReadsWith);
            }
            $id = urldecode($m[1]);

            return isset($this->campaigns[$id])
                ? Http::response($this->campaigns[$id], 200)
                : Http::response(['errors' => [['message' => 'not found']]], 404);
        }

        // PUT /item_promotion/{id}: replaces the whole listing list. An ENDED campaign cannot be changed.
        if ($method === 'PUT' && preg_match('#^/sell/marketing/v1/item_promotion/(.+)$#', $path, $m)) {
            $id = urldecode($m[1]);
            if (! isset($this->campaigns[$id])) {
                return Http::response(['errors' => [['message' => 'not found']]], 404);
            }
            if ($this->campaigns[$id]['promotionStatus'] === 'ENDED') {
                return Http::response(['errors' => [['message' => 'You cannot update a promotion that has ended.']]], 400);
            }
            $ids = array_values(array_map('strval', $body['inventoryCriterion']['listingIds'] ?? []));
            if ($this->dropAnotherListingOnPut && count($ids) > 1) {
                array_shift($ids); // a racing writer / eBay loses one more listing
            }
            $this->campaigns[$id]['inventoryCriterion']['listingIds'] = $ids;

            return Http::response('', 204);
        }

        // POST /promotion/{id}/pause | resume. Pausing keeps the campaign's listings.
        if ($method === 'POST' && preg_match('#^/sell/marketing/v1/promotion/(.+)/(pause|resume)$#', $path, $m)) {
            $id = urldecode($m[1]);
            if (! isset($this->campaigns[$id]) || $this->campaigns[$id]['promotionStatus'] === 'ENDED') {
                return Http::response(['errors' => [['message' => 'cannot change an ended promotion']]], 409);
            }
            $this->campaigns[$id]['promotionStatus'] = $m[2] === 'pause' ? 'PAUSED' : 'RUNNING';

            return Http::response('', 204);
        }

        return Http::response(['errors' => [['message' => 'fake eBay: unhandled '.$method.' '.$path]]], 500);
    }
}
