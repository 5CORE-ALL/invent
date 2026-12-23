<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Models\MarketplacePercentage;
use App\Support\Business5CoreVolumePricingRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Business 5 Core Volume Pricing: Buy 2 / Buy 3 / Buy 4 % off on every listing.
 */
class Business5CoreVolumePricingController extends Controller
{
    public function index()
    {
        return view('market-places.business_5core_volume_pricing', [
            'b5cTakeHome' => MarketplacePercentage::takeHomeDecimalOrDefault(0.95, 'ShopifyB2B', 'Business 5 Core'),
        ]);
    }

    public function data(Shopifyb2bController $analytics): JsonResponse
    {
        $rows = [];
        foreach ($analytics->getViewShopifyB2bTabularData() as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sku = trim((string) ($row['(Child) sku'] ?? $row['sku'] ?? ''));
            $rows[] = [
                'Parent' => $row['Parent'] ?? '',
                'sku' => $sku,
                'is_parent_summary' => ! empty($row['is_parent_summary']),
                'INV' => $row['INV'] ?? 0,
                'L30' => $row['L30'] ?? 0,
                'B2B L30' => $row['B2B L30'] ?? 0,
                'price' => $row['Price'] ?? 0,
                'lp' => $row['LP_productmaster'] ?? 0,
                'GPFT%' => $row['GPFT%'] ?? 0,
                'percentage' => $row['percentage'] ?? 0.95,
                'image_path' => $row['image_path'] ?? '',
                'product_url' => $row['S Link'] ?? ($row['B Link'] ?? ''),
            ];
        }

        return response()->json(['data' => $rows]);
    }

    public function rule(): JsonResponse
    {
        return response()->json($this->state());
    }

    public function save(Request $request): JsonResponse
    {
        $input = $request->input('discounts', []);
        if (! is_array($input)) {
            return response()->json(['error' => 'Invalid data'], 422);
        }
        $checked = Business5CoreVolumePricingRule::validate($input);
        if (! $checked['ok']) {
            return response()->json(['error' => $checked['error']], 422);
        }

        $saved = Business5CoreVolumePricingRule::save($checked['discounts']);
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

    /**
     * @param  array<string, float>|null  $discounts
     * @return array<string, mixed>
     */
    private function state(?array $discounts = null): array
    {
        $last = Cache::get(Business5CoreVolumePricingRule::RESULT_KEY);
        if (is_array($last) && ($last['status'] ?? '') === 'running'
            && now()->diffInSeconds(\Illuminate\Support\Carbon::parse((string) ($last['at'] ?? 'now')), true) > 3 * 3600) {
            $last = null;
        }

        return [
            'discounts' => $discounts ?? Business5CoreVolumePricingRule::load(),
            'defaults' => Business5CoreVolumePricingRule::DEFAULTS,
            'label' => Business5CoreVolumePricingRule::label($discounts ?? Business5CoreVolumePricingRule::load()),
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
