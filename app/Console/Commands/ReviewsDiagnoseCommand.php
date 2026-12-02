<?php

namespace App\Console\Commands;

use App\Models\MarketplaceReview;
use App\Services\Reviews\MarketplaceFeedbackSources;
use App\Services\Reviews\MarketplaceReviewFetcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * php artisan reviews:diagnose [--marketplace=amazon] [--save]
 * Tries ONE live fetch per marketplace and prints the exact reason when nothing comes back.
 */
class ReviewsDiagnoseCommand extends Command
{
    protected $signature = 'reviews:diagnose {--marketplace= : only this marketplace slug}';

    protected $description = 'Check why marketplace reviews are not importing (credentials, SKU ids, live API result)';

    public function handle(MarketplaceReviewFetcher $fetcher): int
    {
        $this->info('Table marketplace_reviews: '.(Schema::hasTable('marketplace_reviews') ? 'exists ('.MarketplaceReview::query()->count().' rows)' : 'MISSING — run php artisan migrate'));
        $this->line('SERPAPI_KEY (Amazon + Walmart): '.(config('services.serpapi.key') ? 'set' : 'NOT SET'));
        $this->line('JUDGEME_API_TOKEN (push to Shopify): '.(config('services.judgeme.api_token') ? 'set' : 'NOT SET'));
        $this->newLine();

        $only = strtolower(trim((string) $this->option('marketplace')));
        foreach (MarketplaceReviewFetcher::AUTO_FETCH as $mp) {
            if ($only !== '' && $only !== $mp) {
                continue;
            }
            $this->line('<fg=cyan>== '.$mp.' ==</>');
            try {
                if (MarketplaceReviewFetcher::isAccountWide($mp)) {
                    $res = app(MarketplaceFeedbackSources::class)->page($mp, 1);
                    $this->line('  seller feedback page 1: '.count($res['reviews']).' with comment text, '.$res['total_pages'].' page(s)');
                    $this->reportError($res['error']);
                    if ($res['reviews'] !== []) {
                        $ids = array_column($res['reviews'], 'item_id');
                        $map = app(MarketplaceFeedbackSources::class)->skuMap($mp, $ids);
                        $this->line('  item ids matched to one of our SKUs: '.count($map).' / '.count(array_unique($ids)));
                    }

                    continue;
                }

                $skus = $fetcher->fetchableSkus($mp);
                $this->line('  SKUs with a marketplace product id: '.count($skus));
                if ($skus === []) {
                    $this->warn('  -> nothing to fetch: no sku + product id rows for this marketplace in its metrics table');

                    continue;
                }
                $tried = 0;
                foreach (array_slice($skus, 0, 3) as $sku) {
                    $tried++;
                    $res = $fetcher->fetch($mp, $sku, 1);
                    $this->line("  {$sku}: fetched {$res['fetched']}, new {$res['new']}");
                    $this->reportError($res['error']);
                    if ($res['fetched'] > 0) {
                        break;
                    }
                }
            } catch (\Throwable $e) {
                $this->error('  EXCEPTION: '.$e->getMessage());
            }
        }

        $this->newLine();
        $this->info('Reviews now in table: '.(Schema::hasTable('marketplace_reviews') ? MarketplaceReview::query()->count() : 0));

        return self::SUCCESS;
    }

    private function reportError(?string $error): void
    {
        if ($error) {
            $this->error('  -> '.$error);
        }
    }
}
