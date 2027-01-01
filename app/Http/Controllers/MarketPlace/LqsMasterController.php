<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Models\ChannelMaster;
use App\Models\ChannelMasterCalculatedData;
use App\Models\LqsMarketplaceHistory;
use App\Models\LqsMarketplaceScore;
use App\Models\ProductMaster;
use App\Support\Lqs\LqsMarketplaceCatalog;
use App\Models\ShopifySku;
use App\Models\JungleScoutProductData;
use App\Models\LqsHistory;
use App\Models\AmazonDatasheet;
use App\Models\AmazonProductReview;
use App\Models\LqsAmzHistory;
use App\Models\LqsAmzAction;
use App\Services\Lqs\LqsShopifyRatingMoves;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class LqsMasterController extends Controller
{
    /**
     * Trigger a background Jungle Scout data refresh.
     *
     * Launches the import command as a detached OS process so the HTTP response
     * returns immediately. We can't rely on dispatchAfterResponse() here because
     * under Apache/mod_php there is no fastcgi_finish_request(), so the job would
     * run synchronously and block the request until PHP's max_execution_time is
     * hit (producing a 500 "Failed to trigger refresh"). A detached process also
     * avoids requiring a running queue worker.
     */
    public function refreshJungleScoutData()
    {
        try {
            $probe = Http::withOptions(['verify' => false, 'timeout' => 25])
                ->withHeaders([
                    'Authorization' => (string) config('services.junglescout.key_with_title'),
                    'Content-Type' => 'application/vnd.api+json',
                    'Accept' => 'application/vnd.junglescout.v1+json',
                    'X-API-Type' => 'junglescout',
                ])
                ->post('https://developer.junglescout.com/api/product_database_query?marketplace=us&page[size]=1', [
                    'data' => [
                        'type' => 'product_database_query',
                        'attributes' => [
                            'include_keywords' => ['B0HDGCNXMK'],
                        ],
                    ],
                ]);

            if ($probe->status() === 401 || $probe->status() === 403) {
                $detail = (string) ($probe->json('errors.0.detail') ?? '');
                $quota = str_contains(strtolower($detail), 'overage') || str_contains(strtolower($detail), 'quota');
                if ($detail === '') {
                    $detail = trim((string) ($probe->json('errors.0.title') ?? $probe->json('message') ?? mb_substr(trim(strip_tags($probe->body())), 0, 200)));
                }
                $keySet = trim((string) config('services.junglescout.key_with_title')) !== '';
                \Log::warning('JungleScout refresh blocked', ['status' => $probe->status(), 'detail' => $detail, 'key_set' => $keySet]);

                return response()->json([
                    'success' => false,
                    'message' => $quota
                        ? 'Jungle Scout API quota is used up, so new LQS scores cannot be pulled. Rating and reviews still load from Amazon reviews already saved in the app.'
                        : 'Jungle Scout refused the request ('.$probe->status().'): '.($detail !== '' ? $detail : 'no reason given').'. '
                            .($keySet ? 'The saved API key was rejected; check JUNGLESCOUT_API_KEY_WITH_TITLE in .env (format KeyName:ApiKey), that the key is still active and that your Jungle Scout plan includes API access.' : 'JUNGLESCOUT_API_KEY_WITH_TITLE is empty in .env.')
                            .' LQS was not refreshed.',
                ], 429);
            }

            $php     = PHP_BINARY;
            $artisan = base_path('artisan');
            $cmd     = escapeshellarg($php) . ' ' . escapeshellarg($artisan) . ' app:process-jungle-scout-sheet-data';

            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                pclose(popen('start /B ' . $cmd, 'r'));
            } else {
                exec($cmd . ' > /dev/null 2>&1 &');
            }

            \Log::info('JungleScout refresh: dispatched background import process');

            return response()->json([
                'success' => true,
                'message' => 'Jungle Scout refresh is running. Missing ASINs are pulled first. Reload this page in a few minutes for new LQS scores.',
            ]);
        } catch (\Exception $e) {
            \Log::error('JungleScout refresh dispatch error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Amazon ratings already collected into amazon_product_reviews.
     * Keyed by uppercase ASIN and by uppercase SKU.
     *
     * @return array{0: array<string, AmazonProductReview>, 1: array<string, AmazonProductReview>}
     */
    private function amazonReviewIndexes(): array
    {
        $byAsin = [];
        $bySku = [];
        if (! Schema::hasTable('amazon_product_reviews')) {
            return [$byAsin, $bySku];
        }

        $rows = AmazonProductReview::query()
            ->where(function ($q) {
                $q->where('channel', 'Amazon')->orWhereNull('channel')->orWhere('channel', '');
            })
            ->get(['sku', 'asin', 'product_rating', 'review_count']);

        foreach ($rows as $row) {
            $asin = strtoupper(trim((string) ($row->asin ?? '')));
            if ($asin !== '') {
                $byAsin[$asin] = $row;
            }
            $sku = strtoupper(str_replace("\u{00a0}", ' ', trim((string) ($row->sku ?? ''))));
            if ($sku !== '') {
                $bySku[$sku] = $row;
            }
        }

        return [$byAsin, $bySku];
    }

    /**
     * Display the channel-level LQS Master page (Active Channel image + name).
     */
    public function lqsMasterView()
    {
        return view('market-places.lqs_master_view');
    }

    /**
     * Active Channel rows for LQS Master — same identity columns as /all-marketplace-master.
     */
    public function getLqsMasterData()
    {
        try {
            $select = ['channel'];
            foreach (['logo', 'seller_link', 'missing_link'] as $col) {
                if (Schema::hasColumn('channel_master', $col)) {
                    $select[] = $col;
                }
            }

            $activeRows = ChannelMaster::query()
                ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
                ->orderBy('id')
                ->get($select);

            $activeKeys = [];
            $logoMap = [];
            $sellerLinkMap = [];
            $missingLinkMap = [];
            $nameByKey = [];

            foreach ($activeRows as $row) {
                $snapshotKey = $this->lqsMasterSnapshotKey($row->channel);
                if ($snapshotKey === '') {
                    continue;
                }

                $activeKeys[$snapshotKey] = true;
                if (! isset($nameByKey[$snapshotKey])) {
                    $nameByKey[$snapshotKey] = $this->lqsMasterDisplayName($row->channel);
                }
                if (! empty($row->logo) && empty($logoMap[$snapshotKey])) {
                    $logoMap[$snapshotKey] = $row->logo;
                }
                if (! empty($row->seller_link) && empty($sellerLinkMap[$snapshotKey])) {
                    $sellerLinkMap[$snapshotKey] = $row->seller_link;
                }
                if (! empty($row->missing_link) && empty($missingLinkMap[$snapshotKey])) {
                    $missingLinkMap[$snapshotKey] = $row->missing_link;
                }
            }

            $orderedKeys = [];
            if (Schema::hasTable('channel_master_calculated_data')) {
                foreach (ChannelMasterCalculatedData::query()->orderByDesc('l30_sales')->get(['channel']) as $calc) {
                    $snapshotKey = $this->lqsMasterSnapshotKey($calc->channel);
                    if ($snapshotKey === '' || empty($activeKeys[$snapshotKey]) || isset($orderedKeys[$snapshotKey])) {
                        continue;
                    }
                    $orderedKeys[$snapshotKey] = true;
                    $nameByKey[$snapshotKey] = $this->lqsMasterDisplayName($calc->channel);
                }
            }

            if ($orderedKeys === []) {
                foreach (array_keys($activeKeys) as $snapshotKey) {
                    $orderedKeys[$snapshotKey] = true;
                }
            }

            $badgeBySource = $this->lqsMasterLatestBadgeScores();

            $data = [];
            foreach (array_keys($orderedKeys) as $snapshotKey) {
                $channel = $nameByKey[$snapshotKey] ?? $snapshotKey;
                $source = LqsMarketplaceCatalog::sourceForSnapshotKey($snapshotKey);
                $lqs = ($source && isset($badgeBySource[$source])) ? $badgeBySource[$source] : null;
                // Page that produces this channel's LQS (/lqs-amz, /lqs-temu2, ...). Shown when the score is missing.
                $sourceUrl = ($source && \Illuminate\Support\Facades\Route::has("lqs.{$source}.view"))
                    ? route("lqs.{$source}.view", [], false)
                    : null;
                $data[] = [
                    'channel_key' => $snapshotKey,
                    'lqs_source' => $source,
                    'source_url' => $sourceUrl,
                    'logo' => $logoMap[$snapshotKey] ?? null,
                    'channel' => $channel,
                    'Channel ' => $channel,
                    'seller_link' => $sellerLinkMap[$snapshotKey] ?? null,
                    'missing_link' => $missingLinkMap[$snapshotKey] ?? null,
                    'lqs' => $lqs,
                    'has_lqs' => $lqs !== null,
                ];
            }

            return response()->json([
                'status' => 200,
                'data' => $data,
            ]);
        } catch (\Throwable $e) {
            \Log::error('LQS Master data error: '.$e->getMessage());

            return response()->json([
                'status' => 500,
                'message' => 'Failed to load LQS Master channels',
                'data' => [],
            ], 500);
        }
    }

    /**
     * Daily avg_lqs trend for one Active Channel (same series as that channel's LQS badge).
     */
    public function getLqsMasterChart(Request $request, string $channel)
    {
        try {
            $channelKey = $this->lqsMasterSnapshotKey($channel);
            $source = LqsMarketplaceCatalog::sourceForSnapshotKey($channelKey);
            if (! $source) {
                return response()->json(['success' => true, 'data' => []]);
            }

            $days = (int) $request->input('days', 32);
            $startDate = $days > 0 ? now()->subDays($days)->toDateString() : '2000-01-01';
            $today = now()->toDateString();

            if ($source === 'amz' && Schema::hasTable('lqs_amz_history')) {
                $rows = LqsAmzHistory::query()
                    ->where('date', '>=', $startDate)
                    ->where('date', '<=', $today)
                    ->orderBy('date')
                    ->get(['date', 'avg_lqs']);
            } elseif ($source !== 'amz' && Schema::hasTable('lqs_marketplace_history')) {
                $rows = LqsMarketplaceHistory::query()
                    ->where('marketplace', $source)
                    ->where('date', '>=', $startDate)
                    ->where('date', '<=', $today)
                    ->orderBy('date')
                    ->get(['date', 'avg_lqs']);
            } else {
                $rows = collect();
            }

            $data = $rows->map(fn ($row) => [
                'date' => $row->date->format('d M'),
                'value' => \App\Support\Lqs\LqsScale::toTenScale((float) ($row->avg_lqs ?? 0)),
            ])->values();

            return response()->json(['success' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \Log::error('LQS Master chart error: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Failed to load LQS chart'], 500);
        }
    }

    /**
     * Latest LQS badge score per marketplace source (Amazon + catalog slugs).
     *
     * @return array<string, float>
     */
    private function lqsMasterLatestBadgeScores(): array
    {
        $scores = [];

        if (Schema::hasTable('lqs_amz_history')) {
            $avg = LqsAmzHistory::query()->orderByDesc('date')->value('avg_lqs');
            if ($avg !== null && (float) $avg > 0) {
                $scores['amz'] = round((float) $avg, 1);
            }
        }

        if (Schema::hasTable('lqs_marketplace_history')) {
            LqsMarketplaceHistory::query()
                ->orderByDesc('date')
                ->get(['marketplace', 'avg_lqs'])
                ->unique('marketplace')
                ->each(function ($row) use (&$scores) {
                    if ($row->avg_lqs !== null && (float) $row->avg_lqs > 0) {
                        // API-scored marketplaces (eBay, Temu) store 0-100; the badge scale here is 0-10.
                        $scores[$row->marketplace] = \App\Support\Lqs\LqsScale::toTenScale(round((float) $row->avg_lqs, 1));
                    }
                });
        }

        if (Schema::hasTable('lqs_marketplace_scores')) {
            LqsMarketplaceScore::query()
                ->whereNotNull('lqs')
                ->where('lqs', '>', 0)
                ->selectRaw('marketplace, AVG(lqs) as avg_lqs')
                ->groupBy('marketplace')
                ->get()
                ->each(function ($row) use (&$scores) {
                    if (! isset($scores[$row->marketplace]) && $row->avg_lqs !== null) {
                        $scores[$row->marketplace] = \App\Support\Lqs\LqsScale::toTenScale(round((float) $row->avg_lqs, 1));
                    }
                });
        }

        return $scores;
    }

    /**
     * Same snapshot key as Active Channel so aliases collapse to one row.
     */
    private function lqsMasterSnapshotKey(?string $name): string
    {
        $key = strtolower(str_replace([' ', '-', '&', '/'], '', trim((string) $name)));

        return match ($key) {
            'amz', 'amazon' => 'amazon',
            'ebay2', 'ebaytwo' => 'ebaytwo',
            'ebay3', 'ebaythree' => 'ebaythree',
            'shopify', 'shopifyb2c' => 'shopifyb2c',
            'tiktok', 'tiktokshop' => 'tiktokshop',
            'tiktok2', 'tiktokshop2' => 'tiktokshop2',
            'bestbuy', 'bestbuyusa' => 'bestbuyusa',
            'facebookmarketplace', 'fbmarketplace' => 'fbmarketplace',
            'temu3', 'temuthree' => 'temu3',
            'temu2', 'temutwo' => 'temu2',
            default => $key,
        };
    }

    /**
     * Same display labels as Active Channel (EbayThree → eBay 3, Temu3 → Temu 3).
     */
    private function lqsMasterDisplayName(?string $name): string
    {
        $key = $this->lqsMasterSnapshotKey($name);

        return match ($key) {
            'ebaythree' => 'eBay 3',
            'temu3' => 'Temu 3',
            default => trim((string) $name),
        };
    }

    /**
     * Display the LQS Data page
     */
    public function lqsDataView()
    {
        return view('market-places.lqs_master_tabulator_view', [
            'lqsLastUpdated' => \App\Support\Lqs\LqsLastUpdated::amazon(),
        ]);
    }

    /**
     * Get LQS data for the table
     */
    public function getLqsData(Request $request)
    {
        try {
            // Normalize SKU function (same as aliexpress)
            $normalizeSku = static function ($value) {
                return strtoupper(str_replace("\u{00a0}", ' ', trim((string) $value)));
            };

            // Get all ProductMaster SKUs (excluding PARENT in SKU name)
            $productMastersBySku = ProductMaster::query()
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->whereRaw('UPPER(sku) NOT LIKE ?', ['%PARENT%'])
                ->get()
                ->keyBy(fn($row) => $normalizeSku($row->sku));

            // Get ShopifySku data for inventory and image
            $shopifyBySku = ShopifySku::all()->keyBy(fn ($row) => $normalizeSku($row->sku));

            // Get JungleScout data for LQS (listing_quality_score)
            $jungleScoutBySku = JungleScoutProductData::all()->keyBy(fn ($row) => $normalizeSku($row->sku));

            $allNormalizedSkus = $productMastersBySku->keys();

            $rows = [];
            foreach ($allNormalizedSkus as $normalizedSku) {
                $productMaster = $productMastersBySku->get($normalizedSku);
                $shopifyRow = $shopifyBySku->get($normalizedSku);
                $jungleScoutRow = $jungleScoutBySku->get($normalizedSku);

                // Get inventory and order views from shopify_skus
                $inv        = $shopifyRow ? (int) ($shopifyRow->inv       ?? 0) : 0;
                $ovL30      = $shopifyRow ? (int) ($shopifyRow->quantity  ?? 0) : 0;
                $imageSrc   = $shopifyRow ? ($shopifyRow->image_src       ?? null) : null;

                // Get LQS from junglescout_product_data
                $lqs = null;
                if ($jungleScoutRow && is_array($jungleScoutRow->data)) {
                    $lqs = $jungleScoutRow->data['listing_quality_score'] ?? null;
                }

                $displaySku = $productMaster->sku ?? $normalizedSku;
                $parent     = $productMaster ? (trim((string) ($productMaster->parent ?? '')) ?: null) : null;

                $rows[] = [
                    'sku'         => trim((string) $displaySku),
                    'parent'      => $parent,
                    'is_parent'   => false,
                    'image'       => $imageSrc,
                    'inv'         => $inv,
                    'ov_l30'      => $ovL30,
                    'dil_percent' => $inv > 0 ? round(($ovL30 / $inv) * 100, 2) : 0,
                    'lqs'         => $lqs,
                ];
            }

            // Group by parent and add parent rows
            $parentGroups = [];
            foreach ($rows as $row) {
                $parentKey = $row['parent'] ?: $row['sku'];
                if (!isset($parentGroups[$parentKey])) {
                    $parentGroups[$parentKey] = [];
                }
                $parentGroups[$parentKey][] = $row;
            }

            $formattedData = [];
            foreach ($parentGroups as $parentKey => $childRows) {
                // Calculate parent totals
                $totalInv = 0;
                $totalOvL30 = 0;

                foreach ($childRows as $child) {
                    $totalInv += $child['inv'];
                    $totalOvL30 += $child['ov_l30'];
                }

                // Add parent row
                $formattedData[] = [
                    'sku'         => $parentKey,
                    'parent'      => '',
                    'image'       => '',
                    'inv'         => $totalInv,
                    'ov_l30'      => $totalOvL30,
                    'dil_percent' => $totalInv > 0 ? round(($totalOvL30 / $totalInv) * 100, 2) : 0,
                    'is_parent'   => true
                ];

                // Add child rows
                foreach ($childRows as $child) {
                    $formattedData[] = $child;
                }
            }

            // Save daily snapshot for trend tracking
            $this->saveDailySnapshot($formattedData);

            return response()->json($formattedData);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Save daily LQS snapshot (called automatically from getLqsData).
     * Stores to lqs_history table.
     */
    private function saveDailySnapshot(array $rows): void
    {
        try {
            $today = now()->toDateString();

            // All non-parent child rows
            $allChildRows = collect($rows)->filter(fn($r) => !($r['is_parent'] ?? false));

            // Calculate metrics
            $totalInv = 0; $totalOv = 0;
            $dilSum = 0; $dilCount = 0;
            $lqsSum = 0; $lqsCount = 0;

            foreach ($allChildRows as $r) {
                $inv = (float) ($r['inv'] ?? 0);
                $ov  = (float) ($r['ov_l30'] ?? 0);
                $lqs = (int) ($r['lqs'] ?? 0);

                $totalInv += $inv;
                $totalOv  += $ov;

                if ($inv > 0) {
                    $dil = ($ov / $inv) * 100;
                    $dilSum += $dil;
                    $dilCount++;
                }

                if ($lqs > 0) {
                    $lqsSum += $lqs;
                    $lqsCount++;
                }
            }

            $avgDil = $dilCount > 0 ? $dilSum / $dilCount : 0;
            $avgLqs = $lqsCount > 0 ? $lqsSum / $lqsCount : 0;

            // Save to lqs_history table
            LqsHistory::updateOrCreate(
                ['date' => $today],
                [
                    'total_inv' => round($totalInv, 2),
                    'total_ov'  => round($totalOv, 2),
                    'avg_dil'   => round($avgDil, 2),
                    'avg_lqs'   => round($avgLqs, 2),
                ]
            );

            \Log::info("LQS snapshot saved for {$today}: INV={$totalInv}, OV={$totalOv}, DIL={$avgDil}%, LQS={$avgLqs}");

        } catch (\Exception $e) {
            \Log::error('LQS daily snapshot failed: ' . $e->getMessage());
        }
    }

    /**
     * Get badge chart data for trends from lqs_history table
     */
    public function badgeChartData(Request $request)
    {
        try {
            $metric = $request->input('metric');
            $days   = (int) $request->input('days', 30);

            if (!$metric) {
                return response()->json(['success' => false, 'message' => 'Metric required'], 400);
            }

            $startDate = now()->subDays($days)->toDateString();
            $today = now()->toDateString();

            // Fetch historical data from lqs_history table
            $data = LqsHistory::where('date', '>=', $startDate)
                ->where('date', '<=', $today)
                ->orderBy('date', 'asc')
                ->get()
                ->map(function ($row) use ($metric) {
                    return [
                        'date'  => $row->date->format('d M'),
                        'value' => (float) $row->{$metric}
                    ];
                });

            // If no data exists, calculate and return today's data
            if ($data->isEmpty()) {
                $currentValue = $this->calculateCurrentMetric($metric);
                $data = collect([[
                    'date'  => $today,
                    'value' => $currentValue
                ]]);
            }

            // Return response with success flag and data
            return response()->json([
                'success' => true,
                'data'    => $data->values()->toArray()
            ]);

        } catch (\Exception $e) {
            \Log::error('LQS badge chart error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Calculate current metric value on the fly
     */
    private function calculateCurrentMetric(string $metric): float
    {
        try {
            // Normalize SKU function
            $normalizeSku = static function ($value) {
                return strtoupper(str_replace("\u{00a0}", ' ', trim((string) $value)));
            };

            // Get all ProductMaster SKUs
            $productMastersBySku = ProductMaster::query()
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->whereRaw('UPPER(sku) NOT LIKE ?', ['%PARENT%'])
                ->get()
                ->keyBy(fn($row) => $normalizeSku($row->sku));

            // Get ShopifySku and JungleScout data
            $shopifyBySku = ShopifySku::all()->keyBy(fn ($row) => $normalizeSku($row->sku));
            $jungleScoutBySku = JungleScoutProductData::all()->keyBy(fn ($row) => $normalizeSku($row->sku));

            $totalInv = 0; $totalOv = 0;
            $dilSum = 0; $dilCount = 0;
            $lqsSum = 0; $lqsCount = 0;

            foreach ($productMastersBySku->keys() as $normalizedSku) {
                $shopifyRow = $shopifyBySku->get($normalizedSku);
                $jungleScoutRow = $jungleScoutBySku->get($normalizedSku);

                $inv = $shopifyRow ? (int) ($shopifyRow->inv ?? 0) : 0;
                $ov  = $shopifyRow ? (int) ($shopifyRow->quantity ?? 0) : 0;
                $lqs = null;
                if ($jungleScoutRow && is_array($jungleScoutRow->data)) {
                    $lqs = $jungleScoutRow->data['listing_quality_score'] ?? null;
                }

                $totalInv += $inv;
                $totalOv  += $ov;

                if ($inv > 0) {
                    $dil = ($ov / $inv) * 100;
                    $dilSum += $dil;
                    $dilCount++;
                }

                if ($lqs > 0) {
                    $lqsSum += $lqs;
                    $lqsCount++;
                }
            }

            switch ($metric) {
                case 'total_inv':
                    return (float) $totalInv;
                case 'total_ov':
                    return (float) $totalOv;
                case 'avg_dil':
                    return $dilCount > 0 ? round($dilSum / $dilCount, 2) : 0;
                case 'avg_lqs':
                    return $lqsCount > 0 ? round($lqsSum / $lqsCount, 2) : 0;
                default:
                    return 0;
            }
        } catch (\Exception $e) {
            \Log::error('Calculate current metric error: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Export LQS data as CSV
     */
    public function exportLqsData()
    {
        // Implementation for CSV export if needed
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  LQS AMZ
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Display the LQS Amz page
     */
    public function lqsAmzView()
    {
        return view('market-places.lqs_amz_view', [
            'lqsLastUpdated' => \App\Support\Lqs\LqsLastUpdated::amazon(),
        ]);
    }

    /**
     * Get Amazon-specific LQS data for the Tabulator table.
     *
     * Data sources:
     *   - ProductMaster        → parent / SKU grouping
     *   - AmazonDatasheet      → ASIN, price, units_ordered_l30, sessions_l30
     *   - ShopifySku           → inventory (inv), image_src
     *   - JungleScoutProductData → LQS (listing_quality_score), rating, reviews
     *     Newest row for the exact ASIN. Same 0–10 number Jungle Scout shows.
     *   - AmazonProductReview → rating and review count when Jungle Scout has none
     */
    public function getLqsAmzData(Request $request)
    {
        try {
            $normalizeSku = static function ($value) {
                return strtoupper(str_replace("\u{00a0}", ' ', trim((string) $value)));
            };

            // Load all data sets
            $productMastersBySku = ProductMaster::query()
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->whereRaw('UPPER(sku) NOT LIKE ?', ['%PARENT%'])
                ->get()
                ->keyBy(fn ($row) => $normalizeSku($row->sku));

            $shopifyBySku = [];
            foreach (ShopifySku::all() as $shopifyRow) {
                foreach ([
                    $normalizeSku($shopifyRow->sku),
                    ShopifySku::normalizeSkuForShopifyLookup($shopifyRow->sku),
                ] as $shopifyKey) {
                    if ($shopifyKey !== '' && ! isset($shopifyBySku[$shopifyKey])) {
                        $shopifyBySku[$shopifyKey] = $shopifyRow;
                    }
                }
            }

            $amazonAll = AmazonDatasheet::all();
            $amazonByExactSku = $amazonAll->keyBy(fn ($row) => $normalizeSku($row->sku));
            $amazonByGrouped = $amazonAll->groupBy(
                fn ($row) => AmazonDatasheet::normalizeSkuForLookup($row->sku ?? '')
            );

            // Load latest action per SKU (one query, keyed by uppercase SKU)
            $latestActionsBySku = LqsAmzAction::with('user')
                ->orderBy('created_at', 'desc')
                ->get()
                ->groupBy(fn ($r) => strtoupper(trim($r->sku)))
                ->map(fn ($group) => $group->first());

            // Newest Jungle Scout row per ASIN and per SKU. The LQS column in
            // Jungle Scout is listing_quality_score, shown as a whole number.
            $jsLatestByAsin = [];
            $jsLatestBySku = [];
            // A newer row without a score must not hide an older row that has one,
            // so a row with a numeric LQS always beats a row without (newest wins
            // within the same group).
            $jsHasLqs = function ($row): bool {
                if (! is_array($row->data)) {
                    return false;
                }
                $entries = array_is_list($row->data) ? $row->data : [$row->data];
                foreach ($entries as $entry) {
                    if (is_array($entry)
                        && is_numeric($entry['listing_quality_score'] ?? null)
                        && (string) $entry['listing_quality_score'] !== ''
                        && (float) $entry['listing_quality_score'] >= 0
                        && (float) $entry['listing_quality_score'] <= 10) {
                        return true;
                    }
                }

                return false;
            };
            $jsPick = function (array &$bucket, string $key, $row, bool $rowHasLqs) {
                if (! isset($bucket[$key]) || $rowHasLqs || ! $bucket[$key]['has']) {
                    $bucket[$key] = ['row' => $row, 'has' => $rowHasLqs];
                }
            };
            $jsAsinBucket = [];
            $jsSkuBucket = [];
            foreach (JungleScoutProductData::query()->orderBy('updated_at')->get() as $jsRow) {
                $rowHasLqs = $jsHasLqs($jsRow);
                foreach ([
                    $normalizeSku($jsRow->sku),
                    AmazonDatasheet::normalizeSkuForLookup($jsRow->sku),
                ] as $jsSkuKey) {
                    if ($jsSkuKey !== '') {
                        $jsPick($jsSkuBucket, $jsSkuKey, $jsRow, $rowHasLqs);
                    }
                }
                $jsAsin = strtoupper(trim((string) ($jsRow->asin ?? '')));
                if ($jsAsin !== '') {
                    $jsPick($jsAsinBucket, $jsAsin, $jsRow, $rowHasLqs);
                }
            }
            $jsLatestByAsin = array_map(fn ($b) => $b['row'], $jsAsinBucket);
            $jsLatestBySku = array_map(fn ($b) => $b['row'], $jsSkuBucket);

            [$reviewsByAsin, $reviewsBySku] = $this->amazonReviewIndexes();

            // Amazon API scores (lqs:sync-amazon, 0-100) win over Jungle Scout. Jungle Scout is only the
            // fallback for SKUs that have not been scored from the live listing yet.
            $apiScoresBySku = [];
            if (Schema::hasTable('lqs_marketplace_scores')) {
                foreach (LqsMarketplaceScore::query()
                    ->where('marketplace', 'amz')
                    ->whereNotNull('lqs')->where('lqs', '>', 0)
                    ->get(['sku', 'lqs', 'audit_suggestions', 'updated_at']) as $apiScore) {
                    $apiScoresBySku[$normalizeSku($apiScore->sku)] = $apiScore;
                }
            }

            $rows = [];
            foreach ($productMastersBySku->keys() as $normalizedSku) {
                $productMaster = $productMastersBySku->get($normalizedSku);
                $pmSku         = (string) ($productMaster->sku ?? $normalizedSku);
                $shopifyRow    = $shopifyBySku[$normalizedSku]
                    ?? $shopifyBySku[ShopifySku::normalizeSkuForShopifyLookup($pmSku)]
                    ?? null;
                $amazonCompact = AmazonDatasheet::normalizeSkuForLookup($pmSku);
                $amazonRow     = AmazonDatasheet::pickBestForProductSku(
                    $pmSku,
                    $amazonByGrouped->get($amazonCompact)
                ) ?? $amazonByExactSku->get($normalizedSku);

                $inv      = $shopifyRow ? (int)   ($shopifyRow->inv          ?? 0) : 0;
                $imageSrc = $shopifyRow ?          ($shopifyRow->image_src    ?? null) : null;

                $asin     = $amazonRow  ? strtoupper(trim((string) ($amazonRow->asin                 ?? ''))) : '';
                $price    = $amazonRow  ? (float)  ($amazonRow->price             ?? 0) : 0;
                $l30      = $amazonRow  ? (int)    ($amazonRow->units_ordered_l30 ?? 0) : 0;
                $sessions = $amazonRow  ? (int)    ($amazonRow->sessions_l30      ?? 0) : 0;

                // Try to get Amazon image from ASIN if shopify has no image
                if (!$imageSrc && $asin) {
                    $imageSrc = "https://images-na.ssl-images-amazon.com/images/P/{$asin}.01.THUMBZZZ.jpg";
                }

                $rating  = null;
                $reviews = null;
                $lqs     = null;

                // When the SKU has an ASIN, only that ASIN's Jungle Scout data counts.
                // Falling back to SKU matching would show another (old/variant)
                // ASIN's score. SKU matching is only for SKUs with no ASIN.
                if ($asin !== '') {
                    $jsRow = $jsLatestByAsin[$asin] ?? null;
                } else {
                    $jsRow = $jsLatestBySku[$normalizedSku]
                        ?? $jsLatestBySku[$amazonCompact]
                        ?? null;
                }
                $jsEntry = $this->jungleScoutEntryForAsin(is_object($jsRow) ? $jsRow->data : null, $asin);
                if (is_array($jsEntry)) {
                    if (! empty($jsEntry['rating']) && is_numeric($jsEntry['rating']) && (float) $jsEntry['rating'] > 0) {
                        $rating = (float) $jsEntry['rating'];
                        $reviews = isset($jsEntry['reviews']) && is_numeric($jsEntry['reviews'])
                            ? (int) $jsEntry['reviews']
                            : null;
                    }
                    $rawLqs = $jsEntry['listing_quality_score'] ?? null;
                    // Jungle Scout LQS is 0–10. Anything outside that range is bad
                    // data (e.g. 54, 66, 71) and must not be shown or averaged.
                    if (is_numeric($rawLqs) && (string) $rawLqs !== ''
                        && (float) $rawLqs >= 0 && (float) $rawLqs <= 10) {
                        $lqs = (int) round((float) $rawLqs);
                    }
                }

                $lqsSource = $lqs !== null ? 'jungle_scout' : null;
                $lqsTip    = null;
                $apiScore  = $asin !== '' ? ($apiScoresBySku[$normalizedSku] ?? null) : null;
                if ($apiScore !== null) {
                    $lqs       = round(((float) $apiScore->lqs) / 10, 1);
                    $lqsSource = 'amazon_api';
                    $lqsTip    = trim((string) ($apiScore->audit_suggestions ?? ''));
                    $lqsTip    = $lqsTip === '' ? null : mb_substr($lqsTip, 0, 400);
                }

                $savedReview = ($asin !== '' ? ($reviewsByAsin[$asin] ?? null) : null)
                    ?? ($reviewsBySku[$normalizedSku] ?? null);
                if ($savedReview) {
                    $savedRating = is_numeric($savedReview->product_rating) ? (float) $savedReview->product_rating : 0.0;
                    $savedCount = (int) ($savedReview->review_count ?? 0);
                    if (($rating === null || $rating <= 0) && $savedRating > 0) {
                        $rating = $savedRating;
                        if ($reviews === null || ($reviews === 0 && $savedCount > 0)) {
                            $reviews = $savedCount;
                        }
                    } elseif (($reviews === null || $reviews === 0) && $savedCount > 0) {
                        $reviews = $savedCount;
                    }
                }

                $displaySku = $productMaster->sku ?? $normalizedSku;
                $parent     = $productMaster ? (trim((string) ($productMaster->parent ?? '')) ?: null) : null;
                $dilPercent = $inv > 0 ? round(($l30 / $inv) * 100, 2) : 0;
                $cvr        = $sessions > 0 ? round(($l30 / $sessions) * 100, 2) : null;

                // Latest action for this SKU
                $latestAction = $latestActionsBySku->get(strtoupper(trim((string) $displaySku)));
                $hasAction    = $latestAction !== null;

                $rows[] = [
                    'sku'                => trim((string) $displaySku),
                    'parent'             => $parent,
                    'is_parent'          => false,
                    'asin'               => $asin ?: null,
                    'image'              => $imageSrc,
                    'inv'                => $inv,
                    'l30'                => $l30,
                    'sessions'           => $sessions,
                    'dil_percent'        => $dilPercent,
                    'price'              => $price,
                    'rating'             => $rating,
                    'reviews'            => $reviews,
                    'cvr'                => $cvr,
                    'lqs'                => $lqs,
                    'lqs_source'         => $lqsSource,
                    'lqs_tip'            => $lqsTip,
                    'has_action'         => $hasAction,
                    'latest_action_text' => $hasAction ? $latestAction->action : null,
                    'latest_action_user' => $hasAction ? ($latestAction->user->name ?? 'Unknown') : null,
                    'latest_action_date' => $hasAction ? $latestAction->created_at->format('j M Y, h:i A') : null,
                ];
            }

            // Group by parent and prepend parent summary rows
            $parentGroups = [];
            foreach ($rows as $row) {
                $parentKey = $row['parent'] ?: $row['sku'];
                $parentGroups[$parentKey][] = $row;
            }

            $formattedData = [];
            foreach ($parentGroups as $parentKey => $childRows) {
                $totalInv  = array_sum(array_column($childRows, 'inv'));
                $totalL30  = array_sum(array_column($childRows, 'l30'));
                $totalSess = array_sum(array_column($childRows, 'sessions'));

                $formattedData[] = [
                    'sku'                => $parentKey,
                    'parent'             => '',
                    'asin'               => null,
                    'image'              => '',
                    'inv'                => $totalInv,
                    'l30'                => $totalL30,
                    'sessions'           => $totalSess,
                    'dil_percent'        => $totalInv > 0 ? round(($totalL30 / $totalInv) * 100, 2) : 0,
                    'price'              => null,
                    'rating'             => null,
                    'reviews'            => null,
                    'cvr'                => $totalSess > 0 ? round(($totalL30 / $totalSess) * 100, 2) : null,
                    'lqs'                => null,
                    'has_action'         => false,
                    'latest_action_text' => null,
                    'latest_action_user' => null,
                    'latest_action_date' => null,
                    'is_parent'          => true,
                ];

                foreach ($childRows as $child) {
                    $formattedData[] = $child;
                }
            }

            $this->saveLqsAmzSnapshot($formattedData);

            return response()->json($formattedData);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function jungleScoutEntryForAsin(mixed $data, string $asin): ?array
    {
        if (! is_array($data)) {
            return null;
        }
        $entries = array_is_list($data) ? $data : [$data];
        $fallback = null;
        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $entryAsin = strtoupper(str_replace('us/', '', trim((string) ($entry['id'] ?? $entry['asin'] ?? ''))));
            if ($asin !== '' && $entryAsin === $asin) {
                return $entry;
            }
            // An entry that names a different ASIN is never a valid fallback.
            if ($asin !== '' && $entryAsin !== '') {
                continue;
            }
            $fallback ??= $entry;
        }

        return $fallback;
    }

    /**
     * Save daily LQS Amz snapshot for badge trend tracking.
     */
    private function saveLqsAmzSnapshot(array $rows): void
    {
        try {
            $today      = now()->toDateString();
            $childRows  = collect($rows)->filter(fn ($r) => !($r['is_parent'] ?? false));

            $totalInv    = 0; $totalL30  = 0; $totalSess = 0;
            $dilSum      = 0; $dilCount  = 0;
            $lqsSum      = 0; $lqsCount  = 0;
            $ratingSum   = 0; $ratingCount = 0;
            $lqsBelow9   = 0;

            foreach ($childRows as $r) {
                $inv    = (float) ($r['inv']      ?? 0);
                $l30    = (float) ($r['l30']      ?? 0);
                $sess   = (float) ($r['sessions'] ?? 0);
                $lqsRaw = $r['lqs'] ?? null;
                $hasLqs = is_numeric($lqsRaw) && (float) $lqsRaw > 0;
                $lqs    = $hasLqs ? (float) $lqsRaw : 0;
                $rating = (float) ($r['rating']   ?? 0);

                $totalInv  += $inv;
                $totalL30  += $l30;
                $totalSess += $sess;

                if ($inv > 0)    { $dilSum    += ($l30 / $inv) * 100; $dilCount++; }
                if ($hasLqs) { $lqsSum += $lqs; $lqsCount++; }
                if ($rating > 0) { $ratingSum += $rating; $ratingCount++; }
                if ($hasLqs && $lqs < 9) { $lqsBelow9++; }
            }

            $avgDil    = $dilCount    > 0 ? $dilSum    / $dilCount    : 0;
            $avgLqs    = $lqsCount    > 0 ? $lqsSum    / $lqsCount    : 0;
            $avgRating = $ratingCount > 0 ? $ratingSum / $ratingCount : 0;

            LqsAmzHistory::updateOrCreate(
                ['date' => $today],
                [
                    'total_inv'         => round($totalInv, 2),
                    'total_l30'         => round($totalL30, 2),
                    'total_sessions'    => round($totalSess, 2),
                    'avg_dil'           => round($avgDil, 2),
                    'avg_lqs'           => round($avgLqs, 2),
                    'avg_rating'        => round($avgRating, 2),
                    'lqs_below_9_count' => $lqsBelow9,
                ]
            );

        } catch (\Exception $e) {
            \Log::error('LQS Amz snapshot failed: ' . $e->getMessage());
        }
    }

    /** Page button: score every Amazon listing from the live Listings API in a background process. */
    public function startAmzApiSync(\App\Services\Lqs\AmazonLqsApiSyncService $sync)
    {
        if (! $sync->isConfigured()) {
            return response()->json(['success' => false, 'message' => 'Amazon SP-API credentials are not configured.'], 422);
        }
        if ($this->activeAmzApiSync()) {
            return response()->json(['success' => true, 'already_running' => true, 'message' => 'Amazon LQS sync is already running.']);
        }

        try {
            // Not PHP_BINARY: under php-fpm/Apache that is the web binary, not the CLI.
            $php = (new \Symfony\Component\Process\PhpExecutableFinder())->find(false) ?: 'php';
            $cmd = escapeshellarg($php).' '.escapeshellarg(base_path('artisan')).' lqs:sync-amazon';

            \Illuminate\Support\Facades\Cache::put(\App\Services\Lqs\AmazonLqsApiSyncService::STATUS_KEY, [
                'running' => true, 'total' => null, 'done' => 0, 'failed' => 0,
                'started_at' => now()->toDateTimeString(), 'finished_at' => null,
                'message' => 'Starting…', 'updated_at' => time(),
            ], 600);

            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                pclose(popen('start /B '.$cmd, 'r'));
            } else {
                exec($cmd.' > /dev/null 2>&1 &');
            }

            return response()->json([
                'success' => true,
                'already_running' => false,
                'message' => 'Scoring Amazon listings from the live API. This takes a few minutes; reload the table when it finishes.',
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Cache::forget(\App\Services\Lqs\AmazonLqsApiSyncService::STATUS_KEY);
            \Log::error('Amazon LQS API sync failed to start: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Could not start the sync: '.$e->getMessage()], 500);
        }
    }

    /** Progress for the page button (polled while a sync runs). */
    public function amzApiSyncStatus(\App\Services\Lqs\AmazonLqsApiSyncService $sync)
    {
        $status = \Illuminate\Support\Facades\Cache::get(\App\Services\Lqs\AmazonLqsApiSyncService::STATUS_KEY);
        $active = $this->activeAmzApiSync();

        return response()->json([
            'success' => true,
            'running' => (bool) $active,
            'total' => $active['total'] ?? ($status['total'] ?? null),
            'done' => $active['done'] ?? ($status['done'] ?? 0),
            'failed' => $active['failed'] ?? ($status['failed'] ?? 0),
            'message' => is_array($status) ? ($status['message'] ?? null) : null,
            'finished_at' => is_array($status) ? ($status['finished_at'] ?? null) : null,
            'scored' => LqsMarketplaceScore::query()->where('marketplace', 'amz')->whereNotNull('lqs')->where('lqs', '>', 0)->count(),
        ]);
    }

    /** A run counts as active only while it keeps updating (a crashed run must not block the button forever). */
    private function activeAmzApiSync(): ?array
    {
        $status = \Illuminate\Support\Facades\Cache::get(\App\Services\Lqs\AmazonLqsApiSyncService::STATUS_KEY);
        if (! is_array($status) || empty($status['running'])) {
            return null;
        }

        return (time() - (int) ($status['updated_at'] ?? 0)) <= 300 ? $status : null;
    }

    /** Rolling Action Taken history for LQS Amz. */
    public function ratingPulse(Request $request)
    {
        return response()->json([
            'success' => true,
        ] + LqsShopifyRatingMoves::pulse('amz', (int) $request->query('days', 30)));
    }

    /**
     * Save an action taken for a SKU.
     */
    public function saveLqsAmzAction(Request $request)
    {
        try {
            $request->validate([
                'sku'    => 'required|string',
                'action' => 'required|string|max:100',
            ]);

            $entry = LqsAmzAction::create([
                'sku'     => trim($request->sku),
                'action'  => trim($request->action),
                'user_id' => auth()->id(),
            ]);

            $entry->load('user');

            return response()->json([
                'success'     => true,
                'id'          => $entry->id,
                'action'      => $entry->action,
                'user_name'   => $entry->user->name ?? 'Unknown',
                    'created_at'  => $entry->created_at->format('j M Y, h:i A'),
            ]);
        } catch (\Exception $e) {
            \Log::error('LQS Amz action save error: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to save action'], 500);
        }
    }

    /**
     * Get full action history for a SKU.
     */
    public function getLqsAmzActionHistory(string $sku)
    {
        try {
            $sku = strtoupper(str_replace("\u{00a0}", ' ', trim(urldecode($sku))));
            $entries = LqsAmzAction::with('user')
                ->whereRaw('UPPER(TRIM(REPLACE(sku, ?, ?))) = ?', ["\u{00a0}", ' ', $sku])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn ($e) => [
                    'id'         => $e->id,
                    'action'     => $e->action,
                    'user_name'  => $e->user->name ?? 'Unknown',
                    'created_at' => $e->created_at->format('j M Y, h:i A'),
                    'created_ts' => $e->created_at->getTimestamp(),
                ])
                ->values();

            return response()->json(['success' => true, 'data' => $entries]);
        } catch (\Exception $e) {
            \Log::error('LQS Amz action history error: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to fetch history'], 500);
        }
    }

    /**
     * Phone view of the Amazon buyer page. The site asks Amazon as an iPhone and shows that page,
     * so every signed-in user gets the mobile layout without installing anything.
     * Amazon fills the photo and the product details with its own scripts, so those stay in the page.
     */
    public function lqsAmzMobileView(string $asin)
    {
        $asin = strtoupper(trim($asin));
        if (! preg_match('/^[A-Z0-9]{10}$/', $asin)) {
            abort(404);
        }

        $ua = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';
        try {
            $response = Http::withOptions(['verify' => false, 'timeout' => 25])
                ->withHeaders([
                    'User-Agent' => $ua,
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'en-US,en;q=0.9',
                    'sec-ch-ua-mobile' => '?1',
                    'sec-ch-ua-platform' => '"iOS"',
                ])
                ->get('https://www.amazon.com/dp/'.$asin);
        } catch (\Throwable $e) {
            \Log::warning('LQS Amz mobile view failed', ['asin' => $asin, 'error' => $e->getMessage()]);

            return response($this->lqsAmzMobileNotice('Amazon did not open. Use the desktop icon.'), 502);
        }

        $html = (string) $response->body();
        $blocked = ! $response->successful()
            || $html === ''
            || str_contains($html, 'api-services-support@amazon.com')
            || stripos($html, 'Robot Check') !== false
            || stripos($html, 'Type the characters you see') !== false;
        if ($blocked) {
            \Log::warning('LQS Amz mobile view blocked', ['asin' => $asin, 'status' => $response->status()]);

            return response($this->lqsAmzMobileNotice('Amazon did not return the phone page. Use the desktop icon.'), 200);
        }

        $html = $this->lqsAmzPrepareMobileHtml($html, $ua);

        return response($html, 200)->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /**
     * Point pictures at their real Amazon file, keep Amazon's scripts, and tell those scripts this is a phone.
     */
    private function lqsAmzPrepareMobileHtml(string $html, string $ua): string
    {
        $html = preg_replace('#<meta[^>]+http-equiv=["\'](?:Content-Security-Policy|refresh)["\'][^>]*>#i', '', $html) ?? $html;
        $html = str_ireplace(['>Loading images...<', '>Loading images…<'], '><', $html);
        $html = preg_replace('#\b(href|src|action)=([\'"])/(?!/)#i', '$1=$2https://www.amazon.com/', $html) ?? $html;
        $html = preg_replace('#\b(href|src|action)=([\'"])//#i', '$1=$2https://', $html) ?? $html;
        $html = preg_replace_callback('#<img\b[^>]*>#i', function (array $match): string {
            $tag = $match[0];
            $url = '';
            if (preg_match('#\bdata-old-hires=(["\'])(https:[^"\']+)\1#i', $tag, $hires)) {
                $url = html_entity_decode($hires[2], ENT_QUOTES);
            } elseif (preg_match('#\bdata-a-dynamic-image=(["\'])([^"\']+)\1#i', $tag, $dynamic)) {
                $map = json_decode(html_entity_decode($dynamic[2], ENT_QUOTES), true);
                if (is_array($map) && $map !== []) {
                    $url = (string) array_key_first($map);
                }
            } elseif (preg_match('#\bdata-src=(["\'])(https:[^"\']+)\1#i', $tag, $dataSrc)) {
                $url = html_entity_decode($dataSrc[2], ENT_QUOTES);
            }
            if ($url === '' || ! str_starts_with($url, 'https://')) {
                return $tag;
            }
            $safe = htmlspecialchars($url, ENT_QUOTES);
            if (preg_match('#\bsrc=#i', $tag)) {
                return preg_replace('#\bsrc=(["\']).*?\1#i', 'src="'.$safe.'"', $tag, 1) ?? $tag;
            }

            return preg_replace('#<img\b#i', '<img src="'.$safe.'"', $tag, 1) ?? $tag;
        }, $html) ?? $html;

        $uaJs = json_encode($ua, JSON_UNESCAPED_SLASHES);
        $inject = '<meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<script>(function(){var ua='.$uaJs.';var def=function(o,k,v){try{Object.defineProperty(o,k,{get:function(){return v;},configurable:true});}catch(e){}};'
            .'def(Navigator.prototype,"userAgent",ua);def(Navigator.prototype,"appVersion",ua);def(Navigator.prototype,"platform","iPhone");def(Navigator.prototype,"maxTouchPoints",5);'
            .'def(navigator,"userAgent",ua);def(navigator,"platform","iPhone");def(navigator,"maxTouchPoints",5);})();</script>'
            .'<style>img.a-dynamic-image,#landingImage,#main-image{display:block!important;visibility:visible!important;opacity:1!important;max-width:100%!important;height:auto!important;}</style>';
        $html = preg_replace('#<head[^>]*>#i', '$0'.$inject, $html, 1) ?? ($inject.$html);

        return $html;
    }

    private function lqsAmzMobileNotice(string $message): string
    {
        $safe = e($message);

        return '<!doctype html><html><head><meta name="viewport" content="width=device-width, initial-scale=1"><title>Mobile view</title></head>'
            .'<body style="font-family:sans-serif;padding:24px;color:#212529;"><p>'.$safe.'</p></body></html>';
    }

    public function getLqsAmzCvrHistory(Request $request)
    {
        try {
            $days      = (int) $request->input('days', 32);
            $startDate = $days > 0 ? now()->subDays($days)->toDateString() : '2000-01-01';
            $today     = now()->toDateString();

            $rows = LqsAmzHistory::where('date', '>=', $startDate)
                ->where('date', '<=', $today)
                ->orderBy('date', 'asc')
                ->get()
                ->map(function ($row) {
                    $cvr = ($row->total_sessions > 0)
                        ? round(($row->total_l30 / $row->total_sessions) * 100, 2)
                        : 0;
                    return [
                        'date'  => \Carbon\Carbon::parse($row->date)->format('d M'),
                        'value' => $cvr,
                    ];
                })
                ->values();

            return response()->json(['success' => true, 'data' => $rows]);
        } catch (\Exception $e) {
            \Log::error('LQS Amz CVR history error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Badge trend chart data for LQS Amz.
     */
    public function lqsAmzBadgeChartData(Request $request)
    {
        try {
            $metric = $request->input('metric');
            $days   = (int) $request->input('days', 30);

            if (!$metric) {
                return response()->json(['success' => false, 'message' => 'Metric required'], 400);
            }

            $startDate = now()->subDays($days)->toDateString();
            $today     = now()->toDateString();

            $data = LqsAmzHistory::where('date', '>=', $startDate)
                ->where('date', '<=', $today)
                ->orderBy('date', 'asc')
                ->get()
                ->map(fn ($row) => [
                    'date'  => $row->date->format('d M'),
                    'value' => (float) $row->{$metric}
                ]);

            if ($data->isEmpty()) {
                $data = collect([['date' => $today, 'value' => 0]]);
            }

            return response()->json(['success' => true, 'data' => $data->values()->toArray()]);

        } catch (\Exception $e) {
            \Log::error('LQS Amz badge chart error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
}
