<?php

namespace App\Http\Controllers\MarketPlace;

use App\Console\Commands\AmazonMultiBuyApplyCommand;
use App\Http\Controllers\Controller;
use App\Support\AmazonMultiBuyRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AmazonMultiBuyController extends Controller
{
    public function show(): JsonResponse
    {
        $discounts = AmazonMultiBuyRule::load();

        return response()->json([
            'discounts' => $discounts,
            'defaults' => AmazonMultiBuyRule::DEFAULTS,
            'label' => AmazonMultiBuyRule::label($discounts),
            'last_run' => Cache::get(AmazonMultiBuyApplyCommand::RESULT_KEY),
        ])->header('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
    }

    public function save(Request $request): JsonResponse
    {
        $input = $request->input('discounts', []);
        if (! is_array($input)) {
            return response()->json(['error' => 'Invalid data'], 422);
        }

        $checked = AmazonMultiBuyRule::validate($input);
        if (! $checked['ok']) {
            return response()->json(['error' => $checked['error']], 422);
        }

        AmazonMultiBuyRule::save($checked['discounts']);

        $applying = false;
        if ($request->boolean('apply')) {
            $applying = $this->startApply();
        }

        return response()->json([
            'success' => true,
            'discounts' => $checked['discounts'],
            'label' => AmazonMultiBuyRule::label($checked['discounts']),
            'applying' => $applying,
            'last_run' => Cache::get(AmazonMultiBuyApplyCommand::RESULT_KEY),
        ]);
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
            $log = storage_path('logs/amazon-multi-buy-apply.log');
            exec('nohup '.escapeshellarg($php).' '.escapeshellarg(base_path('artisan'))
                .' amazon:multi-buy-apply >> '.escapeshellarg($log).' 2>&1 &');

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
