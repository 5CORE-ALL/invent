<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Models\MarketplacePercentage;
use App\Support\AlibabaBundleDiscountRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Alibaba Bundle Discount page: Buy 2 / Buy 3 / Buy 4 % off on every listing, like eBay 1.
 */
class AlibabaBundleDiscountController extends Controller
{
    public function index()
    {
        return view('market-places.alibaba_bundle_discount', [
            'alibabaTakeHome' => MarketplacePercentage::takeHomeDecimalOrDefault(0.95, 'Alibaba'),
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
        $checked = AlibabaBundleDiscountRule::validate($input);
        if (! $checked['ok']) {
            return response()->json(['error' => $checked['error']], 422);
        }

        $saved = AlibabaBundleDiscountRule::save($checked['discounts']);
        $applying = $request->boolean('apply') ? $this->startApply() : false;
        if ($applying) {
            Cache::put(AlibabaBundleDiscountRule::RESULT_KEY, [
                'status' => 'running',
                'message' => 'Applying to Alibaba...',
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
        $last = Cache::get(AlibabaBundleDiscountRule::RESULT_KEY);
        if (is_array($last) && ($last['status'] ?? '') === 'running'
            && now()->diffInSeconds(\Illuminate\Support\Carbon::parse((string) ($last['at'] ?? 'now')), true) > 3 * 3600) {
            $last = null;
        }

        return [
            'discounts' => $discounts ?? AlibabaBundleDiscountRule::load(),
            'defaults' => AlibabaBundleDiscountRule::DEFAULTS,
            'label' => AlibabaBundleDiscountRule::label($discounts ?? AlibabaBundleDiscountRule::load()),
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
            $log = storage_path('logs/alibaba-bundle-discount-apply.log');
            exec('nohup '.escapeshellarg($php).' '.escapeshellarg(base_path('artisan'))
                .' alibaba:bundle-discount-apply >> '.escapeshellarg($log).' 2>&1 &');

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
