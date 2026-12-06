<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Temu Actionalerts — Seller Center "Action needed" cards, with a link
 * to Seller Center (where the alert is fixed) and the Invent page for the same issue.
 */
class TemuActionAlertsController extends Controller
{
    public function index()
    {
        return view('market-places.temu_action_alerts');
    }

    public function data(): JsonResponse
    {
        $rows = $this->alerts();

        return response()->json([
            'data' => $rows,
            'total' => count($rows),
            'items' => array_sum(array_map(static fn (array $row): int => (int) $row['count'], $rows)),
        ]);
    }

    /**
     * Action needed cards from Temu Seller Center (home).
     * fix_url opens Seller Center, which shows these cards after sign-in.
     *
     * @return list<array<string, mixed>>
     */
    private function alerts(): array
    {
        $seller = 'https://seller.temu.com/';

        return [
            [
                'id' => 'weight-dimensions',
                'sort' => 1,
                'alert' => 'Abnormal product weight or dimensions',
                'is_new' => true,
                'count' => 1,
                'detail' => '1 product(s) may have incorrect weight or dimensions that could cause shipping or pickup issues.',
                'where' => 'Seller Center → Action needed → Abnormal product weight or dimensions',
                'fix_url' => $seller,
                'app_url' => route('listing.temu'),
                'app_label' => 'Listing Temu 1',
            ],
            [
                'id' => 'traffic-boost',
                'sort' => 2,
                'alert' => 'Traffic boost opportunity',
                'is_new' => false,
                'count' => 199,
                'detail' => 'Products that can get extra traffic. Pick a boost tier in Seller Center and enroll them.',
                'where' => 'Seller Center → Products → Traffic boost',
                'fix_url' => $seller,
                'app_url' => route('temu.traffic.boost'),
                'app_label' => 'Temu Traffic Boost',
            ],
            [
                'id' => 'low-stock',
                'sort' => 3,
                'alert' => 'Products with low stock',
                'is_new' => false,
                'count' => 6,
                'detail' => 'Listings running low on stock. Restock them before they drop out of search.',
                'where' => 'Seller Center → Products → Low stock',
                'fix_url' => $seller,
                'app_url' => route('newtemuone.index'),
                'app_label' => 'Temu 1 Analytics',
            ],
            [
                'id' => 'recommended-attributes',
                'sort' => 4,
                'alert' => 'Recommended product attributes',
                'is_new' => false,
                'count' => 4,
                'detail' => 'Temu wants more attributes filled in on these listings.',
                'where' => 'Seller Center → Products → Recommended attributes',
                'fix_url' => $seller,
                'app_url' => route('temu1.item.data'),
                'app_label' => 'Temu 1 Data',
            ],
            [
                'id' => 'missing-list-price',
                'sort' => 5,
                'alert' => 'Missing list price',
                'is_new' => false,
                'count' => 11,
                'detail' => 'No list price (the strikethrough retail price). It has to be higher than the base price.',
                'where' => 'Seller Center → Products → Missing list price',
                'fix_url' => $seller,
                'app_url' => route('newtemuone.index'),
                'app_label' => 'Temu 1 Analytics',
            ],
            [
                'id' => 'top-stock-alert',
                'sort' => 6,
                'alert' => 'Top products stock alert',
                'is_new' => false,
                'count' => 2,
                'detail' => 'Top-selling products whose stock is too low.',
                'where' => 'Seller Center → Products → Top products stock alert',
                'fix_url' => $seller,
                'app_url' => route('newtemuone.index'),
                'app_label' => 'Temu 1 Analytics',
            ],
            [
                'id' => 'compliance',
                'sort' => 7,
                'alert' => 'Compliance requirements not met',
                'is_new' => false,
                'count' => 5,
                'detail' => 'Listings missing a compliance document or requirement.',
                'where' => 'Seller Center → Compliance',
                'fix_url' => $seller,
                'app_url' => route('listing.temu'),
                'app_label' => 'Listing Temu 1',
            ],
            [
                'id' => 'brands',
                'sort' => 8,
                'alert' => 'Add and link brands',
                'is_new' => false,
                'count' => 1,
                'detail' => 'A product still needs its brand added and linked.',
                'where' => 'Seller Center → Products → Brands',
                'fix_url' => $seller,
                'app_url' => route('listing.temu'),
                'app_label' => 'Listing Temu 1',
            ],
            [
                'id' => 'prohibited-terms',
                'sort' => 9,
                'alert' => 'Remove prohibited terms with AI',
                'is_new' => true,
                'count' => 1,
                'detail' => 'A listing uses a prohibited term. Seller Center can remove it with AI.',
                'where' => 'Seller Center → Products → Remove prohibited terms',
                'fix_url' => $seller,
                'app_url' => route('temu1.item.data'),
                'app_label' => 'Temu 1 Data',
            ],
        ];
    }
}
