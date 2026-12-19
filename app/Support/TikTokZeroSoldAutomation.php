<?php

namespace App\Support;

use App\Models\ChannelTabulatorColumnSetting;

/**
 * The per-account "0 Sold Automation" switch for TikTok 1 / TikTok 2.
 *
 * Saved in its OWN settings row: {channel}_zero_sold_automation ({"enabled":true|false}). No row, an unreadable row
 * or a database error all mean OFF, so a fresh deploy never starts writing to TikTok.
 */
final class TikTokZeroSoldAutomation
{
    public const CHANNELS = ['tiktok', 'tiktok2'];

    public static function rowName(string $channel): string
    {
        return strtolower(trim($channel)).'_zero_sold_automation';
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
            throw new \InvalidArgumentException('channel must be tiktok or tiktok2');
        }
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::rowName($channel)],
            ['visibility' => ['enabled' => $enabled, 'changed_at' => now()->toIso8601String()], 'column_order' => []]
        );
    }
}
