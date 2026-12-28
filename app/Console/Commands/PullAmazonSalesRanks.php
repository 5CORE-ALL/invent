<?php

namespace App\Console\Commands;

use App\Http\Controllers\MarketPlace\AmzCompetitorAnalysisController;
use App\Models\AmazonSkuCompetitor;
use App\Services\AmazonSpApiService;
use App\Services\LmpSkuGroupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Pulls the Amazon Best Sellers Rank from the SP-API Catalog Items API (salesRanks) for one
 * in-stock sibling per parent: that sibling's 5 Core ASIN and its LMP competitor ASINs.
 */
class PullAmazonSalesRanks extends Command
{
    /** searchCatalogItems accepts up to 20 identifiers per call. */
    private const CHUNK_SIZE = 20;

    protected $signature = 'amazon:pull-sales-ranks
                            {--limit= : Only pull this many ASINs}
                            {--asin= : Only these ASINs (comma separated)}
                            {--all : Pull every 5 Core listing and every LMP competitor}
                            {--dry-run : Show what would be pulled without calling Amazon}';

    protected $description = 'Pull Amazon Best Sellers Rank for one in-stock sibling per parent and its LMP competitors';

    private ?string $token = null;

    private string $marketplaceId = '';

    public function handle(AmazonSpApiService $spApi, AmzCompetitorAnalysisController $analysis, LmpSkuGroupService $groups): int
    {
        @ini_set('memory_limit', '512M');
        $dryRun = (bool) $this->option('dry-run');
        if (! $dryRun && ! Schema::hasTable('amazon_asin_sales_ranks')) {
            $this->error('amazon_asin_sales_ranks is missing. Run php artisan migrate first.');

            return self::FAILURE;
        }

        $competitorIds = [];
        foreach (AmazonSkuCompetitor::query()->forMarketplace('amazon')->toBase()->get(['id', 'asin']) as $row) {
            $asin = $this->asin($row->asin);
            if ($asin !== null) {
                $competitorIds[$asin][] = $row->id;
            }
        }

        $own = [];
        $competitors = [];
        if ($only = $this->option('asin')) {
            $asins = array_values(array_unique(array_filter(array_map(fn ($a) => $this->asin($a), explode(',', $only)))));
        } else {
            if ($this->option('all')) {
                foreach (DB::table('amazon_datsheets')->whereNotNull('asin')->pluck('asin') as $value) {
                    if (($asin = $this->asin($value)) !== null) {
                        $own[$asin] = true;
                    }
                }
                $competitors = $competitorIds;
            } else {
                $candidates = $analysis->rankPullCandidates($groups);
                $picked = self::onePerParent($candidates);
                foreach ($picked as $row) {
                    $own[$row['asin']] = true;
                    foreach ($row['competitors'] as $value) {
                        if (($asin = $this->asin($value)) !== null) {
                            $competitors[$asin] = true;
                        }
                    }
                }
                $this->info(sprintf('Picked %d in-stock siblings (one per parent) from %d active SKUs.', count($picked), count($candidates)));
            }
            $asins = array_map('strval', array_keys($own + $competitors));
        }
        if ($limit = (int) $this->option('limit')) {
            $asins = array_slice($asins, 0, $limit);
        }

        $this->info(sprintf(
            'Pulling sales rank for %d ASINs (%d 5 Core, %d competitor).',
            count($asins),
            count($own),
            count($competitors)
        ));
        if ($dryRun) {
            return self::SUCCESS;
        }

        $this->marketplaceId = (string) config('services.amazon_sp.marketplace_id');
        try {
            $this->token = $spApi->getAccessToken();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if (! $this->token || $this->marketplaceId === '') {
            $this->error('Amazon SP-API is not configured or returned no access token.');

            return self::FAILURE;
        }

        $chunks = array_chunk($asins, self::CHUNK_SIZE);
        $ranked = 0;
        $unranked = 0;
        $failed = 0;
        $rows = 0;
        $consecutiveFailures = 0;

        foreach ($chunks as $i => $chunk) {
            if ($i > 0) {
                usleep(550000); // searchCatalogItems allows about 2 requests a second
            }
            if ($i > 0 && $i % 50 === 0) {
                try {
                    $this->token = $spApi->getAccessToken() ?: $this->token;
                } catch (\Throwable $e) {
                    $this->warn('Could not refresh the Amazon access token: '.$e->getMessage());
                }
            }

            $items = $this->fetch($chunk);
            if ($items === null) {
                $failed += count($chunk);
                if (++$consecutiveFailures >= 5) {
                    $this->error('Stopping after 5 failed catalog requests in a row.');
                    $failed += count($asins) - (($i + 1) * self::CHUNK_SIZE);
                    break;
                }

                continue;
            }
            $consecutiveFailures = 0;

            $now = now();
            $found = [];
            foreach ($items as $item) {
                $asin = $this->asin($item['asin'] ?? null);
                $rank = $asin !== null ? self::rankFromCatalogItem($item, $this->marketplaceId) : null;
                if ($rank !== null) {
                    $found[$asin] = $rank;
                }
            }

            if ($found !== []) {
                DB::table('amazon_asin_sales_ranks')->upsert(
                    array_map(
                        fn ($asin, $rank) => ['asin' => (string) $asin] + $rank + ['fetched_at' => $now, 'created_at' => $now, 'updated_at' => $now],
                        array_keys($found),
                        $found
                    ),
                    ['asin'],
                    ['sales_rank', 'sales_rank_category', 'sales_rank_text', 'fetched_at', 'updated_at']
                );

                foreach ($found as $asin => $rank) {
                    $ids = $competitorIds[$asin] ?? [];
                    if ($ids === []) {
                        continue;
                    }
                    // Leave updated_at alone: it tracks the competitor price pull.
                    DB::table('amazon_sku_competitors')->whereIn('id', $ids)->update($rank);
                    DB::table('amazon_competitor_asins')->where('asin', (string) $asin)->update($rank);
                    $rows += count($ids);
                }
            }

            $ranked += count($found);
            $unranked += count(array_diff($chunk, array_map('strval', array_keys($found))));

            if (($i + 1) % 10 === 0 || $i === count($chunks) - 1) {
                $this->line(sprintf('  %d/%d batches, %d ranked', $i + 1, count($chunks), $ranked));
            }
        }

        $this->info("Ranked: {$ranked} ASINs");
        $this->info("No rank on Amazon: {$unranked} ASINs");
        $this->info("Competitor rows updated: {$rows}");
        if ($failed > 0) {
            $this->warn("Failed: {$failed} ASINs");
        }

        Log::info('Amazon sales rank pull completed', [
            'asins' => count($asins),
            'ranked' => $ranked,
            'no_rank' => $unranked,
            'failed' => $failed,
            'competitor_rows' => $rows,
        ]);

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * One in-stock sibling with a 5 Core ASIN for each parent. Prefers a sibling that has
     * LMP competitors, then the one with the most inventory.
     *
     * @param  list<array{sku: string, parent: string, inv: float, asin: string, competitors: list<string>}>  $candidates
     * @return list<array{sku: string, parent: string, inv: float, asin: string, competitors: list<string>}>
     */
    public static function onePerParent(array $candidates): array
    {
        $picked = [];
        foreach ($candidates as $row) {
            if ($row['inv'] <= 0 || ! preg_match('/^[A-Z0-9]{10}$/', $row['asin'])) {
                continue;
            }
            $parent = strtoupper(trim($row['parent']));
            $key = $parent !== '' ? 'p:'.$parent : 's:'.strtoupper(trim($row['sku']));
            $best = $picked[$key] ?? null;
            if ($best === null) {
                $picked[$key] = $row;

                continue;
            }
            $order = [$row['competitors'] !== [], $row['inv']] <=> [$best['competitors'] !== [], $best['inv']];
            if ($order > 0 || ($order === 0 && strcmp($row['sku'], $best['sku']) < 0)) {
                $picked[$key] = $row;
            }
        }

        return array_values($picked);
    }

    /**
     * Main category rank from a Catalog Items API item, in the same shape as the LMP Rank column.
     *
     * @return array{sales_rank: int, sales_rank_category: ?string, sales_rank_text: string}|null
     */
    public static function rankFromCatalogItem(array $item, string $marketplaceId = ''): ?array
    {
        $groups = array_values(array_filter((array) ($item['salesRanks'] ?? []), 'is_array'));
        $group = $groups[0] ?? null;
        foreach ($groups as $candidate) {
            if ($marketplaceId !== '' && ($candidate['marketplaceId'] ?? null) === $marketplaceId) {
                $group = $candidate;
                break;
            }
        }
        if ($group === null) {
            return null;
        }

        $valid = fn ($list) => array_values(array_filter(
            (array) $list,
            fn ($r) => is_array($r) && is_numeric($r['rank'] ?? null) && (int) $r['rank'] > 0
        ));
        // Only the top-level display group is comparable across products.
        $main = $valid($group['displayGroupRanks'] ?? []);
        if ($main === []) {
            return null;
        }

        $texts = [];
        foreach (array_merge($main, $valid($group['classificationRanks'] ?? [])) as $entry) {
            $title = trim((string) ($entry['title'] ?? ''));
            $texts[] = '#'.number_format((int) $entry['rank']).($title !== '' ? ' in '.$title : '');
        }
        $category = trim((string) ($main[0]['title'] ?? ''));

        return [
            'sales_rank' => (int) $main[0]['rank'],
            'sales_rank_category' => $category !== '' ? mb_substr($category, 0, 191) : null,
            'sales_rank_text' => mb_substr(implode(' · ', $texts), 0, 1000),
        ];
    }

    /**
     * @param  list<string>  $asins
     * @return list<array>|null
     */
    private function fetch(array $asins): ?array
    {
        $url = 'https://sellingpartnerapi-na.amazon.com/catalog/2022-04-01/items'
            .'?marketplaceIds='.rawurlencode($this->marketplaceId)
            .'&identifiersType=ASIN&identifiers='.rawurlencode(implode(',', $asins))
            .'&includedData=salesRanks&pageSize='.self::CHUNK_SIZE;

        $status = 0;
        $body = '';
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                $response = Http::withoutVerifying()->timeout(40)->withHeaders([
                    'x-amz-access-token' => $this->token,
                    'Content-Type' => 'application/json',
                ])->get($url);
            } catch (\Throwable $e) {
                $status = 0;
                $body = $e->getMessage();
                sleep($attempt);

                continue;
            }

            if ($response->successful()) {
                return array_values(array_filter((array) ($response->json('items') ?? []), 'is_array'));
            }

            $status = $response->status();
            $body = substr((string) $response->body(), 0, 300);
            if ($status === 400 && count($asins) > 1 && stripos($body, 'identifier') !== false) {
                // One rejected ASIN fails the whole batch, so split it.
                $half = intdiv(count($asins), 2);
                $left = $this->fetch(array_slice($asins, 0, $half));
                usleep(550000);
                $right = $this->fetch(array_slice($asins, $half));

                return $left === null && $right === null ? null : array_merge($left ?? [], $right ?? []);
            }
            if ($status === 404 || ($status === 400 && stripos($body, 'identifier') !== false)) {
                return [];
            }
            if ($status !== 429 && $status < 500) {
                break;
            }
            sleep(2 * $attempt);
        }

        Log::warning('Amazon sales rank catalog request failed', ['status' => $status, 'body' => $body]);
        $this->warn("Catalog request failed (HTTP {$status}): {$body}");

        return null;
    }

    private function asin(mixed $value): ?string
    {
        $asin = strtoupper(trim((string) $value));

        return preg_match('/^[A-Z0-9]{10}$/', $asin) ? $asin : null;
    }
}
