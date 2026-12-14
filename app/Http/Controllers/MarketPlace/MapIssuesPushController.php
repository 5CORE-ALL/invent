<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Services\MarketplaceManager\MapIssuesPushRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * /map-issues "Push Shopify inventory": start, watch and cancel the background run.
 * The run itself is done by the scheduler command mm:run-map-issues-push (every minute).
 */
class MapIssuesPushController extends Controller
{
    public function start(Request $request): JsonResponse
    {
        try {
            $current = MapIssuesPushRun::current();
            if (MapIssuesPushRun::isActive($current)) {
                return response()->json(['success' => true, 'already_running' => true, 'run' => $current]);
            }

            $channels = MapIssuesPushRun::channelsToPush();
            if ($channels === []) {
                return response()->json(['success' => false, 'message' => 'No channel has a Missing Mapping count right now. Nothing to push.'], 422);
            }

            $user = $request->user();
            $run = MapIssuesPushRun::create($channels, (string) ($user->name ?? $user->email ?? 'someone'));

            return response()->json(['success' => true, 'already_running' => false, 'run' => $run]);
        } catch (\Throwable $e) {
            Log::error('map-issues push start failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function status(): JsonResponse
    {
        $run = MapIssuesPushRun::current();
        if ($run !== null) {
            $run['active'] = MapIssuesPushRun::isActive($run);
            $run['stalled'] = in_array($run['status'], ['queued', 'running'], true) && ! $run['active'];
            // queued for a while: the scheduler (cron) has not picked it up
            $run['waiting_long'] = $run['status'] === 'queued' && (time() - (int) $run['created_at']) > 150;
        }

        return response()->json(['success' => true, 'run' => $run, 'now' => time()]);
    }

    public function cancel(): JsonResponse
    {
        $run = MapIssuesPushRun::current();
        if ($run === null || ! in_array($run['status'], ['queued', 'running'], true)) {
            return response()->json(['success' => false, 'message' => 'No run is in progress.'], 422);
        }
        MapIssuesPushRun::requestCancel((string) $run['id']);
        if ($run['status'] === 'queued') {
            // not picked up yet: close it right away
            $run['status'] = 'cancelled';
            $run['finished_at'] = time();
            foreach ($run['channels'] as $i => $ch) {
                $run['channels'][$i]['status'] = 'cancelled';
            }
            MapIssuesPushRun::save($run);
        }

        return response()->json(['success' => true]);
    }
}
