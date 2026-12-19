<?php

namespace App\Console\Commands;

use App\Models\ShopifyB2CDailyData;
use App\Models\ProductMaster;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class FetchShopifyB2CMetrics extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:fetch-shopify-b2c-metrics 
                            {--days=60 : Number of days to fetch (default: 60 for L30 and L60)}
                            {--from= : Start date (YYYY-MM-DD)}
                            {--to= : End date (YYYY-MM-DD)}
                            {--fresh : Clear existing data before fetching}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fetch Shopify B2C order data (excludes marketplace orders like TikTok, Amazon, eBay, etc.)';

    private $shopifyStoreUrl;
    private $shopifyAccessToken;
    private $totalFetched = 0;
    private $totalInserted = 0;
    private $totalUpdated = 0;
    private $totalFailed = 0; // order lines that could not be saved: the run is then NOT complete (exit code 1)
    private $totalSkipped = 0; // Orders skipped due to marketplace tags
    private $totalRemoved = 0; // Previously saved rows removed because the order is no longer pure B2C
    private $rejectedOrderIds = [];

    /**
     * Execute the console command.
     */
    public function handle()
    {
        Log::info('Starting FetchShopifyB2CMetrics command');
        $this->info('Starting FetchShopifyB2CMetrics command');

        // Initialize Shopify credentials
        $this->shopifyStoreUrl = config('services.shopify.store_url');
        $this->shopifyAccessToken = config('services.shopify.access_token');

        if (empty($this->shopifyStoreUrl) || empty($this->shopifyAccessToken)) {
            $this->error('Missing Shopify API credentials in .env file');
            $this->line('Required: SHOPIFY_STORE_URL, SHOPIFY_ACCESS_TOKEN');
            return 1;
        }

        $this->info("Store URL: {$this->shopifyStoreUrl}");
        $this->info("Access Token: " . substr($this->shopifyAccessToken, 0, 15) . "...");

        // Verify API connection
        if (!$this->verifyCredentials()) {
            $this->error('Failed to verify Shopify API credentials');
            return 1;
        }

        try {
            // Calculate date range
            $days = (int) $this->option('days');
            $fromDate = $this->option('from') 
                ? Carbon::parse($this->option('from')) 
                : Carbon::now()->subDays($days);
            $toDate = $this->option('to') 
                ? Carbon::parse($this->option('to'))->endOfDay() 
                : Carbon::now();

            $this->info("Fetching orders from {$fromDate->format('Y-m-d')} to {$toDate->format('Y-m-d')}");

            // Clear existing data if fresh option is set
            if ($this->option('fresh')) {
                $this->info('Clearing existing data...');
                ShopifyB2CDailyData::truncate();
                $this->info('✅ Existing data cleared');
            }

            // Fetch orders from Shopify API
            $this->info('Step 1/3: Fetching orders from Shopify API...');
            if (! $this->fetchOrders($fromDate, $toDate)) {
                $this->error('Shopify B2C fetch stopped before the last page.');
                // Still re-label by date so orders that aged out of the 30-day window stop
                // counting as L30 even though this run could not finish.
                $this->updatePeriodLabels();
                return 1;
            }

            // Update period labels (L30/L60)
            $this->info('Step 2/3: Updating period labels...');
            $this->updatePeriodLabels();

            // Debug summary
            $this->info('Step 3/3: Generating summary...');
            $this->debugStatus();

            Log::info('Completed FetchShopifyB2CMetrics command successfully', [
                'total_fetched' => $this->totalFetched,
                'total_inserted' => $this->totalInserted,
                'total_updated' => $this->totalUpdated,
            ]);
            
            $this->info('✅ Completed FetchShopifyB2CMetrics command successfully');
            return 0;
        } catch (\Exception $e) {
            Log::error('Error in FetchShopifyB2CMetrics command: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            $this->error('Error in FetchShopifyB2CMetrics command: ' . $e->getMessage());
            return 1;
        }
    }

    private function verifyCredentials()
    {
        $this->info("Testing Shopify API connection...");

        try {
            $response = $this->shopifyGetWithRateLimitRetry(
                "https://{$this->shopifyStoreUrl}/admin/api/2024-10/orders.json",
                ['limit' => 1, 'status' => 'any']
            );

            if ($response->successful()) {
                $this->info("✅ Shopify API Connection Successful!");
                return true;
            }

            $this->error("❌ Shopify API Connection Failed!");
            $this->error("Status: " . $response->status());
            $this->error("Response: " . $response->body());
            return false;
        } catch (\Exception $e) {
            $this->error("Connection test failed: " . $e->getMessage());
            return false;
        }
    }

    private function shopifyGet(string $url, array $query)
    {
        return Http::withHeaders([
            'X-Shopify-Access-Token' => $this->shopifyAccessToken,
            'Content-Type' => 'application/json',
        ])->timeout(120)->get($url, $query);
    }

    /**
     * Shopify B2C allows 2 calls/second. A 429 on the credential check used to
     * abort the whole metrics run even after shopify:sync-orders had succeeded.
     */
    private function shopifyGetWithRateLimitRetry(string $url, array $query, int $maxAttempts = 8)
    {
        $response = $this->shopifyGet($url, $query);
        for ($attempt = 1; $attempt < $maxAttempts && $response->status() === 429; $attempt++) {
            $wait = $this->shopifyRetryWaitSeconds($response, $attempt);
            $this->warn("Shopify rate limit (429). Waiting {$wait}s (attempt {$attempt}/{$maxAttempts})...");
            sleep($wait);
            $response = $this->shopifyGet($url, $query);
        }

        return $response;
    }

    private function shopifyRetryWaitSeconds($response, int $attempt): int
    {
        $retryAfter = (int) $response->header('Retry-After');
        $backoff = min(2 ** $attempt, 20);

        return min(30, max($retryAfter, $backoff));
    }

    private function fetchOrders($fromDate, $toDate)
    {
        Log::info('Starting fetchOrders', [
            'from' => $fromDate->format('Y-m-d'),
            'to' => $toDate->format('Y-m-d')
        ]);

        $pageInfo = null;
        $hasMore = true;
        $pageCount = 0;
        $completed = true;

        while ($hasMore) {
            $pageCount++;
            
            $queryParams = [
                'limit' => 250,
                'status' => 'any',
                'created_at_min' => $fromDate->toIso8601String(),
                'created_at_max' => $toDate->toIso8601String(),
            ];

            if ($pageInfo) {
                $queryParams = ['limit' => 250, 'page_info' => $pageInfo];
            }

            try {
                $response = $this->shopifyGetWithRateLimitRetry(
                    "https://{$this->shopifyStoreUrl}/admin/api/2024-10/orders.json",
                    $queryParams
                );

                if (!$response->successful()) {
                    $this->error("Failed to fetch orders (Page {$pageCount}): " . $response->body());
                    Log::error("Failed to fetch orders", [
                        'page' => $pageCount,
                        'status' => $response->status(),
                        'body' => $response->body()
                    ]);
                    $completed = false;
                    break;
                }

                $json = $response->json();
                if (! is_array($json) || ! isset($json['orders']) || ! is_array($json['orders'])) {
                    // a 200 without an orders array is not "no orders": the page is unreadable, so the run is incomplete
                    $this->error("Unexpected Shopify response (Page {$pageCount}): no orders array");
                    Log::error('Shopify orders response without an orders array', ['page' => $pageCount]);
                    $completed = false;
                    break;
                }
                $orders = $json['orders'];
                $orderCount = count($orders);
                $this->totalFetched += $orderCount;

                $this->info("  Page {$pageCount}: Processing {$orderCount} orders (Total fetched: {$this->totalFetched})");

                $this->rejectedOrderIds = [];
                foreach ($orders as $order) {
                    $this->processOrder($order);
                }
                $this->purgeRejectedOrders();

                // Get next page info from Link header
                $pageInfo = $this->getNextPageInfo($response);
                $hasMore = (bool) $pageInfo;

                if ($hasMore) {
                    usleep(1100000);
                }

            } catch (\Exception $e) {
                // Handle rate limit error (429) with retry
                if (strpos($e->getMessage(), '429') !== false) {
                    $this->warn("Rate limit hit, waiting 2 seconds before retry...");
                    sleep(2);
                    continue;
                }
                $this->error("Error fetching page {$pageCount}: " . $e->getMessage());
                Log::error("Error fetching orders", [
                    'page' => $pageCount,
                    'error' => $e->getMessage()
                ]);
                $completed = false;
                break;
            }
        }

        $this->info("✅ Fetched {$this->totalFetched} orders across {$pageCount} pages");
        $this->info("   Shopify B2C: Inserted: {$this->totalInserted} | Updated: {$this->totalUpdated}");
        $this->info("   Marketplace Orders Skipped: {$this->totalSkipped} (TikTok, Amazon, eBay, etc.)");
        $this->info("   Stale non-B2C rows removed: {$this->totalRemoved}");

        if ($this->totalFailed > 0) {
            $this->error("{$this->totalFailed} order line(s) could not be saved: this run is NOT complete.");
            $completed = false;
        }

        return $completed;
    }

    /**
     * Delete saved rows for orders Shopify now reports as non-B2C (marketplace tag, blank tag,
     * draft, cancelled). Without this, an order that was B2C when first fetched keeps counting
     * in L30 Orders / Qty / Sales after it is re-tagged or cancelled.
     */
    private function purgeRejectedOrders(): void
    {
        $ids = array_values(array_unique($this->rejectedOrderIds));
        $this->rejectedOrderIds = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $removed = ShopifyB2CDailyData::whereIn('order_id', $chunk)->delete();
            if ($removed > 0) {
                $this->totalRemoved += $removed;
            }
        }
    }

    private function processOrder($order)
    {
        $orderId = $order['id'] ?? null;
        $orderNumber = $order['order_number'] ?? null;
        $orderDate = isset($order['created_at']) ? Carbon::parse($order['created_at']) : null;
        $financialStatus = $order['financial_status'] ?? null;
        $fulfillmentStatus = $order['fulfillment_status'] ?? null;
        $sourceName = $order['source_name'] ?? null;
        $tags = $order['tags'] ?? '';

        // =====================================================
        // FILTER: Only process pure Shopify B2C orders
        // Must have exact "Shopify B2C" tag
        // Exclude blank tags, marketplace orders, and other sources
        // =====================================================
        
        // Excluded marketplace tags
        $excludedTags = [
            'TikTok', 'Amazon', 'eBay', 'Temu', 'Walmart', 'Reverb',
            'Wayfair', 'Shein', 'AliExpress', 'Mercari', 'doba',
            'Ebay3', 'Ebay2', 'Best Buy USA', 'Macy', 'Faire',
            'Newegg', 'Instagram', 'Facebook', 'FB Shop', 'FB Marketplace',
            // Additional excluded tags
            'Mirakl', 'APPSCENIC', 'WHITE LABEL',
            'vajro_mobile_app', 'vitals_conversion', 'customer-cancel', 'coc-cancelled'
        ];

        // Check if order has any marketplace/excluded tag
        $isExcludedOrder = false;
        foreach ($excludedTags as $tag) {
            if (stripos($tags, $tag) !== false) {
                $isExcludedOrder = true;
                break;
            }
        }

        // Skip if:
        // 1. Tags are blank/empty
        // 2. Has excluded marketplace tags
        // 3. Draft orders
        // 4. Tag is NOT exactly "Shopify B2C"
        $isBlankTag = empty(trim($tags));
        $isNotShopifyB2C = (trim($tags) !== 'Shopify B2C');
        
        // Cancelled orders are not sales, so they never belong in the B2C counts.
        $isCancelled = !empty($order['cancelled_at']);

        if ($isBlankTag || $isExcludedOrder || stripos($sourceName, 'draft_order') !== false || $isNotShopifyB2C || $isCancelled) {
            $this->totalSkipped++;
            // An order saved earlier may have been re-tagged (e.g. to a marketplace) or cancelled
            // since. Queue it so its stale B2C rows are removed at the end of the page.
            if ($orderId) {
                $this->rejectedOrderIds[] = (string) $orderId;
            }
            return; // Skip this order
        }
        // =====================================================

        // Customer info
        $customerName = null;
        $customerEmail = $order['email'] ?? null;
        if (isset($order['customer'])) {
            $firstName = $order['customer']['first_name'] ?? '';
            $lastName = $order['customer']['last_name'] ?? '';
            $customerName = trim("{$firstName} {$lastName}");
        }

        // Shipping info
        $shippingCity = null;
        $shippingCountry = null;
        if (isset($order['shipping_address'])) {
            $shippingCity = $order['shipping_address']['city'] ?? null;
            $shippingCountry = $order['shipping_address']['country'] ?? null;
        }

        // Tracking info (from first fulfillment)
        $trackingCompany = null;
        $trackingNumber = null;
        $trackingUrl = null;
        if (!empty($order['fulfillments'])) {
            $fulfillment = $order['fulfillments'][0];
            $trackingCompany = $fulfillment['tracking_company'] ?? null;
            $trackingNumber = $fulfillment['tracking_number'] ?? null;
            $trackingUrl = $fulfillment['tracking_url'] ?? null;
        }

        // Process each line item
        $lineItems = $order['line_items'] ?? [];
        foreach ($lineItems as $item) {
            $sku = $item['sku'] ?? '';
            
            // Skip items without SKU or with PARENT in SKU
            if (empty($sku) || stripos($sku, 'PARENT') !== false) {
                continue;
            }

            $lineItemId = $item['id'] ?? null;
            $productId = $item['product_id'] ?? null;
            $variantId = $item['variant_id'] ?? null;
            $productTitle = $item['title'] ?? '';
            $quantity = (int) ($item['quantity'] ?? 0);
            
            // Get price and discount from API
            $originalPrice = (float) ($item['price'] ?? 0);
            $discountAmount = 0;
            if (!empty($item['discount_allocations'])) {
                foreach ($item['discount_allocations'] as $discount) {
                    $discountAmount += (float) ($discount['amount'] ?? 0);
                }
            }
            // finalPrice = price after discount (for PFT/ROI)
            $finalPrice = $originalPrice - ($quantity > 0 ? $discountAmount / $quantity : 0);
            // totalAmount = (original * qty) - discount
            $totalAmount = ($originalPrice * $quantity) - $discountAmount;

            $data = [
                'order_id' => $orderId,
                'order_number' => $orderNumber,
                'line_item_id' => $lineItemId,
                'product_id' => $productId,
                'variant_id' => $variantId,
                'order_date' => $orderDate,
                'financial_status' => $financialStatus,
                'fulfillment_status' => $fulfillmentStatus,
                'sku' => $sku,
                'product_title' => $productTitle,
                'quantity' => $quantity,
                'price' => $finalPrice,
                'original_price' => $originalPrice,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
                'customer_name' => $customerName,
                'customer_email' => $customerEmail,
                'shipping_city' => $shippingCity,
                'shipping_country' => $shippingCountry,
                'tracking_company' => $trackingCompany,
                'tracking_number' => $trackingNumber,
                'tracking_url' => $trackingUrl,
                'source_name' => $sourceName,
                'tags' => $tags,
            ];

            try {
                $existing = ShopifyB2CDailyData::where('order_id', $orderId)
                    ->where('line_item_id', $lineItemId)
                    ->first();

                if ($existing) {
                    $existing->update($data);
                    $this->totalUpdated++;
                } else {
                    ShopifyB2CDailyData::create($data);
                    $this->totalInserted++;
                }
            } catch (\Exception $e) {
                // Two ingests racing on the same line hit the unique (order_id, line_item_id) key: the row exists, so update it.
                if ($e instanceof \Illuminate\Database\QueryException && (string) $e->getCode() === '23000') {
                    try {
                        ShopifyB2CDailyData::where('order_id', $orderId)->where('line_item_id', $lineItemId)->update($data);
                        $this->totalUpdated++;

                        continue;
                    } catch (\Exception $e2) {
                        $e = $e2;
                    }
                }
                // A line that cannot be saved means the ledger may be missing a sale: the run must not report success.
                $this->totalFailed++;
                Log::warning("Failed to save order item", [
                    'order_id' => $orderId,
                    'line_item_id' => $lineItemId,
                    'error' => $e->getMessage()
                ]);
            }
        }
    }

    private function updatePeriodLabels()
    {
        $today = Carbon::today();
        $l30Start = $today->copy()->subDays(30);
        $l60Start = $today->copy()->subDays(60);

        // Update L30 period
        $l30Updated = ShopifyB2CDailyData::where('order_date', '>=', $l30Start)
            ->update(['period' => 'l30']);
        $this->info("  Updated {$l30Updated} records to L30 period");

        // Update L60 period (between 31-60 days ago)
        $l60Updated = ShopifyB2CDailyData::where('order_date', '>=', $l60Start)
            ->where('order_date', '<', $l30Start)
            ->update(['period' => 'l60']);
        $this->info("  Updated {$l60Updated} records to L60 period");

        // Rows older than 60 days kept their old 'l60' label forever and were counted in L60
        // Orders / Sales. Clear the label so only the real 31-60 day window is L60.
        $aged = ShopifyB2CDailyData::where('order_date', '<', $l60Start)
            ->whereNotNull('period')
            ->update(['period' => null]);
        $this->info("  Cleared period on {$aged} records older than 60 days");

        Log::info('Updated period labels', [
            'l30_count' => $l30Updated,
            'l60_count' => $l60Updated
        ]);
    }

    private function getNextPageInfo($response)
    {
        $linkHeader = $response->header('Link');
        if (!$linkHeader) {
            return null;
        }

        // Parse Link header for next page
        if (preg_match('/<[^>]*page_info=([^>&>]+)[^>]*>;\s*rel=["\']?next["\']?/', $linkHeader, $matches)) {
            return $matches[1];
        }

        return null;
    }

    private function debugStatus()
    {
        $totalRecords = ShopifyB2CDailyData::count();
        $l30Count = ShopifyB2CDailyData::where('period', 'l30')->count();
        $l60Count = ShopifyB2CDailyData::where('period', 'l60')->count();
        $uniqueSkus = ShopifyB2CDailyData::distinct('sku')->count('sku');
        $uniqueOrders = ShopifyB2CDailyData::distinct('order_id')->count('order_id');
        
        // Calculate totals
        $totalQuantity = ShopifyB2CDailyData::sum('quantity');
        $totalSales = ShopifyB2CDailyData::sum('total_amount');
        $l30Sales = ShopifyB2CDailyData::where('period', 'l30')->sum('total_amount');
        $l60Sales = ShopifyB2CDailyData::where('period', 'l60')->sum('total_amount');

        // Get date range
        $minDate = ShopifyB2CDailyData::min('order_date');
        $maxDate = ShopifyB2CDailyData::max('order_date');

        $this->line("\n📊 Shopify B2C Order Statistics:");
        $this->line("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");
        $this->line("Total Records: " . number_format($totalRecords));
        $this->line("Unique Orders: " . number_format($uniqueOrders));
        $this->line("Unique SKUs: " . number_format($uniqueSkus));
        $this->line("Date Range: {$minDate} to {$maxDate}");
        $this->line("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");
        $this->line("L30 Records: " . number_format($l30Count));
        $this->line("L60 Records: " . number_format($l60Count));
        $this->line("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");
        $this->line("Total Quantity: " . number_format($totalQuantity));
        $this->line("Total Sales: $" . number_format($totalSales, 2));
        $this->line("L30 Sales: $" . number_format($l30Sales, 2));
        $this->line("L60 Sales: $" . number_format($l60Sales, 2));
        $this->line("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n");

        // Top 10 SKUs by quantity
        $this->line("🔝 Top 10 SKUs by Quantity (L30):");
        $topSkus = ShopifyB2CDailyData::where('period', 'l30')
            ->select('sku', DB::raw('SUM(quantity) as total_qty'), DB::raw('SUM(total_amount) as total_sales'))
            ->groupBy('sku')
            ->orderByDesc('total_qty')
            ->limit(10)
            ->get();

        foreach ($topSkus as $i => $sku) {
            $this->line(sprintf("  %2d. %-20s Qty: %5d  Sales: $%10.2f", 
                $i + 1, 
                substr($sku->sku, 0, 20), 
                $sku->total_qty, 
                $sku->total_sales
            ));
        }

        Log::info('Debug status complete', [
            'total_records' => $totalRecords,
            'l30_count' => $l30Count,
            'l60_count' => $l60Count,
            'unique_skus' => $uniqueSkus,
            'total_sales' => $totalSales,
        ]);
    }
}
