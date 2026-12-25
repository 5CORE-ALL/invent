<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Services\Business5CoreB2bApiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class Business5CoreCouponController extends Controller
{
    public function index()
    {
        return view('market-places.business_5core_coupons');
    }

    public function data(Business5CoreB2bApiService $api): JsonResponse
    {
        try {
            return response()->json(['data' => $api->fetchCoupons()]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }

    public function save(Request $request, Business5CoreB2bApiService $api): JsonResponse
    {
        $payload = $request->validate([
            'id' => 'nullable|integer',
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:255',
            'coupon_type' => 'required|in:percent,fixed,free_shipping,shipping_percent,shipping_fixed',
            'value' => 'nullable|numeric|min:0',
            'applies_to' => 'required|in:all,products,categories',
            'products' => 'nullable|array',
            'categories' => 'nullable|array',
            'exclude_products' => 'nullable|array',
            'exclude_categories' => 'nullable|array',
            'usage_type' => 'required|in:single,limited,unlimited',
            'usage_limit' => 'nullable|integer|min:1',
            'once_per_customer' => 'nullable|boolean',
            'minimum_spend' => 'nullable|numeric|min:0',
            'maximum_spend' => 'nullable|numeric|min:0',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'is_active' => 'nullable|boolean',
        ]);

        $payload['products'] = $this->list($request->input('products'));
        $payload['categories'] = $this->list($request->input('categories'));
        $payload['exclude_products'] = $this->list($request->input('exclude_products'));
        $payload['exclude_categories'] = $this->list($request->input('exclude_categories'));
        $payload['once_per_customer'] = $request->boolean('once_per_customer');
        $payload['is_active'] = $request->boolean('is_active');
        $payload['value'] = $payload['coupon_type'] === 'free_shipping' ? 0 : ($payload['value'] ?? 0);

        try {
            $result = $api->saveCoupon($payload);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        if (($result['status'] ?? '') === 'failed') {
            return response()->json(['message' => $result['message'] ?? 'Coupon was not saved.'], 422);
        }

        return response()->json($result);
    }

    public function destroy(int $id, Business5CoreB2bApiService $api): JsonResponse
    {
        try {
            return response()->json($api->deleteCoupon($id));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }

    private function list($value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,]+/', $value) ?: [];
        }

        return array_values(array_filter(array_map('trim', (array) $value), fn ($item) => $item !== ''));
    }
}
