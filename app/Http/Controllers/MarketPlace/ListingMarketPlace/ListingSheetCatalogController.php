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
     * Doc column: upload / replace (file) or clear (remove=1) the document of one SKU.
     */
    public function saveDoc(Request $request, string $channel): JsonResponse
    {
        $slug = $this->requireSlug($channel);
        $request->validate([
            'sku' => 'required|string',
            'remove' => 'nullable|boolean',
            'link' => 'nullable|url:http,https|max:2000',
            'file' => 'nullable|file|max:20480|mimes:pdf,doc,docx,xls,xlsx,csv,txt,png,jpg,jpeg,webp,zip',
        ]);

        $service = app(SheetListingCatalogService::class);
        $sku = trim((string) $request->input('sku'));

        // A link (Drive, Dropbox, any web page) instead of a file. An empty link clears it.
        if ($request->exists('link') && ! $request->hasFile('file') && ! $request->boolean('remove')) {
            try {
                $link = trim((string) $request->input('link', ''));
                $savedLink = $service->saveDocLink($slug, $sku, $link !== '' ? $link : null);
            } catch (\Throwable $e) {
                return response()->json(['error' => $e->getMessage()], 500);
            }

            return response()->json(['status' => 'success', 'doc_link' => $savedLink]);
        }

        try {
            if ($request->boolean('remove')) {
                $saved = $service->saveDoc($slug, $sku, null, null);
            } else {
                $file = $request->file('file');
                if (! $file) {
                    return response()->json(['error' => 'Choose a file.'], 422);
                }
                $original = $file->getClientOriginalName();
                $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', $original) ?: 'document';
                $path = $file->storeAs('listing-docs/'.$slug, \Illuminate\Support\Str::random(8).'_'.$safe, 'public');
                $saved = $service->saveDoc($slug, $sku, $path, $original);
            }
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }

        if (! empty($saved['old_path']) && $saved['old_path'] !== $saved['doc_path']) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($saved['old_path']);
        }

        return response()->json([
            'status' => 'success',
            'doc_name' => $saved['doc_name'],
            'doc_url' => $saved['doc_path'] ? '/storage/'.ltrim($saved['doc_path'], '/') : null,
        ]);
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
