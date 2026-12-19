<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Services\ShopifyCoupons\ShopifyCouponAccounts;
use App\Services\ShopifyCoupons\ShopifyCouponAutomation;
use App\Services\ShopifyCoupons\ShopifyCouponService;
use Illuminate\Http\Request;

/**
 * /shopify-coupons: REAL Shopify discount codes (B2C / PLS / B5C). Not price reductions: those live on /promotions.
 * Every route is account-specific ({account} is validated). Writes need confirm=1 and, while
 * shopify_coupons.live_writes is off (default), are dry runs that never reach Shopify.
 */
class ShopifyCouponsController extends Controller
{
    public function __construct(private ShopifyCouponService $service, private ShopifyCouponAutomation $automation)
    {
    }

    public function page()
    {
        $accounts = [];
        foreach (ShopifyCouponAccounts::keys() as $k) {
            $accounts[$k] = ShopifyCouponAccounts::label($k);
        }

        return view('market-places.shopify_coupons', ['accounts' => $accounts, 'liveWrites' => $this->service->liveWrites()]);
    }

    private function respond(array $r)
    {
        $status = $r['ok'] ? 200 : match ($r['kind'] ?? null) {
            'invalid_input', 'invalid_items', 'ineligible_sales' => 422,
            'missing_scope', 'invalid_credentials', 'missing_credentials' => 403,
            'duplicate', 'account_mismatch', 'unmanaged_discount' => 409,
            'sales_data_unavailable' => 503,
            'not_found' => 404,
            default => 502,
        };

        return response()->json($r, $status);
    }

    private function actor(Request $request): ?string
    {
        return optional($request->user())->email;
    }

    private function needConfirm(Request $request): ?\Illuminate\Http\JsonResponse
    {
        return $request->boolean('confirm') ? null : response()->json(['ok' => false, 'kind' => 'invalid_input', 'message' => 'Confirmation required.'], 422);
    }

    public function scopes(Request $request, string $account)
    {
        return $this->respond($this->service->checkScopes($account, $this->actor($request)));
    }

    public function index(string $account)
    {
        if (! ShopifyCouponAccounts::isValid($account)) {
            return response()->json(['ok' => false, 'kind' => 'invalid_input', 'message' => 'Unknown account.'], 422);
        }

        return response()->json(['ok' => true, 'account' => $account, 'live_writes' => $this->service->liveWrites(), 'coupons' => $this->service->list($account)]);
    }

    public function store(Request $request, string $account)
    {
        if ($c = $this->needConfirm($request)) {
            return $c;
        }

        return $this->respond($this->service->create($account, [
            'code' => $request->input('code'),
            'percentage' => $request->input('percentage'),
            'skus' => $request->input('skus'),
            'title' => $request->input('title'),
            'starts_at' => $request->input('starts_at'),
            'ends_at' => $request->input('ends_at'),
            'usage_limit' => $request->input('usage_limit'),
            'applies_once_per_customer' => $request->boolean('applies_once_per_customer'),
        ], $this->actor($request)));
    }

    public function update(Request $request, string $account, int $id)
    {
        if ($c = $this->needConfirm($request)) {
            return $c;
        }
        $changes = array_filter($request->only(['percentage', 'title', 'starts_at', 'ends_at', 'usage_limit']), fn ($v) => $v !== null && $v !== '');
        if ($request->boolean('clear_end')) {
            $changes['clear_end'] = true;
        }
        if ($request->has('applies_once_per_customer')) {
            $changes['applies_once_per_customer'] = $request->boolean('applies_once_per_customer');
        }

        return $this->respond($this->service->update($account, $id, $changes, $this->actor($request)));
    }

    public function addItems(Request $request, string $account, int $id)
    {
        if ($c = $this->needConfirm($request)) {
            return $c;
        }

        return $this->respond($this->service->addItems($account, $id, $request->input('skus'), $this->actor($request)));
    }

    public function removeItems(Request $request, string $account, int $id)
    {
        if ($c = $this->needConfirm($request)) {
            return $c;
        }

        return $this->respond($this->service->removeItems($account, $id, $request->input('skus'), $this->actor($request)));
    }

    public function activate(Request $request, string $account, int $id)
    {
        if ($c = $this->needConfirm($request)) {
            return $c;
        }

        return $this->respond($this->service->activate($account, $id, $this->actor($request)));
    }

    public function deactivate(Request $request, string $account, int $id)
    {
        if ($c = $this->needConfirm($request)) {
            return $c;
        }

        return $this->respond($this->service->deactivate($account, $id, $this->actor($request)));
    }

    public function refresh(Request $request, string $account, int $id)
    {
        return $this->respond($this->service->refresh($account, $id, $this->actor($request)));
    }

    /** READ-ONLY: every SKU on the coupon with its L30 state in this account, plus the health of that account's sales data. */
    public function eligibility(Request $request, string $account, int $id)
    {
        return $this->respond($this->service->eligibilityReport($account, $id, $this->actor($request)));
    }

    /** Remove SKUs that sold (L30 >= 1) from this coupon; optionally re-add SKUs that are L30 = 0 again. Dry run unless live writes are on. */
    public function syncEligibility(Request $request, string $account, int $id)
    {
        if ($c = $this->needConfirm($request)) {
            return $c;
        }

        return $this->respond($this->service->syncEligibility($account, $id, ['reenroll' => $request->boolean('reenroll'), 'candidates' => $request->input('candidates')], $this->actor($request)));
    }

    /** READ-ONLY, local data only (no Shopify request): the automation panel of ONE account. */
    public function automation(string $account)
    {
        if (! ShopifyCouponAccounts::isValid($account)) {
            return response()->json(['ok' => false, 'kind' => 'invalid_input', 'message' => 'Unknown account.'], 422);
        }

        return response()->json(['ok' => true] + $this->automation->status($account));
    }

    /**
     * Switch the automation of ONE account ON or OFF (default OFF). It only decides whether the scheduled job acts for that account;
     * it cannot bypass the L30 rule, and nothing reaches Shopify unless live writes are also enabled on the server.
     */
    public function setAutomation(Request $request, string $account)
    {
        if ($c = $this->needConfirm($request)) {
            return $c;
        }
        if (! ShopifyCouponAccounts::isValid($account)) {
            return response()->json(['ok' => false, 'kind' => 'invalid_input', 'message' => 'Unknown account.'], 422);
        }
        if (! $request->has('enabled')) {
            return response()->json(['ok' => false, 'kind' => 'invalid_input', 'message' => 'enabled (true/false) is required.'], 422);
        }
        $r = $this->automation->setEnabled($account, $request->boolean('enabled'), $this->actor($request));
        if (! $r['ok']) {
            return response()->json($r, 422);   // blocked: credentials missing / B5C sales source unconfirmed
        }

        return response()->json(['ok' => true] + $this->automation->status($account));
    }
}
