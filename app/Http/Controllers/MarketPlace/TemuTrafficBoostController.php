<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Services\TemuTrafficBoostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Temu Traffic Boost — pull almost-sold-out Temu stock, approve it with the
 * rules in the modal, and push regular / pre-sale quantity back to Temu.
 */
class TemuTrafficBoostController extends Controller
{
    public function __construct(private TemuTrafficBoostService $boost) {}

    public function index()
    {
        return view('market-places.temu_traffic_boost', [
            'rules' => $this->boost->rules(),
        ]);
    }

    public function data(): JsonResponse
    {
        return response()->json($this->boost->rows());
    }

    public function saveRules(Request $request): JsonResponse
    {
        $rules = $this->boost->saveRules($request->all());
        $payload = $this->boost->rows();
        $payload['rules'] = $rules;
        $payload['message'] = 'Approved rules saved.';

        return response()->json($payload);
    }

    public function pull(): JsonResponse
    {
        return response()->json($this->boost->pull());
    }

    public function push(Request $request): JsonResponse
    {
        $items = $request->input('items', []);
        if (! is_array($items)) {
            $items = [];
        }

        return response()->json($this->boost->push($items));
    }
}
