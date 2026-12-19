<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Services\MiraklZeroSoldAutomationService;
use App\Support\MiraklZeroSoldAutomation as Mz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Settings and live status of the 0 Sold Automation on /bestbuy-pricing and /macys-pricing (Mirakl discount price for SKUs
 * with no sale in 30 days). The server job (mirakl:zero-sold-automation, every 10 min) does the work; this only changes the
 * settings and shows what the server did.
 */
class MiraklZeroSoldAutomationController extends Controller
{
    public function status(Request $request, string $channel)
    {
        abort_unless(Mz::known($channel), 404);

        return response()->json($this->payload($channel, $request->boolean('refresh')));
    }

    public function save(Request $request, string $channel)
    {
        abort_unless(Mz::known($channel), 404);
        $data = $request->validate([
            'enabled' => 'sometimes|boolean',
            'pct' => 'sometimes|numeric|min:'.Mz::MIN_PCT.'|max:'.Mz::MAX_PCT,
            'scope' => 'sometimes|in:all,selected',
            'selected_skus' => 'sometimes|array',
            'selected_skus.*' => 'nullable|string|max:190',
            'report_eligible' => 'sometimes|integer|min:0|max:100000',
        ]);

        if (array_key_exists('report_eligible', $data) && count($data) === 1) {
            // The page reports today's 0-sold count so the graph fills even while the switch is OFF.
            Mz::recordHistory($channel, (int) $data['report_eligible'], count((new MiraklZeroSoldAutomationService($channel))->members()));
        } else {
            Mz::save(
                $channel,
                array_key_exists('enabled', $data) ? (bool) $data['enabled'] : null,
                array_key_exists('pct', $data) ? (int) round((float) $data['pct']) : null,
                $data['scope'] ?? null,
                array_key_exists('selected_skus', $data) ? array_values((array) $data['selected_skus']) : null
            );
        }

        return response()->json($this->payload($channel, false));
    }

    /** @return array<string, mixed> */
    private function payload(string $channel, bool $refresh): array
    {
        $service = new MiraklZeroSoldAutomationService($channel);
        $payload = Mz::get($channel) + [
            'channel' => $channel,
            'history' => Mz::history($channel),
            'last_run' => Mz::snapshot($channel, 'last_run') ?? Cache::get(MiraklZeroSoldAutomationService::lastRunCacheKey($channel)),
            'members' => ['at' => null, 'items' => $service->members()],
            'preview' => null,
        ];
        if ($refresh) {
            // Read-only: the marketplace offers and the orders are read, nothing is sent and nothing is saved.
            try {
                $stats = $service->run(true);
                $payload['preview'] = array_diff_key($stats, ['planned' => 1]);
            } catch (\Throwable $e) {
                $payload['preview'] = ['status' => 'failed', 'message' => $e->getMessage()];
            }
        }

        return $payload;
    }
}
