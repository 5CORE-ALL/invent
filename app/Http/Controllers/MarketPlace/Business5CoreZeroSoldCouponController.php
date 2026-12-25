<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Services\Business5CoreZeroSoldCouponApplyService;
use App\Support\Business5CoreZeroSoldCoupon;
use App\Support\EbayDilCoupon;
use Illuminate\Http\Request;

class Business5CoreZeroSoldCouponController extends Controller
{
    public function __construct(private readonly Business5CoreZeroSoldCouponApplyService $apply)
    {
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
        Business5CoreZeroSoldCoupon::save($enabled, $slabs, $scope, $selected);
        $result = $this->apply->apply(optional($request->user())->email);

        return response()->json($result, ! empty($result['ok']) ? 200 : 422);
    }

    public function copyEbay()
    {
        Business5CoreZeroSoldCoupon::copyFromEbay();
        $result = $this->apply->apply('copy-ebay');

        return response()->json($result, ! empty($result['ok']) ? 200 : 422);
    }

    public function running()
    {
        return response()->json($this->apply->running());
    }
}
