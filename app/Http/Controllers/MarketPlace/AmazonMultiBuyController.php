<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Services\AmazonMultiBuyService;
use App\Support\AmazonMultiBuyRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Amazon Analytics "Multi Buy": Buy 2 / Buy 3 / Buy 4 discount %, same on every listing.
 */
class AmazonMultiBuyController extends Controller
{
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
        $error = AmazonMultiBuyRule::validate($input);
        if ($error !== null) {
            return response()->json(['error' => $error], 422);
        }
        if ($this->applyIsRunning()) {
            return response()->json(['error' => 'A send to Amazon is still running. Wait for it to finish.'] + $this->state(), 409);
        }

        // Apply turns the rule on (and keeps it on for every later price push). Save alone keeps the current on/off state.
        $apply = $request->boolean('apply');
        $enabled = $apply ? true : AmazonMultiBuyRule::load()['enabled'];
        $saved = AmazonMultiBuyRule::save($input, $enabled);
        $applying = $apply ? $this->startApply() : false;

        return response()->json(['success' => true, 'applying' => $applying] + $this->state($saved));
    }

    /** Turn Multi Buy off and remove the discount from every listing. */
    public function remove(): JsonResponse
    {
        if ($this->applyIsRunning()) {
            return response()->json(['error' => 'A send to Amazon is still running. Wait for it to finish.'] + $this->state(), 409);
        }
        $saved = AmazonMultiBuyRule::disable();

        return response()->json(['success' => true, 'applying' => $this->startApply()] + $this->state($saved));
    }

    /** Ask Amazon to validate the discount for one SKU. Nothing is written. */
    public function testSku(Request $request, AmazonMultiBuyService $service): JsonResponse
    {
        $input = (array) $request->input('discounts', []);
        $error = AmazonMultiBuyRule::validate($input);
        if ($error !== null) {
            return response()->json(['ok' => false, 'message' => $error], 422);
        }
        $plan = AmazonMultiBuyRule::plan([
            'buy2' => (float) $input['buy2'], 'buy3' => (float) $input['buy3'], 'buy4' => (float) $input['buy4'], 'enabled' => true,
        ]);

        return response()->json($service->applyToSku((string) $request->input('sku', ''), $plan, true));
    }

    /**
     * @param  array<string, mixed>|null  $rule
     * @return array<string, mixed>
     */
    private function state(?array $rule = null): array
    {
        $rule ??= AmazonMultiBuyRule::load();
        $last = Cache::get(AmazonMultiBuyRule::RESULT_KEY);
        // A "running" record older than the command's lock (3 h) belongs to a process that died.
        if (is_array($last) && ($last['status'] ?? '') === 'running'
            && Carbon::parse((string) ($last['at'] ?? 'now'))->diffInSeconds(now(), true) > 3 * 3600) {
            $last = null;
        }

        return [
            'discounts' => ['buy2' => $rule['buy2'], 'buy3' => $rule['buy3'], 'buy4' => $rule['buy4']],
            'enabled' => (bool) $rule['enabled'],
            'defaults' => AmazonMultiBuyRule::DEFAULTS,
            'last_run' => $last,
        ];
    }

    private function applyIsRunning(): bool
    {
        $last = Cache::get(AmazonMultiBuyRule::RESULT_KEY);

        return is_array($last) && ($last['status'] ?? '') === 'running'
            && Carbon::parse((string) ($last['at'] ?? 'now'))->diffInSeconds(now(), true) <= 3 * 3600;
    }

    /** Run amazon:multi-buy-apply detached, so it keeps going after this request ends. */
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
            Cache::put(AmazonMultiBuyRule::RESULT_KEY, ['status' => 'running', 'message' => 'Sending to Amazon...', 'at' => now()->toDateTimeString()], 7 * 86400);
            $log = storage_path('logs/amazon-multi-buy-apply.log');
            exec('nohup '.escapeshellarg($php).' '.escapeshellarg(base_path('artisan'))
                .' amazon:multi-buy-apply >> '.escapeshellarg($log).' 2>&1 &');

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
