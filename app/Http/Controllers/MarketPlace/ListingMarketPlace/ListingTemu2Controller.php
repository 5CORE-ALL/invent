<?php

namespace App\Http\Controllers\MarketPlace\ListingMarketPlace;

use App\Http\Controllers\Controller;
use App\Models\ProductMaster;
use App\Models\Temu2ListingStatus;
use App\Models\Temu2Metric;
use App\Models\Temu2Pricing;
use App\Services\MarketplaceManager\Temu2InventorySyncService;
use App\Services\TemuShopifySalesService;
use App\Services\MarketplaceManager\Temu2ListingPublishService;
use App\Support\Marketplace\AutomatedListingPage;
use App\Support\Marketplace\ChannelListingRegistry;
use App\Support\Marketplace\Temu2Nroi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListingTemu2Controller extends Controller
{
    use HandlesListingPublishActions;

    protected function listingPublishChannel(): string
    {
        return 'temu2';
    }

    public function listingTemu2(Request $request)
    {
        $mode = $request->query('mode');
        $demo = $request->query('demo');
        $percentage = Cache::remember('temu2_marketplace_percentage', now()->addDays(30), function () {
            return 100;
        });

        return view('market-places.listing-market-places.listingTemu2', [
            'temuPercentage' => $percentage,
            'mode' => $mode,
            'demo' => $demo,
        ]);
    }

    public function getViewListingTemu2Data(Request $request)
    {
        return response()->json([
            'status' => 200,
            'data' => $this->rowsWithNroi(),
        ]);
    }

    /**
     * Temu 2 listing rows with NROI% at the Temu 2 marketplace price (the live base price on Temu 2, same number the
     * Temu 2 Analytics page uses). A SKU that is not on Temu 2 yet has no marketplace price, so it uses its Std Prc,
     * which is the price it would be published with.
     */
    private function rowsWithNroi()
    {
        $rows = AutomatedListingPage::rows('temu2');
        $live = $this->temu2MarketplacePrices();
        foreach ($rows as $row) {
            $key = TemuShopifySalesService::normalizeTemuSku((string) $row->sku);
            $price = $live[$key] ?? null;
            $source = 'temu2';
            if (! ($price > 0)) {
                $price = isset($row->std_price) ? (float) $row->std_price : null;
                $source = 'std';
            }
            try {
                $row->nroi_percent = Temu2Nroi::forProduct($row, $price);
            } catch (\Throwable $e) {
                $row->nroi_percent = null;
            }
            $row->nroi_price = $price > 0 ? round((float) $price, 2) : null;
            $row->nroi_price_source = $row->nroi_percent === null ? null : $source;
        }

        return $rows;
    }

    /**
     * @return array<string, float> normalized SKU => base price on Temu 2. A price on the Temu 2 pricing sheet wins over the
     *                              synced marketplace price, as it does on the Temu 2 Analytics page.
     */
    private function temu2MarketplacePrices(): array
    {
        $out = [];
        foreach (Temu2Metric::query()->get(['sku', 'base_price']) as $metric) {
            $key = TemuShopifySalesService::normalizeTemuSku((string) $metric->sku);
            $price = (float) ($metric->base_price ?? 0);
            if ($key !== '' && $price > 0 && ! isset($out[$key])) {
                $out[$key] = $price;
            }
        }
        if (Schema::hasTable('temu2_pricing')) {
            $seen = [];
            foreach (Temu2Pricing::query()->get(['sku', 'base_price']) as $sheet) {
                $key = TemuShopifySalesService::normalizeTemuSku((string) $sheet->sku);
                $price = ($sheet->base_price !== null && $sheet->base_price !== '') ? (float) $sheet->base_price : 0.0;
                if ($key !== '' && $price > 0 && ! isset($seen[$key])) {
                    $seen[$key] = true;
                    $out[$key] = $price;
                }
            }
        }

        return $out;
    }

    /**
     * "Auto Pull": set inventory to 0 on Temu 2 for every SKU whose NROI% (at its Temu 2 price) is below 30.
     * With preview=1 it only reports how many SKUs it would change.
     */
    public function zeroLowNroi(Request $request, Temu2InventorySyncService $sync)
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }

        $low = [];
        foreach ($this->rowsWithNroi() as $row) {
            $sku = trim((string) $row->sku);
            if ($sku === '' || stripos($sku, 'PARENT') !== false || ($row->nr_req ?? '') === 'NR') {
                continue;
            }
            if (Temu2Nroi::isLow($row->nroi_percent !== null ? (float) $row->nroi_percent : null)) {
                $low[] = $sku;
            }
        }

        $result = $sync->zeroSkus($low, $request->boolean('preview'));
        $result['below_30'] = count($low);
        $result['preview'] = $request->boolean('preview');
        $result['success'] = true;
        unset($result['skus']);

        return response()->json($result);
    }
    public function saveStatus(Request $request, Temu2ListingPublishService $publisher)
    {
        if ($response = $this->listingPublishResponse($request)) {
            return $response;
        }

        $validated = $request->validate([
            'sku' => 'required|string',
            'nr_req' => 'nullable|string',
            'listed' => 'nullable|string',
            'buyer_link' => 'nullable|url',
            'seller_link' => 'nullable|url',
        ]);

        $sku = $validated['sku'];
        $status = Temu2ListingStatus::where('sku', $sku)->first();
        $existing = $status ? $status->value : [];

        $fields = ['nr_req', 'listed', 'buyer_link', 'seller_link'];
        foreach ($fields as $field) {
            if ($request->has($field)) {
                $existing[$field] = $validated[$field];
            }
        }

        Temu2ListingStatus::updateOrCreate(
            ['sku' => $validated['sku']],
            ['value' => $existing]
        );

        return response()->json(['status' => 'success']);
    }

    public function getNrReqCount()
    {
        return ChannelListingRegistry::nrReqCountArray('temu2');
    }

    public function publish(Request $request, Temu2ListingPublishService $publisher)
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }

        $skus = $request->input('skus');
        if (! is_array($skus) || $skus === []) {
            $single = trim((string) $request->input('sku', ''));
            $skus = $single !== '' ? [$single] : [];
        }

        $validatedSkus = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku !== '') {
                $validatedSkus[] = $sku;
            }
        }
        if ($validatedSkus === []) {
            return response()->json([
                'success' => false,
                'message' => 'SKU is required.',
            ], 422);
        }

        try {
            $mode = strtolower(trim((string) $request->input('mode', 'variation'))) === 'single'
                ? 'single'
                : 'variation';
            $parentHint = trim((string) $request->input('parent', $request->input('parent_hint', '')));
            $result = $publisher->publishSkus(
                $validatedSkus,
                ! $request->boolean('confirmed'),
                $mode,
                $parentHint,
                null,
                $mode === 'variation' ? \App\Services\MarketplaceManager\ListingVariationPreviewService::temuAttachFromRequest($request) : []
            );
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Publish to Temu 2 failed: '.$e->getMessage(),
            ], 500);
        }

        \App\Support\Marketplace\ListingChannelCounts::refreshAfterPublish('temu2', $result);

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    public function publishPreview(Request $request, Temu2ListingPublishService $publisher)
    {
        $skus = $request->input('skus');
        if (! is_array($skus) || $skus === []) {
            $single = trim((string) $request->input('sku', ''));
            $skus = $single !== '' ? [$single] : [];
        }

        $validatedSkus = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku !== '') {
                $validatedSkus[] = $sku;
            }
        }
        if ($validatedSkus === []) {
            return response()->json([
                'success' => false,
                'message' => 'Select at least one SKU.',
                'groups' => [],
            ], 422);
        }

        return response()->json($publisher->previewFromSkus($validatedSkus, $this->skuParentsFromPreviewRequest($request)));
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:csv,txt',
        ]);

        $file = $request->file('file');
        $rows = array_map('str_getcsv', file($file));
        $header = array_map(function ($h) {
            return trim(preg_replace('/^\xEF\xBB\xBF/', '', $h));
        }, $rows[0]);

        unset($rows[0]);

        $allowedHeaders = ['sku', 'listed', 'buyer_link', 'seller_link'];
        foreach ($header as $h) {
            if (! in_array($h, $allowedHeaders)) {
                return response()->json([
                    'error' => "Invalid header '$h'. Allowed headers: " . implode(', ', $allowedHeaders),
                ], 422);
            }
        }

        foreach ($rows as $row) {
            if (count($row) < 1) {
                continue;
            }

            $rowData = array_combine($header, $row);
            $sku = trim($rowData['sku'] ?? '');

            if (! $sku) {
                continue;
            }

            if (! ProductMaster::where('sku', $sku)->exists()) {
                continue;
            }

            $status = Temu2ListingStatus::where('sku', $sku)->first();
            $existing = $status ? $status->value : [];

            $fields = ['listed', 'buyer_link', 'seller_link'];
            foreach ($fields as $field) {
                if (array_key_exists($field, $rowData) && $rowData[$field] !== '') {
                    $existing[$field] = $rowData[$field];
                }
            }

            Temu2ListingStatus::updateOrCreate(
                ['sku' => $sku],
                ['value' => $existing]
            );
        }

        return response()->json(['success' => 'CSV imported successfully']);
    }

    public function export(Request $request)
    {
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="listing_temu2_status.csv"',
        ];

        $columns = ['sku', 'listed', 'buyer_link', 'seller_link'];

        $callback = function () use ($columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            $productMasters = ProductMaster::pluck('sku');

            foreach ($productMasters as $sku) {
                $status = Temu2ListingStatus::where('sku', $sku)->first();

                fputcsv($file, [
                    'sku' => $sku,
                    'listed' => $status->value['listed'] ?? '',
                    'buyer_link' => $status->value['buyer_link'] ?? '',
                    'seller_link' => $status->value['seller_link'] ?? '',
                ]);
            }

            fclose($file);
        };

        return new StreamedResponse($callback, 200, $headers);
    }

    /**
     * @return array<string, string>
     */
    private function skuParentsFromPreviewRequest(Request $request): array
    {
        $raw = $request->input('sku_parents', $request->input('skuParents', []));
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $sku => $parent) {
            if (is_array($parent)) {
                $sku = $parent['sku'] ?? $sku;
                $parent = $parent['parent'] ?? '';
            }
            $sku = trim((string) $sku);
            $parent = trim((string) $parent);
            if ($sku !== '') {
                $out[$sku] = $parent;
            }
        }

        return $out;
    }
}
