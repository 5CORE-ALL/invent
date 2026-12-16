<?php

namespace App\Http\Controllers\MarketPlace\ListingMarketPlace;

use App\Models\ChannelMaster;
use App\Models\ListingManagerChannelDraft;
use App\Support\Marketplace\EbayListingEnded;
use App\Support\Marketplace\EbaySkuSales;
use App\Support\Marketplace\EbayStaleDrafts;
use App\Support\Marketplace\ListingChannelCounts;
use App\Support\Marketplace\ListingManagerEbayTradingPublisher;
use App\Support\Marketplace\ListingManagerPublishStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * eBay 2 / eBay 3 listing pages: the L30 / L90 / All sales columns, and Delete / Relist of a live listing.
 * (/listing-ebay has the same logic inside ListingEbayController.)
 *
 * The using controller supplies: ebayAccountKey() 'ebay2' | 'ebay3', ebayAccountNumber() 2 | 3 and
 * ebayAccountMetricClass() (Ebay2Metric | Ebay3Metric).
 */
trait ManagesEbayAccountListings
{
    abstract protected function ebayAccountKey(): string;

    abstract protected function ebayAccountNumber(): int;

    /** @return class-string<\Illuminate\Database\Eloquent\Model> */
    abstract protected function ebayAccountMetricClass(): string;

    /**
     * Adds ebay_l30 (the app's eBay L30), ebay_l90 and ebay_all_sales (from `ebay:sync-sku-sales`) to every row.
     * Nothing else on the rows is touched, and a failure here only leaves the columns blank.
     *
     * @param  iterable<int, mixed>  $rows
     */
    protected function attachEbaySales(iterable $rows): void
    {
        try {
            $model = $this->ebayAccountMetricClass();
            $metricL30 = [];
            $table = (new $model())->getTable();
            if (Schema::hasColumn($table, 'ebay_l30')) {
                $columns = ['sku', 'ebay_l30'];
                if (Schema::hasColumn($table, 'listing_status')) {
                    $columns[] = 'listing_status';
                }
                foreach ($model::query()->whereNotNull('sku')->get($columns) as $m) {
                    $key = EbaySkuSales::key((string) $m->sku);
                    $ended = EbayListingEnded::isEnded($m->listing_status ?? null);
                    // A live row wins over an ended one for the same SKU.
                    if (! isset($metricL30[$key]) || (! $ended && $metricL30[$key]['ended'])) {
                        $metricL30[$key] = ['l30' => (int) $m->ebay_l30, 'ended' => $ended];
                    }
                }
            }
            $sales = EbaySkuSales::map($this->ebayAccountNumber());
            foreach ($rows as $row) {
                $sku = (string) (is_array($row) ? ($row['sku'] ?? $row['SKU'] ?? '') : ($row->sku ?? $row->SKU ?? ''));
                $key = EbaySkuSales::key($sku);
                if ($key === '' || str_starts_with($key, 'PARENT ')) {
                    continue;
                }
                $l30 = $metricL30[$key]['l30'] ?? ($sales[$key]['l30'] ?? 0);
                $l90 = max($sales[$key]['l90'] ?? 0, $l30);
                $all = max($sales[$key]['all'] ?? 0, $l90);
                if (is_array($row)) {
                    $row['ebay_l30'] = $l30;
                    $row['ebay_l90'] = $l90;
                    $row['ebay_all_sales'] = $all;
                } else {
                    $row->ebay_l30 = $l30;
                    $row->ebay_l90 = $l90;
                    $row->ebay_all_sales = $all;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Listing '.$this->ebayAccountKey().': sales columns skipped', ['error' => $e->getMessage()]);
        }
    }

    private function ebayAccountChannelId(): ?int
    {
        $aliases = $this->ebayAccountKey() === 'ebay2' ? ['ebay2', 'ebaytwo'] : ['ebay3', 'ebaythree'];
        $match = ChannelMaster::query()
            ->whereNotNull('channel')
            ->get(['id', 'channel', 'status'])
            ->filter(fn ($c) => in_array(ListingChannelCounts::normalize((string) $c->channel), $aliases, true))
            ->sortBy(fn ($c) => strtolower(trim((string) $c->status)) === 'active' ? 0 : 1)
            ->first();

        return $match ? (int) $match->id : null;
    }

    private function ebayAccountDraft(int $channelId, string $sku): ?ListingManagerChannelDraft
    {
        $sku = preg_replace('/\s+/u', ' ', trim($sku)) ?? trim($sku);

        return ListingManagerChannelDraft::query()
            ->where('channel_id', $channelId)
            ->whereRaw('UPPER(TRIM(seller_sku)) = ?', [strtoupper($sku)])
            ->first();
    }

    /**
     * End this SKU's live listing on eBay (EndItem) and update our own records.
     * Ending a listing that has variations ends all of them, so every SKU of that listing is returned.
     *
     * @return array{success: bool, message: string, item_id?: string, skus?: list<string>}
     */
    private function endLiveEbayAccountListing(string $sku): array
    {
        $key = $this->ebayAccountKey();
        $status = ListingManagerPublishStatus::check($key, $sku);
        $itemId = trim((string) ($status['listing_id'] ?? ''));
        if (! ($status['listed'] ?? false) || $itemId === '') {
            return ['success' => false, 'message' => $sku.' has no live listing on eBay '.$this->ebayAccountNumber().'.'];
        }

        $ended = ListingManagerEbayTradingPublisher::endItem($key, $itemId, 'NotAvailable');
        $alreadyGone = ! $ended['success'] && (EbayListingEnded::looksEndedError($ended['message']) || stripos($ended['message'], 'has been closed') !== false);
        if (! $ended['success'] && ! $alreadyGone) {
            return ['success' => false, 'message' => 'eBay did not end the listing: '.$ended['message']];
        }

        $skus = [$sku];
        try {
            $model = $this->ebayAccountMetricClass();
            $table = (new $model())->getTable();
            $rows = $model::query()->where('item_id', $itemId)->get(['id', 'sku']);
            $skus = array_values(array_unique(array_merge($skus, $rows->pluck('sku')->filter()->map(fn ($s) => trim((string) $s))->all())));
            if (Schema::hasColumn($table, 'listing_status')) {
                $model::query()->where('item_id', $itemId)->update(['listing_status' => 'ENDED']);
            }
            EbayStaleDrafts::releaseForSkus($key, $skus, 'listing ended from Listing eBay '.$this->ebayAccountNumber());
        } catch (\Throwable $e) {
            Log::warning('Listing '.$key.': listing ended on eBay but local update failed', ['item_id' => $itemId, 'error' => $e->getMessage()]);
        }
        Log::info('Listing '.$key.': listing ended', ['sku' => $sku, 'item_id' => $itemId, 'skus' => $skus, 'user' => optional(auth()->user())->email]);

        return ['success' => true, 'message' => 'Listing '.$itemId.' was ended on eBay '.$this->ebayAccountNumber().'.', 'item_id' => $itemId, 'skus' => $skus];
    }

    /** POST .../delete-listing {sku} */
    public function deleteListing(Request $request)
    {
        @set_time_limit(120);
        $sku = trim((string) $request->input('sku', ''));
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required.'], 422);
        }
        $result = $this->endLiveEbayAccountListing($sku);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * POST .../relist {sku}: end the live listing on eBay first, then publish it again from the Listing Manager draft
     * (refreshed from the masters, like Publish on /listing-ebay).
     */
    public function relistListing(Request $request)
    {
        @set_time_limit(300);
        $sku = trim((string) $request->input('sku', ''));
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required.'], 422);
        }
        $channelId = $this->ebayAccountChannelId();
        if ($channelId === null) {
            // Checked before anything is ended: without the channel the new listing could not be published.
            return response()->json(['success' => false, 'message' => 'The eBay '.$this->ebayAccountNumber().' channel was not found in Channel Master, so it cannot be relisted. Nothing was changed.'], 422);
        }
        $ended = $this->endLiveEbayAccountListing($sku);
        if (! $ended['success']) {
            return response()->json($ended, 422);
        }

        $payload = [];
        $http = 500;
        try {
            $manager = app(\App\Http\Controllers\MarketPlace\ListingManagerController::class);
            $draft = $this->ebayAccountDraft($channelId, $sku);
            if (! $draft) {
                $manager->addToChannelDrafts(Request::create('/', 'POST', ['skus' => [$sku], 'channel_ids' => [$channelId]]));
                $draft = $this->ebayAccountDraft($channelId, $sku);
            } elseif ($draft->status !== 'listed') {
                foreach (['title', 'description', 'images', 'bullets', 'identifiers', 'pricing'] as $source) {
                    try {
                        $manager->loadDraftFromMaster(Request::create('/', 'POST', ['source' => $source]), (int) $draft->id);
                    } catch (\Throwable $e) {
                        Log::warning('Listing '.$this->ebayAccountKey().' relist: draft update skipped a source', ['sku' => $sku, 'source' => $source, 'error' => $e->getMessage()]);
                    }
                }
            } else {
                // Still marked listed (the release above found nothing to move): put it back to a draft.
                $draft->loadMissing('channel:id,channel');
                EbayStaleDrafts::reset($draft, (string) ($draft->channel->channel ?? 'eBay'), 'relist: the old listing was ended');
                $draft->refresh();
            }
            if (! $draft) {
                $payload = ['success' => false, 'message' => 'No draft could be created for '.$sku.'. There is no title, image or price data to build it from.'];
            } else {
                $response = $manager->publishDraft(Request::create('/', 'POST'), (int) $draft->id);
                $payload = (array) $response->getData(true);
                $http = $response->getStatusCode();
            }
        } catch (\Throwable $e) {
            Log::error('Listing '.$this->ebayAccountKey().' relist failed', ['sku' => $sku, 'error' => $e->getMessage()]);
            $payload = ['success' => false, 'message' => $e->getMessage()];
        }
        $published = ($payload['success'] ?? false) && $http < 400;
        $newId = trim((string) ($payload['listing_id'] ?? $payload['item_id'] ?? $payload['external_listing_id'] ?? ''));
        if ($newId === '' && $published) {
            $newId = (string) (ListingManagerPublishStatus::check($this->ebayAccountKey(), $sku)['listing_id'] ?? '');
        }

        return response()->json([
            'success' => $published,
            'ended' => true,
            'published' => $published,
            'item_id' => $published ? $newId : '',
            'old_item_id' => $ended['item_id'] ?? '',
            'skus' => $ended['skus'] ?? [$sku],
            'message' => $published
                ? 'Relisted: the old listing was ended and '.$sku.' was published again.'
                : 'The old listing was ended on eBay, but publishing it again failed: '.trim((string) ($payload['message'] ?? 'unknown error')).' Publish it again from Listing Manager.',
        ]);
    }
}
