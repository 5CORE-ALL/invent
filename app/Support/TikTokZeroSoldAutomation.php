<?php

namespace App\Support;

use App\Models\ChannelTabulatorColumnSetting;

/**
 * Settings of the per-account "0 Sold Automation" (TikTok 1 / TikTok 2).
 *
 * Saved in the same settings table as the other channel settings, in its OWN row: {channel}_zero_sold_automation
 *   {"enabled": bool, "pct": 1..80, "scope": "all"|"selected", "selected_skus": [...]}.
 * No row, an unreadable row or a database error all mean OFF (and the default 5 %, all SKUs), so a fresh deploy never
 * starts writing to TikTok. A separate row {channel}_zero_sold_history keeps the daily count of 0-sold SKUs for the page graph.
 */
final class TikTokZeroSoldAutomation
{
    public const CHANNELS = ['tiktok', 'tiktok2'];

    public const MIN_PCT = 1;

    public const MAX_PCT = 80;

    public static function rowName(string $channel): string
    {
        return strtolower(trim($channel)).'_zero_sold_automation';
    }

    public static function historyRowName(string $channel): string
    {
        return strtolower(trim($channel)).'_zero_sold_history';
    }

    public static function clampPct(mixed $pct): int
    {
        $n = (int) round((float) $pct);

        return max(self::MIN_PCT, min(self::MAX_PCT, $n));
    }

    /** @return array{enabled: bool, pct: int, scope: string, selected_skus: list<string>} */
    public static function get(string $channel): array
    {
        $channel = strtolower(trim($channel));
        $default = [
            'enabled' => false,
            'pct' => self::clampPct(config('tiktok_zero_sold_automation.discount_pct', 5)),
            'scope' => 'all',
            'selected_skus' => [],
        ];
        if (! in_array($channel, self::CHANNELS, true)) {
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
        $scope = ($vis['scope'] ?? 'all') === 'selected' && $selected !== [] ? 'selected' : 'all';

        return [
            'enabled' => filter_var($vis['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'pct' => isset($vis['pct']) ? self::clampPct($vis['pct']) : $default['pct'],
            'scope' => $scope,
            'selected_skus' => array_values($selected),
        ];
    }

    public static function isEnabled(string $channel): bool
    {
        return self::get($channel)['enabled'];
    }

    /**
     * Change any of the settings (null = leave as is). Nothing is sent to TikTok by this.
     *
     * @param  list<string>|null  $selectedSkus
     */
    public static function save(string $channel, ?bool $enabled = null, ?int $pct = null, ?string $scope = null, ?array $selectedSkus = null): void
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::CHANNELS, true)) {
            throw new \InvalidArgumentException('channel must be tiktok or tiktok2');
        }
        $cur = self::get($channel);
        $next = [
            'enabled' => $enabled ?? $cur['enabled'],
            'pct' => $pct !== null ? self::clampPct($pct) : $cur['pct'],
            'scope' => $scope !== null ? ($scope === 'selected' ? 'selected' : 'all') : $cur['scope'],
            'selected_skus' => $selectedSkus !== null ? array_values(array_unique(array_filter(array_map(static fn ($s) => trim((string) $s), $selectedSkus)))) : $cur['selected_skus'],
        ];
        if ($next['scope'] === 'selected' && $next['selected_skus'] === []) {
            $next['scope'] = 'all';
        }
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::rowName($channel)],
            ['visibility' => $next + ['changed_at' => now()->toIso8601String()], 'column_order' => []]
        );
    }

    public static function set(string $channel, bool $enabled): void
    {
        self::save($channel, $enabled);
    }

    /**
     * Durable copy of what the page shows (the SKUs in the Zero sold activity, the last run). Kept in the settings table
     * so a cache clear does not wipe it. kind: members | last_run
     *
     * @return array<string, mixed>|null
     */
    public static function snapshot(string $channel, string $kind): ?array
    {
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', strtolower(trim($channel)).'_zero_sold_'.$kind)->first();
        } catch (\Throwable) {
            return null;
        }
        $vis = $row?->visibility;

        return is_array($vis) && $vis !== [] ? $vis : null;
    }

    /** @param  array<string, mixed>  $data */
    public static function saveSnapshot(string $channel, string $kind, array $data): void
    {
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => strtolower(trim($channel)).'_zero_sold_'.$kind],
            ['visibility' => $data, 'column_order' => []]
        );
    }

    /** Today's date in California (the same day boundary the page's L30 uses). */
    public static function today(): string
    {
        return now('America/Los_Angeles')->toDateString();
    }

    /**
     * @return array{today: string, days: array<string, array{eligible: int, on: int}>}
     */
    public static function history(string $channel): array
    {
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::historyRowName($channel))->first();
        } catch (\Throwable) {
            $row = null;
        }
        $days = is_array($row?->visibility['days'] ?? null) ? $row->visibility['days'] : [];

        return ['today' => self::today(), 'days' => $days];
    }

    /** Keep one point per day (the last run of the day wins) and the last 120 days. */
    public static function recordHistory(string $channel, int $eligible, int $on): void
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, self::CHANNELS, true)) {
            return;
        }
        $days = self::history($channel)['days'];
        $days[self::today()] = ['eligible' => $eligible, 'on' => $on];
        ksort($days);
        $days = array_slice($days, -120, null, true);
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::historyRowName($channel)],
            ['visibility' => ['days' => $days], 'column_order' => []]
        );
    }
}
