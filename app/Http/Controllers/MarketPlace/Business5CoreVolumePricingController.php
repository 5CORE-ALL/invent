<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Models\MarketplacePercentage;
use App\Services\Business5CoreB2bApiService;
use App\Services\Business5CoreVolumePricingService;
use App\Services\Business5CoreZeroSoldCouponApplyService;
use App\Support\Business5CoreVolumePricingRule;
use App\Support\Business5CoreZeroSoldCoupon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Business 5 Core Volume Pricing: Buy 2 / Buy 3 / Buy 4 from the same Weight + Dil + Std NPFT slabs as eBay 1.
 */
class Business5CoreVolumePricingController extends Controller
{
    public function index()
    {
        return view('market-places.business_5core_volume_pricing', [
            'b5cTakeHome' => MarketplacePercentage::takeHomeDecimalOrDefault(0.95, 'ShopifyB2B', 'Business 5 Core'),
        ]);
    }

    public function data(Business5CoreVolumePricingService $service, Business5CoreZeroSoldCouponApplyService $coupons): JsonResponse
    {
        $rules = Business5CoreVolumePricingRule::loadRules();
        $coupon = Business5CoreZeroSoldCoupon::get();
        $rows = [];
        foreach ($service->metricsBySku() as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            $discounts = Business5CoreVolumePricingRule::discountsForRow($row, $rules);
            $rows[] = [
                'Parent' => $row['Parent'] ?? '',
                'sku' => $sku,
                'is_parent_summary' => ! empty($row['is_parent_summary']),
                'INV' => $row['INV'] ?? 0,
                'L30' => $row['L30'] ?? 0,
                'B2B L30' => $row['B2B L30'] ?? 0,
                'price' => $row['price'] ?? 0,
                'lp' => $row['LP_productmaster'] ?? 0,
                'ship' => $row['Ship_productmaster'] ?? 0,
                'STANDARD_PRICE' => $row['STANDARD_PRICE'] ?? null,
                'wt_act' => $row['wt_act'] ?? null,
                'dil' => $discounts['dil'],
                'npft' => $discounts['npft'],
                'buy2' => $discounts['buy2'],
                'buy3' => $discounts['buy3'],
                'buy4' => $discounts['buy4'],
                'GPFT%' => $row['GPFT%'] ?? 0,
                'percentage' => $row['percentage'] ?? 0.95,
                'image_path' => $row['image_path'] ?? '',
                'product_url' => $row['product_url'] ?? '',
                'coupon_code' => $coupons->codeForSku($sku, (float) ($row['B2B L30'] ?? 0), (float) ($row['INV'] ?? 0), $coupon),
            ];
        }

        return response()->json(['data' => $rows, 'rules' => $rules, 'coupon' => $coupon]);
    }

    public function rule(): JsonResponse
    {
        return response()->json($this->state());
    }

    public function save(Request $request): JsonResponse
    {
        $input = $request->all();
        if (isset($input['rules']) && is_array($input['rules'])) {
            $input = $input['rules'] + $input;
        }
        if (! isset($input['weight']) && isset($input['discounts']) && is_array($input['discounts'])) {
            return response()->json(['error' => 'Save the Weight, Dil, and Std NPFT slabs.'], 422);
        }

        $saved = Business5CoreVolumePricingRule::saveRules($input);
        $applying = $request->boolean('apply') ? $this->startApply() : false;
        if ($applying) {
            Cache::put(Business5CoreVolumePricingRule::RESULT_KEY, [
                'status' => 'running',
                'message' => 'Applying to Business 5 Core...',
                'at' => now()->toDateTimeString(),
            ], 7 * 86400);
        }

        return response()->json(['success' => true, 'applying' => $applying] + $this->state($saved));
    }

    public function copyEbay(): JsonResponse
    {
        $saved = Business5CoreVolumePricingRule::saveRules(Business5CoreVolumePricingRule::fromEbay());

        return response()->json(['success' => true, 'message' => 'Copied eBay 1 Volume Pricing slabs.'] + $this->state($saved));
    }

    public function storePrices(Business5CoreB2bApiService $api): JsonResponse
    {
        try {
            return response()->json(['data' => $api->fetchVolumePricing()]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }

    public function saveSku(Request $request, Business5CoreB2bApiService $api): JsonResponse
    {
        $payload = $request->validate([
            'sku' => 'required|string',
            'volume_pricing' => 'required|array',
            'volume_pricing.*.qty' => 'required|integer|min:1',
            'volume_pricing.*.price' => 'required|numeric|min:0.01',
        ]);

        try {
            return response()->json($api->saveVolumePricing($payload + ['volume_pricing_enabled' => true]));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }

    public function bundles(Business5CoreB2bApiService $api): JsonResponse
    {
        try {
            return response()->json(['data' => $api->fetchVolumeBundles()]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }

    public function saveBundle(Request $request, Business5CoreB2bApiService $api): JsonResponse
    {
        $payload = $request->validate([
            'id' => 'nullable|integer',
            'name' => 'required|string|max:255',
            'count_together' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'skus' => 'required|array|min:1',
            'tiers' => 'required|array|min:1',
            'apply' => 'nullable|boolean',
        ]);
        $payload['count_together'] = $request->boolean('count_together');
        $payload['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : true;
        $payload['apply'] = $request->has('apply') ? $request->boolean('apply') : true;

        try {
            return response()->json($api->saveVolumeBundle($payload));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }

    /**
     * @param  array<string, mixed>|null  $rules
     * @return array<string, mixed>
     */
    private function state(?array $rules = null): array
    {
        $last = Cache::get(Business5CoreVolumePricingRule::RESULT_KEY);
        if (is_array($last) && ($last['status'] ?? '') === 'running'
            && now()->diffInSeconds(\Illuminate\Support\Carbon::parse((string) ($last['at'] ?? 'now')), true) > 3 * 3600) {
            $last = null;
        }
        $rules = $rules ?? Business5CoreVolumePricingRule::loadRules();

        return [
            'rules' => $rules,
            'discounts' => Business5CoreVolumePricingRule::load(),
            'defaults' => Business5CoreVolumePricingRule::DEFAULTS,
            'label' => Business5CoreVolumePricingRule::label($rules),
            'last_run' => $last,
        ];
    }

    private function startApply(): bool
    {
        try {
            if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
                return false;
            }
            $php = PHP_BINARY ?: 'php';
            if (stripos($php, 'fpm') !== false || stripos($php, 'cgi') !== false) {
                $cli = trim((string) shell_exec('command -v php 2>/dev/null'));
                if ($cli !== '') {
                    $php = $cli;
                }
            }
            $log = storage_path('logs/business5core-volume-pricing-apply.log');
            exec('nohup '.escapeshellarg($php).' '.escapeshellarg(base_path('artisan'))
                .' business5core:volume-pricing-apply >> '.escapeshellarg($log).' 2>&1 &');

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
