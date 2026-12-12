<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Channels\ChannelMasterController;
use App\Http\Controllers\Controller;
use App\Jobs\RunChannelPushCpnJob;
use App\Jobs\RunChannelPushPrmtJob;
use App\Jobs\RunChannelPushSpriceJob;
use App\Models\AliexpressMetric;
use App\Models\FaireMetric;
use App\Models\AmazonDataView;
use App\Models\AmazonSkuDailyData;
use App\Models\MacyProduct;
use App\Models\MiraklDailyData;
use App\Models\ChannelTabulatorColumnSetting;
use App\Models\Ebay2SkuDailyData;
use App\Models\Ebay3Metric;
use App\Models\Ebay3SkuDailyData;
use App\Models\EbayDataView;
use App\Models\EbaySkuDailyData;
use App\Models\EbayMetric;
use App\Models\MarketplacePercentage;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Models\TikTokProduct;
use App\Models\TikTokProductTwo;
use App\Models\TiktokSkuDailyData;
use App\Services\ChannelPromoPricingService;
use App\Services\DilRuleSpriceApplyService;
use App\Services\Ebay1CouponService;
use App\Services\Ebay1PromotionService;
use App\Services\Support\ChannelPushCpnJobStore;
use App\Services\Support\ChannelPushPrmtJobStore;
use App\Services\Support\ChannelPushSpriceDailyEnqueue;
use App\Services\Support\ChannelPushSpriceJobStore;
use App\Services\Support\ChannelPushSpriceRunner;
use App\Services\Support\NewTemuoneSuggestedPriceStore;
use App\Support\AmazonDilGroiRule;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ChannelPromoPricingController extends Controller
{
    /** Channels that support background S PRC → live listing price queue. */
    private const PUSH_SPRICE_CHANNELS = [
        'shopify_b2c', 'shopify_b2b', 'reverb',
        'macys', 'macy', 'bestbuy', 'walmart', 'wayfair',
        'temu', 'temu2', 'temu3', 'newtemuone', 'newtemutwo', 'doba', 'doba_withoutship',
        'tiktok', 'tiktok2', 'topdawg', 'purchasing_power',
        'aliexpress', 'shein', 'newegg', 'faire', 'pls',
        'mercari_wship', 'mercari_woship', 'fb_marketplace',
        'vinted', 'instagram', 'depop', 'alibaba',
        'ebay1', 'ebay2', 'ebay3',
    ];

    /** Channels that support background Push PRMT % sale-event queue (chunked). */
    private const PUSH_PRMT_QUEUE_CHANNELS = ['ebay1', 'ebay2', 'ebay2op', 'ebay3'];

    /** Channels that support background Push CPN % coded-coupon queue (chunked). */
    private const PUSH_CPN_QUEUE_CHANNELS = ['ebay2', 'ebay2op', 'ebay3', 'temu'];

    /** One Dil vs PRMT table shared by every marketplace page. */
    public const DIL_PRMT_SHARED_STORE = 'dil_vs_prmt_shared';

    /** Each channel keeps its own Dil vs PRMT slabs here: dil_vs_prmt_ch_<channel>. Until a channel saves, it reads the shared store. */
    public const DIL_PRMT_CHANNEL_STORE_PREFIX = 'dil_vs_prmt_ch_';

    public static function dilPrmtStoreName(?string $channel): string
    {
        $c = preg_replace('/[^a-z0-9_]/', '', strtolower(trim((string) $channel)));

        return $c === '' ? self::DIL_PRMT_SHARED_STORE : self::DIL_PRMT_CHANNEL_STORE_PREFIX.$c;
    }

    /** The store a channel reads: its own once it has saved slabs, otherwise the old shared one. */
    public static function dilPrmtReadStore(?string $channel): string
    {
        $own = self::dilPrmtStoreName($channel);
        if ($own === self::DIL_PRMT_SHARED_STORE) {
            return $own;
        }
        $row = ChannelTabulatorColumnSetting::query()->where('channel_name', $own)->first();

        return is_array($row?->visibility) && $row->visibility !== [] ? $own : self::DIL_PRMT_SHARED_STORE;
    }

    private function dilPrmtChannelOk(string $channel): bool
    {
        return $channel === 'amazon' || $this->promo->isSupported($channel);
    }

    public function __construct(
        private readonly ChannelPromoPricingService $promo
    ) {}

    /**
     * Queue S PRC → live listing price (background). Survives page close.
     * shopify_b2c / reverb and the other non-eBay channels. Does not create sale or coupon.
     */
    public function queuePushSprice(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::PUSH_SPRICE_CHANNELS, true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel for S PRC queue'], 422);
        }

        if (! ChannelPushSpriceRunner::livePushAllowed()) {
            return response()->json([
                'success' => false,
                'message' => 'Live S PRC push is disabled on local (it was overwriting listings with stale prices). Set CHANNEL_PUSH_SPRICE_ALLOW_LOCAL=true in .env only if you intend to push.',
            ], 403);
        }

        $items = $request->input('items', []);
        if (! is_array($items) || $items === []) {
            return response()->json(['success' => false, 'message' => 'No items to push'], 400);
        }

        $tasks = [];
        $changedOnly = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $price = $item['price'] ?? $item['sprice'] ?? $item['sale'] ?? null;
            $task = [
                'sku' => $item['sku'] ?? null,
                'price' => $price,
            ];
            if ($channel === 'newtemuone') {
                // Recommended supplier prices are a separate, explicit base-only action.
                if (($item['source'] ?? '') === 'recommended_base') {
                    $task['source'] = 'recommended_base';
                } else {
                    if (! NewTemuoneSuggestedPriceStore::matchesSprice($item['sprice'] ?? null, $price)) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Temu 1 S Base does not match S PRC. Refresh before pushing. Nothing was queued.',
                        ], 422);
                    }
                    $task['sprice'] = round((float) $item['sprice'], 2);
                }
            }
            $tasks[] = $task;
            // Auto pushes (reload scan / after save) only send SKUs whose Price must change.
            // A manual Push Prc click does not set the flag and is always honoured.
            if (! empty($item['only_changed']) && is_numeric($price) && trim((string) ($item['sku'] ?? '')) !== '') {
                $changedOnly[strtoupper(trim((string) $item['sku']))] = round((float) $price, 2);
            }
        }

        if ($changedOnly !== []) {
            $already = array_flip(\App\Services\ChannelLivePriceSync::skusAlreadyLive($channel, $changedOnly));
            if ($already !== []) {
                $tasks = array_values(array_filter($tasks, function (array $t) use ($already, $changedOnly) {
                    $key = strtoupper(trim((string) ($t['sku'] ?? '')));

                    return ! (isset($already[$key]) && isset($changedOnly[$key]));
                }));
            }
        }

        // eBay: SKUs with no live listing (ended / not listed / no item id) can never be revised. Queueing them only made the
        // job fail the same SKUs on every reload, so they are left out here and reported instead.
        $notPushable = [];
        if (\App\Support\Marketplace\EbaySpricePush::supports($channel)) {
            [$tasks, $notPushable] = \App\Support\Marketplace\EbaySpricePush::splitPushable($channel, $tasks);
        }
        $skipNote = $notPushable === [] ? '' : ' '.count($notPushable).' SKU(s) skipped: no live eBay listing to revise ('.implode(', ', array_slice(array_keys($notPushable), 0, 5)).(count($notPushable) > 5 ? ', …' : '').').';

        $store = ChannelPushSpriceJobStore::for($channel);
        if ($tasks === []) {
            return response()->json(array_merge($store->toApiResponse($store->load()), [
                'success' => true,
                'mode' => 'none',
                'worker_spawned' => false,
                'skipped_not_listed' => array_keys($notPushable),
                'message' => $notPushable === [] ? 'Nothing to push — Price already equals S PRC.' : 'Nothing to push.'.$skipNote,
            ]));
        }

        $replacePending = $request->boolean('replace_pending')
            || $request->input('source') === 'catalog';
        $exclusive = $request->boolean('exclusive')
            || $request->input('source') === 'after_save';
        if ($replacePending) {
            $result = $store->replacePendingWith($tasks, (string) $request->input('source', 'catalog'));
        } elseif ($exclusive) {
            $result = $store->createOrAppendEdited($tasks);
        } else {
            $result = $store->createOrAppend($tasks, (string) $request->input('source', 'manual'));
        }
        $state = $result['state'];
        $mode = $result['mode'];
        if ((int) ($state['total'] ?? 0) === 0) {
            return response()->json(['success' => false, 'message' => 'No valid S PRC items (need SKU + price > 0)'], 400);
        }

        $this->releaseUniqueSpriceJobLock($channel);
        $spawned = ChannelPushSpriceRunner::spawnWorker($channel);
        if (! $spawned) {
            try {
                RunChannelPushSpriceJob::dispatch($channel);
                Log::warning('Channel S PRC sync spawn failed — fell back to queue dispatch', ['channel' => $channel]);
            } catch (\Throwable $e) {
                Log::error('Channel S PRC queue dispatch also failed', [
                    'channel' => $channel,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $store->update(function (array $s) use ($spawned, $mode) {
            $s['worker_spawned_at'] = now()->toDateTimeString();
            if ($mode === 'append') {
                $s['last_message'] = $spawned
                    ? ('Appended — S PRC worker continuing ('.$s['total'].' total)…')
                    : ('Appended — waiting for S PRC worker ('.$s['total'].' total)');
            } else {
                $s['last_message'] = $spawned
                    ? ('S PRC worker started — pushing '.$s['total'].' SKU(s)…')
                    : ('Queued — waiting for worker (run: php artisan channel:push-sprice-run '.$s['channel'].' --sync)');
            }

            return $s;
        });

        $api = $store->toApiResponse($store->load());

        return response()->json(array_merge($api, [
            'success' => true,
            'mode' => $mode,
            'worker_spawned' => $spawned,
            'skipped_not_listed' => array_keys($notPushable),
            'message' => ($mode === 'append'
                ? ('Added to running S PRC queue ('.$api['total'].' total). Page close is OK.')
                : ('S PRC push started in background ('.$api['total'].' SKU(s)). Page close is OK.')).$skipNote,
        ]));
    }

    /**
     * Per-channel switch: auto-push only the SKUs just edited (not the whole catalog).
     * Daily cron (channel:push-sprice-daily, amazon:sprc-dil-auto-push,
     * amazon:cvr-cpn-auto-push) is not gated by this.
     */
    public static function isPageReloadPushEnabled(string $channel): bool
    {
        $channel = strtolower(trim($channel));
        try {
            $row = ChannelTabulatorColumnSetting::query()
                ->where('channel_name', $channel.'_page_reload_push')
                ->first();
        } catch (\Throwable) {
            return ! in_array($channel, ['amazon', 'newtemutwo', 'newtemuone'], true);
        }
        $vis = is_array($row?->visibility) ? $row->visibility : null;
        if (! is_array($vis) || ! array_key_exists('enabled', $vis)) {
            return ! in_array($channel, ['amazon', 'newtemutwo', 'newtemuone'], true);
        }

        return filter_var($vis['enabled'], FILTER_VALIDATE_BOOLEAN);
    }

    private function allowsPageReloadPushChannel(string $channel): bool
    {
        return $channel === 'amazon'
            || $this->promo->isSupported($channel)
            || in_array($channel, self::PUSH_SPRICE_CHANNELS, true);
    }

    public function pageReloadPushSetting(string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! $this->allowsPageReloadPushChannel($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        return response()->json([
            'success' => true,
            'channel' => $channel,
            'enabled' => self::isPageReloadPushEnabled($channel),
        ]);
    }

    public function savePageReloadPushSetting(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! $this->allowsPageReloadPushChannel($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $enabled = filter_var($request->input('enabled'), FILTER_VALIDATE_BOOLEAN);
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => $channel.'_page_reload_push'],
            ['visibility' => ['enabled' => $enabled], 'column_order' => []]
        );

        return response()->json([
            'success' => true,
            'channel' => $channel,
            'enabled' => $enabled,
        ]);
    }

    public function spriceActiveRule(string $channel): JsonResponse
    {
        $channel = \App\Support\SpriceActiveRule::normalize($channel);
        if (! $this->allowsSpriceActiveRuleChannel($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        return response()->json([
            'success' => true,
            'channel' => $channel,
            'rule' => \App\Support\SpriceActiveRule::forChannel($channel),
            'dil' => \App\Support\SpriceActiveRule::state($channel)['dil'],
            'std' => \App\Support\SpriceActiveRule::state($channel)['std'],
        ]);
    }

    public function saveSpriceActiveRule(Request $request, string $channel): JsonResponse
    {
        $channel = \App\Support\SpriceActiveRule::normalize($channel);
        if (! $this->allowsSpriceActiveRuleChannel($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }
        if ($request->has('dil') && $request->has('std')) {
            // Every channel: Sprc Dil and Std prc vs dil are ON / OFF on their own (both may be OFF).
            $rule = \App\Support\SpriceActiveRule::saveState(
                $channel,
                $request->boolean('dil'),
                $request->boolean('std')
            );
        } else {
            $rule = \App\Support\SpriceActiveRule::save($channel, (string) $request->input('rule', 'std'));
        }
        // eBay 1/2/3: switching Std prc vs dil <-> Sprc Dil re-saves S PRC from the rule that is now ON.
        \App\Support\EbayRuleSpriceApply::dispatch($channel);
        // Shopify B2C: same, S PRC is re-saved from the rule that is now ON (not pushed).
        \App\Support\ShopifyB2cRuleSpriceApply::dispatch($channel);
        // Macys: same, S PRC is re-saved from the rule that is now ON right after this response (not pushed).
        if ($channel === 'macys' || $channel === 'macy') {
            \App\Support\MacysRuleSpriceApply::dispatchAfterResponse();
        }
        // Purchasing Power: same, S PRC is re-saved from the rule that is now ON right after this response (not pushed).
        \App\Support\PurchasingPowerRuleSpriceApply::dispatch($channel);
        // Wayfair: same, S PRC is re-saved from the rule that is now ON right after this response (not pushed or uploaded).
        \App\Support\WayfairRuleSpriceApply::dispatch($channel);
        // Reverb: same, S PRC is re-saved from the rule that is now ON right after this response (not pushed).
        \App\Support\ReverbRuleSpriceApply::dispatch($channel);
        // TopDawg: same, S PRC is re-saved from the rule that is now ON right after this response (not pushed).
        \App\Support\TopDawgRuleSpriceApply::dispatch($channel);
        // Alibaba: same, S PRC is re-saved from the rule that is now ON right after this response (not pushed).
        \App\Support\AlibabaRuleSpriceApply::dispatch($channel);
        // Doba: same, S PRC is re-saved from the rule that is now ON right after this response (save only, Doba has no auto push).
        \App\Support\DobaRuleSpriceApply::dispatch($channel);
        // AliExpress: same, S PRC is re-saved from the rule that is now ON right after this response (not pushed).
        \App\Support\AliexpressRuleSpriceApply::dispatch($channel);
        // Faire: same, S PRC is re-saved from the rule that is now ON right after this response (not pushed).
        \App\Support\FaireRuleSpriceApply::dispatch($channel);
        // PLS: same, S PRC is re-saved from the rule that is now ON right after this response (not pushed).
        \App\Support\PlsRuleSpriceApply::dispatch($channel);
        // Shein: same, S PRC is re-saved from the rule that is now ON right after this response (not pushed).
        \App\Support\SheinRuleSpriceApply::dispatch($channel);
        // Best Buy: same, S PRC is re-saved from the rule that is now ON right after this response (not pushed).
        \App\Support\BestBuyRuleSpriceApply::dispatch($channel);
        // TikTok / TikTok 2: same, S PRC is re-saved from the rule that is now ON right after this response (not pushed).
        \App\Support\TiktokRuleSpriceApply::dispatch($channel);

        return response()->json([
            'success' => true,
            'channel' => $channel,
            'rule' => $rule,
        ]);
    }

    /** True while a rule change is still re-saving S PRC on the server. The page polls this, then reloads its rows. */
    public function ruleApplyStatus(string $channel): JsonResponse
    {
        $channel = \App\Support\SpriceActiveRule::normalize($channel);
        if (\App\Support\AlibabaRuleSpriceApply::handles($channel)) {
            return response()->json([
                'success' => true,
                'channel' => $channel,
                'running' => \App\Support\AlibabaRuleSpriceApply::running(),
            ]);
        }
        if (! \App\Support\ShopifyB2cRuleSpriceApply::handles($channel)) {
            return response()->json(['success' => true, 'channel' => $channel, 'running' => false]);
        }

        return response()->json([
            'success' => true,
            'channel' => $channel,
            'running' => \App\Support\ShopifyB2cRuleSpriceApply::running(),
        ]);
    }

    private function allowsSpriceActiveRuleChannel(string $channel): bool
    {
        return $channel !== ''
            && ($this->normalizeRulesChannel($channel) !== null || $this->allowsPageReloadPushChannel($channel));
    }

    /** Per-page switch: skip Push Prc when SNROI at that price is below 0. */
    public static function ignoreNegativeSnroiPush(string $channel): bool
    {
        return \App\Support\NegativeSnroiPushGuard::enabled($channel);
    }

    public function ignoreNegSnroiSetting(string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! $this->allowsPageReloadPushChannel($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        return response()->json([
            'success' => true,
            'channel' => $channel,
            'enabled' => self::ignoreNegativeSnroiPush($channel),
        ]);
    }

    public function saveIgnoreNegSnroiSetting(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! $this->allowsPageReloadPushChannel($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $enabled = filter_var($request->input('enabled'), FILTER_VALIDATE_BOOLEAN);
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => $channel.'_ignore_neg_snroi'],
            ['visibility' => ['enabled' => $enabled], 'column_order' => []]
        );
        \App\Support\NegativeSnroiPushGuard::remember($channel, $enabled);

        return response()->json([
            'success' => true,
            'channel' => $channel,
            'enabled' => $enabled,
        ]);
    }

    public function pushSpriceJobStatus(string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::PUSH_SPRICE_CHANNELS, true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $store = ChannelPushSpriceJobStore::for($channel);
        $state = $store->load();

        if ($store->isActive($state) && $store->isStale($state, 180) && ! ChannelPushSpriceRunner::lockHeld($channel)) {
            if (! ChannelPushSpriceRunner::livePushAllowed()) {
                $store->forceStop('Blocked: local does not resume stale S PRC pushes.');
                $state = $store->load();

                return response()->json($store->toApiResponse($state));
            }
            $this->releaseUniqueSpriceJobLock($channel);
            $kicked = ChannelPushSpriceRunner::spawnWorker($channel);
            $store->update(function (array $s) use ($kicked) {
                $s['last_message'] = $kicked
                    ? 'S PRC worker re-started after stall — continuing…'
                    : 'S PRC push stalled — could not start worker. Cancel and retry, or run: php artisan channel:push-sprice-run --sync';
                $s['worker_spawned_at'] = now()->toDateTimeString();

                return $s;
            });
            $state = $store->load();
        }

        $payload = $store->toApiResponse($state);
        // The blue-SKU scan command was removed, so nothing is ever scanning.
        $payload['scanning'] = false;

        return response()->json($payload);
    }

    public function cancelPushSprice(string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::PUSH_SPRICE_CHANNELS, true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $store = ChannelPushSpriceJobStore::for($channel);
        $job = $store->forceStop('Cancelled by user.');
        $this->releaseUniqueSpriceJobLock($channel);

        return response()->json(array_merge($store->toApiResponse($job), [
            'success' => true,
            'message' => 'S PRC push cancelled.',
        ]));
    }

    /**
     * After a successful S PRC push, pull live listing Price for only those SKUs.
     */
    public function pullPushedPrices(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::PUSH_SPRICE_CHANNELS, true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $skus = $request->input('skus', []);
        if (! is_array($skus) || $skus === []) {
            return response()->json(['success' => false, 'message' => 'skus required'], 422);
        }

        $expected = $request->input('expected', []);
        if (! is_array($expected)) {
            $expected = [];
        }

        $results = app(\App\Services\ChannelPushedPricePullService::class)->pullSkus($channel, $skus, $expected);
        $ok = 0;
        $skipped = 0;
        foreach ($results as $row) {
            if (! empty($row['success'])) {
                $ok++;
            } elseif (! empty($row['skipped'])) {
                $skipped++;
            }
        }

        return response()->json([
            'success' => $ok > 0 || $skipped === count($results),
            'channel' => $channel,
            'ok_count' => $ok,
            'skip_count' => $skipped,
            'fail_count' => count($results) - $ok - $skipped,
            'results' => $results,
        ]);
    }

    /**
     * End every active eBay markdown sale event for the channel.
     */
    public function endAllSales(string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, ['ebay1', 'ebay2', 'ebay2op', 'ebay3'], true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $res = Ebay1PromotionService::for($channel)->endAllSales();
        Log::info('Channel end-all sales', ['channel' => $channel] + $res);

        return response()->json(array_merge($res, [
            'message' => 'Sales ended: '.((int) ($res['ended'] ?? 0))
                .' · failed '.((int) ($res['failed'] ?? 0))
                .' · already ended '.((int) ($res['skipped'] ?? 0)),
        ]), ! empty($res['success']) ? 200 : 400);
    }

    /**
     * Pause/end every active eBay coded coupon for the channel.
     */
    public function endAllCoupons(string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, ['ebay1', 'ebay2', 'ebay2op', 'ebay3'], true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $res = Ebay1CouponService::for($channel)->endAllCoupons();
        Log::info('Channel end-all coupons', ['channel' => $channel] + $res);

        return response()->json(array_merge($res, [
            'message' => 'Coupons ended: '.((int) ($res['ended'] ?? 0))
                .' · failed '.((int) ($res['failed'] ?? 0))
                .' · already ended '.((int) ($res['skipped'] ?? 0)),
        ]), ! empty($res['success']) ? 200 : 400);
    }

    /**
     * S PRC = Std × (1 − T Promo/100). T Promo = PRMT% + CPN%. Skips INV = 0.
     */
    public function applySpriceFromTPromo(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if ($channel !== 'ebay1') {
            return response()->json(['success' => false, 'message' => 'Sprice vs T promo apply is wired for ebay1'], 422);
        }

        $only = [];
        $onlySkus = $request->input('skus', []);
        if (is_array($onlySkus)) {
            foreach ($onlySkus as $sku) {
                $sku = strtoupper(trim((string) $sku));
                if ($sku !== '') {
                    $only[$sku] = true;
                }
            }
        }

        $skus = [];
        EbayMetric::query()
            ->whereNotNull('item_id')
            ->where('item_id', '!=', '')
            ->orderBy('sku')
            ->pluck('sku')
            ->each(function ($raw) use (&$skus, $only) {
                $sku = strtoupper(trim((string) $raw));
                if ($sku === '' || isset($skus[$sku])) {
                    return;
                }
                if ($only !== [] && ! isset($only[$sku])) {
                    return;
                }
                $skus[$sku] = $sku;
            });
        $skus = array_values($skus);
        if ($skus === []) {
            return response()->json([
                'success' => true,
                'ok' => 0,
                'fail' => 0,
                'skipped' => 0,
                'skipped_inv' => 0,
                'message' => 'No listed eBay1 SKUs to fill',
            ]);
        }

        $stdBySku = [];
        $invBySku = [];
        $lpBySku = [];
        foreach (array_chunk($skus, 400) as $chunk) {
            $in = 'UPPER(TRIM(sku)) in ('.implode(',', array_fill(0, count($chunk), '?')).')';
            AmazonDataView::query()
                ->whereRaw($in, $chunk)
                ->get(['sku', 'value'])
                ->each(function ($row) use (&$stdBySku) {
                    $val = is_array($row->value) ? $row->value : [];
                    $std = $val['STANDARD_PRICE'] ?? null;
                    if (is_numeric($std) && (float) $std > 0) {
                        $stdBySku[strtoupper(trim((string) $row->sku))] = round((float) $std, 2);
                    }
                });
            ShopifySku::query()
                ->whereRaw($in, $chunk)
                ->get(['sku', 'inv'])
                ->each(function ($row) use (&$invBySku) {
                    $invBySku[strtoupper(trim((string) $row->sku))] = (int) ($row->inv ?? 0);
                });
            ProductMaster::query()
                ->whereRaw($in, $chunk)
                ->get(['sku', 'Values'])
                ->each(function ($pm) use (&$lpBySku) {
                    $values = is_array($pm->Values)
                        ? $pm->Values
                        : (is_string($pm->Values) ? (json_decode($pm->Values, true) ?: []) : []);
                    $lp = 0.0;
                    foreach ($values as $k => $v) {
                        if (strtolower((string) $k) === 'lp') {
                            $lp = (float) $v;
                            break;
                        }
                    }
                    if ($lp <= 0 && isset($pm->lp)) {
                        $lp = (float) $pm->lp;
                    }
                    $ship = isset($values['ship'])
                        ? (float) $values['ship']
                        : (isset($pm->ship) ? (float) $pm->ship : 0.0);
                    $lpBySku[strtoupper(trim((string) $pm->sku))] = ['lp' => $lp, 'ship' => $ship];
                });
        }

        $promoMap = $this->promo->mapForSkus('ebay1', $skus);
        $percentage = MarketplacePercentage::takeHomeDecimal('Ebay');
        try {
            $adPercent = (float) app(ChannelMasterController::class)->getEbayMasterAdsPercent();
        } catch (\Throwable $e) {
            $adPercent = 0.0;
        }
        $adDecimal = $adPercent / 100;

        $ok = 0;
        $fail = 0;
        $skipped = 0;
        $skippedInv = 0;
        foreach ($skus as $sku) {
            if (($invBySku[$sku] ?? 0) <= 0) {
                $skippedInv++;

                continue;
            }
            $std = $stdBySku[$sku] ?? 0;
            if (! ($std > 0)) {
                $skipped++;

                continue;
            }
            $promo = $promoMap[$sku] ?? [];
            $prmt = is_numeric($promo['prmt_pct'] ?? null)
                ? (float) $promo['prmt_pct']
                : (float) ($promo['_prmt_pct_applied'] ?? 0);
            $cpn = is_numeric($promo['cpn_pct'] ?? null)
                ? (float) $promo['cpn_pct']
                : (float) ($promo['_cpn_pct_applied'] ?? 0);
            $t = min(99.99, max(0, $prmt + $cpn));
            $sprice = $t > 0 ? round($std * (1 - $t / 100), 2) : $std;
            if ($sprice < 0.01) {
                $fail++;

                continue;
            }

            $lp = (float) (($lpBySku[$sku]['lp'] ?? 0));
            $ship = (float) (($lpBySku[$sku]['ship'] ?? 0));
            $sgpft = $sprice > 0 ? round((($sprice * $percentage - $ship - $lp) / $sprice) * 100, 2) : 0;
            $spft = round($sgpft - $adPercent, 2);
            $sgroi = round($lp > 0 ? (($sprice * $percentage - $lp - $ship) / $lp) * 100 : 0, 2);
            $sroi = round(
                $lp > 0 ? ((($sprice * $percentage - $ship - $lp) - ($sprice * $adDecimal)) / $lp) * 100 : 0,
                2
            );

            try {
                DB::transaction(function () use ($sku, $sprice, $spft, $sroi, $sgroi, $sgpft) {
                    $dv = EbayDataView::whereRaw('LOWER(TRIM(sku)) = ?', [strtolower($sku)])
                        ->lockForUpdate()
                        ->first();
                    if (! $dv) {
                        $dv = new EbayDataView();
                        $dv->sku = $sku;
                    }
                    $existing = is_array($dv->value)
                        ? $dv->value
                        : (json_decode((string) $dv->value, true) ?: []);
                    $dv->value = array_merge($existing, [
                        'SPRICE' => $sprice,
                        'SPFT' => $spft,
                        'SROI' => $sroi,
                        'SGROI' => $sgroi,
                        'SGPFT' => $sgpft,
                    ]);
                    $dv->save();
                });
                $ok++;
            } catch (\Throwable $e) {
                $fail++;
                Log::warning('Sprice vs T promo save failed', [
                    'sku' => $sku,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return response()->json([
            'success' => $fail === 0,
            'ok' => $ok,
            'fail' => $fail,
            'skipped' => $skipped,
            'skipped_inv' => $skippedInv,
            'message' => 'S PRC = Std − T Promo: '.$ok.' filled'
                .($fail ? (', '.$fail.' failed') : '')
                .($skippedInv ? (', '.$skippedInv.' skipped INV=0') : '')
                .($skipped ? (', '.$skipped.' skipped (no Std)') : ''),
        ]);
    }

    /**
     * Queue Push PRMT % jobs in chunks (background markdown sale events).
     */
    public function queuePushPrmt(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::PUSH_PRMT_QUEUE_CHANNELS, true) || ! $this->promo->isSupported($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel for Push PRMT% queue'], 422);
        }

        $items = $request->input('items', []);
        if (! is_array($items) || $items === []) {
            return response()->json(['success' => false, 'message' => 'No items to push'], 400);
        }

        $tasks = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $tasks[] = [
                'sku' => $item['sku'] ?? null,
                'prmt' => $item['prmt'] ?? $item['prmt_pct'] ?? $item['percent'] ?? 0,
            ];
        }

        $store = ChannelPushPrmtJobStore::for($channel);
        $result = $store->createOrAppend($tasks);
        $state = $result['state'];
        $mode = $result['mode'];
        if ((int) ($state['total'] ?? 0) === 0) {
            return response()->json(['success' => false, 'message' => 'No valid Push PRMT% items (need SKU)'], 400);
        }

        $this->releaseUniquePrmtJobLock($channel);
        $spawned = $this->spawnPushPrmtWorker($channel);
        if (! $spawned) {
            try {
                RunChannelPushPrmtJob::dispatch($channel);
            } catch (\Throwable $e) {
                Log::error('Channel Push PRMT% queue dispatch failed', [
                    'channel' => $channel,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $store->update(function (array $s) use ($spawned, $mode) {
            $s['worker_spawned_at'] = now()->toDateTimeString();
            $s['last_message'] = $mode === 'append'
                ? ($spawned
                    ? ('Appended — worker continuing ('.$s['total'].' total)…')
                    : ('Appended — waiting for worker ('.$s['total'].' total)'))
                : ($spawned
                    ? ('Worker started — pushing PRMT% for '.$s['total'].' SKU(s) in chunks of 10…')
                    : ('Queued — waiting for worker (run: php artisan channel:push-prmt-run '.$s['channel'].' --sync)'));

            return $s;
        });

        $api = $store->toApiResponse($store->load());

        return response()->json(array_merge($api, [
            'success' => true,
            'mode' => $mode,
            'worker_spawned' => $spawned,
            'chunk_size' => 10,
            'message' => $mode === 'append'
                ? ('Added to running Push PRMT% queue ('.$api['total'].' total).')
                : ('Push PRMT% started in background ('.$api['total'].' SKU(s), chunks of 10).'),
        ]));
    }

    public function pushPrmtJobStatus(string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::PUSH_PRMT_QUEUE_CHANNELS, true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $store = ChannelPushPrmtJobStore::for($channel);
        $state = $store->load();

        if ($store->isActive($state) && $store->isStale($state, 180) && ! $this->prmtRunnerLockHeld($channel)) {
            $this->releaseUniquePrmtJobLock($channel);
            $kicked = $this->spawnPushPrmtWorker($channel);
            $store->update(function (array $s) use ($kicked) {
                $s['last_message'] = $kicked
                    ? 'Worker re-started after stall — continuing Push PRMT%…'
                    : 'Push PRMT% stalled — could not start worker.';
                $s['worker_spawned_at'] = now()->toDateTimeString();

                return $s;
            });
            $state = $store->load();
        }

        return response()->json($store->toApiResponse($state));
    }

    public function cancelPushPrmt(string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::PUSH_PRMT_QUEUE_CHANNELS, true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $store = ChannelPushPrmtJobStore::for($channel);
        $job = $store->forceStop('Cancelled by user.');
        $this->releaseUniquePrmtJobLock($channel);

        return response()->json(array_merge($store->toApiResponse($job), [
            'success' => true,
            'message' => 'Push PRMT% cancelled.',
        ]));
    }

    /**
     * Queue Push CPN % jobs in chunks (background public coded coupons).
     */
    public function queuePushCpn(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::PUSH_CPN_QUEUE_CHANNELS, true) || ! $this->promo->isSupported($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel for Push CPN% queue'], 422);
        }

        $items = $request->input('items', []);
        if (! is_array($items) || $items === []) {
            return response()->json(['success' => false, 'message' => 'No items to push'], 400);
        }

        $tasks = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $tasks[] = [
                'sku' => $item['sku'] ?? null,
                'cpn' => $item['cpn'] ?? $item['cpn_pct'] ?? $item['percent'] ?? 0,
            ];
        }

        $store = ChannelPushCpnJobStore::for($channel);
        $result = $store->createOrAppend($tasks);
        $state = $result['state'];
        $mode = $result['mode'];
        if ((int) ($state['total'] ?? 0) === 0) {
            return response()->json(['success' => false, 'message' => 'No valid Push CPN% items (need SKU)'], 400);
        }

        $this->releaseUniqueCpnJobLock($channel);
        $spawned = $this->spawnPushCpnWorker($channel);
        if (! $spawned) {
            try {
                RunChannelPushCpnJob::dispatch($channel);
            } catch (\Throwable $e) {
                Log::error('Channel Push CPN% queue dispatch failed', [
                    'channel' => $channel,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $store->update(function (array $s) use ($spawned, $mode) {
            $s['worker_spawned_at'] = now()->toDateTimeString();
            $s['last_message'] = $mode === 'append'
                ? ($spawned
                    ? ('Appended — worker continuing ('.$s['total'].' total)…')
                    : ('Appended — waiting for worker ('.$s['total'].' total)'))
                : ($spawned
                    ? ('Worker started — pushing CPN% for '.$s['total'].' SKU(s) in chunks of 10…')
                    : ('Queued — waiting for worker (run: php artisan channel:push-cpn-run '.$s['channel'].' --sync)'));

            return $s;
        });

        $api = $store->toApiResponse($store->load());

        return response()->json(array_merge($api, [
            'success' => true,
            'mode' => $mode,
            'worker_spawned' => $spawned,
            'chunk_size' => 10,
            'message' => $mode === 'append'
                ? ('Added to running Push CPN% queue ('.$api['total'].' total).')
                : ('Push CPN% started in background ('.$api['total'].' SKU(s), chunks of 10).'),
        ]));
    }

    public function pushCpnJobStatus(string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::PUSH_CPN_QUEUE_CHANNELS, true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $store = ChannelPushCpnJobStore::for($channel);
        $state = $store->load();

        if ($store->isActive($state) && $store->isStale($state, 180) && ! $this->cpnRunnerLockHeld($channel)) {
            $this->releaseUniqueCpnJobLock($channel);
            $kicked = $this->spawnPushCpnWorker($channel);
            $store->update(function (array $s) use ($kicked) {
                $s['last_message'] = $kicked
                    ? 'Worker re-started after stall — continuing Push CPN%…'
                    : 'Push CPN% stalled — could not start worker.';
                $s['worker_spawned_at'] = now()->toDateTimeString();

                return $s;
            });
            $state = $store->load();
        }

        return response()->json($store->toApiResponse($state));
    }

    public function cancelPushCpn(string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::PUSH_CPN_QUEUE_CHANNELS, true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $store = ChannelPushCpnJobStore::for($channel);
        $job = $store->forceStop('Cancelled by user.');
        $this->releaseUniqueCpnJobLock($channel);

        return response()->json(array_merge($store->toApiResponse($job), [
            'success' => true,
            'message' => 'Push CPN% cancelled.',
        ]));
    }

    private function spawnPushCpnWorker(string $channel): bool
    {
        try {
            if ($this->cpnRunnerLockHeld($channel)) {
                return true;
            }
            $php = PHP_BINARY ?: 'php';
            if (stripos($php, 'fpm') !== false || stripos($php, 'cgi') !== false) {
                $cli = trim((string) shell_exec('command -v php 2>/dev/null'));
                if ($cli !== '') {
                    $php = $cli;
                }
            }
            $artisan = base_path('artisan');
            $log = storage_path('logs/'.$channel.'-push-cpn.log');
            if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
                pclose(popen('start /B '.escapeshellarg($php).' '.escapeshellarg($artisan).' channel:push-cpn-run '.escapeshellarg($channel).' --sync', 'r'));

                return true;
            }
            $cmd = 'nohup '.escapeshellarg($php).' '.escapeshellarg($artisan)
                .' channel:push-cpn-run '.escapeshellarg($channel)
                .' --sync >> '.escapeshellarg($log).' 2>&1 &';
            exec($cmd);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Channel Push CPN% worker spawn failed', [
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function cpnRunnerLockHeld(string $channel): bool
    {
        $lockPath = storage_path('app/'.$channel.'-push-cpn/runner.lock');
        if (! is_file($lockPath)) {
            return false;
        }
        $h = @fopen($lockPath, 'c+');
        if (! $h) {
            return false;
        }
        $got = flock($h, LOCK_EX | LOCK_NB);
        if ($got) {
            flock($h, LOCK_UN);
        }
        fclose($h);

        return ! $got;
    }

    private function releaseUniqueCpnJobLock(string $channel): void
    {
        try {
            \Illuminate\Support\Facades\Cache::lock(
                'laravel_unique_job:'.RunChannelPushCpnJob::class.':'.$channel.'-push-cpn'
            )->forceRelease();
        } catch (\Throwable) {
            // ignore
        }
    }

    private function spawnPushPrmtWorker(string $channel): bool
    {
        try {
            if ($this->prmtRunnerLockHeld($channel)) {
                return true;
            }
            $php = PHP_BINARY ?: 'php';
            if (stripos($php, 'fpm') !== false || stripos($php, 'cgi') !== false) {
                $cli = trim((string) shell_exec('command -v php 2>/dev/null'));
                if ($cli !== '') {
                    $php = $cli;
                }
            }
            $artisan = base_path('artisan');
            $log = storage_path('logs/'.$channel.'-push-prmt.log');
            if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
                pclose(popen('start /B '.escapeshellarg($php).' '.escapeshellarg($artisan).' channel:push-prmt-run '.escapeshellarg($channel).' --sync', 'r'));

                return true;
            }
            $cmd = 'nohup '.escapeshellarg($php).' '.escapeshellarg($artisan)
                .' channel:push-prmt-run '.escapeshellarg($channel)
                .' --sync >> '.escapeshellarg($log).' 2>&1 &';
            // pclose(popen) returns immediately; exec() can wait for the worker on macOS/XAMPP.
            pclose(popen($cmd, 'r'));

            return true;
        } catch (\Throwable $e) {
            Log::warning('Channel Push PRMT% worker spawn failed', [
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function prmtRunnerLockHeld(string $channel): bool
    {
        $lockPath = storage_path('app/'.$channel.'-push-prmt/runner.lock');
        if (! is_file($lockPath)) {
            return false;
        }
        $h = @fopen($lockPath, 'c+');
        if (! $h) {
            return false;
        }
        $got = flock($h, LOCK_EX | LOCK_NB);
        if ($got) {
            flock($h, LOCK_UN);
        }
        fclose($h);

        return ! $got;
    }

    private function releaseUniquePrmtJobLock(string $channel): void
    {
        try {
            \Illuminate\Support\Facades\Cache::lock(
                'laravel_unique_job:'.RunChannelPushPrmtJob::class.':'.$channel.'-push-prmt'
            )->forceRelease();
        } catch (\Throwable) {
            // ignore
        }
    }

    private function spawnPushSpriceWorker(string $channel): bool
    {
        try {
            if ($this->spriceRunnerLockHeld($channel)) {
                return true;
            }
            $php = PHP_BINARY ?: 'php';
            if (stripos($php, 'fpm') !== false || stripos($php, 'cgi') !== false) {
                $cli = trim((string) shell_exec('command -v php 2>/dev/null'));
                if ($cli !== '') {
                    $php = $cli;
                }
            }
            $artisan = base_path('artisan');
            $log = storage_path('logs/'.$channel.'-push-sprice.log');
            if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
                pclose(popen('start /B '.escapeshellarg($php).' '.escapeshellarg($artisan).' channel:push-sprice-run '.escapeshellarg($channel).' --sync', 'r'));

                return true;
            }
            $cmd = 'nohup '.escapeshellarg($php).' '.escapeshellarg($artisan)
                .' channel:push-sprice-run '.escapeshellarg($channel)
                .' --sync >> '.escapeshellarg($log).' 2>&1 &';
            // pclose(popen) returns immediately; exec() can wait for the worker on macOS/XAMPP.
            pclose(popen($cmd, 'r'));

            return true;
        } catch (\Throwable $e) {
            Log::warning('Channel S PRC worker spawn failed', [
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function spriceRunnerLockHeld(string $channel): bool
    {
        $lockPath = storage_path('app/'.$channel.'-push-sprice/runner.lock');
        if (! is_file($lockPath)) {
            return false;
        }
        $h = @fopen($lockPath, 'c+');
        if (! $h) {
            return false;
        }
        $got = flock($h, LOCK_EX | LOCK_NB);
        if ($got) {
            flock($h, LOCK_UN);
        }
        fclose($h);

        return ! $got;
    }

    private function releaseUniqueSpriceJobLock(string $channel): void
    {
        try {
            \Illuminate\Support\Facades\Cache::lock(
                'laravel_unique_job:'.RunChannelPushSpriceJob::class.':'.$channel.'-push-sprice'
            )->forceRelease();
        } catch (\Throwable) {
            // ignore
        }
    }

    public function save(Request $request): JsonResponse
    {
        $channel = strtolower(trim((string) $request->input('channel', '')));
        $sku = trim((string) $request->input('sku', ''));

        if ($channel === '' || ! $this->promo->isSupported($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU required'], 422);
        }

        $fields = [];
        foreach (['prmt_pct', 'zero_sold_prmt', 'cpn_pct', 'dsc_pct', 'dsc', 'appr', 'push_prc_status', 'push_prc_value', 'push_std_prc_status', 'push_std_prc_value', 'push_std_prc_pushed_at'] as $key) {
            if ($request->exists($key)) {
                $fields[$key] = $request->input($key);
            }
        }
        if ($request->boolean('record_push_prc')) {
            $fields['push_prc_status'] = 'pushed';
            if ($request->exists('push_prc_value')) {
                $fields['push_prc_value'] = $request->input('push_prc_value');
            }
            $fields['push_prc_pushed_at'] = now();
        }
        if ($request->boolean('record_push_std_prc')) {
            $fields['push_std_prc_status'] = 'pushed';
            if ($request->exists('push_std_prc_value')) {
                $fields['push_std_prc_value'] = $request->input('push_std_prc_value');
            }
            $fields['push_std_prc_pushed_at'] = now();
        }

        if ($fields === []) {
            return response()->json(['success' => false, 'message' => 'No fields to save'], 422);
        }

        try {
            // Writes Amazon-format keys into the channel's *_data_view.value
            // (e.g. ebay1 → ebay_data_view: PEF_PRMT_PCT, PEF_CPN_PCT, PUSH_PRC_*)
            $saved = $this->promo->upsert($channel, $sku, $fields);
            $prmt = $this->nullablePct($saved['prmt_pct'] ?? null);
            $zeroSold = $this->nullablePct($saved['zero_sold_prmt'] ?? null);
            $cpn = $this->nullablePct($saved['cpn_pct'] ?? null);

            return response()->json([
                'success' => true,
                'message' => 'Promo pricing saved',
                'channel' => $channel,
                'sku' => $sku,
                'prmt_pct' => $prmt,
                'zero_sold_prmt' => $zeroSold,
                'cpn_pct' => $cpn,
                'dsc' => $this->nullablePct($saved['dsc'] ?? null),
                'appr' => (bool) ($saved['appr'] ?? false),
                'PUSH_PRC_STATUS' => $saved['PUSH_PRC_STATUS'] ?? null,
                'PUSH_PRC_VALUE' => isset($saved['PUSH_PRC_VALUE']) && is_numeric($saved['PUSH_PRC_VALUE'])
                    ? round((float) $saved['PUSH_PRC_VALUE'], 2)
                    : null,
                'PUSH_STD_PRC_STATUS' => $saved['PUSH_STD_PRC_STATUS'] ?? null,
                'PUSH_STD_PRC_VALUE' => isset($saved['PUSH_STD_PRC_VALUE']) && is_numeric($saved['PUSH_STD_PRC_VALUE'])
                    ? round((float) $saved['PUSH_STD_PRC_VALUE'], 2)
                    : null,
                '_prmt_pct_applied' => is_numeric($prmt) ? (float) $prmt : 0,
                '_zero_sold_prmt_applied' => is_numeric($zeroSold) ? (float) $zeroSold : 0,
                '_cpn_pct_applied' => is_numeric($cpn) ? (float) $cpn : 0,
                '_dsc_applied' => is_numeric($saved['dsc'] ?? null) ? (float) $saved['dsc'] : 0,
            ]);
        } catch (\Throwable $e) {
            Log::error('ChannelPromoPricing save failed', [
                'channel' => $channel,
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => 'Save failed'], 500);
        }
    }

    public function dilPrmtRules(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! $this->dilPrmtChannelOk($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $response = $this->loadRules(
            self::dilPrmtReadStore($channel),
            self::sharedDilPrmtDefaults(),
            'prmt'
        );

        // Append user-added custom rows ("Add more row").
        $payload = $response->getData(true);
        $ranges = self::sharedDilPrmtBuiltinRangesFromStore($channel);
        $payload['rules'] = array_map(
            static fn ($r) => self::withBuiltinDilPrmtRange($r, $ranges),
            $payload['rules'] ?? []
        );
        $custom = self::sharedDilPrmtCustomRulesFromStore($channel);
        if ($custom !== []) {
            $payload['rules'] = array_merge($payload['rules'], $custom);
            $payload['is_default'] = false;
        }
        $payload['shared'] = false;
        $payload['channel'] = $channel;
        $payload['own'] = self::dilPrmtReadStore($channel) !== self::DIL_PRMT_SHARED_STORE;

        return response()->json($payload);
    }

    public function saveDilPrmtRules(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! $this->dilPrmtChannelOk($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $incoming = $request->input('rules');
        if (! is_array($incoming)) {
            return response()->json(['success' => false, 'message' => 'rules array required'], 422);
        }

        $store = self::dilPrmtStoreName($channel);
        $rules = $this->persistRules(
            $store,
            self::sharedDilPrmtDefaults(),
            $incoming,
            'prmt'
        );

        // Built-in rows keep their (possibly edited) Dil% range.
        $ranges = self::sanitizeSharedDilPrmtBuiltinRanges($incoming);
        $rules = array_map(static fn ($r) => self::withBuiltinDilPrmtRange($r, $ranges), $rules);

        // Custom rows (min/max/prmt) are replaced by whatever the client sends.
        $custom = self::sanitizeSharedDilPrmtCustomRules($incoming);
        if ($custom !== []) {
            $rules = array_merge($rules, $custom);
        }
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => $store],
            ['visibility' => $rules, 'column_order' => array_column($rules, 'key')]
        );

        $response = ['success' => true, 'channel' => $channel, 'shared' => false, 'rules' => $rules];

        // Temu: saving the slab % starts the Lightning Deal enrollment of the eligible SKUs by itself (background job):
        // PRMT% saved on every SKU, earlier enrollments re-checked, then eligible goods enrolled in the not-started deals.
        if (\App\Services\TemuLightningSlabService::isSupported($channel)) {
            try {
                \App\Support\BackgroundArtisan::start(
                    'temu:dil-prmt-apply '.escapeshellarg($channel).' --lightning',
                    $channel.'-lightning-slab.log'
                );
                $response['lightning'] = 'Lightning Deal enrollment started in the background for the eligible '.$channel.' SKUs.';
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Temu Lightning auto-start failed: '.$e->getMessage());
                $response['lightning_error'] = 'Slabs saved, but the Lightning Deal job could not start: '.$e->getMessage();
            }
        }

        return response()->json($response);
    }

    public function dilBumpRules(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! $this->promo->isSupported($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        return $this->loadRules(
            $channel === 'reverb' ? $channel.'_sold_vs_bump' : $channel.'_dil_vs_bump',
            $this->defaultDilBumpRules($channel),
            'bump'
        );
    }

    public function saveDilBumpRules(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! $this->promo->isSupported($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $incoming = $request->input('rules');
        if (! is_array($incoming)) {
            return response()->json(['success' => false, 'message' => 'rules array required'], 422);
        }

        $rules = $this->persistRules(
            $channel === 'reverb' ? $channel.'_sold_vs_bump' : $channel.'_dil_vs_bump',
            $this->defaultDilBumpRules($channel),
            $incoming,
            'bump'
        );

        return response()->json(['success' => true, 'channel' => $channel, 'rules' => $rules]);
    }

    public function zeroSoldPrcRules(Request $request, string $channel): JsonResponse
    {
        $channel = $this->normalizeRulesChannel($channel);
        if ($channel === null) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $resp = $this->loadRules(
            $channel.'_zero_sold_prc',
            self::sharedZeroSoldPrcDefaults(),
            'groi'
        );
        if (! self::channelUsesZeroSoldMinRoi($channel)) {
            return $resp;
        }
        $data = $resp->getData(true);
        $data['min_roi'] = $this->loadZeroSoldMinRoi($channel);

        return response()->json($data);
    }

    public function saveZeroSoldPrcRules(Request $request, string $channel): JsonResponse
    {
        $channel = $this->normalizeRulesChannel($channel);
        if ($channel === null) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $incoming = $request->input('rules');
        if (! is_array($incoming)) {
            return response()->json(['success' => false, 'message' => 'rules array required'], 422);
        }

        $rules = $this->persistRules(
            $channel.'_zero_sold_prc',
            self::sharedZeroSoldPrcDefaults(),
            $incoming,
            'groi'
        );

        $minRoi = null;
        if (self::channelUsesZeroSoldMinRoi($channel)) {
            $minRoi = $this->persistZeroSoldMinRoi($channel, $request->input('min_roi'));
        }

        $payload = ['success' => true, 'channel' => $channel, 'rules' => $rules];
        if ($minRoi !== null) {
            $payload['min_roi'] = $minRoi;
        }

        return response()->json($payload);
    }

    public function dilSgroiRules(Request $request, string $channel): JsonResponse
    {
        $channel = $this->normalizeRulesChannel($channel);
        if ($channel === null) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        return $this->loadRules(
            $channel.'_dil_vs_sgroi',
            self::sharedDilSgroiDefaults(),
            'sgroi'
        );
    }

    public function saveDilSgroiRules(Request $request, string $channel): JsonResponse
    {
        $channel = $this->normalizeRulesChannel($channel);
        if ($channel === null) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $incoming = $request->input('rules');
        if (! is_array($incoming)) {
            return response()->json(['success' => false, 'message' => 'rules array required'], 422);
        }

        $rules = $this->persistRules(
            $channel.'_dil_vs_sgroi',
            self::sharedDilSgroiDefaults(),
            $incoming,
            'sgroi'
        );

        return response()->json(['success' => true, 'channel' => $channel, 'rules' => $rules]);
    }

    /**
     * Std prc vs dil slabs — same defaults as /amazon-tabulator-view.
     */
    /**
     * Shipping Master weight slabs plus each child SKU's slab key.
     * Shared by every channel analytics Ship modal.
     */
    public function shipSlabs(string $channel): JsonResponse
    {
        $channel = $this->normalizeRulesChannel($channel);
        if ($channel === null) {
            return response()->json(['success' => false, 'message' => 'Unknown channel.'], 404);
        }

        $payload = Cache::remember('channel_ship_slab_map_v1', 600, function () {
            $service = app(\App\Services\ShippingSlabRateService::class);
            $bySku = [];
            foreach (ProductMaster::query()->get(['sku', 'Values']) as $product) {
                $sku = strtoupper(trim((string) $product->sku));
                if ($sku === '' || str_contains($sku, 'PARENT')) {
                    continue;
                }
                $values = is_array($product->Values)
                    ? $product->Values
                    : (is_string($product->Values) ? json_decode($product->Values, true) : []);
                $bySku[$sku] = $service->slabKeyFromValues(is_array($values) ? $values : []);
            }

            return [
                'slabs' => $service->slabDefinitions(),
                'by_sku' => $bySku,
            ];
        });

        return response()->json([
            'success' => true,
            'slabs' => $payload['slabs'] ?? [],
            'by_sku' => $payload['by_sku'] ?? [],
        ]);
    }

    public function stdPrcVsDilRules(Request $request, string $channel): JsonResponse
    {
        $channel = $this->normalizeRulesChannel($channel);
        if ($channel === null) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }
        $defaults = $this->defaultStdPrcVsDil();
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', $channel.'_std_prc_vs_dil')
            ->first();
        $saved = is_array($row?->visibility) ? $row->visibility : null;
        if (! is_array($saved) || $saved === []) {
            return response()->json([
                'success' => true,
                'is_default' => true,
                'dil' => $defaults['dil'],
                'age' => $defaults['age'],
                'cvr' => $defaults['cvr'],
                'reviews' => $defaults['reviews'],
                'review_max' => $defaults['review_max'],
                'buss' => $defaults['buss'],
                'pricing' => $defaults['pricing'],
                'lmp' => $defaults['lmp'],
                'moq_m' => $defaults['moq_m'],
                'roi' => $defaults['roi'],
                'snroi_cap' => [],
                'zero_sold_disc' => $defaults['zero_sold_disc'],
            ]);
        }

        return response()->json([
            'success' => true,
            'is_default' => false,
            'dil' => $this->normalizeStdPrcRanges($saved['dil'] ?? null, $defaults['dil']),
            'age' => $this->normalizeStdPrcRanges($saved['age'] ?? null, $defaults['age']),
            'cvr' => $this->normalizeStdPrcCvr($saved['cvr'] ?? null),
            'reviews' => $this->normalizeStdPrcRanges($saved['reviews'] ?? null, $defaults['reviews']),
            'review_max' => $this->normalizeStdPrcReviewMax($saved['review_max'] ?? null),
            'buss' => $this->normalizeStdPrcRanges($saved['buss'] ?? null, $defaults['buss']),
            'pricing' => $this->normalizeStdPrcRanges($saved['pricing'] ?? null, $defaults['pricing']),
            'lmp' => $this->normalizeStdPrcRanges($saved['lmp'] ?? null, $defaults['lmp']),
            'moq_m' => $this->normalizeStdPrcRanges($saved['moq_m'] ?? null, $defaults['moq_m']),
            'roi' => $this->normalizeStdPrcRoiRules($saved['roi'] ?? null, $defaults['roi']),
            'snroi_cap' => $this->normalizeStdPrcSnroiCap($saved['snroi_cap'] ?? null),
            'zero_sold_disc' => $this->normalizeZeroSoldDisc($saved['zero_sold_disc'] ?? null),
        ]);
    }

    public function saveStdPrcVsDilRules(Request $request, string $channel): JsonResponse
    {
        // Save and Apply: keep going (rules + server-side S PRC refresh) even if the page is closed mid-request.
        ignore_user_abort(true);
        @set_time_limit(0);
        $channel = $this->normalizeRulesChannel($channel);
        if ($channel === null) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }
        $defaults = $this->defaultStdPrcVsDil();
        // An old page that does not send snroi_cap must not wipe the caps already saved.
        // The page sends snroi_cap_sent (like Amazon) so that deleting every slab still clears them.
        $existing = ChannelTabulatorColumnSetting::query()->where('channel_name', $channel.'_std_prc_vs_dil')->first();
        $existingVis = is_array($existing?->visibility) ? $existing->visibility : [];
        $snroiCapIn = ($request->has('snroi_cap') || $request->boolean('snroi_cap_sent'))
            ? $request->input('snroi_cap')
            : ($existingVis['snroi_cap'] ?? null);
        $payload = [
            'dil' => $this->normalizeStdPrcRanges($request->input('dil'), $defaults['dil']),
            'age' => $this->normalizeStdPrcRanges($request->input('age'), $defaults['age']),
            'cvr' => $this->normalizeStdPrcCvr($request->input('cvr')),
            'reviews' => $this->normalizeStdPrcRanges($request->input('reviews'), $defaults['reviews']),
            'review_max' => $this->normalizeStdPrcReviewMax($request->input('review_max')),
            'buss' => $this->normalizeStdPrcRanges($request->input('buss'), $defaults['buss']),
            'pricing' => $this->normalizeStdPrcRanges($request->input('pricing'), $defaults['pricing']),
            'lmp' => $this->normalizeStdPrcRanges($request->input('lmp'), $defaults['lmp']),
            'moq_m' => $this->normalizeStdPrcRanges($request->input('moq_m'), $defaults['moq_m']),
            'roi' => $this->normalizeStdPrcRoiRules($request->input('roi'), $defaults['roi']),
            'snroi_cap' => $this->normalizeStdPrcSnroiCap($snroiCapIn),
            'zero_sold_disc' => $this->normalizeZeroSoldDisc($request->input('zero_sold_disc')),
        ];
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => $channel.'_std_prc_vs_dil'],
            ['visibility' => $payload, 'column_order' => ['dil', 'age', 'cvr', 'reviews', 'buss', 'pricing', 'lmp', 'moq_m', 'roi', 'zero_sold', 'snroi_cap']]
        );

        // S PRC on these channels is saved by the server job, not by the page. Re-save it now (no push) so the
        // page shows the new rules at once instead of the old S PRC until the next scheduled run.
        $spriceRefreshed = $this->refreshServerOwnedSprice($channel);

        // Macys: the page writes S PRC from the browser, and the background job re-saves it from the new rules at
        // once (SNROI Cap included), so the saved S PRC follows the rules even when the page is closed.
        if ($channel === 'macys' || $channel === 'macy') {
            \App\Support\MacysRuleSpriceApply::dispatchAfterResponse();
        }

        return response()->json(array_merge(['success' => true, 'sprice_refreshed' => $spriceRefreshed], $payload));
    }

    /**
     * Recalculate and save S PRC for a server-owned channel right after its Std prc vs dil rules were saved.
     * Nothing is pushed. Returns true when every row was recalculated.
     */
    private function refreshServerOwnedSprice(string $channel): bool
    {
        $services = [
            'bestbuy' => \App\Services\BestBuySprcDilAutoPushService::class,
            'purchasing_power' => \App\Services\PurchasingPowerSprcDilAutoPushService::class,
            'faire' => \App\Services\FaireSprcDilAutoPushService::class,
            'topdawg' => \App\Services\TopDawgSprcDilAutoPushService::class,
            'pls' => \App\Services\PlsSprcDilAutoPushService::class,
            'alibaba' => \App\Services\AlibabaSprcDilAutoPushService::class,
            'shein' => \App\Services\SheinSprcDilAutoPushService::class,
            'aliexpress' => \App\Services\AliexpressSprcDilAutoPushService::class,
            'newtemutwo' => \App\Services\NewTemutwoSprcDilAutoPushService::class,
            'reverb' => \App\Services\ReverbSprcDilAutoPushService::class,
            'shopify_b2c' => \App\Services\ShopifyB2cSprcDilAutoPushService::class,
        ];
        try {
            if (in_array($channel, \App\Support\EbayRuleSprice::CHANNELS, true)) {
                // eBay 1/2/3: re-save every S PRC from the new rules now (no push).
                return \App\Support\EbayRuleSpriceApply::runNow($channel);
            }
            if ($channel === 'tiktok' || $channel === 'tiktok2') {
                $service = \App\Services\TiktokSprcDilAutoPushService::forChannel($channel);
            } elseif (isset($services[$channel])) {
                $service = app($services[$channel]);
            } else {
                return false;
            }
            @set_time_limit(0);
            @ini_set('memory_limit', '1G');
            \App\Support\StdPrcVsDilPricer::flush();
            $names = array_map(fn ($p) => $p->getName(), (new \ReflectionMethod($service, 'run'))->getParameters());
            // Only the options this channel's run() has. Shopify B2C's run() only saves S PRC (its push is queued
            // by the blue catch-up), so it takes neither.
            $args = [];
            foreach (['skipPush' => true, 'sleepMs' => 0] as $opt => $val) {
                if (in_array($opt, $names, true)) {
                    $args[$opt] = $val;
                }
            }
            // Rules were just saved: every SKU must get its new S PRC. A push cooldown (recently pushed or
            // recently errored) would leave the old, uncapped S PRC on the page.
            foreach (['cooldownMinutes', 'errorCooldownMinutes'] as $cd) {
                if (in_array($cd, $names, true)) {
                    $args[$cd] = 0;
                }
            }
            if (in_array('blueCatchUp', $names, true)) {
                // Save whenever the saved S PRC (or Amz flag) differs from the rules, no cooldown skips.
                $args['blueCatchUp'] = true;
            }
            // The scheduled run may hold the lock for a moment. Wait for it instead of skipping the refresh.
            $deadline = microtime(true) + 90;
            do {
                $summary = $service->run(...$args);
                $errors = (array) ($summary['stats']['errors'] ?? []);
                $locked = in_array('lock: already running', $errors, true);
                if ($locked) {
                    sleep(2);
                }
            } while ($locked && microtime(true) < $deadline);

            return empty($errors);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('['.$channel.'] S PRC refresh after rules save failed: '.$e->getMessage());

            return false;
        }
    }

    public function stdPrcVsDilHistory(Request $request, string $channel): JsonResponse
    {
        $channel = $this->normalizeRulesChannel($channel);
        if ($channel === null) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }
        $days = (int) $request->input('days', 30);
        if ($days < 7) {
            $days = 7;
        }
        if ($days > 90) {
            $days = 90;
        }
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', $channel.'_std_prc_vs_dil_hist')
            ->first();
        $hist = is_array($row?->visibility) ? $row->visibility : [];
        $end = Carbon::now('America/Los_Angeles')->startOfDay();
        $start = $end->copy()->subDays($days - 1);
        $out = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $key = $d->toDateString();
            $counts = is_array($hist[$key] ?? null) ? $hist[$key] : [];
            $out[] = array_merge(['date' => $key, 'label' => $d->format('m-d')], $counts);
        }

        return response()->json(['success' => true, 'days' => $days, 'data' => $out]);
    }

    public function saveStdPrcVsDilHistory(Request $request, string $channel): JsonResponse
    {
        $channel = $this->normalizeRulesChannel($channel);
        if ($channel === null) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }
        $incoming = $request->input('counts');
        if (! is_array($incoming)) {
            return response()->json(['success' => false, 'message' => 'counts required'], 422);
        }
        $counts = [];
        foreach ($incoming as $key => $value) {
            $key = (string) $key;
            if (! preg_match('/^[a-z][a-z0-9]*:[a-z0-9_-]{1,24}$/', $key) || ! is_numeric($value)) {
                continue;
            }
            $counts[$key] = round((float) $value, 2);
            if (count($counts) >= 200) {
                break;
            }
        }
        $today = Carbon::now('America/Los_Angeles')->toDateString();
        $cutoff = Carbon::now('America/Los_Angeles')->subDays(89)->toDateString();
        $row = ChannelTabulatorColumnSetting::query()->firstOrNew([
            'channel_name' => $channel.'_std_prc_vs_dil_hist',
        ]);
        $hist = is_array($row->visibility) ? $row->visibility : [];
        $hist[$today] = $counts;
        foreach (array_keys($hist) as $date) {
            if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < $cutoff) {
                unset($hist[$date]);
            }
        }
        ksort($hist);
        $row->visibility = $hist;
        $row->column_order = ['history'];
        $row->save();

        return response()->json(['success' => true, 'date' => $today]);
    }

    /**
     * @return array{dil: list<array{min:float,max:float,disc:float}>, age: list<array{min:float,max:float,disc:float}>, cvr: array<string, float>, reviews: list<array{min:float,max:float,disc:float}>, review_max: int, buss: list<array{min:float,max:float,disc:float}>, roi: list<array{min:float,max:float,disc:float}>, zero_sold_disc: float}
     */
    private function defaultStdPrcVsDil(): array
    {
        return [
            'dil' => [
                ['min' => 0, 'max' => 0, 'disc' => 0],
                ['min' => 0.1, 'max' => 10, 'disc' => 0],
                ['min' => 10, 'max' => 25, 'disc' => 0],
                ['min' => 25, 'max' => 50, 'disc' => 0],
                ['min' => 50, 'max' => 100, 'disc' => 0],
                ['min' => 100, 'max' => 9999, 'disc' => 0],
            ],
            'age' => [
                ['min' => 0, 'max' => 30, 'disc' => 0],
                ['min' => 31, 'max' => 60, 'disc' => 0],
                ['min' => 61, 'max' => 90, 'disc' => 0],
                ['min' => 91, 'max' => 180, 'disc' => 0],
                ['min' => 181, 'max' => 365, 'disc' => 0],
                ['min' => 366, 'max' => 9999, 'disc' => 0],
            ],
            'cvr' => [
                'down2_lt' => 4,
                'down2_disc' => 0,
                'down_lt' => 7,
                'down_disc' => 0,
                'up_gt' => 10,
                'up_disc' => 0,
                'up2_gt' => 15,
                'up2_disc' => 0,
                'flat_disc' => 0,
            ],
            'reviews' => [
                ['min' => 1, 'max' => 2, 'disc' => 4],
                ['min' => 2, 'max' => 3, 'disc' => 4],
            ],
            'review_max' => 4,
            'buss' => [
                ['min' => 0, 'max' => 15, 'disc' => 0],
                ['min' => 15, 'max' => 50, 'disc' => 0],
                ['min' => 50, 'max' => 9999, 'disc' => 0],
            ],
            'pricing' => [
                ['min' => 0, 'max' => 15, 'disc' => 0],
                ['min' => 15, 'max' => 50, 'disc' => 0],
                ['min' => 50, 'max' => 9999, 'disc' => 0],
            ],
            'lmp' => [
                ['min' => 0, 'max' => 0, 'disc' => 0],
                ['min' => 0.1, 'max' => 10, 'disc' => 0],
                ['min' => 10, 'max' => 25, 'disc' => 0],
                ['min' => 25, 'max' => 50, 'disc' => 0],
                ['min' => 50, 'max' => 100, 'disc' => 0],
                ['min' => 100, 'max' => 9999, 'disc' => 0],
            ],
            'moq_m' => [
                ['min' => 0, 'max' => 0, 'disc' => 0],
                ['min' => 0.1, 'max' => 25, 'disc' => 0],
                ['min' => 25, 'max' => 50, 'disc' => 0],
                ['min' => 50, 'max' => 100, 'disc' => 0],
                ['min' => 100, 'max' => 200, 'disc' => 0],
                ['min' => 200, 'max' => 9999, 'disc' => 0],
            ],
            'roi' => [
                ['min' => -9999, 'max' => 0, 'dil_min' => 0, 'dil_max' => 9999, 'disc' => 0],
                ['min' => 0, 'max' => 50, 'dil_min' => 0, 'dil_max' => 9999, 'disc' => 0],
                ['min' => 50, 'max' => 75, 'dil_min' => 0, 'dil_max' => 9999, 'disc' => 0],
                ['min' => 75, 'max' => 125, 'dil_min' => 0, 'dil_max' => 9999, 'disc' => 0],
                ['min' => 125, 'max' => 9999, 'dil_min' => 0, 'dil_max' => 9999, 'disc' => 0],
            ],
            'zero_sold_disc' => 0,
        ];
    }

    private function normalizeZeroSoldDisc(mixed $incoming): float
    {
        if (! is_numeric($incoming)) {
            return 0.0;
        }

        return round(min(100, max(-100, (float) $incoming)), 2);
    }

    /**
     * ROI slabs: GROI% From / To, plus the Dil% From / To the slab applies to (default: any Dil).
     *
     * @param  mixed  $incoming
     * @param  list<array<string,float>>  $fallback
     * @return list<array{min:float,max:float,dil_min:float,dil_max:float,disc:float}>
     */
    /**
     * SNROI Cap: one row per Dil % slab with a Target SNROI %. A blank / non-numeric cap means no cap for that slab.
     *
     * @param  mixed  $incoming
     * @return list<array{min:float,max:float,cap:float|null}>
     */
    private function normalizeStdPrcSnroiCap($incoming): array
    {
        return \App\Support\StdPrcVsDilPricer::normalizeSnroiCapRules($incoming);
    }

    private function normalizeStdPrcRoiRules($incoming, array $fallback): array
    {
        if (! is_array($incoming)) {
            return $fallback;
        }
        $rules = [];
        foreach ($incoming as $item) {
            if (! is_array($item) || ! is_numeric($item['min'] ?? null) || ! is_numeric($item['max'] ?? null)) {
                continue;
            }
            $min = (float) $item['min'];
            $max = (float) $item['max'];
            if ($max < $min) {
                [$min, $max] = [$max, $min];
            }
            $dilMin = is_numeric($item['dil_min'] ?? null) ? (float) $item['dil_min'] : 0.0;
            $dilMax = is_numeric($item['dil_max'] ?? null) ? (float) $item['dil_max'] : 9999.0;
            if ($dilMax < $dilMin) {
                [$dilMin, $dilMax] = [$dilMax, $dilMin];
            }
            $disc = is_numeric($item['disc'] ?? null) ? (float) $item['disc'] : 0;
            $rules[] = [
                'min' => round($min, 2),
                'max' => round($max, 2),
                'dil_min' => round($dilMin, 2),
                'dil_max' => round($dilMax, 2),
                'disc' => round(min(100, max(-100, $disc)), 2),
            ];
        }

        return $rules !== [] ? $rules : $fallback;
    }

    /**
     * @param  mixed  $incoming
     * @param  list<array{min:float,max:float,disc:float}>  $fallback
     * @return list<array{min:float,max:float,disc:float}>
     */
    private function normalizeStdPrcRanges($incoming, array $fallback): array
    {
        if (! is_array($incoming)) {
            return $fallback;
        }
        $rules = [];
        foreach ($incoming as $item) {
            if (! is_array($item) || ! is_numeric($item['min'] ?? null) || ! is_numeric($item['max'] ?? null)) {
                continue;
            }
            $min = (float) $item['min'];
            $max = (float) $item['max'];
            if ($max < $min) {
                [$min, $max] = [$max, $min];
            }
            $disc = is_numeric($item['disc'] ?? null) ? (float) $item['disc'] : 0;
            $rules[] = [
                'min' => round($min, 2),
                'max' => round($max, 2),
                'disc' => round(min(100, max(-100, $disc)), 2),
            ];
        }

        return $rules !== [] ? $rules : $fallback;
    }

    /**
     * @param  mixed  $incoming
     * @return array<string, float>
     */
    private function normalizeStdPrcCvr($incoming): array
    {
        $out = $this->defaultStdPrcVsDil()['cvr'];
        if (! is_array($incoming)) {
            return $out;
        }
        $hadDown2 = is_numeric($incoming['down2_disc'] ?? null);
        $hadUp2 = is_numeric($incoming['up2_disc'] ?? null);
        foreach (['down2_lt', 'down_lt', 'up_gt', 'up2_gt'] as $key) {
            if (is_numeric($incoming[$key] ?? null) && (float) $incoming[$key] >= 0) {
                $out[$key] = round((float) $incoming[$key], 2);
            }
        }
        foreach (['down2_disc', 'down_disc', 'up_disc', 'up2_disc', 'flat_disc'] as $key) {
            if (! is_numeric($incoming[$key] ?? null)) {
                continue;
            }
            $out[$key] = round(min(100, max(-100, (float) $incoming[$key])), 2);
        }
        if (! $hadDown2) {
            $out['down2_disc'] = $out['down_disc'];
        }
        if (! $hadUp2) {
            $out['up2_disc'] = $out['up_disc'];
        }

        return $out;
    }

    /**
     * @param  mixed  $incoming
     */
    private function normalizeStdPrcReviewMax($incoming): int
    {
        $n = is_numeric($incoming) ? (int) $incoming : 4;
        if ($n < 1) {
            $n = 4;
        }
        if ($n > 999) {
            $n = 999;
        }

        return $n;
    }

    /**
     * Dil slabs → target %. Every Sprc Dil page uses Target NROI
     * (stored groi/nroi). Ads%=0 keeps the same dollar as GROI.
     */
    public function dilGroiRules(Request $request, string $channel): JsonResponse
    {
        $channel = $this->normalizeRulesChannel($channel);
        if ($channel === null) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }


        if ($channel === 'newtemutwo') {
            DilRuleSpriceApplyService::copyDilGroiStoreIfMissing('newtemutwo', 'temu');
        }

        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', $channel.'_dil_vs_groi')
            ->first();
        $saved = is_array($row?->visibility) ? $row->visibility : null;
        $unpacked = AmazonDilGroiRule::unpackStored(is_array($saved) ? $saved : null);
        $targetMetric = $this->dilTargetMetric($channel);
        if ($unpacked['rules'] === []) {
            return response()->json([
                'success' => true,
                'is_default' => true,
                'target_metric' => $targetMetric,
                'rules' => AmazonDilGroiRule::defaultsForChannel($channel),
                'cvr_adj' => $unpacked['cvr_adj'],
                'clearance_nroi' => $unpacked['clearance_nroi'],
                'clearance_adj' => $unpacked['clearance_adj'],
                'lmp_cap' => $unpacked['lmp_cap'],
                'diff_adj' => $unpacked['diff_adj'],
                'age_adj' => $unpacked['age_adj'],
                'rev_reduce' => $unpacked['rev_reduce'],
                'rule_on' => $unpacked['rule_on'],
                'rule_seq' => $unpacked['rule_seq'],
                'custom_rules' => $unpacked['custom_rules'],
            ]);
        }

        return response()->json([
            'success' => true,
            'is_default' => false,
            'target_metric' => $targetMetric,
            'rules' => AmazonDilGroiRule::usesZeroToZero($channel)
                ? AmazonDilGroiRule::ensureZeroToZero($unpacked['rules'])
                : $unpacked['rules'],
            'cvr_adj' => $unpacked['cvr_adj'],
            'clearance_nroi' => $unpacked['clearance_nroi'],
            'clearance_adj' => $unpacked['clearance_adj'],
            'lmp_cap' => $unpacked['lmp_cap'],
            'diff_adj' => $unpacked['diff_adj'],
            'age_adj' => $unpacked['age_adj'],
            'rev_reduce' => $unpacked['rev_reduce'],
            'rule_on' => $unpacked['rule_on'],
            'rule_seq' => $unpacked['rule_seq'],
            'custom_rules' => $unpacked['custom_rules'],
        ]);
    }

    /**
     * Save Only: this page's Dil rules, nothing else. No other page's row is read or written.
     */
    public function saveDilGroiRules(Request $request, string $channel): JsonResponse
    {
        $channel = $this->normalizeRulesChannel($channel);
        if ($channel === null) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        [$config, $error] = $this->resolveDilSaveConfig($request, $channel);
        if ($error !== null) {
            return $error;
        }

        $this->writeDilRow($channel, $config);
        $this->dispatchDilRuleReapply($channel);

        return response()->json([
            'success' => true,
            'mode' => 'only',
            'channel' => $channel,
            'target_metric' => $this->dilTargetMetric($channel),
            'rules' => $config['rules'],
            'cvr_adj' => $config['cvr_adj'],
            'lmp_cap' => $config['lmp_cap'],
            'diff_adj' => $config['diff_adj'],
            'age_adj' => $config['age_adj'],
            'rev_reduce' => $config['rev_reduce'],
            'rule_on' => $config['rule_on'],
            'rule_seq' => $config['rule_seq'],
            'custom_rules' => $config['custom_rules'],
            'clearance_nroi' => $config['visibility']['clearance_nroi'] ?? null,
            'clearance_adj' => $config['visibility']['clearance_adj'] ?? null,
        ]);
    }

    /**
     * Save All: save this page exactly like Save Only, then write the same Dil configuration (slabs + the CVR / Age /
     * Diff / LMP blocks the model owns) to every other page of the same rule model (App\Support\DilRuleModels).
     * Pages of other models are never touched. A page's own Clearance NROI% is page-specific and is kept.
     */
    public function saveDilGroiRulesAll(Request $request, string $channel): JsonResponse
    {
        $channel = $this->normalizeRulesChannel($channel);
        if ($channel === null) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }
        $model = \App\Support\DilRuleModels::modelFor($channel);
        if ($model === null) {
            return response()->json(['success' => false, 'message' => 'This page is not part of a shared rule model. Use Save Only.'], 422);
        }

        [$config, $error] = $this->resolveDilSaveConfig($request, $channel);
        if ($error !== null) {
            return $error;
        }

        $source = \App\Support\DilRuleModels::canonical($channel);
        $written = [];
        \Illuminate\Support\Facades\DB::transaction(function () use ($model, $source, $channel, $config, &$written): void {
            // This page first, written exactly as Save Only writes it.
            $this->writeDilRow($channel, $config);
            $written[] = $channel;
            foreach ($model['channels'] as $other) {
                if ($other === $source || $other === $channel) {
                    continue;
                }
                $row = ChannelTabulatorColumnSetting::query()->where('channel_name', $other.'_dil_vs_groi')->first();
                $stored = is_array($row?->visibility) ? $row->visibility : null;
                $visibility = \App\Support\DilRuleModels::applyTo($other, $config, $stored);
                $this->writeDilRow($other, ['visibility' => $visibility, 'rules' => $visibility['rules']]);
                $written[] = $other;
            }
        });
        foreach ($written as $page) {
            $this->dispatchDilRuleReapply($page);
        }

        return response()->json([
            'success' => true,
            'mode' => 'all',
            'channel' => $channel,
            'model' => $model['id'],
            'model_label' => $model['label'],
            'channels' => $written,
            'target_metric' => $this->dilTargetMetric($channel),
            'rules' => $config['rules'],
            'cvr_adj' => $config['cvr_adj'],
            'lmp_cap' => $config['lmp_cap'],
            'diff_adj' => $config['diff_adj'],
            'age_adj' => $config['age_adj'],
            'rev_reduce' => $config['rev_reduce'],
            'rule_on' => $config['rule_on'],
            'rule_seq' => $config['rule_seq'],
            'custom_rules' => $config['custom_rules'],
            'clearance_nroi' => $config['visibility']['clearance_nroi'] ?? null,
            'clearance_adj' => $config['visibility']['clearance_adj'] ?? null,
        ]);
    }

    /**
     * Read the Dil rules out of a save request (slabs + blocks). A block the request leaves out keeps the page's saved one.
     *
     * @return array{0:?array<string,mixed>,1:?JsonResponse} [config, error response]
     */
    private function resolveDilSaveConfig(Request $request, string $channel): array
    {
        $incoming = $request->input('rules');
        if (! is_array($incoming) && is_string($request->input('rules'))) {
            $decoded = json_decode((string) $request->input('rules'), true);
            $incoming = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($incoming)) {
            return [null, response()->json(['success' => false, 'message' => 'rules array required'], 422)];
        }

        $rules = AmazonDilGroiRule::normalizeList($incoming);
        if (AmazonDilGroiRule::usesZeroToZero($channel)) {
            $rules = AmazonDilGroiRule::ensureZeroToZero($rules);
        }
        if ($rules === []) {
            return [null, response()->json(['success' => false, 'message' => 'At least one Dil slab is required'], 422)];
        }

        $existingRow = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', $channel.'_dil_vs_groi')
            ->first();
        $existing = AmazonDilGroiRule::unpackStored(is_array($existingRow?->visibility) ? $existingRow->visibility : null);
        $cvrIncoming = $request->input('cvr_adj');
        if (is_string($cvrIncoming)) {
            $decodedCvr = json_decode($cvrIncoming, true);
            $cvrIncoming = is_array($decodedCvr) ? $decodedCvr : null;
        }
        $cvrAdj = is_array($cvrIncoming)
            ? AmazonDilGroiRule::normalizeCvrAdj($cvrIncoming)
            : $existing['cvr_adj'];

        $lmpCapIncoming = $request->input('lmp_cap');
        if (is_string($lmpCapIncoming)) {
            $decodedLmpCap = json_decode($lmpCapIncoming, true);
            $lmpCapIncoming = is_array($decodedLmpCap) ? $decodedLmpCap : null;
        }
        $lmpCap = is_array($lmpCapIncoming)
            ? AmazonDilGroiRule::normalizeLmpCap($lmpCapIncoming)
            : $existing['lmp_cap'];

        $diffAdjIncoming = $request->input('diff_adj');
        if (is_string($diffAdjIncoming)) {
            $decodedDiffAdj = json_decode($diffAdjIncoming, true);
            $diffAdjIncoming = is_array($decodedDiffAdj) ? $decodedDiffAdj : null;
        }
        $diffAdj = is_array($diffAdjIncoming)
            ? AmazonDilGroiRule::normalizeDiffAdj($diffAdjIncoming)
            : $existing['diff_adj'];

        // Ageing Rule slabs (age days → Target NROI points). An old page that does not send them keeps what is saved;
        // a sent empty list turns the block off.
        $ageAdjIncoming = $request->input('age_adj');
        if (is_string($ageAdjIncoming)) {
            $decodedAgeAdj = json_decode($ageAdjIncoming, true);
            $ageAdjIncoming = is_array($decodedAgeAdj) ? $decodedAgeAdj : null;
        }
        $ageAdj = ($request->exists('age_adj') && is_array($ageAdjIncoming))
            ? AmazonDilGroiRule::normalizeAgeAdj($ageAdjIncoming)
            : $existing['age_adj'];

        // Review Discount slabs (star rating → Reduce % added to the LMP reduce %). An old page that does not send them keeps what
        // is saved; a sent empty list turns the block off.
        $revReduceIncoming = $request->input('rev_reduce');
        if (is_string($revReduceIncoming)) {
            $decodedRevReduce = json_decode($revReduceIncoming, true);
            $revReduceIncoming = is_array($decodedRevReduce) ? $decodedRevReduce : null;
        }
        $revReduce = ($request->exists('rev_reduce') && is_array($revReduceIncoming))
            ? AmazonDilGroiRule::normalizeRevReduce($revReduceIncoming)
            : $existing['rev_reduce'];

        // ON / OFF switches of the Sprc Dil blocks. A page that does not send them keeps what is saved.
        $ruleOnIncoming = $request->input('rule_on');
        if (is_string($ruleOnIncoming)) {
            $decodedRuleOn = json_decode($ruleOnIncoming, true);
            $ruleOnIncoming = is_array($decodedRuleOn) ? $decodedRuleOn : null;
        }
        $ruleOn = ($request->exists('rule_on') && is_array($ruleOnIncoming))
            ? AmazonDilGroiRule::normalizeRuleOn($ruleOnIncoming)
            : $existing['rule_on'];

        // Sequence numbers of the Target NROI rules (CVR overlay, Ageing, Diff): the order they are applied in.
        $ruleSeqIncoming = $request->input('rule_seq');
        if (is_string($ruleSeqIncoming)) {
            $decodedRuleSeq = json_decode($ruleSeqIncoming, true);
            $ruleSeqIncoming = is_array($decodedRuleSeq) ? $decodedRuleSeq : null;
        }
        $ruleSeq = ($request->exists('rule_seq') && is_array($ruleSeqIncoming))
            ? AmazonDilGroiRule::normalizeRuleSeq($ruleSeqIncoming)
            : $existing['rule_seq'];

        // Custom rule cards (Sprc Dil modal "Add rule"). A page that does not send them keeps what is saved; a sent empty list removes them.
        $customIncoming = $request->input('custom_rules');
        if (is_string($customIncoming)) {
            $decodedCustom = json_decode($customIncoming, true);
            $customIncoming = is_array($decodedCustom) ? $decodedCustom : null;
        }
        $customRules = ($request->exists('custom_rules') && is_array($customIncoming))
            ? AmazonDilGroiRule::normalizeCustomRules($customIncoming)
            : $existing['custom_rules'];

        $visibility = ['rules' => $rules, 'cvr_adj' => $cvrAdj, 'lmp_cap' => $lmpCap, 'diff_adj' => $diffAdj, 'age_adj' => $ageAdj, 'rev_reduce' => $revReduce, 'rule_on' => $ruleOn, 'rule_seq' => $ruleSeq, 'custom_rules' => $customRules];
        if ($request->exists('clearance_nroi')) {
            $rawNroi = $request->input('clearance_nroi');
            $visibility['clearance_nroi'] = is_numeric($rawNroi)
                ? round(max(0, (float) $rawNroi), 2)
                : null;
        } elseif (array_key_exists('clearance_nroi', $existing) && $existing['clearance_nroi'] !== null) {
            $visibility['clearance_nroi'] = $existing['clearance_nroi'];
        }
        // Amazon Clearance rule: points added to the Target NROI of clearance SKUs (any sign). A page that does not send it keeps what is saved.
        if ($request->exists('clearance_adj')) {
            $rawAdj = $request->input('clearance_adj');
            $visibility['clearance_adj'] = is_numeric($rawAdj) ? round(min(500.0, max(-500.0, (float) $rawAdj)), 2) : null;
        } elseif (array_key_exists('clearance_adj', $existing) && $existing['clearance_adj'] !== null) {
            $visibility['clearance_adj'] = $existing['clearance_adj'];
        }

        return [[
            'visibility' => $visibility,
            'rules' => $rules,
            'cvr_adj' => $cvrAdj,
            'lmp_cap' => $lmpCap,
            'diff_adj' => $diffAdj,
            'age_adj' => $ageAdj,
            'rev_reduce' => $revReduce,
            'rule_on' => $ruleOn,
            'rule_seq' => $ruleSeq,
            'custom_rules' => $customRules,
        ], null];
    }

    /**
     * @param  array{visibility:array<string,mixed>,rules:list<array<string,mixed>>}  $config
     */
    private function writeDilRow(string $channel, array $config): void
    {
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => $channel.'_dil_vs_groi'],
            [
                'visibility' => $config['visibility'],
                'column_order' => array_column($config['rules'], 'key'),
            ]
        );
    }

    /**
     * Master Dil slab rule (/sales-by-dil-slab): the Seq 1 rule (Dil slabs - Target NROI) is written to every marketplace at once.
     * Only the slabs change; every page keeps its own CVR / Age / Diff / LMP cap / Clearance settings. Each page whose slabs changed
     * re-saves its S PRC from them (no push, no waiting), the same as a Save on that page.
     */
    public function saveMasterDilSlabs(Request $request): JsonResponse
    {
        $incoming = $request->input('rules');
        if (! is_array($incoming) && is_string($incoming)) {
            $decoded = json_decode($incoming, true);
            $incoming = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($incoming)) {
            return response()->json(['success' => false, 'message' => 'rules array required'], 422);
        }

        try {
            $written = \App\Support\MasterDilGroiSync::writeMaster($incoming);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        foreach ($written['updated'] as $page) {
            $this->dispatchDilRuleReapply($page);
        }

        return response()->json([
            'success' => true,
            'target_metric' => 'nroi',
            'rules' => $written['rules'],
            'updated' => $written['updated'],
            'channels' => array_map(
                static fn (string $c): string => \App\Support\MasterDilGroiSync::labelFor($c),
                array_values(array_filter($written['channels'], static fn (string $c): bool => $c !== 'macy'))
            ),
        ]);
    }

    /** After a page's Dil rules changed: re-save its S PRC from them (no push, no waiting). */
    private function dispatchDilRuleReapply(string $channel): void
    {
        if ($channel === 'macys' || $channel === 'macy') {
            \App\Support\MacysRuleSpriceApply::dispatchAfterResponse();
        }
        // Purchasing Power: re-save S PRC from the new Sprc Dil rules only when Sprc Dil is the ON rule (no push, no waiting).
        if (\App\Support\PurchasingPowerRuleSpriceApply::handles($channel)
            && \App\Support\SpriceActiveRule::forChannel($channel) === 'dil') {
            \App\Support\PurchasingPowerRuleSpriceApply::dispatch($channel);
        }
        // Wayfair: re-save S PRC from the new rules right after this response (no push, no waiting). Whichever rule is ON, because the
        // Clearance Target NROI% in this modal prices clearance SKUs in both Std prc vs dil and Sprc Dil.
        if (\App\Support\WayfairRuleSpriceApply::handles($channel)) {
            \App\Support\WayfairRuleSpriceApply::dispatch($channel);
        }
        // Reverb: re-save S PRC from the new rules right after this response (no push, no waiting). Whichever rule is ON, because the
        // Clearance Target NROI% in this modal prices clearance SKUs in both Std prc vs dil and Sprc Dil.
        if (\App\Support\ReverbRuleSpriceApply::handles($channel)) {
            \App\Support\ReverbRuleSpriceApply::dispatch($channel);
        }
        // TopDawg: re-save S PRC from the new rules right after this response (no push, no waiting). Whichever rule is ON, because the
        // Clearance Target NROI% in this modal prices clearance SKUs in both Std prc vs dil and Sprc Dil.
        if (\App\Support\TopDawgRuleSpriceApply::handles($channel)) {
            \App\Support\TopDawgRuleSpriceApply::dispatch($channel);
        }
        // Alibaba: re-save S PRC from the new Sprc Dil rules right after this response (no push, no waiting). The re-save reads the
        // ON rule (Sprc Dil or Std prc vs dil), so a slab edit while Std prc vs dil is ON just re-saves the same prices.
        if (\App\Support\AlibabaRuleSpriceApply::handles($channel)) {
            \App\Support\AlibabaRuleSpriceApply::dispatch($channel);
        }
        // Doba: re-save S PRC from the new Sprc Dil rules only when Sprc Dil is the ON rule (save only, no waiting).
        if (\App\Support\DobaRuleSpriceApply::handles($channel)
            && \App\Support\SpriceActiveRule::forChannel($channel) === 'dil') {
            \App\Support\DobaRuleSpriceApply::dispatch($channel);
        }
        // AliExpress: re-save S PRC from the new Sprc Dil rules only when Sprc Dil is the ON rule (no push, no waiting).
        if (\App\Support\AliexpressRuleSpriceApply::handles($channel)
            && \App\Support\SpriceActiveRule::forChannel($channel) === 'dil') {
            \App\Support\AliexpressRuleSpriceApply::dispatch($channel);
        }
        // Faire: re-save S PRC from the new rules right after this response (no push, no waiting). Whichever rule is ON,
        // because the Clearance Target NROI% in this modal prices clearance SKUs in both Std prc vs dil and Sprc Dil.
        if (\App\Support\FaireRuleSpriceApply::handles($channel)) {
            \App\Support\FaireRuleSpriceApply::dispatch($channel);
        }
        // PLS: re-save S PRC from the new rules right after this response (no push, no waiting). Whichever rule is ON,
        // because the Clearance Target NROI% in this modal prices clearance SKUs in both Std prc vs dil and Sprc Dil.
        if (\App\Support\PlsRuleSpriceApply::handles($channel)) {
            \App\Support\PlsRuleSpriceApply::dispatch($channel);
        }
        // Shein: re-save S PRC from the new rules right after this response (no push, no waiting). Whichever rule is ON,
        // because the Clearance Target NROI% in this modal prices clearance SKUs in both Std prc vs dil and Sprc Dil.
        if (\App\Support\SheinRuleSpriceApply::handles($channel)) {
            \App\Support\SheinRuleSpriceApply::dispatch($channel);
        }
        // Best Buy: re-save S PRC from the new rules right after this response (no push, no waiting). Whichever rule is ON,
        // because the Clearance Target NROI% in this modal prices clearance SKUs in both Std prc vs dil and Sprc Dil.
        if (\App\Support\BestBuyRuleSpriceApply::handles($channel)) {
            \App\Support\BestBuyRuleSpriceApply::dispatch($channel);
        }
        // TikTok / TikTok 2: re-save S PRC from the new rules right after this response (no push, no waiting). Whichever rule is ON,
        // because the Clearance Target NROI% in this modal prices clearance SKUs in both Std prc vs dil and Sprc Dil.
        if (\App\Support\TiktokRuleSpriceApply::handles($channel)) {
            \App\Support\TiktokRuleSpriceApply::dispatch($channel);
        }

        // eBay 1/2/3: re-save S PRC from the new Dil rules right after this response (no push, no waiting).
        \App\Support\EbayRuleSpriceApply::dispatch($channel);
        // Shopify B2C: re-save S PRC from the new rules right after this response (no push, no waiting). Whichever rule is ON,
        // because the Clearance Target NROI% in this modal prices clearance SKUs in both Std prc vs dil and Sprc Dil.
        if (\App\Support\ShopifyB2cRuleSpriceApply::handles($channel)) {
            \App\Support\ShopifyB2cRuleSpriceApply::dispatch($channel);
        }
    }

    /**
     * Daily Dil slab counts for Sprc Dil history dots.
     * Dil = OV L30 ÷ Shopify INV (same as the Dil column), including Macys.
     * Dil = 0 uses the 0–0 slab.
     */
    public function dilGroiSlabHistory(Request $request, string $channel): JsonResponse
    {
        $channel = $this->normalizeRulesChannel($channel);
        if ($channel === null) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }


        $days = (int) $request->input('days', 30);
        if ($days < 7) {
            $days = 7;
        }
        if ($days > 90) {
            $days = 90;
        }

        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', $channel.'_dil_vs_groi')
            ->first();
        $unpacked = AmazonDilGroiRule::unpackStored(is_array($row?->visibility) ? $row->visibility : null);
        $rules = $unpacked['rules'] === []
            ? AmazonDilGroiRule::defaultsForChannel($channel)
            : (AmazonDilGroiRule::usesZeroToZero($channel)
                ? AmazonDilGroiRule::ensureZeroToZero($unpacked['rules'])
                : $unpacked['rules']);
        $keys = array_values(array_filter(array_map(
            static fn (array $rule): string => (string) ($rule['key'] ?? ''),
            $rules
        )));
        $keys[] = '_outside';
        $empty = array_fill_keys($keys, 0);

        $end = Carbon::now('America/Los_Angeles')->startOfDay();
        $start = $end->copy()->subDays($days - 1);
        $out = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $key = $d->toDateString();
            $out[$key] = array_merge([
                'date' => $key,
                'label' => $d->format('m-d'),
            ], $empty);
        }

        $seen = [];
        $model = match ($channel) {
            'amazon' => AmazonSkuDailyData::class,
            'ebay1' => EbaySkuDailyData::class,
            'ebay2', 'ebay2op' => Ebay2SkuDailyData::class,
            'ebay3' => Ebay3SkuDailyData::class,
            'tiktok', 'tiktok2' => TiktokSkuDailyData::class,
            default => null,
        };
        if ($model !== null) {
            $this->applyDilGroiHistorySnapshots(
                $model,
                $start,
                $end,
                $rules,
                $out,
                $seen,
                null,
                in_array($channel, ['tiktok', 'tiktok2'], true) ? $channel : null
            );
        }
        $skuAllow = match ($channel) {
            'ebay3' => $this->ebay3HistorySkuSet(),
            'aliexpress' => $this->aliexpressHistorySkuSet(),
            'faire' => $this->faireHistorySkuSet(),
            'tiktok', 'tiktok2' => $this->tiktokHistorySkuSet($channel),
            'mercari_wship', 'mercari_woship', 'shein', 'bestbuy', 'newegg', 'reverb', 'wayfair', 'depop', 'vinted', 'instagram', 'alibaba', 'macys', 'macy', 'shopify_b2c', 'shopify_b2b', 'purchasing_power', 'topdawg', 'temu', 'newtemuone', 'newtemutwo', 'temu3', 'doba' => $this->mercariWshipHistorySkuSet(),
            'pls' => $this->plsHistorySkuSet(),
            default => null,
        };
        if (in_array($channel, ['macys', 'macy'], true) && $skuAllow !== null) {
            $this->applyMacysDilHistory($start, $end, $rules, $out, $seen, $skuAllow);
        } elseif ($skuAllow !== null) {
            // No dedicated daily table yet — reuse Shopify inv/OV L30 already
            // snapshotted on eBay 1 / eBay 2 for the same SKUs (same Dil formula).
            $this->applyDilGroiHistorySnapshots(EbaySkuDailyData::class, $start, $end, $rules, $out, $seen, $skuAllow);
            $this->applyDilGroiHistorySnapshots(Ebay2SkuDailyData::class, $start, $end, $rules, $out, $seen, $skuAllow);
            $this->applyLiveShopifyDilHistory($end, $rules, $out, $seen, $skuAllow);
        }

        return response()->json([
            'success' => true,
            'channel' => $channel,
            'days' => $days,
            'data' => array_values($out),
        ]);
    }

    /**
     * Count INV > 0 child SKUs into Dil slabs from a sku_daily_data table.
     *
     * @param  class-string  $modelClass
     * @param  array<string, array<string, mixed>>  $out
     * @param  array<string, true>  $seen
     * @param  array<string, true>|null  $skuAllow
     */
    private function applyDilGroiHistorySnapshots(
        string $modelClass,
        Carbon $start,
        Carbon $end,
        array $rules,
        array &$out,
        array &$seen,
        ?array $skuAllow = null,
        ?string $snapshotChannel = null
    ): void {
        if (! class_exists($modelClass)) {
            return;
        }
        $table = (new $modelClass)->getTable();
        if (! Schema::hasTable($table)) {
            return;
        }

        $query = $modelClass::query()
            ->whereBetween('record_date', [$start->toDateString(), $end->toDateString()]);
        if ($snapshotChannel !== null && Schema::hasColumn($table, 'channel')) {
            $query->where('channel', $snapshotChannel);
        }
        $query
            ->select(['id', 'sku', 'record_date', 'daily_data'])
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use (&$out, &$seen, $rules, $skuAllow) {
                foreach ($chunk as $record) {
                    $sku = strtoupper(trim((string) ($record->sku ?? '')));
                    if ($sku === '' || str_contains($sku, 'PARENT')) {
                        continue;
                    }
                    if ($skuAllow !== null && ! isset($skuAllow[$sku])) {
                        continue;
                    }
                    $dateKey = Carbon::parse($record->record_date)->toDateString();
                    if (! isset($out[$dateKey])) {
                        continue;
                    }
                    $seenKey = $sku.'|'.$dateKey;
                    if (isset($seen[$seenKey])) {
                        continue;
                    }
                    $data = is_array($record->daily_data)
                        ? $record->daily_data
                        : (json_decode($record->daily_data ?? '{}', true) ?: []);
                    if (! array_key_exists('inv', $data)
                        && ! array_key_exists('ovl30', $data)
                        && ! array_key_exists('l30', $data)) {
                        continue;
                    }
                    $inv = (int) ($data['inv'] ?? 0);
                    if ($inv <= 0) {
                        continue;
                    }
                    $seen[$seenKey] = true;
                    $ov = (int) ($data['ovl30'] ?? $data['l30'] ?? $data['quantity'] ?? 0);
                    $dil = ($ov / $inv) * 100;
                    $rule = AmazonDilGroiRule::match($dil, $rules);
                    $slab = $rule['key'] ?? '_outside';
                    $out[$dateKey][$slab] = ((int) ($out[$dateKey][$slab] ?? 0)) + 1;
                }
            });
    }

    /**
     * @return array<string, true>
     */
    private function ebay3HistorySkuSet(): array
    {
        if (! Schema::hasTable('ebay_3_metrics')) {
            return [];
        }
        $out = [];
        Ebay3Metric::query()
            ->whereNotNull('sku')
            ->select(['id', 'sku'])
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use (&$out) {
                foreach ($chunk as $row) {
                    $sku = strtoupper(trim((string) ($row->sku ?? '')));
                    if ($sku === '' || str_contains($sku, 'PARENT')) {
                        continue;
                    }
                    $out[$sku] = true;
                }
            });

        return $out;
    }

    /**
     * @return array<string, true>
     */
    private function aliexpressHistorySkuSet(): array
    {
        if (! Schema::hasTable('aliexpress_metric')) {
            return [];
        }
        $out = [];
        AliexpressMetric::query()
            ->whereNotNull('sku')
            ->select(['id', 'sku'])
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use (&$out) {
                foreach ($chunk as $row) {
                    $sku = strtoupper(trim((string) ($row->sku ?? '')));
                    if ($sku === '' || str_contains($sku, 'PARENT')) {
                        continue;
                    }
                    $out[$sku] = true;
                }
            });

        return $out;
    }

    /**
     * @return array<string, true>
     */
    private function faireHistorySkuSet(): array
    {
        if (! Schema::hasTable('faire_metric')) {
            return [];
        }
        $out = [];
        FaireMetric::query()
            ->whereNotNull('sku')
            ->select(['id', 'sku'])
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use (&$out) {
                foreach ($chunk as $row) {
                    $sku = strtoupper(trim((string) ($row->sku ?? '')));
                    if ($sku === '' || str_contains($sku, 'PARENT')) {
                        continue;
                    }
                    $out[$sku] = true;
                }
            });

        return $out;
    }

    /**
     * @return array<string, true>
     */
    private function tiktokHistorySkuSet(string $channel): array
    {
        $model = $channel === 'tiktok2' ? TikTokProductTwo::class : TikTokProduct::class;
        $table = $channel === 'tiktok2' ? 'tiktok_products_two' : 'tiktok_products';
        if (! Schema::hasTable($table)) {
            return [];
        }
        $out = [];
        $model::query()
            ->whereNotNull('sku')
            ->select(['id', 'sku'])
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use (&$out) {
                foreach ($chunk as $row) {
                    $sku = strtoupper(trim((string) ($row->sku ?? '')));
                    if ($sku === '' || str_contains($sku, 'PARENT')) {
                        continue;
                    }
                    $out[$sku] = true;
                }
            });

        return $out;
    }

    /**
     * Same SKU universe as /mercari-with-ship-tabulator-view (product master children).
     *
     * @return array<string, true>
     */
    private function mercariWshipHistorySkuSet(): array
    {
        if (! Schema::hasTable('product_master')) {
            return [];
        }
        $out = [];
        ProductMaster::query()
            ->whereNotNull('sku')
            ->select(['id', 'sku'])
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use (&$out) {
                foreach ($chunk as $row) {
                    $sku = strtoupper(trim((string) ($row->sku ?? '')));
                    if ($sku === '' || str_contains($sku, 'PARENT')) {
                        continue;
                    }
                    $out[$sku] = true;
                }
            });

        return $out;
    }

    /**
     * Same SKU universe as /pls-pricing (product master children).
     *
     * @return array<string, true>
     */
    private function plsHistorySkuSet(): array
    {
        if (! Schema::hasTable('product_master')) {
            return [];
        }
        $out = [];
        ProductMaster::query()
            ->whereNotNull('sku')
            ->select(['id', 'sku'])
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use (&$out) {
                foreach ($chunk as $row) {
                    $sku = strtoupper(trim((string) ($row->sku ?? '')));
                    if ($sku === '' || str_contains($sku, 'PARENT')) {
                        continue;
                    }
                    $out[$sku] = true;
                }
            });

        return $out;
    }

    /**
     * Today's Dil counts from live channel SKUs + Shopify INV / OV L30.
     *
     * @param  array<string, array<string, mixed>>  $out
     * @param  array<string, true>  $seen
     * @param  array<string, true>  $skuAllow
     */
    private function applyLiveShopifyDilHistory(
        Carbon $today,
        array $rules,
        array &$out,
        array &$seen,
        array $skuAllow
    ): void {
        $dateKey = $today->toDateString();
        if (! isset($out[$dateKey]) || $skuAllow === []) {
            return;
        }
        $shopifyBySku = ShopifySku::query()
            ->select('sku', 'inv', 'quantity')
            ->whereNotNull('sku')
            ->get()
            ->keyBy(function ($row) {
                return ShopifySku::normalizeSkuForShopifyLookup((string) $row->sku);
            });

        foreach (array_keys($skuAllow) as $sku) {
            $seenKey = $sku.'|'.$dateKey;
            if (isset($seen[$seenKey])) {
                continue;
            }
            $shopify = $shopifyBySku->get(ShopifySku::normalizeSkuForShopifyLookup($sku));
            $inv = (int) ($shopify->inv ?? 0);
            if ($inv <= 0) {
                continue;
            }
            $seen[$seenKey] = true;
            $ov = (int) ($shopify->quantity ?? 0);
            $dil = ($ov / $inv) * 100;
            $rule = AmazonDilGroiRule::match($dil, $rules);
            $slab = $rule['key'] ?? '_outside';
            $out[$dateKey][$slab] = ((int) ($out[$dateKey][$slab] ?? 0)) + 1;
        }
    }

    /**
     * Macys Dil = OV L30 ÷ Shopify INV for listed MCM SKUs only (same as the Dil column).
     * Today uses live Shopify quantity + Shopify INV.
     * Earlier days use eBay 1/2 INV snapshots and a rolling 30-day Mirakl qty.
     *
     * @param  array<string, array<string, mixed>>  $out
     * @param  array<string, true>  $seen
     * @param  array<string, true>  $skuAllow
     */
    private function applyMacysDilHistory(
        Carbon $start,
        Carbon $end,
        array $rules,
        array &$out,
        array &$seen,
        array $skuAllow
    ): void {
        if ($skuAllow === []) {
            return;
        }

        $liveMcL30 = [];
        $listedSkus = [];
        $restrictListed = Schema::hasTable('macy_products');
        if ($restrictListed) {
            $hasPrice = Schema::hasColumn('macy_products', 'price');
            $hasStatus = Schema::hasColumn('macy_products', 'listing_status');
            $cols = ['id', 'sku', 'm_l30'];
            if ($hasPrice) {
                $cols[] = 'price';
            }
            if ($hasStatus) {
                $cols[] = 'listing_status';
            }
            MacyProduct::query()
                ->whereNotNull('sku')
                ->select($cols)
                ->orderBy('id')
                ->chunkById(2000, function ($chunk) use (&$liveMcL30, &$listedSkus, $hasPrice, $hasStatus) {
                    foreach ($chunk as $row) {
                        $sku = strtoupper(trim((string) ($row->sku ?? '')));
                        if ($sku === '' || str_contains($sku, 'PARENT')) {
                            continue;
                        }
                        $status = $hasStatus ? strtolower(trim((string) ($row->listing_status ?? ''))) : '';
                        $inactive = in_array($status, ['inactive', 'offline', 'disabled', 'ended', 'unpublished', '0', 'false'], true);
                        $listed = $hasPrice ? ((float) ($row->price ?? 0) > 0 && ! $inactive) : ! $inactive;
                        if (! $listed) {
                            continue;
                        }
                        $listedSkus[$sku] = true;
                        $liveMcL30[$sku] = (int) ($row->m_l30 ?? 0);
                    }
                });
            if ($listedSkus === []) {
                return;
            }
        }
        $skuFilter = $restrictListed ? $listedSkus : $skuAllow;

        $invBySkuDate = [];
        foreach ([EbaySkuDailyData::class, Ebay2SkuDailyData::class] as $modelClass) {
            if (! class_exists($modelClass)) {
                continue;
            }
            $table = (new $modelClass)->getTable();
            if (! Schema::hasTable($table)) {
                continue;
            }
            $modelClass::query()
                ->whereBetween('record_date', [$start->toDateString(), $end->toDateString()])
                ->select(['id', 'sku', 'record_date', 'daily_data'])
                ->orderBy('id')
                ->chunkById(2000, function ($chunk) use (&$invBySkuDate, $skuFilter) {
                    foreach ($chunk as $record) {
                        $sku = strtoupper(trim((string) ($record->sku ?? '')));
                        if ($sku === '' || str_contains($sku, 'PARENT') || ! isset($skuFilter[$sku])) {
                            continue;
                        }
                        $dateKey = Carbon::parse($record->record_date)->toDateString();
                        $data = is_array($record->daily_data)
                            ? $record->daily_data
                            : (json_decode($record->daily_data ?? '{}', true) ?: []);
                        $inv = (int) ($data['inv'] ?? 0);
                        if ($inv <= 0) {
                            continue;
                        }
                        $invBySkuDate[$sku][$dateKey] = $inv;
                    }
                });
        }

        $qtyBySkuDate = [];
        if (Schema::hasTable('mirakl_daily_data')) {
            $qtyStart = $start->copy()->subDays(29)->startOfDay();
            MiraklDailyData::query()
                ->macys()
                ->whereNotNull('sku')
                ->whereBetween('order_created_at', [$qtyStart, $end->copy()->endOfDay()])
                ->select(['id', 'sku', 'quantity', 'order_created_at'])
                ->orderBy('id')
                ->chunkById(2000, function ($chunk) use (&$qtyBySkuDate, $skuFilter) {
                    foreach ($chunk as $row) {
                        $sku = strtoupper(trim((string) ($row->sku ?? '')));
                        if ($sku === '' || str_contains($sku, 'PARENT') || ! isset($skuFilter[$sku])) {
                            continue;
                        }
                        if (! $row->order_created_at) {
                            continue;
                        }
                        $dateKey = Carbon::parse($row->order_created_at)->timezone('America/Los_Angeles')->toDateString();
                        $qtyBySkuDate[$sku][$dateKey] = ((int) ($qtyBySkuDate[$sku][$dateKey] ?? 0)) + (int) ($row->quantity ?? 0);
                    }
                });
        }

        $shopifyInv = [];
        $shopifyOv = [];
        if (Schema::hasTable((new ShopifySku)->getTable())) {
            foreach (ShopifySku::query()->select('sku', 'inv', 'quantity')->whereNotNull('sku')->get() as $row) {
                $sku = strtoupper(trim((string) $row->sku));
                if ($sku === '' || str_contains($sku, 'PARENT') || ! isset($skuFilter[$sku])) {
                    continue;
                }
                $shopifyInv[$sku] = (int) ($row->inv ?? 0);
                $shopifyOv[$sku] = (int) ($row->quantity ?? 0);
            }
        }

        $todayKey = $end->toDateString();
        $skuKeys = array_keys($skuFilter);
        $windowDates = [];
        for ($d = $start->copy()->subDays(29); $d->lte($end); $d->addDay()) {
            $windowDates[] = $d->toDateString();
        }
        $dateIndex = array_flip($windowDates);
        $qtyPrefix = [];
        foreach ($skuKeys as $sku) {
            $running = 0;
            $prefix = [];
            foreach ($windowDates as $i => $date) {
                $running += (int) ($qtyBySkuDate[$sku][$date] ?? 0);
                $prefix[$i] = $running;
            }
            $qtyPrefix[$sku] = $prefix;
        }

        foreach (array_keys($out) as $dateKey) {
            $idx = $dateIndex[$dateKey] ?? null;
            if ($idx === null) {
                continue;
            }
            foreach ($skuKeys as $sku) {
                $inv = $invBySkuDate[$sku][$dateKey] ?? null;
                if ($dateKey === $todayKey && ($shopifyInv[$sku] ?? 0) > 0) {
                    $inv = $shopifyInv[$sku];
                }
                if (! ($inv > 0)) {
                    continue;
                }
                $seenKey = $sku.'|'.$dateKey;
                if (isset($seen[$seenKey])) {
                    continue;
                }
                $seen[$seenKey] = true;

                if ($dateKey === $todayKey) {
                    $sold = $shopifyOv[$sku] ?? 0;
                } else {
                    $sold = $qtyPrefix[$sku][$idx] - ($idx >= 30 ? $qtyPrefix[$sku][$idx - 30] : 0);
                }

                $dil = ($sold / $inv) * 100;
                $rule = AmazonDilGroiRule::match($dil, $rules);
                $slab = $rule['key'] ?? '_outside';
                $out[$dateKey][$slab] = ((int) ($out[$dateKey][$slab] ?? 0)) + 1;
            }
        }
    }

    public function gtSoldPrcRules(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! $this->promo->isSupported($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        return $this->loadRules(
            $channel.'_gt_sold_prc',
            $this->defaultGtSoldPrcRules(),
            'pct',
            ['dir']
        );
    }

    public function saveGtSoldPrcRules(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! $this->promo->isSupported($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $incoming = $request->input('rules');
        if (! is_array($incoming)) {
            return response()->json(['success' => false, 'message' => 'rules array required'], 422);
        }

        $rules = $this->persistRules(
            $channel.'_gt_sold_prc',
            $this->defaultGtSoldPrcRules(),
            $incoming,
            'pct',
            ['dir']
        );

        return response()->json(['success' => true, 'channel' => $channel, 'rules' => $rules]);
    }

    public function cvrCpnRules(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! $this->promo->isSupported($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        return $this->loadRules(
            $channel.'_cvr_vs_cpn',
            $this->defaultCvrCpnRules($channel),
            'cpn'
        );
    }

    public function saveCvrCpnRules(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! $this->promo->isSupported($channel)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $incoming = $request->input('rules');
        if (! is_array($incoming)) {
            return response()->json(['success' => false, 'message' => 'rules array required'], 422);
        }

        $rules = $this->persistRules(
            $channel.'_cvr_vs_cpn',
            $this->defaultCvrCpnRules($channel),
            $incoming,
            'cpn'
        );

        return response()->json(['success' => true, 'channel' => $channel, 'rules' => $rules]);
    }

    /**
     * Channels that expose CVR UP/DN rules on analytics pages.
     *
     * @var list<string>
     */
    private const CVR_UP_DN_CHANNELS = ['amazon', 'ebay1', 'temu', 'temu2', 'temu3'];

    /**
     * Default first rules: any CVR drop → +3, any CVR up → −3.
     *
     * @return array{down: list<array{min:float,disc:float}>, up: list<array{min:float,disc:float}>}
     */
    public static function defaultCvrUpDnRules(): array
    {
        return [
            'down' => [['min' => 0.0, 'disc' => 3.0]],
            'up' => [['min' => 0.0, 'disc' => -3.0]],
        ];
    }

    /**
     * @param  mixed  $incoming
     * @return array{down: list<array{min:float,disc:float}>, up: list<array{min:float,disc:float}>}
     */
    public static function normalizeCvrUpDnRules(mixed $incoming): array
    {
        $defaults = self::defaultCvrUpDnRules();
        $out = ['down' => [], 'up' => []];
        $src = is_array($incoming) ? $incoming : [];
        foreach (['down', 'up'] as $side) {
            $rows = is_array($src[$side] ?? null) ? $src[$side] : [];
            foreach ($rows as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $min = is_numeric($item['min'] ?? null) ? round((float) $item['min'], 2) : 0.0;
                if ($min < 0) {
                    $min = 0.0;
                }
                $disc = is_numeric($item['disc'] ?? null) ? round((float) $item['disc'], 2) : 0.0;
                $disc = max(-99.99, min(99.99, $disc));
                $out[$side][] = ['min' => $min, 'disc' => $disc];
            }
            if ($out[$side] === []) {
                $out[$side] = $defaults[$side];
            }
            usort($out[$side], static fn (array $a, array $b): int => $a['min'] <=> $b['min']);
        }

        return $out;
    }

    public function cvrUpDnRules(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::CVR_UP_DN_CHANNELS, true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $defaults = self::defaultCvrUpDnRules();
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', $channel.'_cvr_up_dn')
            ->first();
        $saved = is_array($row?->visibility) ? $row->visibility : null;
        if (! is_array($saved) || $saved === []) {
            return response()->json([
                'success' => true,
                'is_default' => true,
                'channel' => $channel,
                'rules' => $defaults,
            ]);
        }

        return response()->json([
            'success' => true,
            'is_default' => false,
            'channel' => $channel,
            'rules' => self::normalizeCvrUpDnRules($saved),
        ]);
    }

    public function saveCvrUpDnRules(Request $request, string $channel): JsonResponse
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::CVR_UP_DN_CHANNELS, true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        $incoming = $request->input('rules');
        if (! is_array($incoming)) {
            return response()->json(['success' => false, 'message' => 'rules object required'], 422);
        }

        $rules = self::normalizeCvrUpDnRules($incoming);

        try {
            ChannelTabulatorColumnSetting::query()->updateOrCreate(
                ['channel_name' => $channel.'_cvr_up_dn'],
                [
                    'visibility' => $rules,
                    'column_order' => ['down', 'up'],
                ]
            );
        } catch (\Throwable $e) {
            Log::error('CVR UP/DN save failed', [
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Save failed',
                'rules' => $rules,
            ], 500);
        }

        return response()->json(['success' => true, 'channel' => $channel, 'rules' => $rules]);
    }

    /**
     * Shared Dil vs PRMT slabs for every marketplace page:
     * 0.01–3, 3–6, … 21–24, 24–25 (last slab also applies above 25%). Dil &lt; 0.01 gets no PRMT.
     *
     * @return list<array{key:string,label:string,prmt:float|int}>
     */
    public static function sharedDilPrmtDefaults(): array
    {
        $rules = [];
        $prmt = 12;
        for ($min = 0; $min < 24; $min += 3) {
            $max = $min + 3;
            $rules[] = [
                'key' => $min.'-'.$max,
                'label' => $min === 0 ? '0.01–3%' : ($min.'–'.$max.'%'),
                'prmt' => $prmt,
            ];
            $prmt--;
        }
        $rules[] = ['key' => '24-25', 'label' => '24–25%', 'prmt' => 1];

        return $rules;
    }

    public const DIL_PRMT_CUSTOM_PREFIX = 'custom-';

    public const DIL_PRMT_CUSTOM_MAX_ROWS = 30;

    /**
     * User-added Dil vs PRMT rows ("Add more row"): key custom-N, min ≤ Dil < max → prmt.
     * Custom rows take precedence over the built-in slabs.
     *
     * @return list<array{key:string,label:string,min:float,max:float,prmt:float}>
     */
    public static function sanitizeSharedDilPrmtCustomRules(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }
        $out = [];
        $usedKeys = [];
        $fmt = static fn (float $n): string => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $key = (string) ($item['key'] ?? '');
            if (! str_starts_with($key, self::DIL_PRMT_CUSTOM_PREFIX) || isset($usedKeys[$key])) {
                continue;
            }
            if (! is_numeric($item['min'] ?? null) || ! is_numeric($item['max'] ?? null)) {
                continue;
            }
            $min = round((float) $item['min'], 2);
            $max = round((float) $item['max'], 2);
            if ($min < 0 || $max < $min) {
                continue;
            }
            $prmt = is_numeric($item['prmt'] ?? null) ? max(0.0, round((float) $item['prmt'], 2)) : 0.0;
            $usedKeys[$key] = true;
            $out[] = [
                'key' => $key,
                'label' => $fmt($min).'–'.$fmt($max).'%',
                'min' => $min,
                'max' => $max,
                'prmt' => $prmt,
            ];
            if (count($out) >= self::DIL_PRMT_CUSTOM_MAX_ROWS) {
                break;
            }
        }

        return $out;
    }

    /**
     * Custom rows saved in the shared Dil vs PRMT store.
     *
     * @return list<array{key:string,label:string,min:float,max:float,prmt:float}>
     */
    public static function sharedDilPrmtCustomRulesFromStore(?string $channel = null): array
    {
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', self::dilPrmtReadStore($channel))
            ->first();

        return self::sanitizeSharedDilPrmtCustomRules($row?->visibility);
    }

    /**
     * Default Dil% range of a built-in slab key ("3-6" → [3, 6]; first slab starts at 0.01).
     *
     * @return array{min:float,max:float}|null
     */
    public static function builtinDilPrmtDefaultRange(string $key): ?array
    {
        foreach (self::sharedDilPrmtDefaults() as $def) {
            if ($def['key'] !== $key) {
                continue;
            }
            $parts = explode('-', $key);
            $min = (float) ($parts[0] ?? 0);

            // First slab starts at 0 so Dil 0% is covered too.
            return ['min' => max(0.0, $min), 'max' => (float) ($parts[1] ?? 0)];
        }

        return null;
    }

    /**
     * Valid user-edited Dil% ranges of built-in slabs (key => [min,max]).
     *
     * @return array<string,array{min:float,max:float}>
     */
    public static function sanitizeSharedDilPrmtBuiltinRanges(mixed $items): array
    {
        $out = [];
        if (! is_array($items)) {
            return $out;
        }
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $key = (string) ($item['key'] ?? '');
            if (self::builtinDilPrmtDefaultRange($key) === null) {
                continue;
            }
            $deleted = filter_var($item['deleted'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $min = is_numeric($item['min'] ?? null) ? round((float) $item['min'], 2) : null;
            // Legacy saved default: first slab used to start at 0.01 → now starts at 0 (covers Dil 0%).
            if ($key === '0-3' && $min !== null && abs($min - 0.01) < 0.0001) {
                $min = 0.0;
            }
            $max = is_numeric($item['max'] ?? null) ? round((float) $item['max'], 2) : null;
            if ($min === null || $max === null || $min < 0 || $max < $min) {
                if (! $deleted) {
                    continue;
                }
                $default = self::builtinDilPrmtDefaultRange($key);
                $min = $default['min'];
                $max = $default['max'];
            }
            $out[$key] = ['min' => $min, 'max' => $max, 'deleted' => $deleted];
        }

        return $out;
    }

    /** @return array<string,array{min:float,max:float}> */
    public static function sharedDilPrmtBuiltinRangesFromStore(?string $channel = null): array
    {
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', self::dilPrmtReadStore($channel))
            ->first();

        return self::sanitizeSharedDilPrmtBuiltinRanges($row?->visibility);
    }

    /**
     * Add min/max (+ matching label) to a built-in rule.
     *
     * @param  array<string,mixed>  $rule
     * @param  array<string,array{min:float,max:float}>  $ranges  Edited ranges by key
     * @return array<string,mixed>
     */
    public static function withBuiltinDilPrmtRange(array $rule, array $ranges): array
    {
        $key = (string) ($rule['key'] ?? '');
        $default = self::builtinDilPrmtDefaultRange($key);
        if ($default === null) {
            return $rule;
        }
        $range = $ranges[$key] ?? $default;
        $rule['min'] = $range['min'];
        $rule['max'] = $range['max'];
        $rule['deleted'] = ! empty($ranges[$key]['deleted']);
        if (isset($ranges[$key])) {
            $fmt = static fn (float $n): string => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
            $rule['label'] = $fmt($range['min']).'–'.$fmt($range['max']).'%';
        }

        return $rule;
    }

    /**
     * @param  list<array<string,mixed>>  $rules  Rules list (custom + built-in rows carrying min/max)
     */
    public static function sharedDilPrmtSlabKey(float $dil, array $rules = []): string
    {
        if (is_finite($dil)) {
            // Custom rows win over built-in rows.
            foreach ($rules as $c) {
                $key = (string) ($c['key'] ?? '');
                if (! str_starts_with($key, self::DIL_PRMT_CUSTOM_PREFIX)) {
                    continue;
                }
                if (isset($c['min'], $c['max']) && $dil >= (float) $c['min']
                    && ((float) $c['max'] === (float) $c['min'] ? $dil <= (float) $c['max'] : $dil < (float) $c['max'])) {
                    return $key;
                }
            }
            // Built-in rows with editable ranges. Last slab (24-25) includes its upper bound.
            $hasBuiltinRanges = false;
            foreach ($rules as $c) {
                $key = (string) ($c['key'] ?? '');
                if (str_starts_with($key, self::DIL_PRMT_CUSTOM_PREFIX) || self::builtinDilPrmtDefaultRange($key) === null) {
                    continue;
                }
                if (! isset($c['min'], $c['max'])) {
                    continue;
                }
                $hasBuiltinRanges = true;
                if (! empty($c['deleted'])) {
                    continue; // deleted row: its range gets no PRMT
                }
                // Last slab (24-25) includes its upper bound; From = To (e.g. 0–0) means exactly that Dil.
                $inclusiveMax = $key === '24-25' || (float) $c['max'] === (float) $c['min'];
                if ($dil >= (float) $c['min'] && ($dil < (float) $c['max'] || ($inclusiveMax && $dil <= (float) $c['max']))) {
                    return $key;
                }
            }
            if ($hasBuiltinRanges) {
                return 'none';
            }
        }
        // Lower-inclusive slabs: 0–3, 3–6, …, 21–24, 24–25. Dil < 0 or > 25 → no rule (Dil 0 is in 0–3).
        if (! is_finite($dil) || $dil < 0) {
            return 'none';
        }
        if ($dil > 25) {
            return 'gt-25';
        }
        if ($dil >= 24) {
            return '24-25';
        }
        if ($dil >= 21) {
            return '21-24';
        }
        if ($dil >= 18) {
            return '18-21';
        }
        if ($dil >= 15) {
            return '15-18';
        }
        if ($dil >= 12) {
            return '12-15';
        }
        if ($dil >= 9) {
            return '9-12';
        }
        if ($dil >= 6) {
            return '6-9';
        }
        if ($dil >= 3) {
            return '3-6';
        }

        return '0-3';
    }

    /**
     * @return list<array{key:string,label:string,prmt:float|int}>
     */
    private function defaultDilPrmtRules(string $channel = ''): array
    {
        return self::sharedDilPrmtDefaults();
    }

    /**
     * Sold (RV L30) → S Bump% defaults (Reverb: 10 sold slabs, 0 / 1 / … / > 10).
     *
     * @return list<array{key:string,label:string,bump:float|int}>
     */
    private function defaultDilBumpRules(string $channel = ''): array
    {
        if ($channel === 'reverb') {
            return [
                ['key' => '0', 'label' => '0', 'bump' => 10],
                ['key' => '1', 'label' => '1', 'bump' => 9],
                ['key' => '2', 'label' => '2', 'bump' => 8],
                ['key' => '3', 'label' => '3', 'bump' => 7],
                ['key' => '4', 'label' => '4', 'bump' => 6],
                ['key' => '5', 'label' => '5', 'bump' => 5],
                ['key' => '6', 'label' => '6', 'bump' => 4],
                ['key' => '7', 'label' => '7', 'bump' => 3],
                ['key' => '8-10', 'label' => '8–10', 'bump' => 2],
                ['key' => 'gt-10', 'label' => '> 10', 'bump' => 0],
            ];
        }

        return [
            ['key' => '0-10', 'label' => '0–10%', 'bump' => 10],
            ['key' => '10-20', 'label' => '10–20%', 'bump' => 9],
            ['key' => '20-30', 'label' => '20–30%', 'bump' => 8],
            ['key' => '30-40', 'label' => '30–40%', 'bump' => 7],
            ['key' => '40-50', 'label' => '40–50%', 'bump' => 6],
            ['key' => '50-60', 'label' => '50–60%', 'bump' => 5],
            ['key' => '60-70', 'label' => '60–70%', 'bump' => 4],
            ['key' => '70-80', 'label' => '70–80%', 'bump' => 3],
            ['key' => '80-90', 'label' => '80–90%', 'bump' => 2],
            ['key' => '90-100', 'label' => '90–100%', 'bump' => 1],
            ['key' => 'gt-100', 'label' => '> 100%', 'bump' => 0],
        ];
    }

    /**
     * 0 Sold Dil color → Target GROI% (per-page store `{channel}_zero_sold_prc`).
     * First-time: Red → 50, Green → 60, Pink → 70.
     *
     * @return list<array{key:string,label:string,groi:float|int}>
     */
    public static function sharedZeroSoldPrcDefaults(): array
    {
        return [
            ['key' => 'red', 'label' => 'Red Dil (<25%)', 'groi' => 50],
            ['key' => 'green', 'label' => 'Green Dil (25–50%)', 'groi' => 60],
            ['key' => 'pink', 'label' => 'Pink Dil (50%+)', 'groi' => 70],
        ];
    }

    /**
     * Dil% slabs → Target SGROI% (per-page store `{channel}_dil_vs_sgroi`).
     * Same Dil bands as Dil vs PRMT. First-time: 70, then −1 each slab.
     *
     * @return list<array{key:string,label:string,sgroi:float|int}>
     */
    public static function sharedDilSgroiDefaults(): array
    {
        $rules = [];
        $sgroi = 70;
        for ($min = 0; $min < 24; $min += 3) {
            $max = $min + 3;
            $rules[] = [
                'key' => $min.'-'.$max,
                'label' => $min === 0 ? '0.01–3%' : ($min.'–'.$max.'%'),
                'sgroi' => $sgroi,
            ];
            $sgroi -= 1;
        }
        $rules[] = ['key' => '24-25', 'label' => '24–25%', 'sgroi' => $sgroi];

        return $rules;
    }

    /** Every Sprc Dil page uses Target NROI% (Ads%=0 → same $ as GROI). */
    private function dilTargetMetric(string $channel): string
    {
        return 'nroi';
    }

    private function normalizeRulesChannel(string $channel): ?string
    {
        $channel = strtolower(trim($channel));
        if (preg_match('/^[a-z0-9_]{2,40}$/', $channel) !== 1) {
            return null;
        }
        if ($this->promo->isSupported($channel)) {
            return $channel;
        }
        if (in_array($channel, ['amazon', 'pef', 'vinted', 'instagram', 'depop', 'alibaba', 'macy', 'newtemuone', 'newtemutwo'], true)) {
            return $channel;
        }

        return null;
    }

    /**
     * >0 Sold Dil color → % of Std Prc (increase or decrease).
     *
     * @return list<array{key:string,label:string,pct:float|int,dir:string}>
     */
    private function defaultGtSoldPrcRules(): array
    {
        return [
            ['key' => 'gt-sold-red', 'label' => 'Red Dil (<25%)', 'pct' => 0, 'dir' => 'increase'],
            ['key' => 'gt-sold-green', 'label' => 'Green Dil (25–50%)', 'pct' => 0, 'dir' => 'increase'],
            ['key' => 'gt-sold-pink', 'label' => 'Pink Dil (50%+)', 'pct' => 0, 'dir' => 'increase'],
        ];
    }

    /**
     * Same slabs as PEF_CVR_CPN_DEFAULTS / pefDefaultCvrCpnRules.
     * No 0% CVR slab — CVR ≤ 0 maps to 0 CPN/Disc on every channel.
     *
     * @return list<array{key:string,label:string,cpn:float|int}>
     */
    private function defaultCvrCpnRules(string $channel = ''): array
    {
        return [
            ['key' => '0.01-1', 'label' => '0.01–1%', 'cpn' => 9],
            ['key' => '1-1.5', 'label' => '1–1.5%', 'cpn' => 8],
            ['key' => '1.5-2', 'label' => '1.5–2%', 'cpn' => 7],
            ['key' => '2-3', 'label' => '2–3%', 'cpn' => 6],
            ['key' => '3-4', 'label' => '3–4%', 'cpn' => 5],
            ['key' => '4-5', 'label' => '4–5%', 'cpn' => 4],
            ['key' => '5-6', 'label' => '5–6%', 'cpn' => 3],
            ['key' => '6-6.5', 'label' => '6–6.5%', 'cpn' => 2],
            ['key' => '6.5-7', 'label' => '6.5–7%', 'cpn' => 1],
            ['key' => 'gt-7', 'label' => '> 7%', 'cpn' => 0],
        ];
    }

    /**
     * @param  list<array{key:string,label:string}>  $defaults
     * @param  list<string>  $extraKeys
     */
    private function loadRules(string $channelName, array $defaults, string $valueKey, array $extraKeys = []): JsonResponse
    {
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', $channelName)
            ->first();
        $saved = is_array($row?->visibility) ? $row->visibility : null;
        if (! is_array($saved) || $saved === []) {
            return response()->json([
                'success' => true,
                'is_default' => true,
                'rules' => $defaults,
            ]);
        }

        $byKey = [];
        foreach ($saved as $item) {
            if (! is_array($item)) {
                continue;
            }
            $k = (string) ($item['key'] ?? '');
            if ($k !== '') {
                $byKey[$k] = $item;
            }
        }

        $rules = [];
        $matched = 0;
        foreach ($defaults as $def) {
            $k = $def['key'];
            if (isset($byKey[$k])) {
                $matched++;
            }
            $raw = $byKey[$k][$valueKey] ?? null;
            // CVR disc historically accepted cpn as alias
            if ($valueKey === 'disc' && $raw === null) {
                $raw = $byKey[$k]['cpn'] ?? null;
            }
            $val = is_numeric($raw) ? (float) $raw : $def[$valueKey];
            $rule = [
                'key' => $k,
                'label' => $def['label'],
                $valueKey => $val,
            ];
            $this->mergeRuleExtras($rule, $def, $byKey[$k] ?? null, $extraKeys);
            $rules[] = $rule;
        }

        return response()->json([
            'success' => true,
            'is_default' => $matched === 0,
            'rules' => $rules,
        ]);
    }

    /** @return list<string> */
    public static function zeroSoldMinRoiChannels(): array
    {
        return ['shopify_b2c'];
    }

    public static function channelUsesZeroSoldMinRoi(string $channel): bool
    {
        return in_array($channel, self::zeroSoldMinRoiChannels(), true);
    }

    public static function zeroSoldMinRoiStore(string $channel): string
    {
        $channel = $channel === 'macy' ? 'macys' : $channel;

        return $channel.'_zero_sold_min_roi';
    }

    public static function zeroSoldMinRoiFromStore(string $channel): float
    {
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', self::zeroSoldMinRoiStore($channel))
            ->first();
        $saved = is_array($row?->visibility) ? $row->visibility : [];
        $raw = $saved['min_roi'] ?? null;

        return is_numeric($raw) ? max(0.0, (float) $raw) : 0.0;
    }

    public static function shopifyB2cZeroSoldMinRoiStore(): string
    {
        return self::zeroSoldMinRoiStore('shopify_b2c');
    }

    public static function shopifyB2cZeroSoldMinRoiFromStore(): float
    {
        return self::zeroSoldMinRoiFromStore('shopify_b2c');
    }

    private function loadZeroSoldMinRoi(string $channel): float
    {
        return self::zeroSoldMinRoiFromStore($channel);
    }

    private function persistZeroSoldMinRoi(string $channel, mixed $raw): float
    {
        $minRoi = is_numeric($raw) ? max(0.0, round((float) $raw, 2)) : 0.0;
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::zeroSoldMinRoiStore($channel)],
            ['visibility' => ['min_roi' => $minRoi], 'column_order' => ['min_roi']]
        );

        return $minRoi;
    }

    /**
     * @param  list<array{key:string,label:string}>  $defaults
     * @param  list<array<string, mixed>>  $incoming
     * @param  list<string>  $extraKeys
     * @return list<array{key:string,label:string}>
     */
    private function persistRules(string $channelName, array $defaults, array $incoming, string $valueKey, array $extraKeys = []): array
    {
        $byKey = [];
        foreach ($incoming as $item) {
            if (! is_array($item)) {
                continue;
            }
            $k = (string) ($item['key'] ?? '');
            if ($k !== '') {
                $byKey[$k] = $item;
            }
        }

        $rules = [];
        foreach ($defaults as $def) {
            $k = $def['key'];
            $raw = $byKey[$k][$valueKey] ?? null;
            if ($valueKey === 'disc' && $raw === null) {
                $raw = $byKey[$k]['cpn'] ?? null;
            }
            $val = is_numeric($raw) ? round((float) $raw, 2) : (float) $def[$valueKey];
            if ($val < 0) {
                $val = 0;
            }
            $rule = [
                'key' => $k,
                'label' => $def['label'],
                $valueKey => $val,
            ];
            $this->mergeRuleExtras($rule, $def, $byKey[$k] ?? null, $extraKeys);
            $rules[] = $rule;
        }

        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => $channelName],
            ['visibility' => $rules, 'column_order' => array_column($rules, 'key')]
        );

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @param  array<string, mixed>  $def
     * @param  array<string, mixed>|null  $saved
     * @param  list<string>  $extraKeys
     */
    private function mergeRuleExtras(array &$rule, array $def, ?array $saved, array $extraKeys): void
    {
        foreach ($extraKeys as $ek) {
            $raw = is_array($saved) ? ($saved[$ek] ?? null) : null;
            if ($raw === null) {
                $raw = $def[$ek] ?? null;
            }
            if ($ek === 'dir') {
                $dir = strtolower(trim((string) ($raw ?? '')));
                $rule[$ek] = in_array($dir, ['increase', 'decrease'], true)
                    ? $dir
                    : (string) ($def[$ek] ?? 'increase');
                continue;
            }
            $rule[$ek] = $raw;
        }
    }

    private function nullablePct(mixed $val): ?float
    {
        if ($val === null || $val === '' || ! is_numeric($val)) {
            return null;
        }

        return round((float) $val, 2);
    }
}
