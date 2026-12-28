<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\AmazonSalesController;
use App\Models\AmazonAsinSalesRank;
use App\Models\AmazonCompetitorAsin;
use App\Models\AmazonDatasheet;
use App\Models\AmazonDataView;
use App\Models\AmazonOrder;
use App\Models\AmazonProductReview;
use App\Models\AmazonSkuCompetitor;
use App\Models\ProductMaster;
use App\Models\SerpApiRawResponse;
use App\Models\ShopifySku;
use App\Services\AmazonLivePriceFetcher;
use App\Services\AmazonPushedPricePullService;
use App\Services\LmpSkuGroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * Amz Competitor Analysis — the Active tab of /product-master plus the LMP column of /amazon-tabulator-view.
 */
class AmzCompetitorAnalysisController extends Controller
{
    private const PREFERENCES = 'amz_competitor_analysis_preferences';

    private const LMP_STATUSES = 'amz_competitor_analysis_lmp_statuses';

    /** Choices for an LMP cell that has no competitors. Empty is plain N/A. */
    public const LMP_STATUS_OPTIONS = [
        'no_competitor' => 'No Competitor',
        'pending' => 'Pending',
        'nr' => 'NR',
    ];

    public function index(Request $request): View
    {
        $default = null;
        if (Schema::hasTable(self::PREFERENCES)) {
            $saved = DB::table(self::PREFERENCES)->where('user_id', $request->user()->id)->first(['sort_by', 'sort_dir']);
            if ($saved && $saved->sort_by) {
                $default = ['by' => $saved->sort_by, 'dir' => $saved->sort_dir];
            }
        }

        return view('market-places.amz_competitor_analysis', [
            'defaultSort' => $default,
            'lmpStatuses' => self::LMP_STATUS_OPTIONS,
        ]);
    }

    public function saveLmpStatus(Request $request): JsonResponse
    {
        $input = $request->validate([
            'sku' => ['required', 'string', 'max:255'],
            'status' => ['nullable', 'in:'.implode(',', array_keys(self::LMP_STATUS_OPTIONS))],
        ]);
        $sku = trim($input['sku']);
        $key = AmazonSkuCompetitor::normalizeSkuKey($sku);
        abort_if($key === '', 422, 'SKU is required.');
        $status = $input['status'] ?? null;

        if ($status === null) {
            DB::table(self::LMP_STATUSES)->where('sku_norm', $key)->delete();
        } else {
            DB::table(self::LMP_STATUSES)->upsert(
                [[
                    'sku' => $sku,
                    'sku_norm' => $key,
                    'status' => $status,
                    'updated_by' => $request->user()->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]],
                ['sku_norm'],
                ['sku', 'status', 'updated_by', 'updated_at']
            );
        }

        return response()->json(['success' => true, 'status' => $status]);
    }

    public function saveDefault(Request $request): JsonResponse
    {
        $input = $request->validate([
            'by' => ['nullable', 'in:rank,price,sold'],
            'dir' => ['nullable', 'required_with:by', 'in:high,low'],
        ]);
        $by = $input['by'] ?? null;
        $dir = $by ? $input['dir'] : null;

        DB::table(self::PREFERENCES)->upsert(
            [[
                'user_id' => $request->user()->id,
                'sort_by' => $by,
                'sort_dir' => $dir,
                'created_at' => now(),
                'updated_at' => now(),
            ]],
            ['user_id'],
            ['sort_by', 'sort_dir', 'updated_at']
        );

        return response()->json(['success' => true, 'default' => $by ? ['by' => $by, 'dir' => $dir] : null]);
    }

    public function data(LmpSkuGroupService $groups): JsonResponse
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get(['id', 'parent', 'sku', 'Values']);

        $shopifySkus = ShopifySku::query()
            ->orderBy('id')
            ->get(['id', 'sku', 'inv', 'quantity', 'image_src'])
            ->keyBy(fn ($item) => str_replace("\u{00a0}", ' ', (string) $item->sku));

        $rows = [];
        foreach ($products as $product) {
            $values = is_array($product->Values) ? $product->Values : [];
            $sku = (string) $product->sku;
            $shopify = $shopifySkus[str_replace("\u{00a0}", ' ', $sku)] ?? null;

            $rows[] = [
                'id' => (int) $product->id,
                'image' => $this->imagePath($values['image_path'] ?? null, $shopify?->image_src),
                'parent' => (string) ($product->parent ?? ''),
                'sku' => $sku,
                'sku_url' => $this->skuUrl($values['l2_url'] ?? null),
                'status' => ProductMaster::statusValueFromValues($values),
                'inv' => $shopify && $shopify->inv !== null ? (float) $shopify->inv : 0.0,
                'l30' => $shopify && $shopify->quantity !== null ? (float) $shopify->quantity : 0.0,
                'is_parent_summary' => str_contains(strtoupper($sku), 'PARENT'),
            ];
        }

        $rows = $this->activeTabRows($rows);

        $allSkus = $products->pluck('sku')->filter()->unique()->values()->all();
        try {
            $groups->prepareForSkus($allSkus);
        } catch (\Throwable $e) {
            Log::warning('Amz Competitor Analysis: SKU link groups failed', ['error' => $e->getMessage()]);
        }

        $lmpDetails = collect();
        try {
            $lmpDetails = AmazonSkuCompetitor::buildGroupedLookup('amazon')['details'] ?? collect();
        } catch (\Throwable $e) {
            Log::warning('Amz Competitor Analysis: competitor lookup failed', ['error' => $e->getMessage()]);
        }

        $childSkus = array_values(array_map(
            fn ($row) => $row['sku'],
            array_filter($rows, fn ($row) => ! $row['is_parent_summary'])
        ));
        $ownAsins = [];
        $sheetSkus = [];
        $amzPrices = $this->amazonPrices($childSkus, $ownAsins, $sheetSkus);
        $asinReviews = [];
        $ownRanks = $this->ownSalesRanks(array_values(array_unique($ownAsins)), $asinReviews);
        $ownReviews = $this->ownReviewCounts($childSkus);
        $ownSold = $this->ownUnitsSold();
        $unitsByAsin = $this->competitorUnitsByAsin();
        $lmpStatuses = Schema::hasTable(self::LMP_STATUSES)
            ? DB::table(self::LMP_STATUSES)->pluck('status', 'sku_norm')->all()
            : [];

        $totals = [];
        foreach ($rows as &$row) {
            if ($row['is_parent_summary']) {
                continue;
            }
            $lmp = $this->amazonLmp($row['sku'], $groups, $lmpDetails);
            $row['dil'] = $this->dil($row['inv'], $row['l30']);
            $row['lmp_price'] = $lmp['price'];
            $row['lmp_entries_total'] = $lmp['count'];
            $row['lmp_status'] = $lmpStatuses[AmazonSkuCompetitor::normalizeSkuKey($row['sku'])] ?? null;
            $row['price'] = $amzPrices[$row['sku']] ?? 0.0;

            $ownAsin = $ownAsins[$row['sku']] ?? '';
            $rank = $ownAsin !== ''
                ? $this->fiveCoreRank($ownAsin, $ownRanks[$ownAsin] ?? null, $lmp['entries'])
                : ['rank' => null, 'of' => 0, 'sales_rank' => null];
            $row['rank'] = $rank['rank'];
            $row['rank_of'] = $rank['of'];
            $row['sales_rank'] = $rank['sales_rank'];

            $priceRank = $this->fiveCorePriceRank($ownAsin, $row['price'], $lmp['entries']);
            $row['price_rank'] = $priceRank['rank'];
            $row['price_rank_of'] = $priceRank['of'];
            $row['price_rank_price'] = $priceRank['price'];

            $sheetSku = $sheetSkus[$row['sku']] ?? null;
            $units = AmazonOrder::unitsSoldForProductSku($row['sku'], $ownSold, $sheetSku);
            $soldRank = $this->fiveCoreSoldRank(
                $ownAsin,
                $sheetSku !== null || $units > 0 ? $units : null,
                $lmp['entries'],
                $unitsByAsin
            );
            $row['sold_rank'] = $soldRank['rank'];
            $row['sold_rank_of'] = $soldRank['of'];
            $row['sold_rank_units'] = $soldRank['units'];

            $reviews = $ownReviews[$row['sku']] ?? null;
            if (! ($reviews > 0) && isset($asinReviews[$ownAsin])) {
                $reviews = $asinReviews[$ownAsin];
            }
            $reviewRank = $this->fiveCoreReviewRank($ownAsin, $reviews, $lmp['entries']);
            $row['review_rank'] = $reviewRank['rank'];
            $row['review_rank_of'] = $reviewRank['of'];
            $row['review_rank_count'] = $reviewRank['reviews'];

            if ($row['parent'] !== '') {
                $key = $row['parent'];
                $totals[$key] ??= ['inv' => 0.0, 'l30' => 0.0, 'lmp' => [], 'rank' => [], 'price_rank' => [], 'sold_rank' => [], 'review_rank' => []];
                $totals[$key]['inv'] += $row['inv'];
                if ($reviewRank['rank'] !== null) {
                    $totals[$key]['review_rank'][] = $reviewRank['rank'];
                }
                $totals[$key]['l30'] += $row['l30'];
                if ($lmp['price'] !== null) {
                    $totals[$key]['lmp'][] = $lmp['price'];
                }
                if ($rank['rank'] !== null) {
                    $totals[$key]['rank'][] = $rank['rank'];
                }
                if ($priceRank['rank'] !== null) {
                    $totals[$key]['price_rank'][] = $priceRank['rank'];
                }
                if ($soldRank['rank'] !== null) {
                    $totals[$key]['sold_rank'][] = $soldRank['rank'];
                }
            }
        }
        unset($row);

        foreach ($rows as &$row) {
            if (! $row['is_parent_summary']) {
                continue;
            }
            $sum = $totals[$row['parent']] ?? ['inv' => 0.0, 'l30' => 0.0, 'lmp' => [], 'rank' => [], 'price_rank' => [], 'sold_rank' => [], 'review_rank' => []];
            $row['review_rank'] = $sum['review_rank'] !== [] ? round(array_sum($sum['review_rank']) / count($sum['review_rank']), 1) : null;
            $row['review_rank_child_count'] = count($sum['review_rank']);
            $row['sold_rank'] = $sum['sold_rank'] !== [] ? round(array_sum($sum['sold_rank']) / count($sum['sold_rank']), 1) : null;
            $row['sold_rank_child_count'] = count($sum['sold_rank']);
            $row['price_rank'] = $sum['price_rank'] !== [] ? round(array_sum($sum['price_rank']) / count($sum['price_rank']), 1) : null;
            $row['price_rank_child_count'] = count($sum['price_rank']);
            $row['rank'] = $sum['rank'] !== [] ? round(array_sum($sum['rank']) / count($sum['rank']), 1) : null;
            $row['rank_child_count'] = count($sum['rank']);
            $row['inv'] = $sum['inv'];
            $row['l30'] = $sum['l30'];
            $row['dil'] = $this->dil($sum['inv'], $sum['l30']);
            $row['lmp_price'] = $sum['lmp'] !== [] ? round(array_sum($sum['lmp']) / count($sum['lmp']), 2) : null;
            $row['lmp_child_count'] = count($sum['lmp']);
            $row['lmp_entries_total'] = 0;
            $row['price'] = 0.0;
        }
        unset($row);

        return response()->json([
            'data' => $rows,
            'meta' => [
                'sku_count' => count($childSkus),
                'refreshed_at' => now()->timezone('Asia/Kolkata')->format('Y-m-d H:i'),
            ],
        ])->withHeaders([
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    /**
     * Active SKUs with their inventory, 5 Core ASIN and LMP competitor ASINs, as this page shows them.
     *
     * @return list<array{sku: string, parent: string, inv: float, asin: string, competitors: list<string>}>
     */
    public function rankPullCandidates(LmpSkuGroupService $groups): array
    {
        $products = ProductMaster::orderBy('parent', 'asc')->orderBy('sku', 'asc')->get(['id', 'parent', 'sku', 'Values']);
        $invBySku = [];
        foreach (ShopifySku::query()->orderBy('id')->toBase()->get(['sku', 'inv']) as $item) {
            $invBySku[str_replace("\u{00a0}", ' ', (string) $item->sku)] = (float) ($item->inv ?? 0);
        }

        $rows = [];
        foreach ($products as $product) {
            $sku = (string) $product->sku;
            $rows[] = [
                'sku' => $sku,
                'parent' => (string) ($product->parent ?? ''),
                'status' => ProductMaster::statusValueFromValues(is_array($product->Values) ? $product->Values : []),
                'inv' => $invBySku[str_replace("\u{00a0}", ' ', $sku)] ?? 0.0,
                'is_parent_summary' => str_contains(strtoupper($sku), 'PARENT'),
            ];
        }
        $rows = array_values(array_filter($this->activeTabRows($rows), fn ($row) => ! $row['is_parent_summary']));

        $groups->prepareForSkus($products->pluck('sku')->filter()->unique()->values()->all());
        $details = AmazonSkuCompetitor::buildGroupedLookup('amazon')['details'] ?? collect();
        $ownAsins = [];
        $sheetSkus = [];
        $this->amazonPrices(array_column($rows, 'sku'), $ownAsins, $sheetSkus);

        $out = [];
        foreach ($rows as $row) {
            $competitors = [];
            foreach ($this->amazonLmp($row['sku'], $groups, $details)['entries'] as $entry) {
                $asin = strtoupper(trim((string) ($entry->asin ?? '')));
                if ($asin !== '') {
                    $competitors[$asin] = true;
                }
            }
            $out[] = [
                'sku' => $row['sku'],
                'parent' => $row['parent'],
                'inv' => $row['inv'],
                'asin' => $ownAsins[$row['sku']] ?? '',
                'competitors' => array_map('strval', array_keys($competitors)),
            ];
        }

        return $out;
    }

    /**
     * Same rows as the Active tab on /product-master: every SKU that is not DC or Coming,
     * and each parent that has at least one such child (or no children and its own active status).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function activeTabRows(array $rows): array
    {
        $parents = [];
        foreach ($rows as $row) {
            if ($row['is_parent_summary'] || $row['parent'] === '') {
                continue;
            }
            $parents[$row['parent']] = ($parents[$row['parent']] ?? false) || $this->isActiveTabStatus($row['status']);
        }

        return array_values(array_filter($rows, function ($row) use ($parents) {
            if ($row['is_parent_summary'] && array_key_exists($row['parent'], $parents)) {
                return $parents[$row['parent']];
            }

            return $this->isActiveTabStatus($row['status']);
        }));
    }

    private function isActiveTabStatus(string $status): bool
    {
        $status = strtolower(trim($status));

        return $status !== 'dc' && $status !== 'upcoming';
    }

    /**
     * Landed L1 and competitor count across the Sku Link LMP group, as /amazon-tabulator-view computes them.
     *
     * @return array{price: ?float, count: int, entries: Collection}
     */
    private function amazonLmp(string $sku, LmpSkuGroupService $groups, Collection $details): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return ['price' => null, 'count' => 0, 'entries' => collect()];
        }

        $members = $groups->groupContaining($sku) ?: [$sku];
        $seen = [];
        $entries = collect();
        foreach ($members as $member) {
            $member = trim((string) $member);
            $norm = strtoupper($member);
            if ($norm === '' || isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $found = $details->get(AmazonSkuCompetitor::normalizeSkuKey($member));
            if ($found instanceof Collection) {
                $entries = $entries->merge($found);
            }
        }

        if ($entries->isEmpty()) {
            return ['price' => null, 'count' => 0, 'entries' => $entries];
        }

        $entries = AmazonSkuCompetitor::dedupeByAsin(AmazonSkuCompetitor::applyIgnoreToSameAsins($entries));

        $lowest = null;
        foreach ($entries as $entry) {
            if (AmazonSkuCompetitor::isIgnored($entry)) {
                continue;
            }
            $landed = AmazonSkuCompetitor::landedPrice($entry);
            if ($landed === null) {
                $landed = is_numeric($entry->price ?? null) ? (float) $entry->price : 0.0;
            }
            if ($landed > 0 && ($lowest === null || $landed < $lowest)) {
                $lowest = (float) $landed;
            }
        }

        return ['price' => $lowest, 'count' => $entries->count(), 'entries' => $entries];
    }

    /**
     * Rank/5C of the 5 Core row in the Amazon LMP competitor modal: 1 is the lowest
     * Best Sellers Rank among the listed products, and ties share a place.
     *
     * @param  iterable<object>  $entries
     * @return array{rank: ?int, of: int, sales_rank: ?int}
     */
    public function fiveCoreRank(string $ownAsin, mixed $ownSalesRank, iterable $entries): array
    {
        $ranks = [];
        $own = null;
        $listed = false;
        foreach ($entries as $entry) {
            $salesRank = (int) ($entry->sales_rank ?? 0);
            if (strtoupper(trim((string) ($entry->asin ?? ''))) === $ownAsin) {
                $listed = true;
                $own = $salesRank;
            }
            if ($salesRank > 0) {
                $ranks[] = $salesRank;
            }
        }
        if (! $listed) {
            $own = (int) $ownSalesRank;
            if ($own > 0) {
                $ranks[] = $own;
            }
        }
        if ($own <= 0) {
            return ['rank' => null, 'of' => count($ranks), 'sales_rank' => null];
        }

        $better = count(array_filter($ranks, fn (int $r) => $r < $own));

        return ['rank' => $better + 1, 'of' => count($ranks), 'sales_rank' => $own];
    }

    /**
     * Where the 5 Core price sits among the prices in the Amazon LMP competitor modal:
     * 1 is the lowest, and ties share a place.
     *
     * @param  iterable<object>  $entries
     * @return array{rank: ?int, of: int, price: ?float}
     */
    public function fiveCorePriceRank(string $ownAsin, float $ownPrice, iterable $entries): array
    {
        $prices = [];
        $own = null;
        foreach ($entries as $entry) {
            $price = (int) round((float) (AmazonSkuCompetitor::landedPrice($entry) ?? 0) * 100);
            if ($ownAsin !== '' && strtoupper(trim((string) ($entry->asin ?? ''))) === $ownAsin) {
                $own = $price;
            }
            if ($price > 0) {
                $prices[] = $price;
            }
        }
        if ($own === null) {
            $own = (int) round($ownPrice * 100);
            if ($own > 0) {
                $prices[] = $own;
            }
        }
        if ($own <= 0) {
            return ['rank' => null, 'of' => count($prices), 'price' => null];
        }

        $cheaper = count(array_filter($prices, fn (int $p) => $p < $own));

        return ['rank' => $cheaper + 1, 'of' => count($prices), 'price' => (float) ($own / 100)];
    }

    /**
     * Where 5 Core's 30-day units sit among the Units (30d) in the Amazon LMP competitor modal:
     * 1 is the highest sold, and ties share a place. Products with no units data are left out.
     *
     * @param  iterable<object>  $entries
     * @param  array<string, int>  $unitsByAsin
     * @return array{rank: ?int, of: int, units: ?int}
     */
    public function fiveCoreSoldRank(string $ownAsin, ?int $ownUnits, iterable $entries, array $unitsByAsin = []): array
    {
        $sold = [];
        $own = null;
        $listed = false;
        foreach ($entries as $entry) {
            $asin = strtoupper(trim((string) ($entry->asin ?? '')));
            $units = $entry->monthly_units_sold ?? null;
            $units = $units !== null && $units !== '' ? (int) $units : ($unitsByAsin[$asin] ?? null);
            if ($ownAsin !== '' && $asin === $ownAsin) {
                $listed = true;
                $own = $units;
            }
            if ($units !== null) {
                $sold[] = $units;
            }
        }
        if (! $listed) {
            $own = $ownUnits;
            if ($own !== null) {
                $sold[] = $own;
            }
        }
        if ($own === null) {
            return ['rank' => null, 'of' => count($sold), 'units' => null];
        }

        $ahead = count(array_filter($sold, fn (int $u) => $u > $own));

        return ['rank' => $ahead + 1, 'of' => count($sold), 'units' => $own];
    }

    /**
     * Where 5 Core's review count sits among the reviews in the Amazon LMP competitor modal:
     * 1 is the most reviews, and ties share a place. Products with no review count are left out.
     *
     * @param  iterable<object>  $entries
     * @return array{rank: ?int, of: int, reviews: ?int}
     */
    public function fiveCoreReviewRank(string $ownAsin, ?int $ownReviews, iterable $entries): array
    {
        $counts = [];
        $own = null;
        $listed = false;
        foreach ($entries as $entry) {
            $reviews = $entry->reviews ?? null;
            $reviews = is_numeric($reviews) ? (int) $reviews : null;
            if ($ownAsin !== '' && strtoupper(trim((string) ($entry->asin ?? ''))) === $ownAsin) {
                $listed = true;
                $own = $reviews;
            }
            if ($reviews !== null) {
                $counts[] = $reviews;
            }
        }
        if (! $listed) {
            $own = $ownReviews;
            if ($own !== null) {
                $counts[] = $own;
            }
        }
        if ($own === null) {
            return ['rank' => null, 'of' => count($counts), 'reviews' => null];
        }

        $ahead = count(array_filter($counts, fn (int $c) => $c > $own));

        return ['rank' => $ahead + 1, 'of' => count($counts), 'reviews' => $own];
    }

    /**
     * 5 Core review counts from amazon:collect-reviews, matched to SKUs as /amazon-tabulator-view does.
     *
     * @param  list<string>  $skus
     * @return array<string, int>
     */
    private function ownReviewCounts(array $skus): array
    {
        $out = [];
        try {
            $bySku = [];
            $byCompact = [];
            $rows = AmazonProductReview::query()
                ->where(fn ($q) => $q->where('channel', 'Amazon')->orWhereNull('channel')->orWhere('channel', ''))
                ->whereNotNull('sku')
                ->toBase()
                ->get(['sku', 'review_count']);
            foreach ($rows as $row) {
                $key = strtoupper(trim(str_replace("\xC2\xA0", ' ', (string) $row->sku)));
                if ($key === '') {
                    continue;
                }
                $bySku[$key] = $row;
                $compact = AmazonDatasheet::normalizeSkuForLookup($key);
                if ($compact !== '') {
                    $byCompact[$compact][] = $row;
                }
            }

            foreach ($skus as $sku) {
                $clean = strtoupper(str_replace("\xC2\xA0", ' ', trim($sku)));
                $match = $bySku[strtoupper($sku)] ?? $bySku[$clean] ?? null;
                if ($match === null) {
                    $candidates = $byCompact[AmazonDatasheet::normalizeSkuForLookup($sku)]
                        ?? $byCompact[str_replace(' ', '', $clean)]
                        ?? [];
                    $match = $candidates[0] ?? null;
                    $want = AmazonDatasheet::normalizeSkuSpaces($sku);
                    foreach ($want !== '' ? $candidates : [] as $candidate) {
                        if (AmazonDatasheet::normalizeSkuSpaces((string) $candidate->sku) === $want) {
                            $match = $candidate;
                            break;
                        }
                    }
                }
                if ($match !== null && is_numeric($match->review_count)) {
                    $out[$sku] = (int) $match->review_count;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Amz Competitor Analysis: review lookup failed', ['error' => $e->getMessage()]);
        }

        return $out;
    }

    /**
     * Amazon units sold in the last 30 days, the same A L30 the LMP modal shows for 5 Core.
     *
     * @return array<string, int>
     */
    private function ownUnitsSold(): array
    {
        try {
            [$start, $end] = AmazonOrder::dailySalesL30Window(AmazonSalesController::DAILY_SALES_WINDOW_DAYS);

            return AmazonOrder::unitsSoldBySkuForWindow($start, $end);
        } catch (\Throwable $e) {
            Log::warning('Amz Competitor Analysis: Amazon units lookup failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Newest known 30-day units per ASIN, used to fill blanks as the LMP modal does.
     *
     * @return array<string, int>
     */
    private function competitorUnitsByAsin(): array
    {
        $out = [];
        try {
            $rows = AmazonSkuCompetitor::query()
                ->whereNotNull('monthly_units_sold')
                ->whereNotNull('asin')
                ->orderByDesc('sales_data_updated_at')
                ->toBase()
                ->get(['asin', 'monthly_units_sold']);
            foreach ($rows as $row) {
                $out[strtoupper(trim((string) $row->asin))] ??= (int) $row->monthly_units_sold;
            }
        } catch (\Throwable $e) {
            Log::warning('Amz Competitor Analysis: competitor units lookup failed', ['error' => $e->getMessage()]);
        }

        return $out;
    }

    /**
     * Best Sellers Rank of our own listings, from the same sources as the LMP modal:
     * the newer of the catalog rank pull and the last live product pull, then the competitor-search cache.
     *
     * @param  list<string>  $asins
     * @param  array<string, int>  $reviews  Filled with the review count the LMP modal falls back to.
     * @return array<string, int>
     */
    private function ownSalesRanks(array $asins, array &$reviews): array
    {
        $out = [];
        if ($asins === []) {
            return $out;
        }

        try {
            $fetcher = app(AmazonLivePriceFetcher::class);
            $catalog = AmazonAsinSalesRank::forAsins($asins);
            foreach (array_chunk($asins, 200) as $chunk) {
                $ids = SerpApiRawResponse::query()
                    ->where('marketplace', 'amazon_product')
                    ->whereIn('search_query', $chunk)
                    ->where('success', true)
                    ->groupBy('search_query')
                    ->selectRaw('MAX(id) as latest_id')
                    ->toBase()
                    ->get()
                    ->pluck('latest_id');

                foreach ($ids->chunk(50) as $batch) {
                    foreach (SerpApiRawResponse::query()->whereIn('id', $batch->all())->get(['search_query', 'raw_body', 'created_at']) as $raw) {
                        $asin = strtoupper(trim((string) $raw->search_query));
                        $body = is_string($raw->raw_body) ? json_decode($raw->raw_body, true) : $raw->raw_body;
                        $liveReviews = is_array($body) ? ($body['product_results']['reviews'] ?? null) : null;
                        if (is_numeric($liveReviews)) {
                            $reviews[$asin] = (int) $liveReviews;
                        }
                        if (isset($catalog[$asin]) && $catalog[$asin]->isNewerThan($raw->created_at)) {
                            continue;
                        }
                        $rank = $fetcher->extractBestSellersRank(is_array($body) ? $body : [])['sales_rank'] ?? null;
                        if ($rank !== null) {
                            $out[$asin] = (int) $rank;
                        }
                    }
                }

                foreach ($chunk as $asin) {
                    if (isset($catalog[$asin])) {
                        $out[$asin] ??= (int) $catalog[$asin]->sales_rank;
                    }
                }

                $missing = array_values(array_filter($chunk, fn ($asin) => ! isset($out[$asin]) || ! isset($reviews[$asin])));
                if ($missing === []) {
                    continue;
                }
                $seen = [];
                $cached = AmazonCompetitorAsin::query()
                    ->whereIn('asin', $missing)
                    ->orderByDesc('updated_at')
                    ->get(['asin', 'sales_rank', 'reviews']);
                foreach ($cached as $row) {
                    $asin = strtoupper(trim((string) $row->asin));
                    if (isset($seen[$asin])) {
                        continue;
                    }
                    $seen[$asin] = true;
                    if ($row->sales_rank !== null) {
                        $out[$asin] ??= (int) $row->sales_rank;
                    }
                    if (is_numeric($row->reviews)) {
                        $reviews[$asin] ??= (int) $row->reviews;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Amz Competitor Analysis: own rank lookup failed', ['error' => $e->getMessage()]);
        }

        return $out;
    }

    /**
     * The Price /amazon-tabulator-view shows, used to colour the LMP cell.
     *
     * @param  list<string>  $skus
     * @param  array<string, string>  $ownAsins  Filled with each SKU's ASIN as the LMP modal resolves it.
     * @param  array<string, string>  $sheetSkus  Filled with each listed SKU's Amazon datasheet SKU.
     * @return array<string, float>
     */
    private function amazonPrices(array $skus, array &$ownAsins, array &$sheetSkus): array
    {
        if ($skus === []) {
            return [];
        }

        try {
            $sheets = AmazonDatasheet::groupedByNormalizedSku();
            $sitePrices = AmazonPushedPricePullService::freshSitePriceMap();

            $normalize = function ($s) {
                $s = preg_replace('/\s+/', ' ', trim((string) $s));

                return preg_replace('/\s+2\s+PCS\b/i', ' 2PCS', $s);
            };
            $wanted = array_flip(array_map($normalize, $skus));
            $views = AmazonDataView::whereIn('sku', $skus)->pluck('value', 'sku')->all();
            foreach (AmazonDataView::select('sku', 'value')->get() as $view) {
                $key = $normalize($view->sku);
                if ($key !== '' && isset($wanted[$key])) {
                    $views[$view->sku] ??= $view->value;
                    $views[$key] = $view->value;
                }
            }
            $viewsCi = [];
            foreach ($views as $key => $value) {
                $viewsCi[strtoupper((string) $key)] ??= $value;
            }

            $asinBySku = [];
            foreach ($sheets as $group) {
                foreach ($group as $item) {
                    $asinBySku[strtoupper(rtrim((string) $item->sku))] ??= strtoupper(trim((string) $item->asin));
                }
            }

            $prices = [];
            foreach ($skus as $sku) {
                $upper = strtoupper($sku);
                $clean = strtoupper(str_replace("\xC2\xA0", ' ', trim($sku)));
                $compact = str_replace(' ', '', $clean);
                $sheetKey = AmazonDatasheet::normalizeSkuForLookup($sku);
                $sheet = AmazonDatasheet::pickBestForProductSku(
                    $sku,
                    $sheets->get($sheetKey) ?? $sheets->get($compact) ?? $sheets->get($clean) ?? $sheets->get($upper)
                );

                $asin = strtoupper(trim((string) ($sheet?->asin ?? '')));
                if (! preg_match('/^[A-Z0-9]{10}$/', $asin)) {
                    $asin = $asinBySku[strtoupper(trim($sku))] ?? '';
                }
                if ($asin !== '') {
                    $ownAsins[$sku] = $asin;
                }

                $price = 0.0;
                $site = null;
                if ($sheet) {
                    $sheetSkus[$sku] = (string) $sheet->sku;
                    $price = (float) $sheet->price;
                    $site = $sitePrices[$upper] ?? $sitePrices[$clean] ?? $sitePrices[$compact] ?? $sitePrices[$sheetKey] ?? null;
                    if ($site !== null) {
                        $price = (float) $site['price'];
                    }
                }

                $normalized = $normalize($sku);
                $raw = $views[$sku] ?? $views[$normalized] ?? $viewsCi[$upper] ?? $viewsCi[strtoupper($normalized)] ?? null;
                $value = is_array($raw) ? $raw : (is_string($raw) ? json_decode($raw, true) : null);
                $prices[$sku] = AmazonPushedPricePullService::tabulatorPrice(
                    $price,
                    $site['fetched_at'] ?? null,
                    is_array($value) ? $value : []
                );
            }

            return $prices;
        } catch (\Throwable $e) {
            Log::warning('Amz Competitor Analysis: Amazon price lookup failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    private function imagePath(mixed $local, ?string $shopify): ?string
    {
        $local = is_string($local) && $local !== '' ? $local : null;
        if ($local && str_contains($local, 'storage/')) {
            return '/'.ltrim($local, '/');
        }
        if ($shopify) {
            return $shopify;
        }

        return $local ? '/'.ltrim($local, '/') : null;
    }

    private function skuUrl(mixed $url): ?string
    {
        $url = is_scalar($url) ? trim((string) $url) : '';

        return preg_match('#^https?://#i', $url) ? $url : null;
    }

    private function dil(float $inv, float $l30): ?float
    {
        return $inv != 0.0 ? round(($l30 / $inv) * 100, 2) : null;
    }
}
