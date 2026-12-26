<?php

namespace App\Http\Controllers\MarketPlace\ListingMarketPlace;

use App\Http\Controllers\Controller;
use App\Support\Marketplace\AutomatedListingPage;
use App\Support\Marketplace\ChannelListingRegistry;
use App\Support\Marketplace\ListingChannelCounts;
use App\Support\Marketplace\SheetListingCatalog;
use App\Support\Marketplace\SheetListingCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListingSheetCatalogController extends Controller
{
    public function show(Request $request, string $channel): View
    {
        $slug = $this->requireSlug($channel);

        return view('market-places.listing-market-places.listingSheetCatalog', [
            'mode' => $request->query('mode'),
            'demo' => $request->query('demo'),
            'channel' => $slug,
            'label' => SheetListingCatalog::label($slug),
            'counts' => ChannelListingRegistry::nrReqCountArray($slug),
        ]);
    }

    public function data(string $channel): JsonResponse
    {
        $slug = $this->requireSlug($channel);

        return response()->json([
            'status' => 200,
            'data' => AutomatedListingPage::rows($slug),
        ]);
    }

    /**
     * Bulk Listed / Not Listed and NR / REQ for the selected rows (one recount at the end).
     */
    public function saveStatusBulk(Request $request, string $channel): JsonResponse
    {
        $slug = $this->requireSlug($channel);
        $statusClass = SheetListingCatalog::statusClass($slug);
        if ($statusClass === null || ! Schema::hasTable((new $statusClass)->getTable())) {
            return response()->json(['error' => 'Listing table is not ready. Run migrations.'], 503);
        }

        $validated = $request->validate([
            'skus' => 'required|array|min:1|max:3000',
            'skus.*' => 'required|string',
            'nr_req' => 'nullable|string',
            'listed' => 'nullable|string',
        ]);

        $fields = [];
        foreach (['nr_req', 'listed'] as $field) {
            if ($request->exists($field)) {
                $fields[$field] = $validated[$field] ?? '';
            }
        }
        if ($fields === []) {
            return response()->json(['error' => 'Nothing to save.'], 422);
        }

        @set_time_limit(300);
        $service = app(SheetListingCatalogService::class);
        $saved = 0;
        foreach (array_unique($validated['skus']) as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $service->saveStatusFields($slug, $sku, $fields, false);
            $saved++;
        }

        return response()->json(['status' => 'success', 'saved' => $saved, 'counts' => $service->refreshCounts($slug)]);
    }

    /**
     * Doc column: save the text of one SKU's doc (pasted or typed in the editor), or clear it (remove=1).
     */
    public function saveDoc(Request $request, string $channel): JsonResponse
    {
        $slug = $this->requireSlug($channel);
        $request->validate([
            'sku' => 'required|string',
            'remove' => 'nullable|boolean',
            'content' => 'nullable|string|max:3000000',
        ]);

        $service = app(SheetListingCatalogService::class);
        $sku = trim((string) $request->input('sku'));

        try {
            $html = null;
            if (! $request->boolean('remove')) {
                $clean = \App\Support\RichTextSanitizer::clean((string) $request->input('content', ''));
                $html = \App\Support\RichTextSanitizer::isEmpty($clean) ? null : $clean;
            }
            $service->saveDocContent($slug, $sku, $html);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }

        return response()->json(['status' => 'success', 'has_doc' => $html !== null]);
    }

    /** The saved doc text of one SKU (opened in the Doc editor). */
    public function showDoc(Request $request, string $channel): JsonResponse
    {
        $slug = $this->requireSlug($channel);
        $request->validate(['sku' => 'required|string']);

        try {
            $html = app(SheetListingCatalogService::class)->docContent($slug, trim((string) $request->query('sku')));
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }

        return response()->json(['status' => 'success', 'content' => $html ?? '']);
    }
    public function getNrReqCount(): array
    {
        return ChannelListingRegistry::nrReqCountArray('depop');
    }

    public function saveStatus(Request $request, string $channel): JsonResponse
    {
        $slug = $this->requireSlug($channel);
        $statusClass = SheetListingCatalog::statusClass($slug);
        if ($statusClass === null || ! Schema::hasTable((new $statusClass)->getTable())) {
            return response()->json(['error' => 'Listing table is not ready. Run migrations.'], 503);
        }

        $validated = $request->validate([
            'sku' => 'required|string',
            'nr_req' => 'nullable|string',
            'listed' => 'nullable|string',
            'buyer_link' => 'nullable|string',
            'seller_link' => 'nullable|string',
        ]);

        $fields = [];
        foreach (['nr_req', 'listed', 'buyer_link', 'seller_link'] as $field) {
            if ($request->exists($field)) {
                $fields[$field] = $validated[$field] ?? '';
            }
        }

        $counts = app(SheetListingCatalogService::class)->saveStatusFields(
            $slug,
            trim((string) $validated['sku']),
            $fields
        );

        return response()->json(['status' => 'success', 'counts' => $counts]);
    }

    public function import(Request $request, string $channel): JsonResponse
    {
        $slug = $this->requireSlug($channel);
        $request->validate([
            'file' => 'required|file|mimes:csv,txt',
        ]);

        try {
            $result = app(SheetListingCatalogService::class)->importUploadedCatalog($slug, $request->file('file'));
            $counts = $result['counts'] ?? ListingChannelCounts::forChannel($slug, false);

            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'processed' => $result['processed'],
                'listed' => $result['listed'],
                'skipped' => $result['skipped'],
                'unmatched' => $result['unmatched'],
                'counts' => $counts,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function template(string $channel): StreamedResponse
    {
        $slug = $this->requireSlug($channel);

        return response()->streamDownload(function () {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['sku', 'listing_id', 'buyer_link']);
            fputcsv($file, ['EXAMPLE-SKU-1', '', '']);
            fputcsv($file, ['EXAMPLE-SKU-2', '', '']);
            fclose($file);
        }, $slug.'-current-listings-template.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function export(string $channel): StreamedResponse
    {
        $slug = $this->requireSlug($channel);
        $statusClass = SheetListingCatalog::statusClass($slug);

        return response()->streamDownload(function () use ($statusClass) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['sku', 'listed', 'listing_id', 'buyer_link', 'seller_link']);
            if ($statusClass && Schema::hasTable((new $statusClass)->getTable())) {
                foreach ($statusClass::query()->orderBy('sku')->get() as $row) {
                    $value = is_array($row->value) ? $row->value : [];
                    fputcsv($file, [
                        $row->sku,
                        $value['listed'] ?? '',
                        $value['listing_id'] ?? '',
                        $value['buyer_link'] ?? '',
                        $value['seller_link'] ?? '',
                    ]);
                }
            }
            fclose($file);
        }, $slug.'-current-listings.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    private function requireSlug(string $channel): string
    {
        $slug = ListingChannelCounts::normalize($channel);
        if (! SheetListingCatalog::has($slug)) {
            abort(404, 'Sheet listing channel not found');
        }

        return $slug;
    }
}
