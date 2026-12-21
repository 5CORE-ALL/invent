<?php

namespace App\Support;

use App\Models\ChannelTabulatorColumnSetting;

/**
 * Settings of the per-account TikTok "0 Sold Coupon" automation (TikTok 1 / TikTok 2): a REAL TikTok voucher on the 0-sold products.
 *
 * Saved in the same settings table as the other channel settings, in its OWN row: {channel}_zero_sold_coupon
 *   {"enabled": bool, "pct": 1..80, "scope": "all"|"selected", "selected_skus": [...]}.
 * No row, an unreadable row or a database error all mean OFF (and the default %), so a fresh deploy never writes to TikTok.
 * The row {channel}_zero_sold_coupon_last_run keeps the last scheduled run for --status.
 *
 * Independent of the price-cut automation (TikTokZeroSoldAutomation): the two must not run on the same account at once, because the
 * voucher would stack on the price cut. The voucher service never adds a product that is in a price-cut activity.
 */
final class TikTokCouponZeroSoldAutomation
{
    public const MIN_PCT = 1;

    public const MAX_PCT = 80;

    public static function rowName(string $channel): string
    {
        return strtolower(trim($channel)).'_zero_sold_coupon';
    }

    public static function lastRunRowName(string $channel): string
    {
        return self::rowName($channel).'_last_run';
    }

    public static function clampPct(mixed $pct): int
    {
        return max(self::MIN_PCT, min(self::MAX_PCT, (int) round((float) $pct)));
    }

    /** @return array{enabled: bool, pct: int, scope: string, selected_skus: list<string>} */
    public static function get(string $channel): array
    {
        $channel = strtolower(trim($channel));
        $default = [
            'enabled' => false,
            'pct' => self::clampPct(config('tiktok_coupon_zero_sold_automation.discount_pct', 5)),
            'scope' => 'all',
            'selected_skus' => [],
        ];
        if (! in_array($channel, TikTokZeroSoldAutomation::CHANNELS, true)) {
            return $default;
        }
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::rowName($channel))->first();
        } catch (\Throwable) {
            return $default;
        }
        $vis = is_array($row?->visibility) ? $row->visibility : [];
        $selected = [];
        foreach ((array) ($vis['selected_skus'] ?? []) as $s) {
            $s = trim((string) $s);
            if ($s !== '') {
                $selected[strtoupper($s)] = $s;
            }
        }

        return [
            'enabled' => filter_var($vis['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'pct' => isset($vis['pct']) ? self::clampPct($vis['pct']) : $default['pct'],
            'scope' => ($vis['scope'] ?? 'all') === 'selected' && $selected !== [] ? 'selected' : 'all',
            'selected_skus' => array_values($selected),
        ];
    }

    public static function isEnabled(string $channel): bool
    {
        return self::get($channel)['enabled'];
    }

    /** Change any of the settings (null = leave as is). Nothing is sent to TikTok by this. */
    public static function save(string $channel, ?bool $enabled = null, ?int $pct = null): void
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, TikTokZeroSoldAutomation::CHANNELS, true)) {
            throw new \InvalidArgumentException('channel must be tiktok or tiktok2');
        }
        $cur = self::get($channel);
        $next = [
            'enabled' => $enabled ?? $cur['enabled'],
            'pct' => $pct !== null ? self::clampPct($pct) : $cur['pct'],
            'scope' => $cur['scope'],
            'selected_skus' => $cur['selected_skus'],
        ];
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::rowName($channel)],
            ['visibility' => $next + ['changed_at' => now()->toIso8601String()], 'column_order' => []]
        );
    }

    /** @return array<string, mixed>|null */
    public static function lastRun(string $channel): ?array
    {
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::lastRunRowName($channel))->first();
        } catch (\Throwable) {
            return null;
        }
        $vis = $row?->visibility;

        return is_array($vis) && $vis !== [] ? $vis : null;
    }

    /** @param  array<string, mixed>  $data */
    public static function saveLastRun(string $channel, array $data): void
    {
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::lastRunRowName($channel)],
            ['visibility' => $data, 'column_order' => []]
        );
    }
}
