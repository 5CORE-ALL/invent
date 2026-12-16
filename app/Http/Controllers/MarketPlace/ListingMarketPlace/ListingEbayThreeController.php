<?php

namespace App\Http\Controllers\MarketPlace\ListingMarketPlace;



use App\Http\Controllers\Controller;
use App\Support\Marketplace\AutomatedListingPage;
use App\Support\Marketplace\ChannelListingRegistry;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Models\EbayThreeListingStatus;
use App\Models\EbayThreeDataView;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListingEbayThreeController extends Controller
{
    use HandlesListingPublishActions;
    use ManagesEbayAccountListings;

    protected function listingPublishChannel(): string
    {
        return 'ebaythree';
    }

    protected function ebayAccountKey(): string
    {
        return 'ebay3';
    }

    protected function ebayAccountNumber(): int
    {
        return 3;
    }

    protected function ebayAccountMetricClass(): string
    {
        return \App\Models\Ebay3Metric::class;
    }

    public function listingEbayThree(Request $request)
    {
        $mode = $request->query('mode');
        $demo = $request->query('demo');
        $percentage = Cache::remember('ebaythree_marketplace_percentage', now()->addDays(30), function () {
            return 100;
        });

        return view('market-places.listing-market-places.listingEbayThree', [
            'ebayThreePercentage' => $percentage,
            'mode' => $mode,
            'demo' => $demo,
        ]);
    }

    public function getViewListingEbayThreeData(Request $request)
    {
        $rows = AutomatedListingPage::rows('ebaythree');
        $this->attachEbaySales($rows);

        return response()->json([
            'status' => 200,
            'data' => $rows,
        ]);
    }

    public function saveStatus(Request $request)
    {
        if ($response = $this->listingPublishResponse($request)) {
            return $response;
        }

        \Log::info('saveStatus called', ['request' => $request->all()]);
        
        $validated = $request->validate([
            'sku' => 'required|string',
            'nr_req' => 'nullable|string',
            'listed' => 'nullable|string',
            'buyer_link' => 'nullable|string',
            'seller_link' => 'nullable|string',
        ]);

        $sku = trim($validated['sku']);
        
        \Log::info('Saving status for SKU', ['sku' => $sku, 'nr_req' => $request->input('nr_req')]);
        
        // Get the most recent non-empty record, or create new
        $status = EbayThreeListingStatus::where('sku', $sku)
            ->orderBy('updated_at', 'desc')
            ->first();

        // If we have a record, use its value, otherwise start fresh
        if ($status) {
            $existing = is_array($status->value) ? $status->value : (json_decode($status->value, true) ?? []);
            
            // If existing is empty array, start fresh
            if (empty($existing)) {
                $existing = [];
            }
        } else {
            $existing = [];
        }

        // Only update the fields that are present in the request and not empty
        $fields = ['nr_req', 'listed', 'buyer_link', 'seller_link'];
        foreach ($fields as $field) {
            if ($request->has($field) && $request->input($field) !== null && $request->input($field) !== '') {
                $existing[$field] = $validated[$field];
            }
        }
        
        \Log::info('Final value to save', ['sku' => $sku, 'existing' => $existing]);

        // Clean up: Delete any duplicate records for this SKU before creating/updating
        EbayThreeListingStatus::where('sku', $sku)->delete();

        // Create a single clean record
        EbayThreeListingStatus::create([
            'sku' => $sku,
            'value' => $existing
        ]);

        if (isset($existing['nr_req'])) {
            $this->syncNrReqToEbayThreeDataView($sku, (string) $existing['nr_req']);
        }
        
        \Log::info('Status saved successfully', ['sku' => $sku]);

        return response()->json(['status' => 'success']);
    }

    /**
     * Mirror NR/REQ into ebay3_data_view.value (includes PARENT SKUs) so dataview stays aligned with listing status.
     */
    protected function syncNrReqToEbayThreeDataView(string $sku, string $nrReq): void
    {
        $sku = trim($sku);
        $nrReq = trim($nrReq);
        if ($sku === '') {
            return;
        }
        if ($nrReq !== 'NR' && $nrReq !== 'REQ') {
            return;
        }

        $ebayDataView = EbayThreeDataView::firstOrNew(['sku' => $sku]);
        $jsonData = is_array($ebayDataView->value)
            ? $ebayDataView->value
            : (json_decode($ebayDataView->value ?? '{}', true) ?: []);

        $jsonData['nr_req'] = $nrReq;

        $ebayDataView->value = $jsonData;
        $ebayDataView->save();
    }

    public function getNrReqCount()
    {
        return ChannelListingRegistry::nrReqCountArray('ebaythree');
    }

    public function import(Request $request)
    {
        try {
            $request->validate([
                'file' => 'required|mimes:csv,txt',
            ]);

            $file = $request->file('file');
            $fileContent = file($file);
            
            // Detect delimiter (comma or tab)
            $firstLine = $fileContent[0];
            $delimiter = (strpos($firstLine, "\t") !== false) ? "\t" : ",";
            
            // Parse CSV with detected delimiter
            $rows = array_map(function($line) use ($delimiter) {
                return str_getcsv($line, $delimiter);
            }, $fileContent);
            
            // Process header - remove BOM if present
            $header = array_map(function ($h) {
                return trim(preg_replace('/^\xEF\xBB\xBF/', '', $h));
            }, $rows[0]);

            unset($rows[0]);

            $allowedHeaders = ['sku', 'nr_req', 'listed', 'buyer_link', 'seller_link'];
            foreach ($header as $h) {
                if (!in_array($h, $allowedHeaders)) {
                    return response()->json([
                        'error' => "Invalid header '$h'. Allowed headers: " . implode(', ', $allowedHeaders)
                    ], 422);
                }
            }

            $processedCount = 0;
            $skippedCount = 0;
            $errorCount = 0;

            foreach ($rows as $rowIndex => $row) {
                if (count($row) < 1) {
                    $skippedCount++;
                    continue;
                }

                // Pad row with empty strings if it has fewer columns than header
                $headerCount = count($header);
                $rowCount = count($row);
                if ($rowCount < $headerCount) {
                    $row = array_pad($row, $headerCount, '');
                }
                
                // Trim row if it has more columns than header
                if ($rowCount > $headerCount) {
                    $row = array_slice($row, 0, $headerCount);
                }

                $rowData = array_combine($header, $row);
                $sku = trim($rowData['sku'] ?? '');

                if (!$sku) {
                    $skippedCount++;
                    continue;
                }

                try {
                    // Only import SKUs that exist in product_masters
                    if (!ProductMaster::where('sku', $sku)->exists()) {
                        $skippedCount++;
                        continue;
                    }

                    // Get the most recent non-empty record, or start fresh
                    $status = EbayThreeListingStatus::where('sku', $sku)
                        ->orderBy('updated_at', 'desc')
                        ->first();

                    if ($status) {
                        $existing = is_array($status->value) ? $status->value : (json_decode($status->value, true) ?? []);
                        if (empty($existing)) {
                            $existing = [];
                        }
                    } else {
                        $existing = [];
                    }

                    $fields = ['nr_req', 'listed', 'buyer_link', 'seller_link'];
                    foreach ($fields as $field) {
                        if (array_key_exists($field, $rowData) && $rowData[$field] !== '') {
                            $existing[$field] = trim($rowData[$field]);
                        }
                    }

                    // Clean up duplicates before creating/updating
                    EbayThreeListingStatus::where('sku', $sku)->delete();

                    // Create a single clean record
                    EbayThreeListingStatus::create([
                        'sku' => $sku,
                        'value' => $existing
                    ]);
                    
                    $processedCount++;
                    
                } catch (\Exception $rowError) {
                    $errorCount++;
                }
            }

            $message = 'CSV imported successfully';
            if ($errorCount > 0) {
                $message .= " (Processed: $processedCount, Skipped: $skippedCount, Errors: $errorCount)";
            }

            return response()->json([
                'success' => $message,
                'processed' => $processedCount,
                'skipped' => $skippedCount,
                'errors' => $errorCount
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Import failed: ' . $e->getMessage()
            ], 500);
        }
    }


    public function export(Request $request)
    {
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="listing_status.csv"',
        ];

        $columns = ['sku', 'nr_req', 'listed', 'buyer_link', 'seller_link'];

        $callback = function () use ($columns) {
            $file = fopen('php://output', 'w');

            // Write header row
            fputcsv($file, $columns);

            // Fetch all SKUs from product master
            $productMasters = ProductMaster::pluck('sku');

            foreach ($productMasters as $sku) {
                $status = EbayThreeListingStatus::where('sku', $sku)->first();

                $row = [
                    'sku'         => $sku,
                    'nr_req'      => $status->value['nr_req'] ?? '',
                    'listed'      => $status->value['listed'] ?? '',
                    'buyer_link'  => $status->value['buyer_link'] ?? '',
                    'seller_link' => $status->value['seller_link'] ?? '',
                ];

                fputcsv($file, $row);
            }

            fclose($file);
        };

        return new StreamedResponse($callback, 200, $headers);
    }
}