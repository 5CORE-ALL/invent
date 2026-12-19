<?php

namespace App\Support;

use App\Models\ChannelTabulatorColumnSetting;

/**
 * The per-account "Coupon Automation" switch (eBay 1 / 2 / 3).
 *
 * Saved in the same settings table as the other coupon settings, in its OWN row: {channel}_coupon_automation
 * ({"enabled":true|false}). It is completely separate from:
 *   - {channel}_zero_sold_coupon  (the page's coupon switch + slabs; the automation still respects its switch), and
 *   - {channel}_page_reload_push  (Push on Reload, which gates price pushes; the automation never reads it).
 * No row, an unreadable row or a database error all mean OFF, so a fresh deploy never starts writing to eBay.
 */
final class EbayCouponAutomation
{
    public const CHANNELS = ['ebay1', 'ebay2', 'ebay3'];

    public static function rowName(string $channel): string
    {
        return strtolower(trim($channel)).'_coupon_automation';
    }

    public static function isEnabled(string $channel): bool
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::CHANNELS, true)) {
            return false;
        }
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::rowName($channel))->first();
        } catch (\Throwable) {
            return false;
        }
        $vis = is_array($row?->visibility) ? $row->visibility : [];

        return filter_var($vis['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    public static function set(string $channel, bool $enabled): void
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::CHANNELS, true)) {
            throw new \InvalidArgumentException('channel must be ebay1, ebay2 or ebay3');
        }
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::rowName($channel)],
            ['visibility' => ['enabled' => $enabled, 'changed_at' => now()->toIso8601String()], 'column_order' => []]
        );
    }
}
