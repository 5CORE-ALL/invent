<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\AmazonSalesController;
use App\Models\AmazonDatasheet;
use App\Models\AmazonOrder;
use App\Models\ChannelMaster;
use App\Models\ChannelTabulatorColumnSetting;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Services\AmazonDilPriceCouponPushService;
use App\Services\Support\AmazonDilPriceCouponPushStore;
use App\Support\AmazonDilPriceCoupon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Promotions — Tabulator of active channels from channel_master
 * (same source as /all-marketplace-master Active Channels Master).
 *
 * Column order:
 *   Img | Channels | Status | <dynamic columns…> | Notes and Remarks | Edit (pen)
 *
 * Dynamic columns live in promotion_columns; their per-channel values and the
 * Notes and Remarks text live in promotion_channel_data.
 */
class PromotionsController extends Controller
{
    public function index()
    {
        return view('market-places.promotions');
    }

    /**
     * Whether a seller can issue a coupon on a marketplace. Matched on the
     * normalized channel name by prefix (so "Temu 2", "eBay 3" etc. follow their
     * parent). Channels not listed return null (shown as "—", not guessed).
     *
     * Auto-fills any dynamic column whose header contains "coupon"; a manual
     * Yes/No saved from the pen button overrides it.
     */
    private const COUPON_SUPPORT = [
        // Sellers can create coupons / promo codes.
        // Checked against seller docs (Oct 2026): newegg (Seller Portal > Marketing > Promotion Code),
        // macys (Mirakl seller promotions with promo_code), walmart (Promo Code / Extra Savings
        // discounts, eligibility applies), temu (Marketing Center > Coupons), shein (store coupons;
        // may need account permission).
        'amazon' => true,
        'ebay' => true,
        'shopify' => true,
        'tiktok' => true,
        'aliexpress' => true,
        'faire' => true,
        'etsy' => true,
        'reverb' => true,
        'google' => true,
        'newegg' => true,
        'macy' => true,       // matches "Macy", "Macy's", "Macys"
        'walmart' => true,
        'temu' => true,
        'shein' => true,
        // Confirmed no seller-created coupons
        'wayfair' => false,   // suppliers only join Wayfair-run promotions
        'mercari' => false,   // platform-issued coupons only
        'poshmark' => false,  // no seller coupon codes
        // Not confirmed either way -> left out so they show "—" (unknown) instead of a guessed ✖:
        // bestbuy (sellers set a Discount Price, no promo code found), doba, purchasingpower,
        // pls, depop, vinted, instagram.
    ];

    private function couponSupport(string $channel): ?bool
    {
        $key = preg_replace('/[^a-z0-9]/', '', strtolower($channel));
        foreach (self::COUPON_SUPPORT as $prefix => $allowed) {
            if (str_starts_with($key, $prefix)) {
                return $allowed;
            }
        }

        return null;
    }

    /**
     * Channels that have the "EL30 Dil % Coupons" rule modal
     * (partials/ebay-zero-sold-coupon). Value = the partial's channel key.
     * Exact match on the normalized channel name.
     */
    private const COUPON_RULE_MODAL = [
        'ebay' => 'ebay1',
        'ebay1' => 'ebay1',
        'ebay2' => 'ebay2',
        'ebaytwo' => 'ebay2',
        'ebay3' => 'ebay3',
        'ebaythree' => 'ebay3',
        // Amazon: Dil % × Price coupon rule (partials/amazon-dil-price-coupon)
        'amazon' => 'amazon',
    ];

    private function couponRuleModal(string $channel): ?string
    {
        $key = preg_replace('/[^a-z0-9]/', '', strtolower($channel));

        return self::COUPON_RULE_MODAL[$key] ?? null;
    }

    /**
     * Channels that get the "Prmt%" column (Dil vs PRMT rule + applied/total SKU badge),
     * same as the Prmt% button on /ebay-tabulator-view. Value = ChannelPromoPricingService key.
     * Exact match on the normalized channel name.
     */
    private const PRMT_RULE_CHANNEL = [
        'ebay' => 'ebay1',
        'ebay1' => 'ebay1',
        'ebay2' => 'ebay2',
        'ebaytwo' => 'ebay2',
        'ebay3' => 'ebay3',
        'ebaythree' => 'ebay3',
        // Amazon: PRMT% / S PRC live on amazon_data_view (applied by amazon:dil-prmt-auto-push).
        'amazon' => 'amazon',
        // Temu 1/2/3: saved PRMT% only (Temu prices come from Std Prc vs Dil; nothing is pushed to Temu).
        'temu' => 'temu',
        'temu1' => 'temu',
        'temu2' => 'temu2',
        'temu3' => 'temu3',
        // Shopify B2B / B2C and SHEIN: Dil → PRMT% slab → percentage-off promotion (ChannelSlabPromoService).
        'shopifyb2b' => 'shopify_b2b',
        'business5coreb2b' => 'shopify_b2b',
        'business5core' => 'shopify_b2b',
        'b5cb2b' => 'shopify_b2b',
        'shopify' => 'shopify_b2c',
        'shopifyb2c' => 'shopify_b2c',
        'shein' => 'shein',
        // TikTok 1 / 2: only the PRMT% is saved (a TikTok discount is an activity with an end date).
        'tiktok' => 'tiktok',
        'tiktok1' => 'tiktok',
        'tiktokshop' => 'tiktok',
        'tiktok2' => 'tiktok2',
        // Best Buy: Dil → PRMT% slab → Mirakl discount price with dates (BestBuyPromotionService).
        'bestbuy' => 'bestbuy',
        'bestbuyusa' => 'bestbuy',
        // Macy's (also Mirakl): same slab → discount price with dates (MacysPromotionService).
        'macy' => 'macys',
        'macys' => 'macys',
        // Newegg.com: Dil → PRMT% slab (saved). Live promotion submission (ITEM_PROMOTION_DATA) is DISABLED: unsupported through the
        // documented API (see App\Support\NeweggPromoGuard / config/newegg_promotion.php).
        'newegg' => 'newegg',
        'neweggb2c' => 'newegg',
        'neweggcom' => 'newegg',
        // Doba: SPU-level Dil → PRMT% slab → a Doba sale (30+ days) for SPUs that have none; runs only on Save & Apply (DobaSlabPromoService).
        'doba' => 'doba',
    ];

    private function prmtRuleChannel(string $channel): ?string
    {
        $key = preg_replace('/[^a-z0-9]/', '', strtolower($channel));

        return self::PRMT_RULE_CHANNEL[$key] ?? null;
    }

    /**
     * Promotion ON/OFF switch of a channel (Promotions page "Promo" column). Default ON.
     * OFF = Save & Apply and the slab promo job do nothing for the channel; PRMT% / promos already live are not touched.
     * Stored in channel_tabulator_column_settings as "<channel>_promotion_enabled" (Best Buy pricing page uses the same key).
     */
    public static function isChannelPromoEnabled(string $channel): bool
    {
        $channel = strtolower(trim($channel));
        try {
            $row = ChannelTabulatorColumnSetting::query()
                ->where('channel_name', $channel.'_promotion_enabled')
                ->first();
        } catch (\Throwable) {
            return true;
        }
        $vis = is_array($row?->visibility) ? $row->visibility : null;
        if (! is_array($vis) || ! array_key_exists('enabled', $vis)) {
            return true;
        }

        return filter_var($vis['enabled'], FILTER_VALIDATE_BOOLEAN);
    }

    public function savePromoSwitch(Request $request)
    {
        $channel = strtolower(trim((string) $request->input('channel', '')));
        if (! in_array($channel, array_values(array_unique(self::PRMT_RULE_CHANNEL)), true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }
        $enabled = filter_var($request->input('enabled'), FILTER_VALIDATE_BOOLEAN);
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => $channel.'_promotion_enabled'],
            ['visibility' => ['enabled' => $enabled], 'column_order' => []]
        );

        $ending = false;
        if (! $enabled && \App\Services\ChannelSlabPromoService::isSupported($channel)) {
            $ending = self::endLivePromosInBackground($channel);
        }

        return response()->json(['success' => true, 'channel' => $channel, 'enabled' => $enabled, 'ending_live' => $ending]);
    }

    /**
     * Promo switch OFF: end the live slab promotions of the channel (background job, regular price comes back).
     * Hand-made promotions are left alone. Returns true when the job was started.
     */
    public static function endLivePromosInBackground(string $channel): bool
    {
        try {
            $php = PHP_BINARY ?: 'php';
            if (stripos($php, 'fpm') !== false || stripos($php, 'cgi') !== false) {
                $cli = trim((string) shell_exec('command -v php 2>/dev/null'));
                if ($cli !== '') {
                    $php = $cli;
                }
            }
            $cmd = escapeshellarg($php).' '.escapeshellarg(base_path('artisan')).' promo:slab-apply '.escapeshellarg($channel).' --end-all';
            $log = storage_path('logs/'.$channel.'-dil-prmt-apply-manual.log');
            if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
                pclose(popen('start /B '.$cmd, 'r'));
            } else {
                pclose(popen('nohup '.$cmd.' >> '.escapeshellarg($log).' 2>&1 &', 'r'));
            }

            return true;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('End live promos failed to start', ['channel' => $channel, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Channels that can join Temu's promotion activities (TemuPromotionsController).
     * Exact match on the normalized channel name; value = the controller's channel key.
     */
    private const TEMU_PROMO_CHANNEL = [
        'temu' => 'temu',
        'temu1' => 'temu',
        'temu2' => 'temu2',
        'temu3' => 'temu3',
    ];

    private function temuPromoChannel(string $channel): ?string
    {
        $key = preg_replace('/[^a-z0-9]/', '', strtolower($channel));

        return self::TEMU_PROMO_CHANNEL[$key] ?? null;
    }

    /** TikTok Shop 1 / 2 can run percentage-off (DIRECT_DISCOUNT) activities (TikTokPromotionsController). */
    private const TIKTOK_PROMO_CHANNEL = [
        'tiktok' => 'tiktok',
        'tiktok1' => 'tiktok',
        'tiktokshop' => 'tiktok',
        'tiktok2' => 'tiktok2',
    ];

    private function tiktokPromoChannel(string $channel): ?string
    {
        $key = preg_replace('/[^a-z0-9]/', '', strtolower($channel));

        return self::TIKTOK_PROMO_CHANNEL[$key] ?? null;
    }

    /** Shopify B2C (main store): real Shopify automatic discount (ShopifyB2cPromotionsController). */
    private function b2cPromoChannel(string $channel): bool
    {
        $key = preg_replace('/[^a-z0-9]/', '', strtolower($channel));

        return in_array($key, ['shopify', 'shopifyb2c'], true);
    }

    /** SHEIN: % off as a lower sale price via product/price/save (SheinPromotionsController). */
    private function sheinPromoChannel(string $channel): bool
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($channel)) === 'shein';
    }

    /** Shopify B2B (business5core.com): % off as a lower special price (ShopifyB2bPromotionsController). */
    private function b2bPromoChannel(string $channel): bool
    {
        $key = preg_replace('/[^a-z0-9]/', '', strtolower($channel));

        return in_array($key, ['shopifyb2b', 'business5coreb2b', 'business5core', 'b5cb2b'], true);
    }

    /**
     * "Save & Apply" on the Prmt% modal. The rules themselves are saved by
     * POST /channel-promo-pricing/{channel}/dil-prmt; this starts the same headless job the eBay pages use
     * (ebay:dil-prmt-auto-apply): listing Dil → shared PRMT% slab → saved PRMT% on every SKU → markdown-sale push.
     * It loads the whole tabulator, so it runs in the background and the page polls the badge.
     */
    public function prmtApply(Request $request)
    {
        $channel = strtolower(trim((string) $request->input('channel', '')));
        if (! in_array($channel, array_values(array_unique(self::PRMT_RULE_CHANNEL)), true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        if (! self::isChannelPromoEnabled($channel)) {
            return response()->json([
                'success' => false,
                'message' => 'Promotion is switched OFF for '.$channel.'. Turn the Promo switch ON to apply.',
            ], 409);
        }

        // Only probing the job's own lock: the command takes it again when it starts.
        $isTemu = str_starts_with($channel, 'temu');
        $isSlab = \App\Services\ChannelSlabPromoService::isSupported($channel);
        $isDoba = $channel === 'doba';
        $lockName = $channel === 'amazon'
            ? 'amazon-dil-prmt-auto-push-run'
            : ($isTemu ? 'temu-dil-prmt-apply-run-'.$channel : ($isDoba ? 'doba-slab-promo-run' : ($isSlab ? 'channel-slab-promo-run-'.$channel : 'ebay-dil-prmt-auto-apply-run-'.$channel)));
        $lock = \Illuminate\Support\Facades\Cache::lock($lockName, 1800);
        if (! $lock->get()) {
            return response()->json([
                'success' => true,
                'running' => true,
                'message' => 'An apply is already running for '.$channel.'. The badge will update when it finishes.',
            ]);
        }
        $lock->release();

        // eBay: PRMT% saved on every SKU + markdown-sale push.
        // Amazon: PRMT% + S PRC saved and changed prices pushed to Amazon immediately (no --skip-push).
        // Temu: PRMT% saved on every SKU, then the eligible SKUs are enrolled in Lightning deals (temu:lightning-slab).
        // Shopify B2B / B2C / SHEIN: PRMT% saved and the live promotion follows it. TikTok: PRMT% saved only.
        // Newegg promotion submissions are disabled: Save & Apply only saves PRMT% (no --push), the command would block it anyway.
        $neweggBlocked = $channel === 'newegg' && ! \App\Support\NeweggPromoGuard::enabled();
        $artisanCmd = $channel === 'amazon'
            ? 'amazon:dil-prmt-auto-push'
            : ($isTemu
                ? 'temu:dil-prmt-apply '.escapeshellarg($channel).' --lightning'
                : ($isDoba
                    ? 'promo:doba-slab --apply'    // only runs when Save & Apply is clicked: saves PRMT% and creates Doba sales for SPUs without one
                    : ($isSlab
                    ? 'promo:slab-apply '.escapeshellarg($channel).(\App\Services\ChannelSlabPromoService::pushes($channel) && ! $neweggBlocked ? ' --push' : '')
                    : 'ebay:dil-prmt-auto-apply '.escapeshellarg($channel))));

        try {
            $php = PHP_BINARY ?: 'php';
            if (stripos($php, 'fpm') !== false || stripos($php, 'cgi') !== false) {
                $cli = trim((string) shell_exec('command -v php 2>/dev/null'));
                if ($cli !== '') {
                    $php = $cli;
                }
            }
            $artisan = base_path('artisan');
            $log = storage_path('logs/'.$channel.'-dil-prmt-apply-manual.log');
            if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
                pclose(popen('start /B '.escapeshellarg($php).' '.escapeshellarg($artisan).' '.$artisanCmd, 'r'));
            } else {
                // pclose(popen) returns immediately; exec() can wait for the worker on macOS/XAMPP.
                pclose(popen('nohup '.escapeshellarg($php).' '.escapeshellarg($artisan)
                    .' '.$artisanCmd
                    .' >> '.escapeshellarg($log).' 2>&1 &', 'r'));
            }

            if ($neweggBlocked) {
                \Illuminate\Support\Facades\Log::warning('Newegg promotion submission blocked', [
                    'entry_point' => 'PromotionsController::prmtApply', 'user' => optional($request->user())->email,
                ]);
            }

            return response()->json([
                'success' => true,
                'running' => false,
                'blocked' => $neweggBlocked,
                'message' => $neweggBlocked
                    ? 'Saving Dil→PRMT% on every newegg SKU in the background. NO promotion is submitted to Newegg: it is unsupported through the documented API (a feed only creates a deal request).'
                    : ($channel === 'amazon'
                    ? 'Applying Dil→PRMT% and S PRC and pushing changed prices to Amazon now in the background.'
                    : ($isTemu
                        ? 'Saving Dil→PRMT% on every '.$channel.' SKU and enrolling the eligible SKUs in the not-started Lightning deals in the background.'
                        : ($isDoba
                            ? 'Saving Dil→PRMT% (per SPU) on every Doba SKU and creating Doba sales (30 days) for the SPUs in a slab above 0% that have no sale yet, in the background.'
                            : ($isSlab
                            ? (\App\Services\ChannelSlabPromoService::pushes($channel)
                                ? 'Saving Dil→PRMT% on every '.$channel.' SKU and applying the percentage-off promotions on the live channel in the background.'
                                : 'Saving Dil→PRMT% on every '.$channel.' SKU in the background (create the TikTok discount from the TikTok Promo popup).')
                            : 'Applying Dil→PRMT% to '.$channel.' in the background.')))),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Promotions Prmt% apply spawn failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Could not start apply: '.$e->getMessage()], 500);
        }
    }

    /**
     * Temu 1 / 2 / 3: Excel sheet (SKU, Discount %) of the Dil-slab discounts, ready to upload to Temu.
     * Built from the saved shared Dil vs PRMT slabs; nothing is sent to Temu.
     */
    public function temuSlabSheet(Request $request)
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $channel = strtolower(trim((string) $request->input('channel', '')));
        if (! \App\Services\TemuSlabSheetService::isSupported($channel)) {
            return response()->json(['success' => false, 'message' => 'channel must be temu, temu2 or temu3'], 422);
        }

        try {
            $path = storage_path('app/temu-slab-sheets/'.\App\Services\TemuSlabSheetService::fileName($channel));
            $res = app(\App\Services\TemuSlabSheetService::class)->write($channel, $path);
            Log::info('Promotions Temu slab sheet', ['channel' => $channel, 'rows' => $res['rows'], 'user' => optional($request->user())->email]);

            return response()->download($path, basename($path), [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'X-Sheet-Rows' => (string) $res['rows'],
                'X-Sheet-Missing-Goods-Id' => (string) $res['missing_goods_id'],
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            Log::warning('Promotions Temu slab sheet failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Could not build the sheet: '.$e->getMessage()], 500);
        }
    }

    /**
     * Dil of every SKU with INV > 0 on a channel (eBay: listing Dil; Amazon: SKU Dil).
     * The Prmt% modal buckets these into its Dil% slabs live, so the Count column follows the numbers being edited.
     * Cached for 5 minutes (eBay loads the whole tabulator); ?refresh=1 skips the cache.
     */
    public function prmtDils(Request $request)
    {
        @ini_set('max_execution_time', '0');
        @set_time_limit(0);

        $channel = strtolower(trim((string) $request->input('channel', '')));
        if (! in_array($channel, array_values(array_unique(self::PRMT_RULE_CHANNEL)), true)) {
            return response()->json(['success' => false, 'message' => 'Unsupported channel'], 422);
        }

        try {
            $cacheKey = 'promotions-prmt-dils:'.$channel;
            if ($request->boolean('refresh')) {
                \Illuminate\Support\Facades\Cache::forget($cacheKey);
            }
            $dils = $this->prmtDilsFor($channel);

            return response()->json(['success' => true, 'channel' => $channel, 'dils' => array_values($dils)]);
        } catch (\Throwable $e) {
            Log::error('Promotions prmt dils failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Dil of every SKU (SPU for Doba, listing for eBay) with INV > 0 for one channel; cached for 5 minutes.
     *
     * @return list<float>
     */
    private function prmtDilsFor(string $channel): array
    {
        return \Illuminate\Support\Facades\Cache::remember('promotions-prmt-dils:'.$channel, 300, function () use ($channel) {
            if ($channel === 'amazon') {
                return app(\App\Services\AmazonDilPrmtAutoPushService::class)->skuDils();
            }
            if (str_starts_with($channel, 'temu')) {
                return app(\App\Services\TemuDilPrmtApplyService::class)->skuDils();
            }
            if ($channel === 'doba') {
                return app(\App\Services\DobaSlabPromoService::class)->spuDils();   // Doba slabs are per SPU
            }
            if (\App\Services\ChannelSlabPromoService::isSupported($channel)) {
                return app(\App\Services\ChannelSlabPromoService::class)->skuDils();
            }

            return app(\App\Services\EbayDilPrmtAutoApplyService::class)->listingDils($channel);
        });
    }

    /**
     * Progress column of one channel: the last run's numbers, unless the channel's slabs were edited after that run (or it
     * never ran). Then it is "stale": the new total (SKUs the slabs now give a discount) and no pushed count.
     *
     * @return array<string, mixed>|null
     */
    private function prmtProgress(string $key): ?array
    {
        // Newegg: no "pushed / total" bar. A feed Newegg accepted is a deal request, not a live promotion, so the column
        // shows the honest status counts instead. The saved progress file is left untouched.
        if ($key === 'newegg') {
            $statuses = [];
            try {
                $statuses = app(\App\Services\NeweggPromotionService::class)->statusSummary();
            } catch (\Throwable $e) {
                Log::warning('Promotions Newegg status summary failed: '.$e->getMessage());
            }

            return [
                'unsupported' => true,
                'pushed' => null,
                'total' => null,
                'state' => 'unsupported',
                'submissions_enabled' => \App\Support\NeweggPromoGuard::enabled(),
                'note' => \App\Support\NeweggPromoGuard::message(),
                'statuses' => $statuses,
                'updated_at' => null,
            ];
        }
        $pushable = str_starts_with($key, 'ebay') || str_starts_with($key, 'temu') || $key === 'doba'
            || \App\Services\ChannelSlabPromoService::pushes($key);
        $p = \App\Support\PromoProgress::read($key);
        if (! $pushable) {
            return $p;
        }
        $rulesSvc = app(\App\Services\PefDilPrmtAutoApplyService::class);
        $rules = $rulesSvc->loadRules($key);
        if ($p !== null && ($p['sig'] ?? '') === \App\Support\PromoProgress::fingerprint($rules)) {
            return $p;
        }
        $total = null;
        try {
            $total = count(array_filter($this->prmtDilsFor($key), static fn ($d) => $rulesSvc->prmtForDil((float) $d, $rules) > 0));
        } catch (\Throwable $e) {
            Log::warning('Promotions progress total failed for '.$key.': '.$e->getMessage());
        }

        return [
            'pushed' => null,
            'total' => $total,
            'state' => 'stale',
            'stale' => true,
            'note' => $p !== null ? 'The slabs changed after the last run' : 'Not applied yet',
            'updated_at' => $p['updated_at'] ?? null,
        ];
    }

    /**
     * Prmt% badge counts per channel: SKUs with PRMT% > 0 / total SKUs.
     * Same rule as the eBay pages' badge (child SKUs only, each SKU counted once;
     * PRMT% read from the channel's data_view PEF_PRMT_PCT).
     */
    public function prmtSummary()
    {
        $out = [];
        try {
            $service = app(\App\Services\ChannelPromoPricingService::class);

            $skus = [];
            ProductMaster::query()
                ->whereRaw("UPPER(TRIM(sku)) NOT LIKE 'PARENT%'")
                ->select(['id', 'sku'])
                ->chunkById(2000, function ($chunk) use (&$skus) {
                    foreach ($chunk as $pm) {
                        $s = strtoupper(trim((string) $pm->sku));
                        if ($s !== '') {
                            $skus[$s] = true;
                        }
                    }
                }, 'id');
            $total = count($skus);

            foreach (array_values(array_unique(self::PRMT_RULE_CHANNEL)) as $key) {
                $modelClass = $key === 'amazon' ? \App\Models\AmazonDataView::class : $service->dataViewModel($key);
                $applied = 0;
                if ($modelClass && Schema::hasTable((new $modelClass)->getTable())) {
                    $seen = [];
                    $modelClass::query()->select(['sku', 'value'])->orderBy('sku')->cursor()->each(
                        function ($row) use (&$applied, &$seen, $skus) {
                            $s = strtoupper(trim((string) $row->sku));
                            if ($s === '' || ! isset($skus[$s]) || isset($seen[$s])) {
                                return;
                            }
                            $seen[$s] = true;
                            $val = is_array($row->value)
                                ? $row->value
                                : (json_decode((string) ($row->value ?? ''), true) ?: []);
                            $pct = $val['PEF_PRMT_PCT'] ?? null;
                            if (is_numeric($pct) && round((float) $pct) > 0) {
                                $applied++;
                            }
                        }
                    );
                }
                $out[$key] = ['applied' => $applied, 'total' => $total, 'progress' => $this->prmtProgress($key)];
            }

            return response()->json(['success' => true, 'data' => (object) $out]);
        } catch (\Throwable $e) {
            Log::error('Promotions prmt summary failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    private function storageReady(): bool
    {
        return Schema::hasTable('promotion_columns') && Schema::hasTable('promotion_channel_data');
    }

    public function data(Request $request)
    {
        try {
            if (! Schema::hasTable('channel_master')) {
                return response()->json(['success' => true, 'data' => [], 'columns' => [], 'count' => 0]);
            }

            $hasLogo = Schema::hasColumn('channel_master', 'logo');
            $hasSellerLink = Schema::hasColumn('channel_master', 'seller_link');
            $hasAlias = Schema::hasColumn('channel_master', 'alias');

            $columns = ['id', 'channel', 'status'];
            if ($hasLogo) {
                $columns[] = 'logo';
            }
            if ($hasSellerLink) {
                $columns[] = 'seller_link';
            }
            if ($hasAlias) {
                $columns[] = 'alias';
            }

            $rows = ChannelMaster::query()
                ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
                ->whereNotNull('channel')
                ->where('channel', '!=', '')
                ->orderBy('channel')
                ->get($columns);

            $dynamicColumns = [];
            $extra = collect();
            if ($this->storageReady()) {
                $dynamicColumns = DB::table('promotion_columns')
                    ->orderBy('position')
                    ->orderBy('id')
                    ->get(['id', 'name'])
                    ->map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->name])
                    ->values()
                    ->all();

                $extra = DB::table('promotion_channel_data')
                    ->whereIn('channel_master_id', $rows->pluck('id'))
                    ->get()
                    ->keyBy('channel_master_id');
            }

            $data = $rows->map(function ($row) use ($hasLogo, $hasSellerLink, $hasAlias, $extra) {
                $stored = $extra->get($row->id);
                $values = $stored && $stored->values ? (json_decode($stored->values, true) ?: []) : [];

                return [
                    'id' => $row->id,
                    'image' => $hasLogo ? ($row->logo ?? null) : null,
                    'channel' => trim((string) $row->channel),
                    'alias' => $hasAlias ? ($row->alias ?? null) : null,
                    'seller_link' => $hasSellerLink ? ($row->seller_link ?? null) : null,
                    'status' => 'Active',
                    'coupon_allowed' => $this->couponSupport((string) $row->channel),
                    'coupon_rule' => $this->couponRuleModal((string) $row->channel),
                    'prmt_rule' => $this->prmtRuleChannel((string) $row->channel),
                    'promo_enabled' => ($pk = $this->prmtRuleChannel((string) $row->channel)) !== null
                        ? self::isChannelPromoEnabled($pk)
                        : null,
                    'temu_promo' => $this->temuPromoChannel((string) $row->channel),
                    'tiktok_promo' => $this->tiktokPromoChannel((string) $row->channel),
                    'b2b_promo' => $this->b2bPromoChannel((string) $row->channel),
                    'b2c_promo' => $this->b2cPromoChannel((string) $row->channel),
                    'shein_promo' => $this->sheinPromoChannel((string) $row->channel),
                    'notes_remarks' => $stored->notes_remarks ?? '',
                    'values' => (object) $values,
                ];
            })->values();

            return response()->json([
                'success' => true,
                'data' => $data,
                'columns' => $dynamicColumns,
                'count' => $data->count(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Promotions data failed: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Create a dynamic column with a user-chosen header name.
     */
    public function storeColumn(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:120',
        ]);

        if (! $this->storageReady()) {
            return response()->json([
                'success' => false,
                'message' => 'Promotions tables are missing. Run php artisan migrate.',
            ], 500);
        }

        $name = trim((string) $request->input('name'));
        if ($name === '') {
            return response()->json(['success' => false, 'message' => 'Column name is required.'], 422);
        }

        $reserved = ['img', 'channels', 'channel', 'status', 'prmt%', 'rule', 'notes and remarks', 'edit'];
        $lower = mb_strtolower($name);
        $exists = DB::table('promotion_columns')->whereRaw('LOWER(name) = ?', [$lower])->exists();
        if ($exists || in_array($lower, $reserved, true)) {
            return response()->json(['success' => false, 'message' => 'A column with this name already exists.'], 422);
        }

        $position = (int) DB::table('promotion_columns')->max('position') + 1;
        $id = DB::table('promotion_columns')->insertGetId([
            'name' => $name,
            'position' => $position,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'column' => ['id' => $id, 'name' => $name],
        ]);
    }

    /**
     * Save Notes and Remarks + every dynamic column value for one channel (pen button).
     */
    public function saveRow(Request $request)
    {
        $request->validate([
            'id' => 'required|integer|exists:channel_master,id',
            'notes_remarks' => 'nullable|string|max:5000',
            'values' => 'nullable|array',
            'values.*' => 'nullable|string|max:2000',
        ]);

        if (! $this->storageReady()) {
            return response()->json([
                'success' => false,
                'message' => 'Promotions tables are missing. Run php artisan migrate.',
            ], 500);
        }

        $validIds = DB::table('promotion_columns')->pluck('id')->map(fn ($v) => (string) $v)->all();
        $values = [];
        foreach ((array) $request->input('values', []) as $columnId => $value) {
            if (in_array((string) $columnId, $validIds, true)) {
                $values[(string) $columnId] = $value === null ? '' : (string) $value;
            }
        }

        $channelId = $request->integer('id');
        $notes = (string) $request->input('notes_remarks', '');

        DB::table('promotion_channel_data')->updateOrInsert(
            ['channel_master_id' => $channelId],
            [
                'notes_remarks' => $notes,
                'values' => json_encode((object) $values),
                'updated_at' => now(),
            ]
        );

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $channelId,
                'notes_remarks' => $notes,
                'values' => (object) $values,
            ],
        ]);
    }

    // ------------------------------------------------------------------
    // Amazon: Dil % × Price coupon rule (SKU based)
    // ------------------------------------------------------------------

    private const AMAZON_COUPON_SETTING = 'amazon_dil_price_coupon';

    private const AMAZON_COUPON_HISTORY = 'amazon_dil_price_coupon_history';

    private const AMAZON_COUPON_HISTORY_DAYS = 400;

    /**
     * Saved rule rows (or the defaults, all off) + SKU rows + daily count history.
     * SKU row = [A L30, INV, Amazon price]; the page derives Dil % = A L30 ÷ INV × 100.
     */
    public function amazonCouponShow()
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        try {
            $rules = $this->amazonCouponRules();
            $skus = $this->amazonCouponSkus();

            // Record today's per-rule SKU counts (last write of the day wins).
            if ($skus !== []) {
                $this->recordAmazonCouponCounts($this->amazonCouponServerCounts($rules, $skus));
            }

            return response()->json([
                'success' => true,
                'slabs' => $rules,
                'skus' => $skus,
                'today' => now()->toDateString(),
                'days' => $this->amazonCouponHistoryDays(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Promotions Amazon coupon load failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Save the rule rows. Optional counts = [{dmin,dmax,pmin,pmax,count}] (the page's live
     * per-rule SKU counts) are stored as today's history point.
     * Saving only stores the rule; pushing is the separate "Push to Amazon" action.
     */
    public function amazonCouponSave(Request $request)
    {
        $request->validate([
            'slabs' => 'required|array|min:1|max:'.AmazonDilPriceCoupon::MAX_RULES,
            'counts' => 'nullable|array|max:'.AmazonDilPriceCoupon::MAX_RULES,
        ]);

        $rules = AmazonDilPriceCoupon::normalize($request->input('slabs'));
        if ($rules === []) {
            return response()->json(['success' => false, 'message' => 'No valid rules.'], 422);
        }

        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::AMAZON_COUPON_SETTING],
            ['visibility' => ['slabs' => $rules], 'column_order' => []]
        );

        $counts = [];
        foreach ((array) $request->input('counts', []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            foreach (['dmin', 'dmax', 'pmin', 'pmax', 'count'] as $field) {
                if (! is_numeric($row[$field] ?? null)) {
                    continue 2;
                }
            }
            $dmin = (float) $row['dmin'];
            $dmax = (float) $row['dmax'];
            $pmin = (float) $row['pmin'];
            $pmax = (float) $row['pmax'];
            if ($dmax < $dmin) {
                [$dmin, $dmax] = [$dmax, $dmin];
            }
            if ($pmax < $pmin) {
                [$pmin, $pmax] = [$pmax, $pmin];
            }
            $counts[AmazonDilPriceCoupon::ruleKey($dmin, $dmax, $pmin, $pmax)] = max(0, (int) $row['count']);
        }
        if ($counts !== []) {
            $this->recordAmazonCouponCounts($counts);
        }

        return response()->json([
            'success' => true,
            'slabs' => $rules,
            'today' => now()->toDateString(),
            'days' => $this->amazonCouponHistoryDays(),
        ]);
    }

    /**
     * @return list<array{dmin:float,dmax:float,pmin:float,pmax:float,pct:int}>
     */
    private function amazonCouponRules(): array
    {
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', self::AMAZON_COUPON_SETTING)
            ->first();
        $vis = is_array($row?->visibility) ? $row->visibility : [];
        $rules = AmazonDilPriceCoupon::normalize($vis['slabs'] ?? null);

        return $rules !== [] ? $rules : AmazonDilPriceCoupon::defaults();
    }

    /**
     * @return array<string, array<string, int>>
     */
    private function amazonCouponHistoryDays(): array
    {
        $row = ChannelTabulatorColumnSetting::query()
            ->where('channel_name', self::AMAZON_COUPON_HISTORY)
            ->first();
        $vis = is_array($row?->visibility) ? $row->visibility : [];
        $days = is_array($vis['days'] ?? null) ? $vis['days'] : [];
        ksort($days);

        return $days;
    }

    /**
     * @param  array<string, int>  $counts  rule key => SKU count
     */
    private function recordAmazonCouponCounts(array $counts): void
    {
        $today = now()->toDateString();

        DB::transaction(function () use ($counts, $today) {
            $row = ChannelTabulatorColumnSetting::query()
                ->where('channel_name', self::AMAZON_COUPON_HISTORY)
                ->lockForUpdate()
                ->first();
            $vis = $row && is_array($row->visibility) ? $row->visibility : [];
            $days = is_array($vis['days'] ?? null) ? $vis['days'] : [];
            $days[$today] = array_merge(is_array($days[$today] ?? null) ? $days[$today] : [], $counts);
            ksort($days);
            if (count($days) > self::AMAZON_COUPON_HISTORY_DAYS) {
                $days = array_slice($days, -self::AMAZON_COUPON_HISTORY_DAYS, null, true);
            }
            ChannelTabulatorColumnSetting::query()->updateOrCreate(
                ['channel_name' => self::AMAZON_COUPON_HISTORY],
                ['visibility' => ['days' => $days], 'column_order' => []]
            );
        });
    }

    /**
     * @param  list<array{dmin:float,dmax:float,pmin:float,pmax:float,pct:int}>  $rules
     * @param  list<array{0:int,1:float,2:float}>  $skus
     * @return array<string, int>
     */
    private function amazonCouponServerCounts(array $rules, array $skus): array
    {
        $totals = array_fill(0, count($rules), 0);
        foreach ($skus as [$l30, $inv, $price]) {
            $i = AmazonDilPriceCoupon::matchIndex((float) $l30, (float) $inv, (float) $price, $rules);
            if ($i >= 0) {
                $totals[$i]++;
            }
        }
        $out = [];
        foreach ($rules as $i => $rule) {
            $out[AmazonDilPriceCoupon::ruleKey($rule['dmin'], $rule['dmax'], $rule['pmin'], $rule['pmax'])] = $totals[$i];
        }

        return $out;
    }

    /**
     * Amazon.com listing price (our offer) by SKU; same source the Amazon grid prefers.
     *
     * @return array<string, float>
     */
    private function amazonSitePrices(): array
    {
        if (! Schema::hasTable('amazon_buybox_data')) {
            return [];
        }
        $map = [];
        foreach (\App\Models\AmazonBuyboxData::applyFreshSitePrice(DB::table('amazon_buybox_data'))->get(['sku', 'our_listing_price']) as $row) {
            $sku = strtoupper(trim(str_replace("\xC2\xA0", ' ', (string) $row->sku)));
            if ($sku === '') {
                continue;
            }
            $price = round((float) $row->our_listing_price, 2);
            $map[$sku] = $price;
            $compact = AmazonDatasheet::normalizeSkuForLookup($sku);
            if ($compact !== '') {
                $map[$compact] = $price;
            }
        }

        return $map;
    }

    /**
     * One row per SKU that can take part: [A L30, INV, price]. Parents, INV = 0 and SKUs
     * without an Amazon price are left out.
     *
     * @return list<array{0:int,1:float,2:float}>
     */
    private function amazonCouponSkus(): array
    {
        return array_map(
            static fn (array $r) => [$r['l30'], $r['inv'], $r['price']],
            $this->amazonCouponSkuRows()
        );
    }

    /**
     * Same SKUs as amazonCouponSkus(), with their names (needed to push).
     * seller_sku = the Amazon datasheet SKU when there is one, else the product SKU.
     *
     * @return list<array{sku:string,seller_sku:string,l30:int,inv:float,price:float}>
     */
    private function amazonCouponSkuRows(): array
    {
        $productSkus = ProductMaster::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->pluck('sku')
            ->filter(fn ($s) => ! str_contains(strtoupper((string) $s), 'PARENT'))
            ->unique()
            ->values()
            ->all();
        if ($productSkus === []) {
            return [];
        }

        $shopify = ShopifySku::mapByProductSkus($productSkus);
        $sheetsBySku = AmazonDatasheet::groupedByNormalizedSku();
        $sitePrices = $this->amazonSitePrices();

        $l30BySku = [];
        try {
            [$start, $end] = AmazonOrder::dailySalesL30Window(AmazonSalesController::DAILY_SALES_WINDOW_DAYS);
            $l30BySku = AmazonOrder::unitsSoldBySkuForWindow($start, $end);
        } catch (\Throwable $e) {
            Log::warning('Promotions Amazon coupon: A L30 units failed: '.$e->getMessage());
        }

        $out = [];
        foreach ($productSkus as $sku) {
            $inv = (float) ($shopify[$sku]->inv ?? 0);
            if (! ($inv > 0)) {
                continue;
            }

            $clean = strtoupper(str_replace("\xC2\xA0", ' ', trim((string) $sku)));
            $lookupKey = str_replace(' ', '', $clean);
            $sheetKey = AmazonDatasheet::normalizeSkuForLookup((string) $sku);
            $sheet = AmazonDatasheet::pickBestForProductSku(
                (string) $sku,
                $sheetsBySku->get($sheetKey)
                    ?? $sheetsBySku->get($lookupKey)
                    ?? $sheetsBySku->get($clean)
            );

            $price = $sheet ? (float) ($sheet->price ?? 0) : 0.0;
            $site = $sitePrices[strtoupper(trim((string) $sku))] ?? $sitePrices[$clean] ?? $sitePrices[$sheetKey] ?? null;
            if ($site !== null && $site > 0) {
                $price = $site;
            }
            if (! ($price > 0)) {
                continue;
            }

            $l30 = AmazonOrder::unitsSoldForProductSku((string) $sku, $l30BySku, $sheet->sku ?? null);
            $out[] = [
                'sku' => (string) $sku,
                'seller_sku' => trim((string) ($sheet->sku ?? $sku)),
                'l30' => (int) $l30,
                'inv' => round($inv, 2),
                'price' => round($price, 2),
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Amazon: push the rule through the API
    // ------------------------------------------------------------------

    /**
     * Dry run: what a push would do right now (saved rules). No Amazon calls, no writes.
     */
    public function amazonCouponPushPreview()
    {
        @ini_set('memory_limit', '768M');
        @set_time_limit(300);

        try {
            $plan = app(AmazonDilPriceCouponPushService::class)
                ->plan($this->amazonCouponSkuRows(), $this->amazonCouponRules());

            return response()->json(['success' => true, 'summary' => $plan['summary']]);
        } catch (\Throwable $e) {
            Log::error('Promotions Amazon coupon push preview failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Queue the push and start the background worker. Uses the SAVED rules, recomputed now.
     */
    public function amazonCouponPushStart(Request $request)
    {
        @ini_set('memory_limit', '768M');
        @set_time_limit(300);

        $store = new AmazonDilPriceCouponPushStore;
        if ($store->isActive($store->load())) {
            return response()->json(['success' => false, 'message' => 'A push is already running.'] + $store->toApiResponse($store->load()), 409);
        }

        try {
            $plan = app(AmazonDilPriceCouponPushService::class)
                ->plan($this->amazonCouponSkuRows(), $this->amazonCouponRules());
        } catch (\Throwable $e) {
            Log::error('Promotions Amazon coupon push plan failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }

        if ($plan['tasks'] === []) {
            return response()->json([
                'success' => false,
                'message' => 'Nothing to push: every SKU is already at its rule price or has no coupon.',
                'summary' => $plan['summary'],
            ], 422);
        }

        $state = $store->start($plan['tasks']);
        $store->appendMessage('Started by '.(optional($request->user())->name ?: 'user').' — '.$state['total'].' SKU(s).');
        $spawned = $this->spawnAmazonCouponPushWorker();
        $store->update(function (array $s) use ($spawned) {
            $s['last_message'] = $spawned
                ? 'Worker started — pushing '.$s['total'].' SKU(s)…'
                : 'Queued, but the worker could not be started (run: php artisan amazon:dil-price-coupon-push-run).';

            return $s;
        });

        return response()->json($store->toApiResponse($store->load()) + [
            'worker_spawned' => $spawned,
            'summary' => $plan['summary'],
        ]);
    }

    public function amazonCouponPushStatus()
    {
        $store = new AmazonDilPriceCouponPushStore;
        $state = $store->load();

        // Worker died (deploy/restart) while the job is still "running": restart it.
        if ($store->isActive($state) && ! $store->runnerLockHeld()
            && $state['updated_at'] && now()->diffInSeconds(\Illuminate\Support\Carbon::parse($state['updated_at'])) > 120) {
            $this->spawnAmazonCouponPushWorker();
            $store->appendMessage('Worker restarted after a stall.', false);
            $state = $store->load();
        }

        return response()->json($store->toApiResponse($state));
    }

    public function amazonCouponPushCancel()
    {
        $store = new AmazonDilPriceCouponPushStore;

        return response()->json($store->toApiResponse($store->cancel()));
    }

    private function spawnAmazonCouponPushWorker(): bool
    {
        try {
            if ((new AmazonDilPriceCouponPushStore)->runnerLockHeld()) {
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
            $log = storage_path('logs/amazon-dil-price-coupon-push.log');
            if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
                pclose(popen('start /B '.escapeshellarg($php).' '.escapeshellarg($artisan).' amazon:dil-price-coupon-push-run', 'r'));

                return true;
            }
            exec('nohup '.escapeshellarg($php).' '.escapeshellarg($artisan)
                .' amazon:dil-price-coupon-push-run >> '.escapeshellarg($log).' 2>&1 &');

            return true;
        } catch (\Throwable $e) {
            Log::warning('Promotions Amazon coupon push worker spawn failed: '.$e->getMessage());

            return false;
        }
    }
}
