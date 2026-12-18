<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Services\AmazonBasketPromoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AmazonBasketPromoController extends Controller
{
    public function index(Request $request, AmazonBasketPromoService $service): JsonResponse
    {
        @set_time_limit(180);
        $refresh = $request->boolean('refresh');

        return response()->json($service->snapshot($refresh))
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
    }

    public function checkSku(Request $request, AmazonBasketPromoService $service): JsonResponse
    {
        @set_time_limit(60);

        return response()->json($service->checkSku((string) $request->query('sku', '')))
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
    }

    public function skus(string $promotionId, AmazonBasketPromoService $service): JsonResponse
    {
        @set_time_limit(180);

        return response()->json($service->loadPromotionSkus($promotionId))
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
    }
}
