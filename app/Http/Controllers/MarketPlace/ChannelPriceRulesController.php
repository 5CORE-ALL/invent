<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Models\ChannelTabulatorColumnSetting;
use Illuminate\Http\Request;

/**
 * Decrease Rule / Increase Rule storage for the marketplace tabulator pages other than Amazon.
 * Every channel keeps its own rules (channel_tabulator_column_settings, one row per channel + mode).
 * The first time a channel is read, the Amazon rules of the same mode are copied into its own row; after that they are independent.
 */
class ChannelPriceRulesController extends Controller
{
    /** channel key => label. Only these channels can be read / written. */
    public const CHANNELS = [
        'ebay' => 'eBay',
        'ebay2' => 'eBay 2',
        'ebay2op' => 'eBay 2 OP',
        'ebay3' => 'eBay 3',
        'bestbuy' => 'Best Buy',
        'doba' => 'Doba',
        'doba_withoutship' => 'Doba (without ship)',
        'macys' => "Macy's",
        'newegg' => 'Newegg',
        'shopify_b2c' => 'Shopify B2C',
        'shopify_b2b' => 'Shopify B2B',
        'tiktok' => 'TikTok',
        'topdawg' => 'Topdawg',
        'walmart' => 'Walmart',
        'reverb' => 'Reverb',
        'purchasing_power' => 'Purchasing Power',
        'mercari_with_ship' => 'Mercari (with ship)',
        'mercari_without_ship' => 'Mercari (without ship)',
        'fb_marketplace' => 'FB Marketplace',
        'temu1' => 'Temu 1',
        'temu2' => 'Temu 2',
        'temu3' => 'Temu 3',
        'shein' => 'Shein',
        'aliexpress' => 'AliExpress',
        'faire' => 'Faire',
        'wayfair' => 'Wayfair',
        'depop' => 'Depop',
        'vinted' => 'Vinted',
        'instagram' => 'Instagram Shop',
        'alibaba' => 'Alibaba',
        'cjdropshipping' => 'CJ Dropshipping',
        'pls' => 'PLS',
        'walmart_sheet' => 'Walmart (sheet upload)',
    ];

    private static function isInc(string $mode): bool
    {
        return $mode === 'inc';
    }

    private static function settingName(string $channel, string $mode): string
    {
        return $channel.'_'.(self::isInc($mode) ? 'increase' : 'decrease').'_rules';
    }

    /** Rules of a channel (normalised). Copies the Amazon rules in the first time a channel is opened. */
    public static function config(string $channel, string $mode): array
    {
        if (! isset(self::CHANNELS[$channel])) {
            return [];
        }
        $max = self::isInc($mode) ? 500.0 : 100.0;
        $name = self::settingName($channel, $mode);

        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', $name)->first();
        } catch (\Throwable $e) {
            return [];
        }
        if ($row) {
            return OverallAmazonController::amazonNormalizeDecreaseRules($row->visibility['rules'] ?? [], $max);
        }

        // First time for this channel: start from the Amazon rules (same mode) and keep them as this channel's own copy.
        $seed = self::isInc($mode)
            ? OverallAmazonController::amazonIncreaseRulesConfig()
            : OverallAmazonController::amazonDecreaseRulesConfig();
        if ($seed) {
            try {
                ChannelTabulatorColumnSetting::query()->updateOrCreate(
                    ['channel_name' => $name],
                    ['visibility' => ['rules' => $seed], 'column_order' => ['rules']]
                );
            } catch (\Throwable $e) {
                // not saved: the page still shows the copied rules, the next save stores them
            }
        }

        return $seed;
    }

    public function get(string $channel, string $mode)
    {
        if (! isset(self::CHANNELS[$channel]) || ! in_array($mode, ['dec', 'inc'], true)) {
            abort(404);
        }

        return response()->json(['success' => true, 'rules' => self::config($channel, $mode)]);
    }

    public function save(Request $request, string $channel, string $mode)
    {
        if (! isset(self::CHANNELS[$channel]) || ! in_array($mode, ['dec', 'inc'], true)) {
            abort(404);
        }
        $rules = OverallAmazonController::amazonNormalizeDecreaseRules(
            $request->input('rules', []),
            self::isInc($mode) ? 500.0 : 100.0
        );

        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::settingName($channel, $mode)],
            ['visibility' => ['rules' => $rules], 'column_order' => ['rules']]
        );

        return response()->json(['success' => true, 'rules' => $rules]);
    }
}
