<?php

namespace App\Services\Support;

use App\Jobs\RunChannelPushSpriceJob;
use App\Models\MacysPriceData;
use App\Models\MacyDataView;
use App\Models\Shopifyb2cDataView;
use App\Models\ShopifySku;
use App\Models\TemuDataView;
use App\Models\TemuMetric;
use App\Services\TemuShopifySalesService;
use App\Services\ChannelPromoPricingService;
use App\Services\DilRuleSpriceApplyService;
use App\Support\Marketplace\EbayListingEnded;
use App\Support\Marketplace\EbaySpricePush;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Page-less daily enqueue: listed SKUs whose S PRC ≠ live Price.
 * Never consult the analytics "Reload push" switch — that flag only
 * stops auto-push on page reload. This cron always runs.
 */
class ChannelPushSpriceDailyEnqueue
{
    /** No channel is queued by the bare `channel:push-sprice-daily` (all) run. */
    public const CHANNELS = [];

    /** Sprc Dil pages whose live push is not in the Dil channel list. */
    public const EXTRA_PUSH_CHANNELS = ['shopify_b2c', 'pls', 'macys', 'newtemuone', 'ebay1', 'ebay2', 'ebay3'];

    /**
     * @return list<string>
     */
    public static function channelsFromArg(string $arg): array
    {
        $arg = strtolower(trim($arg));
        if ($arg === '' || $arg === 'all') {
            return self::CHANNELS;
        }
        if ($arg === 'dil') {
            return DilRuleSpriceApplyService::PUSH_CHANNELS;
        }
        if (in_array($arg, self::CHANNELS, true)
            || in_array($arg, DilRuleSpriceApplyService::PUSH_CHANNELS, true)
            || in_array($arg, self::EXTRA_PUSH_CHANNELS, true)) {
            return [$arg];
        }

        return [];
    }

    public function __construct(
        private readonly ChannelPromoPricingService $promo
    ) {}

    /**
     * @return array{channel: string, queued: int, total: int, spawned: bool, message: string}
     */
    public function enqueueChannel(string $channel): array
    {
        $channel = strtolower(trim($channel));
        if (! ChannelPushSpriceRunner::livePushAllowed()) {
            return [
                'channel' => $channel,
                'queued' => 0,
                'total' => 0,
                'spawned' => false,
                'message' => 'Skipped — live S PRC push is disabled on local',
            ];
        }
        // Channels whose two S PRC switches are independent (eBay 1, Shopify B2C): both OFF = no rule applies a price, so the
        // automatic blue catch-up must not push an old saved S PRC.
        // The CVR Price Rule can still run on its own then: only the SKUs it priced (last run) are pushed.
        $cvrOnlySkus = null;
        if (! in_array($channel, ['ebay1', 'ebay2', 'ebay3', 'shopify_b2c'], true) && \App\Support\SpriceActiveRule::forChannel($channel) === 'none') {
            // Every other channel: both switches OFF means no rule prices S PRC, so nothing is pushed.
            return [
                'channel' => $channel,
                'queued' => 0,
                'total' => 0,
                'spawned' => false,
                'message' => 'Skipped — Sprc Dil and Std prc vs dil are both OFF',
            ];
        }
        $manualOnly = false;
        if (in_array($channel, ['ebay1', 'ebay2', 'ebay3', 'shopify_b2c'], true) && \App\Support\SpriceActiveRule::forChannel($channel) === 'none') {
            if (empty(\App\Support\EbayCvrPriceRule::config($channel)['enabled'])) {
                // eBay 2 / eBay 3: every rule is OFF, but a S PRC saved by hand on the page must still go live.
                // Only those SKUs are queued (see EbayManualSprice); an old rule-saved S PRC stays put.
                if (in_array($channel, ['ebay2', 'ebay3'], true)) {
                    $manualOnly = true;
                } else {
                    return [
                        'channel' => $channel,
                        'queued' => 0,
                        'total' => 0,
                        'spawned' => false,
                        'message' => 'Skipped — Sprc Dil, Std prc vs dil and CVR Price Rule are all OFF',
                    ];
                }
            } else {
                $cvrOnlySkus = array_flip(\App\Support\EbayCvrPriceRule::onlySkus($channel));
            }
        }
        $allowed = array_merge(self::CHANNELS, DilRuleSpriceApplyService::PUSH_CHANNELS, self::EXTRA_PUSH_CHANNELS);
        if (! in_array($channel, $allowed, true)) {
            return [
                'channel' => $channel,
                'queued' => 0,
                'total' => 0,
                'spawned' => false,
                'message' => 'Unsupported channel',
            ];
        }

        $tasks = $this->collect($channel, $manualOnly);
        if ($cvrOnlySkus !== null) {
            $tasks = array_values(array_filter($tasks, static fn (array $t): bool => isset($cvrOnlySkus[strtoupper(trim((string) ($t['sku'] ?? '')))])));
        }
        if ($tasks === []) {
            return [
                'channel' => $channel,
                'queued' => 0,
                'total' => 0,
                'spawned' => false,
                'message' => 'No S PRC ≠ Price listings',
            ];
        }

        $store = ChannelPushSpriceJobStore::for($channel);
        $result = $store->createOrAppend($tasks, 'daily');
        $state = $result['state'];
        $queued = count($tasks);

        $this->releaseUniqueLock($channel);
        $spawned = ChannelPushSpriceRunner::spawnWorker($channel);
        if (! $spawned) {
            try {
                RunChannelPushSpriceJob::dispatch($channel);
                $spawned = true;
            } catch (\Throwable $e) {
                Log::error('Daily S PRC queue dispatch failed', [
                    'channel' => $channel,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $store->update(function (array $s) use ($spawned, $queued) {
            $s['worker_spawned_at'] = now()->toDateTimeString();
            $s['last_message'] = $spawned
                ? ('Daily S PRC queue — '.$queued.' SKU(s), worker running…')
                : ('Daily S PRC queued '.$queued.' SKU(s) — waiting for worker');

            return $s;
        });

        $api = $store->toApiResponse($store->load());

        Log::info('Daily S PRC enqueue', [
            'channel' => $channel,
            'queued' => $queued,
            'total' => $api['total'] ?? ($state['total'] ?? 0),
            'spawned' => $spawned,
        ]);

        return [
            'channel' => $channel,
            'queued' => $queued,
            'total' => (int) ($api['total'] ?? 0),
            'spawned' => $spawned,
            'message' => 'Queued '.$queued.' SKU(s)',
        ];
    }

    /**
     * @return list<array{sku: string, price: float}>
     */
    public function collect(string $channel, bool $manualOnly = false): array
    {
        if (in_array($channel, DilRuleSpriceApplyService::CHANNELS, true)) {
            return DilRuleSpriceApplyService::for($channel)->collectPushTasks();
        }
        if ($channel === 'shopify_b2c') {
            return $this->collectSavedAgainstLive(Shopifyb2cDataView::class, ShopifySku::class, 'price', 'b2c_price');
        }
        if ($channel === 'pls') {
            // Blue triangles on /pls-pricing: INV > 0, listed, saved S PRC ≠ live PLS Price (same rows as the page).
            return app(\App\Services\PlsSprcDilAutoPushService::class)->collectPushTasks();
        }
        if ($channel === 'macys') {
            // Inactive / unlisted offers cannot take a price (the push refuses them). They carry a stale sheet price, so
            // they looked "unsaved" every cycle and failed every 30 minutes; queue only SKUs that can really be pushed.
            return array_values(array_filter(
                $this->collectSavedAgainstLive(MacyDataView::class, MacysPriceData::class, 'price'),
                static fn (array $task): bool => \App\Http\Controllers\MarketPlace\MacyController::pricePushBlockReason((string) $task['sku']) === null
            ));
        }
        if ($channel === 'newtemuone') {
            return $this->collectNewTemuonePushTasks();
        }
        if (EbaySpricePush::supports($channel)) {
            return $this->collectEbayPushTasks($channel, $manualOnly);
        }

        return [];
    }

    /**
     * eBay 1/2/3 blue triangle: INV > 0, live listing, saved S PRC ≠ live Price.
     * The listing is the same preferred (live) metric row the page and the push use.
     * $manualOnly (all rules OFF): only a S PRC saved by hand that has not gone live yet (EbayManualSprice).
     *
     * @return list<array{sku: string, price: float}>
     */
    private function collectEbayPushTasks(string $channel, bool $manualOnly = false): array
    {
        $viewClass = EbaySpricePush::viewClass($channel);
        $metricClass = EbaySpricePush::metricClass($channel);
        if (! $viewClass || ! $metricClass) {
            return [];
        }
        $out = [];
        $seen = [];
        $viewClass::query()
            ->orderBy('id')
            ->chunkById(400, function ($rows) use ($channel, $metricClass, $manualOnly, &$out, &$seen) {
                $saved = [];
                foreach ($rows as $row) {
                    $sku = strtoupper(trim((string) $row->sku));
                    if ($sku === '' || str_contains($sku, 'PARENT') || isset($seen[$sku])) {
                        continue;
                    }
                    $value = is_array($row->value) ? $row->value : (json_decode((string) ($row->value ?? ''), true) ?: []);
                    if ($manualOnly && ! \App\Support\EbayManualSprice::isPending(is_array($value) ? $value : [])) {
                        continue;
                    }
                    $sprice = $value['SPRICE'] ?? null;
                    if (! is_numeric($sprice) || ! ((float) $sprice > 0)) {
                        continue;
                    }
                    $seen[$sku] = true;
                    $saved[$sku] = round((float) $sprice, 2);
                }
                if ($saved === []) {
                    return;
                }
                $keys = array_keys($saved);
                $inv = [];
                foreach (ShopifySku::query()->whereIn(DB::raw('UPPER(TRIM(sku))'), $keys)->get(['sku', 'inv']) as $s) {
                    $inv[strtoupper(trim((string) $s->sku))] = (float) ($s->inv ?? 0);
                }
                $metrics = [];
                foreach ($metricClass::query()->whereIn(DB::raw('UPPER(TRIM(sku))'), $keys)->orderBy('id')->get() as $m) {
                    $metrics[strtoupper(trim((string) $m->sku))][] = $m;
                }
                foreach ($saved as $sku => $price) {
                    if (($inv[$sku] ?? 0) <= 0 || empty($metrics[$sku])) {
                        continue;
                    }
                    $metric = EbayListingEnded::preferLiveMetric($metrics[$sku]);
                    if (! $metric || trim((string) ($metric->item_id ?? '')) === ''
                        || EbayListingEnded::isEnded($metric->listing_status ?? null)
                        || EbayListingEnded::isNotListed($metric->listing_status ?? null)) {
                        continue;
                    }
                    $live = round((float) ($metric->ebay_price ?? 0), 2);
                    if (! ($live > 0) || abs($price - $live) < 0.005
                        || EbaySpricePush::inCooldown($channel, $sku, $price)) {
                        continue;
                    }
                    $out[] = ['sku' => $sku, 'price' => $price];
                }
            });

        return $out;
    }

    /**
     * @param  class-string  $viewClass
     * @param  list<string>  $skus
     * @return array<string, float>
     */
    private function savedSprices(string $viewClass, array $skus): array
    {
        $map = [];
        foreach ($viewClass::whereIn(DB::raw('UPPER(TRIM(sku))'), $skus)->get(['sku', 'value']) as $row) {
            $val = is_array($row->value)
                ? $row->value
                : (json_decode((string) ($row->value ?? ''), true) ?: []);
            $sprice = $val['SPRICE'] ?? null;
            if (is_numeric($sprice) && (float) $sprice > 0) {
                $map[strtoupper(trim((string) $row->sku))] = round((float) $sprice, 2);
            }
        }

        return $map;
    }

    /**
     * Saved SPRICE that differs from the live listing price.
     *
     * @param  class-string  $viewClass
     * @param  class-string  $liveClass
     * @return list<array{sku: string, price: float}>
     */
    private function collectSavedAgainstLive(string $viewClass, string $liveClass, string $priceColumn, ?string $fallbackColumn = null): array
    {
        $out = [];
        $seen = [];
        $liveClass::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->orderBy('id')
            ->chunkById(400, function ($rows) use ($viewClass, $priceColumn, $fallbackColumn, &$out, &$seen) {
                $skus = [];
                $liveBySku = [];
                foreach ($rows as $row) {
                    $sku = strtoupper(trim((string) $row->sku));
                    if ($sku === '' || str_contains($sku, 'PARENT') || isset($seen[$sku])) {
                        continue;
                    }
                    $live = round((float) ($row->{$priceColumn} ?? 0), 2);
                    if (! ($live > 0) && $fallbackColumn !== null) {
                        $live = round((float) ($row->{$fallbackColumn} ?? 0), 2);
                    }
                    if (! ($live > 0)) {
                        continue;
                    }
                    $seen[$sku] = true;
                    $skus[] = $sku;
                    $liveBySku[$sku] = $live;
                }
                if ($skus === []) {
                    return;
                }
                $saved = $this->savedSprices($viewClass, $skus);
                foreach ($skus as $sku) {
                    $price = $saved[$sku] ?? 0;
                    $live = $liveBySku[$sku] ?? 0;
                    if (! ($price > 0) || ! ($live > 0) || abs($price - $live) < 0.005) {
                        continue;
                    }
                    $out[] = ['sku' => $sku, 'price' => $price];
                }
            });

        return $out;
    }

    /**
     * Temu 1 analytics pushes S Promo Base Prc (saved by the page as NTO_S_PROMO_BASE).
     *
     * @return list<array{sku: string, price: float}>
     */
    private function collectNewTemuonePushTasks(): array
    {
        $out = [];
        TemuDataView::query()
            ->orderBy('id')
            ->chunkById(400, function ($rows) use (&$out) {
                $bases = [];
                foreach ($rows as $row) {
                    $sku = strtoupper(trim((string) $row->sku));
                    if ($sku === '' || str_contains($sku, 'PARENT')) {
                        continue;
                    }
                    $value = is_array($row->value) ? $row->value : [];
                    // S Promo Base Prc the page painted (the price the Push column sends). No fallback to the
                    // old S Base: that is a different price, so a SKU the page has not priced yet is skipped.
                    $base = is_numeric($value['NTO_S_PROMO_BASE'] ?? null) ? round((float) $value['NTO_S_PROMO_BASE'], 2) : 0.0;
                    $pushed = is_numeric($value['NTO_PUSHED_BASE'] ?? null) ? round((float) $value['NTO_PUSHED_BASE'], 2) : 0.0;
                    if ($base > 0
                        && ! ($pushed > 0 && abs($pushed - $base) < 0.015)
                        // The runner already skipped this exact price (negative SNROI / already live) or it failed
                        // recently: do not queue the same SKU at the same price every 10 minutes.
                        && ! \App\Services\Support\NewTemuoneSuggestedPriceStore::wasSkippedAtBase($value, $base)) {
                        // Already pushed at this S Promo Base Prc: Temu holds the change for review, so the live base
                        // lags; do not queue the same price again every run.
                        $bases[$sku] = $base;
                    }
                }
                if ($bases === []) {
                    return;
                }
                $liveBySku = [];
                foreach (TemuMetric::query()->whereIn(DB::raw('UPPER(TRIM(sku))'), array_keys($bases))->get(['sku', 'base_price']) as $metric) {
                    $key = strtoupper(trim((string) $metric->sku));
                    $live = round((float) ($metric->base_price ?? 0), 2);
                    if ($live > 0) {
                        $liveBySku[$key] = $live;
                    }
                }
                foreach ($bases as $sku => $base) {
                    $live = $liveBySku[$sku] ?? 0;
                    if (! ($live > 0) || abs($base - $live) < 0.015) {
                        continue;
                    }
                    $out[] = ['sku' => $sku, 'price' => $base];
                }
            });

        return $out;
    }

    private function releaseUniqueLock(string $channel): void
    {
        try {
            \Illuminate\Support\Facades\Cache::lock(
                'laravel_unique_job:'.RunChannelPushSpriceJob::class.':'.$channel.'-push-sprice'
            )->forceRelease();
        } catch (\Throwable) {
            // ignore
        }
    }
}
