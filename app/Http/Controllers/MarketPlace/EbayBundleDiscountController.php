<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Models\MarketplacePercentage;
use App\Services\Ebay1VolumePricingService;
use App\Support\Ebay1BundleDiscountRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * eBay 1 Bundle Discount page: one extra discount % by quantity (Buy 2 / Buy 3 / Buy 4) on every listing.
 */
class EbayBundleDiscountController extends Controller
{
    public function index()
    {
        return view('market-places.ebay1_bundle_discount', [
            'ebayTakeHome' => MarketplacePercentage::takeHomeDecimal('Ebay'),
        ]);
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
        $error = Ebay1BundleDiscountRule::validate($input);
        if ($error !== null) {
            return response()->json(['error' => $error], 422);
        }

        $saved = Ebay1BundleDiscountRule::save($input);
        $applying = $request->boolean('apply') ? $this->startApply() : false;
        if ($applying) {
            Cache::put(Ebay1BundleDiscountRule::RESULT_KEY, ['status' => 'running', 'message' => 'Applying to eBay...', 'at' => now()->toDateTimeString()], 7 * 86400);
        }

        return response()->json(['success' => true, 'applying' => $applying] + $this->state($saved));
    }

    /**
     * @param  array<string, float>|null  $discounts
     * @return array<string, mixed>
     */
    private function state(?array $discounts = null): array
    {
        $last = Cache::get(Ebay1BundleDiscountRule::RESULT_KEY);
        // A "running" record older than the command's lock (3 h) belongs to a process that died.
        if (is_array($last) && ($last['status'] ?? '') === 'running'
            && now()->diffInSeconds(\Illuminate\Support\Carbon::parse((string) ($last['at'] ?? 'now')), true) > 3 * 3600) {
            $last = null;
        }

        return [
            'discounts' => $discounts ?? Ebay1BundleDiscountRule::load(),
            'defaults' => Ebay1BundleDiscountRule::DEFAULTS,
            'last_run' => $last,
            'volume_pricing_auto' => $this->volumePricingAutoIsOn(),
        ];
    }

    /** True when the Volume Pricing page would re-push its own Buy 2/3/4 over the Bundle Discount. */
    private function volumePricingAutoIsOn(): bool
    {
        try {
            $rules = app(Ebay1VolumePricingService::class)->loadRules();

            return ! empty($rules['enabled']) && ! empty($rules['auto_push']);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Run ebay1:bundle-discount-apply detached, so it keeps going after this request ends. */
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
            $log = storage_path('logs/ebay1-bundle-discount-apply.log');
            exec('nohup '.escapeshellarg($php).' '.escapeshellarg(base_path('artisan'))
                .' ebay1:bundle-discount-apply >> '.escapeshellarg($log).' 2>&1 &');

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
