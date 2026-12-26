<?php

namespace App\Console\Commands;

use App\Models\AmazonListingRaw;
use App\Models\ListingManagerChannelDraft;
use App\Services\AmazonSpApiService;
use App\Support\Marketplace\ListingManagerPublishStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * An Amazon SKU that exists but cannot be bought (incomplete: no images / title / offer) was once recorded as a
 * listing and shown as Active in Listing Manager and Missing Listing. This puts such a SKU back to "not listed".
 */
class AmazonResetIncompleteListing extends Command
{
    protected $signature = 'amazon:reset-incomplete {sku : seller SKU, e.g. WS-49} {--force : reset even when Seller Central says it is buyable}';

    protected $description = 'Remove the false "Active / listed" record of an Amazon SKU that is not buyable on Amazon';

    public function handle(AmazonSpApiService $api): int
    {
        $sku = trim((string) $this->argument('sku'));
        ListingManagerPublishStatus::forgetAmazonLiveCache($sku);
        $live = $api->inspectSellerCentralListing($sku);
        $this->line((string) json_encode($live, JSON_UNESCAPED_SLASHES));

        if (! ($live['checked'] ?? false)) {
            $this->error('Could not ask Amazon: '.($live['message'] ?? 'unknown'));

            return self::FAILURE;
        }
        if (($live['found'] ?? false) && ($live['buyable'] ?? null) === true && ! $this->option('force')) {
            $this->warn($sku.' is BUYABLE on Amazon. Nothing changed (use --force to reset anyway).');

            return self::SUCCESS;
        }

        \App\Support\Marketplace\AmazonIncompleteSkus::mark($sku);
        $this->info('Marked '.$sku.' as incomplete: the Amazon listing page no longer counts it as Listed.');

        $removed = 0;
        if (Schema::hasTable('amazon_listings_raw')) {
            $removed = AmazonListingRaw::query()->whereRaw('LOWER(TRIM(seller_sku)) = ?', [mb_strtolower($sku)])->delete();
        }
        $this->info('Removed '.$removed.' amazon_listings_raw row(s).');

        $drafts = 0;
        if (Schema::hasTable('listing_manager_channel_drafts')) {
            $rows = ListingManagerChannelDraft::query()
                ->whereRaw('UPPER(TRIM(seller_sku)) = ?', [strtoupper($sku)])
                ->where('status', 'listed')
                ->whereHas('channel', fn ($q) => $q->where('channel', 'like', 'amazon%'))
                ->get();
            foreach ($rows as $row) {
                $row->status = 'failed';
                $row->notes = trim((string) $row->notes."\nAmazon SKU exists but is not buyable (incomplete); reset from Active on ".now()->format('Y-m-d H:i').'. Fix the listing and publish again.');
                $row->save();
                $drafts++;
            }
        }
        $this->info('Reset '.$drafts.' Listing Manager draft(s) from Active to Failed.');
        ListingManagerPublishStatus::forgetAmazonLiveCache($sku);

        return self::SUCCESS;
    }
}
