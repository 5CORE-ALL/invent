<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Services\PlsZeroSoldCouponApplyService;
use App\Services\ShopifyCoupons\ShopifyCouponAutomation;
use App\Support\EbayDilCoupon;
use App\Support\PlsZeroSoldCoupon;
use Illuminate\Http\Request;

class PlsZeroSoldCouponController extends Controller
{
    public function __construct(
        private readonly PlsZeroSoldCouponApplyService $apply,
        private readonly ShopifyCouponAutomation $automation,
    ) {
    }

    public function show()
    {
        return response()->json($this->apply->settingPayload());
    }

    public function save(Request $request)
    {
        $enabled = filter_var($request->input('enabled'), FILTER_VALIDATE_BOOLEAN);
        $rawSlabs = $request->input('slabs');
        $slabs = is_array($rawSlabs) ? EbayDilCoupon::normalize($rawSlabs) : null;
        $scope = $request->has('scope') ? (string) $request->input('scope') : null;
        $selected = $request->has('selected_skus') ? EbayDilCoupon::normalizeSkus($request->input('selected_skus', [])) : null;
        PlsZeroSoldCoupon::save($enabled, $slabs, $scope, $selected);

        $automationOn = (bool) ($this->automation->status('pls')['automation_enabled'] ?? false);
        // Coupon Automation owns enrolment. The page may still save slabs and take SKUs off.
        $result = $this->apply->apply(optional($request->user())->email, ! $automationOn);

        return response()->json($result, ! empty($result['ok']) ? 200 : 422);
    }

    public function running()
    {
        return response()->json($this->apply->running());
    }
}
