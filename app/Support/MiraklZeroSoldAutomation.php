<?php

namespace App\Support;

use App\Models\ChannelTabulatorColumnSetting;
use App\Support\Marketplace\SoldWindows;
use Illuminate\Support\Facades\DB;

/**
 * Settings and state of the "0 Sold Automation" on the Mirakl channels (Best Buy, Macy's): a Mirakl discount price for
 * SKUs with no sale in 30 days.
 *
 * Saved in the same settings table as the other channel settings, in OWN rows per channel (bestbuy | macys):
 *   {channel}_zero_sold_automation  {"enabled", "pct" 1..80, "scope" all|selected, "selected_skus"}
 *   {channel}_zero_sold_history     {"days": {date: {eligible, on}}}
 *   {channel}_zero_sold_last_run    last run summary
 * The SKUs that are on a discount are NOT stored here: they are the SKUs with PROMO_SOURCE = "zero_sold" on the
 * channel's data view (BestBuyPromotionService), so the promotions page and this automation share one record.
 * No row, an unreadable row or a database error all mean OFF, so a fresh deploy never touches a price.
 */
final class MiraklZeroSoldAutomation
{
    public const SOURCE = 'zero_sold';

    public const MIN_PCT = 1;

    public const MAX_PCT = 80;

    /**
     * label / orders (mirakl_daily_data.channel_name) / mcm (config('services.<mcm>')) / promo (service class) /
     * service (the automation service) / config (its config file). Shein is not a Mirakl channel: its discount is a SHEIN sale
     * price (SheinPromotionService) and its orders come from shein_daily_data, but it shares this settings / UI / command layer.
     *
     * @var array<string, array{label: string, orders: string, mcm: string, promo: class-string, service: class-string, config: string}>
     */
    public const CHANNELS = [
        'bestbuy' => ['label' => 'Best Buy', 'orders' => 'Best Buy USA', 'mcm' => 'bestbuy', 'promo' => \App\Services\BestBuyPromotionService::class, 'service' => \App\Services\MiraklZeroSoldAutomationService::class, 'config' => 'mirakl_zero_sold_automation'],
        'macys' => ['label' => "Macy's", 'orders' => "Macy's, Inc.", 'mcm' => 'macy', 'promo' => \App\Services\MacysPromotionService::class, 'service' => \App\Services\MiraklZeroSoldAutomationService::class, 'config' => 'mirakl_zero_sold_automation'],
        'reverb' => ['label' => 'Reverb', 'orders' => '', 'mcm' => '', 'promo' => '', 'service' => \App\Services\ReverbZeroSoldAutomationService::class, 'config' => 'reverb_zero_sold_automation'],
        'shein' => ['label' => 'Shein', 'orders' => '', 'mcm' => '', 'promo' => \App\Services\SheinPromotionService::class, 'service' => \App\Services\SheinZeroSoldAutomationService::class, 'config' => 'shein_zero_sold_automation'],
    ];

    /** The automation service of a channel. */
    public static function service(string $channel): object
    {
        $class = self::CHANNELS[$channel]['service'];

        return $class === \App\Services\MiraklZeroSoldAutomationService::class ? new $class($channel) : new $class();
    }

    /** A value of the channel's config file. */
    public static function cfg(string $channel, string $key, mixed $default = null): mixed
    {
        return config((self::CHANNELS[$channel]['config'] ?? 'mirakl_zero_sold_automation').'.'.$key, $default);
    }

    public static function known(string $channel): bool
    {
        return isset(self::CHANNELS[$channel]);
    }

    public static function key(string $sku): string
    {
        return strtoupper(trim(preg_replace('/\s+/u', ' ', str_replace(["\u{00a0}", "\u{202f}"], ' ', $sku)) ?? ''));
    }

    public static function rowName(string $channel, string $kind = 'automation'): string
    {
        return $channel.'_zero_sold_'.$kind;
    }

    public static function clampPct(mixed $pct): int
    {
        $n = (int) round((float) $pct);

        return max(self::MIN_PCT, min(self::MAX_PCT, $n));
    }

    /** @return array{enabled: bool, pct: int, scope: string, selected_skus: list<string>} */
    public static function get(string $channel): array
    {
        $default = [
            'enabled' => false,
            'pct' => self::clampPct(self::cfg($channel, 'discount_pct', 5)),
            'scope' => 'all',
            'selected_skus' => [],
        ];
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
                $selected[self::key($s)] = $s;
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

    /**
     * Change any of the settings (null = leave as is). Nothing is sent to the marketplace by this.
     *
     * @param  list<string>|null  $selectedSkus
     */
    public static function save(string $channel, ?bool $enabled = null, ?int $pct = null, ?string $scope = null, ?array $selectedSkus = null): void
    {
        $cur = self::get($channel);
        $next = [
            'enabled' => $enabled ?? $cur['enabled'],
            'pct' => $pct !== null ? self::clampPct($pct) : $cur['pct'],
            'scope' => $scope !== null ? ($scope === 'selected' ? 'selected' : 'all') : $cur['scope'],
            'selected_skus' => $selectedSkus !== null
                ? array_values(array_unique(array_filter(array_map(static fn ($s) => trim((string) $s), $selectedSkus))))
                : $cur['selected_skus'],
        ];
        if ($next['scope'] === 'selected' && $next['selected_skus'] === []) {
            $next['scope'] = 'all';
        }
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::rowName($channel)],
            ['visibility' => $next + ['changed_at' => now()->toIso8601String()], 'column_order' => []]
        );
    }

    /** @return array<string, mixed>|null */
    public static function snapshot(string $channel, string $kind): ?array
    {
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::rowName($channel, $kind))->first();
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
            ['channel_name' => self::rowName($channel, $kind)],
            ['visibility' => $data, 'column_order' => []]
        );
    }

    /** Today's date in California (the same day boundary the page's L30 uses). */
    public static function today(): string
    {
        return now('America/Los_Angeles')->toDateString();
    }

    /** @return array{today: string, days: array<string, array{eligible: int, on: int}>} */
    public static function history(string $channel): array
    {
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::rowName($channel, 'history'))->first();
        } catch (\Throwable) {
            $row = null;
        }
        $days = is_array($row?->visibility['days'] ?? null) ? $row->visibility['days'] : [];

        return ['today' => self::today(), 'days' => $days];
    }

    /** One point per day (the last run of the day wins), the last 120 days. */
    public static function recordHistory(string $channel, int $eligible, int $on): void
    {
        $days = self::history($channel)['days'];
        $days[self::today()] = ['eligible' => $eligible, 'on' => $on];
        ksort($days);
        $days = array_slice($days, -120, null, true);
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::rowName($channel, 'history')],
            ['visibility' => ['days' => $days], 'column_order' => []]
        );
    }

    // ---------------------------------------------------------------------------------------------------------------
    //  Sales: what counts as "sold" (the same order lines the pricing pages use for their L30)
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Units sold in the last 30 days per SoldWindows::key() SKU, from mirakl_daily_data (kept fresh by the 30-minute
     * order sync). Cancelled / refused lines are not counted.
     *
     * @return array<string, int>
     */
    public static function soldMap(string $channel, int $days = 30): array
    {
        if (! self::known($channel)) {
            return [];
        }
        if ($channel === 'shein') {
            return self::sheinSoldMap();
        }
        if ($channel === 'reverb') {
            return self::reverbSoldMap($days);
        }

        return SoldWindows::miraklBySku(self::CHANNELS[$channel]['orders'], $days);
    }

    public static function soldFor(array $map, string $sku, ?string $alt = null): int
    {
        return SoldWindows::lookup($map, $sku, $alt);
    }

    /** Hours since the newest order line of the channel was created; null when there is none. */
    public static function orderDataAgeHours(string $channel): ?float
    {
        if (! self::known($channel)) {
            return null;
        }
        if ($channel === 'shein') {
            $max = DB::table('shein_daily_data')->max('order_processed_on');

            return $max ? max(0.0, round((time() - strtotime($max.' Asia/Shanghai')) / 3600, 2)) : null;
        }
        $max = DB::table('mirakl_daily_data')->where('channel_name', self::CHANNELS[$channel]['orders'])->max('order_created_at');
        if (! $max) {
            return null;
        }

        return max(0.0, round((time() - strtotime($max.' UTC')) / 3600, 2));
    }

    /**
     * Units sold per SKU on SHEIN: every line of shein_daily_data (the 30-day order sync) except refunded / returned / cancelled /
     * closed / exchanged ones, counted the way the /shein-pricing page counts its "Sh L30".
     *
     * @return array<string, int> key() SKU => units
     */
    public static function sheinSoldMap(): array
    {
        $excluded = ['refund', 'return', 'cancel', 'closed', 'exchange'];
        $rows = DB::table('shein_daily_data')
            ->whereNotNull('seller_sku')->where('seller_sku', '!=', '')
            ->where(function ($q) use ($excluded) {
                foreach ($excluded as $s) {
                    $q->whereRaw('LOWER(COALESCE(order_status, "")) NOT LIKE ?', ['%'.$s.'%']);
                }
            })
            ->selectRaw('seller_sku, SUM(GREATEST(COALESCE(quantity, 0), 1)) as qty')
            ->groupBy('seller_sku')
            ->get();
        $out = [];
        foreach ($rows as $r) {
            $k = self::key((string) $r->seller_sku);
            if ($k !== '') {
                $out[$k] = ($out[$k] ?? 0) + (int) $r->qty;
            }
        }

        return $out;
    }

    /**
     * Units on Reverb order lines of the last $days days (reverb_order_metrics, cancelled / refunded ones left out), by
     * SoldWindows::key() SKU. The page's "RV L30" (reverb_products.r_l30) is the other source; a SKU counts as sold when either shows a sale.
     *
     * @return array<string, int>
     */
    public static function reverbSoldMap(int $days = 30): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('reverb_order_metrics')) {
            return [];
        }
        [$from, $to] = SoldWindows::localBounds($days, 0);

        return SoldWindows::sumBySku(
            DB::table('reverb_order_metrics')
                ->whereBetween('order_date', [$from, $to])
                ->whereNotIn(DB::raw('LOWER(COALESCE(status, \'\'))'), ['cancelled', 'canceled', 'refunded'])
                ->whereNotNull('sku')->where('sku', '!=', ''),
            'sku',
            'quantity'
        );
    }
}
