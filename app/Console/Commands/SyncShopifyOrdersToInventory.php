<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ProcessesUpdatesInChunks;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Fetch Shopify orders from the Shopify Admin API and upsert them
 * into inventory_db.shopify_raw_orders (the main inventory database).
 *
 * Every field is stored — including discount_codes, discount_amount, net_sales,
 * fulfillment/tracking details, customer info, and shipping address.
 *
 * Usage examples:
 *   php artisan shopify:sync-orders               # last 30 days (default)
 *   php artisan shopify:sync-orders --days=365    # last year
 *   php artisan shopify:sync-orders --from=2025-01-01 --to=2025-12-31
 *   php artisan shopify:sync-orders --chunk=50    # DB upsert batch size
 */
class SyncShopifyOrdersToInventory extends Command
{
    use ProcessesUpdatesInChunks;

    protected $signature = 'shopify:sync-orders
                            {--days=30          : Number of days back to fetch when no --from is given}
                            {--from=            : Start date YYYY-MM-DD (overrides --days)}
                            {--to=              : End date YYYY-MM-DD   (default: today)}
                            {--batch=           : Deprecated alias for --chunk}
                            {--chunk=           : Number of rows per DB upsert batch (default from cron-monitor config)}';

    protected $description = 'Sync Shopify orders (with discounts, tags, tracking) into inventory_db.shopify_raw_orders';

    // ── counters ──────────────────────────────────────────────────────────
    private int $fetched  = 0;
    private int $inserted = 0;
    private int $updated  = 0;
    private int $skipped  = 0;   // line items skipped (no SKU / PARENT SKU)
    private int $keptBlankMarketplace = 0; // Vinted/Depop lines with no SKU that are now kept

    // ── Shopify credentials ────────────────────────────────────────────────
    private string $storeUrl;
    private string $accessToken;
    private string $apiVersion;

    public function handle(): int
    {
        $this->storeUrl    = $this->normalizeUrl((string) (
            config('shopify.store_url')
            ?: config('services.shopify.store_url')
            ?: ''
        ));
        $this->accessToken = trim((string) (
            config('shopify.access_token')
            ?: config('services.shopify.access_token')
            ?: config('services.shopify.password')
            ?: ''
        ));
        $this->apiVersion = trim((string) (
            config('services.shopify.api_version')
            ?: config('shopify.api_version')
            ?: '2026-01'
        ), '/');

        if (empty($this->storeUrl) || empty($this->accessToken)) {
            $this->error('Missing SHOPIFY_STORE_URL or SHOPIFY_ACCESS_TOKEN in .env / config/shopify.php');
            return self::FAILURE;
        }

        $fromDate = $this->option('from')
            ? Carbon::parse($this->option('from'))->startOfDay()
            : Carbon::now()->subDays((int) $this->option('days'))->startOfDay();

        $toDate = $this->option('to')
            ? Carbon::parse($this->option('to'))->endOfDay()
            : Carbon::now()->endOfDay();

        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->info("  Shopify → inventory_db.shopify_raw_orders sync");
        $this->info("  Store : {$this->storeUrl}");
        $this->info("  Range : {$fromDate->format('Y-m-d')} → {$toDate->format('Y-m-d')}");
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');

        if (!$this->verifyApi()) {
            return self::FAILURE;
        }

        $batchOpt = (int) ($this->option('chunk') ?: $this->option('batch') ?: 0);
        $batchSize = $this->monitoredChunkSize($batchOpt > 0 ? $batchOpt : null);

        try {
            $this->fetchAndStore($fromDate, $toDate, $batchSize);
        } catch (\Throwable $e) {
            Log::error('SyncShopifyOrdersToInventory failed: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            $this->error('Fatal error: ' . $e->getMessage());
            return self::FAILURE;
        }

        $this->printSummary($fromDate, $toDate);
        return self::SUCCESS;
    }

    // ── API helpers ────────────────────────────────────────────────────────

    private function normalizeUrl(?string $url): string
    {
        if (empty($url)) return '';
        $url = preg_replace('#^https?://#i', '', trim($url));
        return rtrim($url, '/');
    }

    private function httpClient()
    {
        return Http::withoutVerifying()->withHeaders([
            'X-Shopify-Access-Token' => $this->accessToken,
            'Content-Type'           => 'application/json',
        ])->timeout(120);
    }

    private function verifyApi(): bool
    {
        $this->line('Verifying Shopify API connection…');

        $url  = "https://{$this->storeUrl}/admin/api/{$this->apiVersion}/orders.json";
        $wait = 1;

        for ($try = 1; $try <= 5; $try++) {
            try {
                $resp = $this->httpClient()->get($url, ['limit' => 1, 'status' => 'any']);

                if ($resp->successful()) {
                    $this->info('✅ API connection OK');
                    \Illuminate\Support\Facades\Cache::forget(\App\Services\Support\FlufSyncHealth::CACHE_SHOPIFY_AUTH_FAILED);
                    return true;
                }

                // Expired / revoked token: say exactly what to fix, and let fluf:health alert on it.
                if (in_array($resp->status(), [401, 403], true)) {
                    \Illuminate\Support\Facades\Cache::put(
                        \App\Services\Support\FlufSyncHealth::CACHE_SHOPIFY_AUTH_FAILED,
                        now()->toIso8601String(),
                        now()->addDays(7)
                    );
                    Log::error('Shopify Admin API rejected the access token (HTTP '.$resp->status().').');
                    $this->error('❌ Shopify rejected the access token (HTTP '.$resp->status().'). Re-authorise the custom app in Shopify admin (Settings > Apps and sales channels > Develop apps), put the new token in SHOPIFY_ACCESS_TOKEN in .env, then run php artisan config:cache.');
                    return false;
                }

                // A 429 means the credentials authenticated fine — we're just being
                // throttled. Back off and retry; the main fetch loop also rate-limits.
                if ($resp->status() === 429) {
                    if ($try === 5) {
                        $this->warn('⚠️  Still rate-limited (429), but credentials are valid — proceeding.');
                        return true;
                    }
                    $this->warn("  Rate-limit (429) — waiting {$wait}s… (try {$try}/5)");
                    sleep($wait);
                    $wait = min($wait * 2, 16);
                    continue;
                }

                $this->error('❌ API error ' . $resp->status() . ': ' . $resp->body());
                return false;
            } catch (\Throwable $e) {
                $this->error('❌ Connection failed: ' . $e->getMessage());
                return false;
            }
        }

        return false;
    }

    private function getNextPageInfo($response): ?string
    {
        $link = $response->header('Link');
        if ($link && preg_match('/<[^>]*[?&]page_info=([^>&]+)[^>]*>;\s*rel=["\']?next["\']?/', $link, $m)) {
            return $m[1];
        }
        return null;
    }

    // ── Fetch loop ─────────────────────────────────────────────────────────

    private function fetchAndStore(Carbon $from, Carbon $to, int $batchSize): void
    {
        $pageInfo  = null;
        $page      = 0;
        $batch     = [];

        do {
            $page++;

            $params = $pageInfo
                ? ['limit' => 250, 'page_info' => $pageInfo]
                : [
                    'limit'          => 250,
                    'status'         => 'any',
                    'created_at_min' => $from->toIso8601String(),
                    'created_at_max' => $to->toIso8601String(),
                ];

            $resp = $this->callWithRetry(
                "https://{$this->storeUrl}/admin/api/{$this->apiVersion}/orders.json",
                $params
            );

            if (!$resp) {
                // Never end quietly: a silent break here made "Sync complete" print after only part of the
                // date range had been fetched (orders come newest first, so the oldest orders were lost).
                if (!empty($batch)) {
                    $this->upsertBatch($batch);
                }
                throw new \RuntimeException(sprintf(
                    'Shopify did not answer page %d (rate limit or HTTP error). Fetched %d orders so far — the range is INCOMPLETE. Re-run the command.',
                    $page, $this->fetched
                ));
            }

            $orders = $resp->json()['orders'] ?? [];
            $this->fetched += count($orders);

            $this->line(sprintf(
                '  Page %d | %d orders (total fetched: %d)',
                $page, count($orders), $this->fetched
            ));

            foreach ($orders as $order) {
                $rows = $this->buildRows($order);
                foreach ($rows as $row) {
                    $batch[] = $row;
                    if (count($batch) >= $batchSize) {
                        $this->upsertBatch($batch);
                        $batch = [];
                    }
                }
            }

            $pageInfo = $this->getNextPageInfo($resp);
            if ($pageInfo) usleep(600_000); // 0.6 s — stay within 2 req/s

        } while ($pageInfo);

        // Flush remaining
        if (!empty($batch)) {
            $this->upsertBatch($batch);
        }
    }

    private function callWithRetry(string $url, array $params, int $maxTries = 5)
    {
        $wait = 1;
        $rateLimited = 0;
        for ($try = 1; $try <= $maxTries; $try++) {
            try {
                $resp = $this->httpClient()->retry(1, 500)->get($url, $params);

                if ($resp->status() === 429) {
                    // Throttling is not a failure: other crons share the same Shopify API budget, so keep
                    // waiting (honouring Retry-After) instead of giving up after a few tries.
                    $rateLimited++;
                    if ($rateLimited > 40) {
                        return null;
                    }
                    $retryAfter = (float) $resp->header('Retry-After');
                    $sleepFor = max($wait, (int) ceil($retryAfter));
                    $this->warn("  Rate-limit (429) — waiting {$sleepFor}s…");
                    sleep($sleepFor);
                    $wait = min($wait * 2, 16);
                    $try--; // a 429 does not use up a normal retry
                    continue;
                }

                if (!$resp->successful()) {
                    $this->error("  HTTP {$resp->status()} on try {$try}: " . substr($resp->body(), 0, 200));
                    if ($try === $maxTries) return null;
                    sleep($wait);
                    $wait *= 2;
                    continue;
                }

                return $resp;

            } catch (\Throwable $e) {
                $this->warn("  Exception try {$try}: " . $e->getMessage());
                if ($try === $maxTries) throw $e;
                sleep($wait);
                $wait *= 2;
            }
        }
        return null;
    }

    // ── Order → rows ───────────────────────────────────────────────────────

    private function buildRows(array $order): array
    {
        $customer    = $order['customer']         ?? [];
        $shipping    = $order['shipping_address'] ?? [];
        $fulfillments = is_array($order['fulfillments'] ?? null) ? $order['fulfillments'] : [];
        // Prefer the first fulfillment that actually has a tracking number (not just [0]).
        $fulfillment = [];
        foreach ($fulfillments as $f) {
            if (! is_array($f)) {
                continue;
            }
            $tnProbe = '';
            if (! empty($f['tracking_numbers']) && is_array($f['tracking_numbers'])) {
                $tnProbe = trim((string) ($f['tracking_numbers'][0] ?? ''));
            } elseif (! empty($f['tracking_number'])) {
                $tnProbe = trim((string) $f['tracking_number']);
            }
            if ($tnProbe !== '') {
                $fulfillment = $f;
                break;
            }
            if ($fulfillment === []) {
                $fulfillment = $f; // fallback to first fulfillment if none have TN
            }
        }

        $customerName = trim(
            ($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? '')
        );

        // Shipping address (single-line)
        $shippingAddress = implode(', ', array_filter([
            $shipping['address1'] ?? null,
            $shipping['address2'] ?? null,
        ]));

        // Tracking (best fulfillment with a number)
        $trackingCompany = $fulfillment['tracking_company'] ?? null;
        $trackingNumber  = null;
        $trackingUrl     = null;
        if (!empty($fulfillment['tracking_numbers'])) {
            $trackingNumber = implode(', ', array_filter(array_map('strval', (array) $fulfillment['tracking_numbers'])));
            $trackingNumber = $trackingNumber !== '' ? $trackingNumber : null;
        } elseif (!empty($fulfillment['tracking_number'])) {
            $trackingNumber = trim((string) $fulfillment['tracking_number']) ?: null;
        }
        if (!empty($fulfillment['tracking_urls'])) {
            $trackingUrl = is_array($fulfillment['tracking_urls'])
                ? ($fulfillment['tracking_urls'][0] ?? null)
                : $fulfillment['tracking_urls'];
        } elseif (!empty($fulfillment['tracking_url'])) {
            $trackingUrl = $fulfillment['tracking_url'];
        }

        // Order-level discount codes (comma-separated labels)
        $discountCodes = collect($order['discount_codes'] ?? [])
            ->pluck('code')
            ->filter()
            ->implode(', ');

        // Order-level totals (what the customer actually paid for the whole order)
        // current_total_price = final paid amount (after all discounts + shipping)
        // subtotal_price      = all line items total before shipping/taxes
        $orderTotal    = round((float) ($order['current_total_price'] ?? $order['total_price'] ?? 0), 2);
        $orderSubtotal = round((float) ($order['subtotal_price'] ?? 0), 2);

        $rows = [];
        foreach ($order['line_items'] ?? [] as $line) {
            $sku = trim((string) ($line['sku'] ?? ''));
            if ($sku === '') {
                foreach ($line['properties'] ?? [] as $prop) {
                    if (strtoupper(trim((string) ($prop['name'] ?? ''))) !== 'SKU') {
                        continue;
                    }
                    $sku = trim((string) ($prop['value'] ?? ''));
                    break;
                }
            }
            if ($sku === '') {
                $variantId = trim((string) ($line['variant_id'] ?? ''));
                if ($variantId !== '') {
                    $sku = trim((string) DB::table('shopify_skus')->where('variant_id', $variantId)->value('sku'));
                    if ($sku === '') {
                        // Variant is not in shopify_skus (new / unsynced listing): use the synced catalog.
                        $sku = trim((string) DB::table('shopify_catalog_variants')->where('shopify_variant_id', $variantId)->value('sku'));
                    }
                }
            }

            // Skip blank SKUs and bundle-parent placeholders ...
            if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                // ... except on Vinted / Depop orders. Fluf creates those lines as custom items that often
                // have no SKU, and dropping them silently removed whole sales (the order never reached
                // shopify_raw_orders, so /vinted/sheet showed far less than Shopify). They are kept with an
                // empty SKU; the Vinted/Depop sheet sync works the SKU out from the product title.
                $isMarketplaceOrder = $sku === ''
                    && preg_match('/vinted|depop/i', (string) ($order['tags'] ?? '').' '.(string) ($order['source_name'] ?? '')) === 1;
                if (! $isMarketplaceOrder) {
                    $this->skipped++;
                    continue;
                }
                $this->keptBlankMarketplace++;
            }

            $price    = round((float) ($line['price']    ?? 0), 2);
            $quantity = (int)         ($line['quantity'] ?? 0);

            // Per-line discount (sum of all discount_allocations on this line item)
            $discountAmount = 0.0;
            foreach ($line['discount_allocations'] ?? [] as $alloc) {
                $discountAmount += (float) ($alloc['amount'] ?? 0);
            }
            $discountAmount = round($discountAmount, 2);

            $totalAmount = round($price * $quantity, 2);
            $netSales    = round($totalAmount - $discountAmount, 2);

            $rows[] = [
                // keys used for upsert match
                'order_id'           => (int) $order['id'],
                'line_item_id'       => (int) $line['id'],

                // order fields
                'order_number'       => $order['name']               ?? null,
                'product_id'         => $line['product_id']          ?? null,
                'variant_id'         => $line['variant_id']          ?? null,
                'order_date'         => isset($order['created_at'])
                    ? Carbon::parse($order['created_at'])->format('Y-m-d')
                    : null,
                'financial_status'   => $order['financial_status']   ?? null,
                'fulfillment_status' => $order['fulfillment_status'] ?? null,

                // line item fields
                'sku'                => $sku,
                'product_title'      => $line['title']               ?? null,
                'quantity'           => $quantity,
                'price'              => $price,
                'total_amount'       => $totalAmount,

                // discount (per-line)
                'discount_codes'     => $discountCodes ?: null,
                'discount_amount'    => $discountAmount,
                'net_sales'          => $netSales,

                // order-level totals — same for every line item of this order
                'order_total'        => $orderTotal,     // = what Shopify shows as "Total" (e.g. $73.58)
                'order_subtotal'     => $orderSubtotal,  // = subtotal before shipping

                // customer
                'customer_name'      => $customerName  ?: null,
                'customer_email'     => $customer['email']           ?? null,

                // shipping
                'shipping_city'      => $shipping['city']            ?? null,
                'shipping_country'   => $shipping['country']         ?? null,

                // tracking
                'tracking_company'   => $trackingCompany,
                'tracking_number'    => $trackingNumber,
                'tracking_url'       => $trackingUrl,

                // source / meta
                'source_name'        => $order['source_name']        ?? null,
                'tags'               => $order['tags']               ?? null,

                'created_at'         => Carbon::now(),
                'updated_at'         => Carbon::now(),
            ];
        }

        return $rows;
    }

    // ── Upsert batch into shopify_raw_orders ────────────────────────────────

    /**
     * Laravel upsert() omits `id`. If AUTO_INCREMENT was dropped, new rows
     * fail with SQL 1364 and /shopify freezes at the last inserted date.
     */
    private function assignMissingRowIds(array &$batch): void
    {
        static $needsExplicitId = null;

        if ($needsExplicitId === null) {
            $col = collect(DB::select('SHOW COLUMNS FROM shopify_raw_orders WHERE Field = ?', ['id']))->first();
            $extra = strtolower((string) ($col->Extra ?? ''));
            $needsExplicitId = ! str_contains($extra, 'auto_increment');
        }

        if (! $needsExplicitId) {
            return;
        }

        $next = (int) DB::table('shopify_raw_orders')->max('id') + 1;
        foreach ($batch as &$row) {
            if (! isset($row['id'])) {
                $row['id'] = $next++;
            }
        }
        unset($row);
    }

    private function upsertBatch(array $batch): void
    {
        if (empty($batch)) return;

        $this->assignMissingRowIds($batch);

        // Shared columns always refreshed from Shopify.
        $baseUpdateCols = [
            'order_number', 'product_id', 'variant_id', 'order_date',
            'financial_status', 'fulfillment_status',
            'sku', 'product_title', 'quantity', 'price', 'total_amount',
            'discount_codes', 'discount_amount', 'net_sales',
            'order_total', 'order_subtotal',
            'customer_name', 'customer_email',
            'shipping_city', 'shipping_country',
            'source_name', 'tags',
            'updated_at',
        ];

        // Never overwrite a stored tracking number with an empty Shopify fulfillment
        // (common for Amazon “Other” / label-created-before-TN flows).
        $withTracking = [];
        $withoutTracking = [];
        foreach ($batch as $row) {
            $tn = trim((string) ($row['tracking_number'] ?? ''));
            if ($tn !== '') {
                $withTracking[] = $row;
            } else {
                $withoutTracking[] = $row;
            }
        }

        DB::transaction(function () use ($withTracking, $withoutTracking, $baseUpdateCols) {
            if ($withoutTracking !== []) {
                DB::table('shopify_raw_orders')
                    ->upsert($withoutTracking, ['order_id', 'line_item_id'], $baseUpdateCols);
            }
            if ($withTracking !== []) {
                DB::table('shopify_raw_orders')
                    ->upsert($withTracking, ['order_id', 'line_item_id'], array_merge($baseUpdateCols, [
                        'tracking_company', 'tracking_number', 'tracking_url',
                    ]));
            }
        });

        $this->inserted += count($batch);
        $this->line(sprintf('    ↳ Upserted batch of %d rows (running total: %d)', count($batch), $this->inserted));
    }

    // ── Summary ────────────────────────────────────────────────────────────

    private function printSummary(Carbon $from, Carbon $to): void
    {
        $total = DB::table('shopify_raw_orders')->count();
        $min   = DB::table('shopify_raw_orders')->min('order_date');
        $max   = DB::table('shopify_raw_orders')->max('order_date');

        $this->info('');
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->info('  ✅  Sync complete');
        $this->info("  Date range synced : {$from->format('Y-m-d')} → {$to->format('Y-m-d')}");
        $this->info("  Orders fetched    : {$this->fetched}");
        $this->info("  Rows upserted     : {$this->inserted}");
        $this->info("  Line items skipped: {$this->skipped}  (blank SKU / PARENT)");
        $this->info("  Vinted/Depop lines kept without SKU: {$this->keptBlankMarketplace}");
        $this->info('  ─────────────────────────────────────────────');
        $this->info("  Total rows in DB  : {$total}");
        $this->info("  DB date range     : {$min} → {$max}");
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');

        Log::info('SyncShopifyOrdersToInventory completed', [
            'fetched'  => $this->fetched,
            'upserted' => $this->inserted,
            'skipped'  => $this->skipped,
            'db_total' => $total,
        ]);
    }
}
