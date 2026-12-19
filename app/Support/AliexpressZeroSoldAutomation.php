<?php

namespace App\Support;

use App\Models\AliexpressOrderMetric;
use App\Models\ChannelTabulatorColumnSetting;
use Illuminate\Support\Facades\Schema;

/**
 * Settings and state of the AliExpress "0 Sold Automation" (a temporary % price cut for SKUs with no sale in 30 days).
 *
 * Saved in the same settings table as the other channel settings, in OWN rows:
 *   aliexpress_zero_sold_automation  {"enabled", "pct" 1..80, "scope" all|selected, "selected_skus"}
 *   aliexpress_zero_sold_members     {"at", "items": {KEY: {sku, product_id, orig, cut, pct, prev, at}}}  SKUs that are cut now
 *   aliexpress_zero_sold_history     {"days": {date: {eligible, on}}}
 *   aliexpress_zero_sold_last_run    last run summary
 * No row, an unreadable row or a database error all mean OFF, so a fresh deploy never touches a price.
 */
final class AliexpressZeroSoldAutomation
{
    public const CHANNEL = 'aliexpress';

    public const MIN_PCT = 1;

    public const MAX_PCT = 80;

    /** @var array<string, true>|null */
    private static ?array $memberKeyCache = null;

    public static function key(string $sku): string
    {
        return strtoupper(trim(str_replace("\u{00a0}", ' ', $sku)));
    }

    public static function rowName(string $kind = 'automation'): string
    {
        return self::CHANNEL.'_zero_sold_'.$kind;
    }

    public static function clampPct(mixed $pct): int
    {
        $n = (int) round((float) $pct);

        return max(self::MIN_PCT, min(self::MAX_PCT, $n));
    }

    /** @return array{enabled: bool, pct: int, scope: string, selected_skus: list<string>} */
    public static function get(): array
    {
        $default = [
            'enabled' => false,
            'pct' => self::clampPct(config('aliexpress_zero_sold_automation.discount_pct', 5)),
            'scope' => 'all',
            'selected_skus' => [],
        ];
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::rowName())->first();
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

    public static function isEnabled(): bool
    {
        return self::get()['enabled'];
    }

    /**
     * Change any of the settings (null = leave as is). Nothing is sent to AliExpress by this.
     *
     * @param  list<string>|null  $selectedSkus
     */
    public static function save(?bool $enabled = null, ?int $pct = null, ?string $scope = null, ?array $selectedSkus = null): void
    {
        $cur = self::get();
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
            ['channel_name' => self::rowName()],
            ['visibility' => $next + ['changed_at' => now()->toIso8601String()], 'column_order' => []]
        );
    }

    public static function set(bool $enabled): void
    {
        self::save($enabled);
    }

    // ---------------------------------------------------------------------------------------------------------------
    //  Durable state (survives a cache clear)
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * kind: members | last_run
     *
     * @return array<string, mixed>|null
     */
    public static function snapshot(string $kind): ?array
    {
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::rowName($kind))->first();
        } catch (\Throwable) {
            return null;
        }
        $vis = $row?->visibility;

        return is_array($vis) && $vis !== [] ? $vis : null;
    }

    /** @param  array<string, mixed>  $data */
    public static function saveSnapshot(string $kind, array $data): void
    {
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::rowName($kind)],
            ['visibility' => $data, 'column_order' => []]
        );
        if ($kind === 'members') {
            self::$memberKeyCache = null;
        }
    }

    /**
     * SKUs that are cut right now: KEY => {sku, product_id, orig, cut, pct, prev, at}.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function members(): array
    {
        $snap = self::snapshot('members');
        $items = is_array($snap['items'] ?? null) ? $snap['items'] : [];
        $out = [];
        foreach ($items as $k => $m) {
            if (is_array($m) && isset($m['orig'], $m['cut'])) {
                $out[(string) $k] = $m;
            }
        }

        return $out;
    }

    /** @param  array<string, array<string, mixed>>  $items */
    public static function saveMembers(array $items): void
    {
        self::saveSnapshot('members', ['at' => now()->toIso8601String(), 'items' => $items]);
    }

    /**
     * Normalised SKUs whose price is cut right now. The other price pushers (Sprc Dil, blue-triangle catch-up) leave
     * them alone, otherwise they would put the old price straight back.
     *
     * @return array<string, true>
     */
    public static function memberKeys(): array
    {
        if (self::$memberKeyCache !== null) {
            return self::$memberKeyCache;
        }
        $out = [];
        try {
            foreach (array_keys(self::members()) as $k) {
                $out[(string) $k] = true;
            }
        } catch (\Throwable) {
            $out = [];
        }

        return self::$memberKeyCache = $out;
    }

    public static function flushMemberKeys(): void
    {
        self::$memberKeyCache = null;
    }

    /** Today's date in California (the same day boundary the page's L30 uses). */
    public static function today(): string
    {
        return now('America/Los_Angeles')->toDateString();
    }

    /** @return array{today: string, days: array<string, array{eligible: int, on: int}>} */
    public static function history(): array
    {
        try {
            $row = ChannelTabulatorColumnSetting::query()->where('channel_name', self::rowName('history'))->first();
        } catch (\Throwable) {
            $row = null;
        }
        $days = is_array($row?->visibility['days'] ?? null) ? $row->visibility['days'] : [];

        return ['today' => self::today(), 'days' => $days];
    }

    /** One point per day (the last run of the day wins), the last 120 days. */
    public static function recordHistory(int $eligible, int $on): void
    {
        $days = self::history()['days'];
        $days[self::today()] = ['eligible' => $eligible, 'on' => $on];
        ksort($days);
        $days = array_slice($days, -120, null, true);
        ChannelTabulatorColumnSetting::query()->updateOrCreate(
            ['channel_name' => self::rowName('history')],
            ['visibility' => ['days' => $days], 'column_order' => []]
        );
    }

    // ---------------------------------------------------------------------------------------------------------------
    //  Sales: what counts as "sold"
    // ---------------------------------------------------------------------------------------------------------------

    /** An order line that is cancelled / closed / refunded does not count as a sale. */
    public static function statusCounts(?string $status): bool
    {
        $s = strtolower(trim((string) $status));
        foreach (['cancel', 'close', 'refund', 'return'] as $bad) {
            if (str_contains($s, $bad)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Units sold from the stored AliExpress orders (kept fresh every 30 minutes).
     * by_sku: KEY => units. by_pid: AliExpress product id => [KEY => units] (to catch a sale booked under another
     * spelling of the SKU).
     *
     * @return array{by_sku: array<string, int>, by_pid: array<string, array<string, int>>}
     */
    public static function storedSales(?int $days = null): array
    {
        $days ??= max(1, (int) config('aliexpress_zero_sold_automation.sold_days', 31));
        $out = ['by_sku' => [], 'by_pid' => []];
        if (! Schema::hasTable('aliexpress_order_metrics')) {
            return $out;
        }
        $rows = AliexpressOrderMetric::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->where('sku', '!=', '__order__')
            ->where('order_date', '>=', now()->subDays($days))
            ->get(['sku', 'product_id', 'quantity', 'status']);
        foreach ($rows as $r) {
            if (! self::statusCounts($r->status)) {
                continue;
            }
            self::addSale($out, (string) $r->sku, (string) ($r->product_id ?? ''), max(1, (int) $r->quantity));
        }

        return $out;
    }

    /**
     * @param  array{by_sku: array<string, int>, by_pid: array<string, array<string, int>>}  $sales
     */
    public static function addSale(array &$sales, string $sku, string $productId, int $qty): void
    {
        $k = self::key($sku);
        if ($k !== '') {
            $sales['by_sku'][$k] = ($sales['by_sku'][$k] ?? 0) + $qty;
        }
        $pid = trim($productId);
        if ($pid !== '') {
            $sales['by_pid'][$pid][$k] = ($sales['by_pid'][$pid][$k] ?? 0) + $qty;
        }
    }

    /**
     * @param  array{by_sku: array<string, int>, by_pid: array<string, array<string, int>>}  $a
     * @param  array{by_sku: array<string, int>, by_pid: array<string, array<string, int>>}  $b
     * @return array{by_sku: array<string, int>, by_pid: array<string, array<string, int>>}
     */
    public static function mergeSales(array $a, array $b): array
    {
        foreach ($b['by_sku'] as $k => $q) {
            $a['by_sku'][$k] = max((int) ($a['by_sku'][$k] ?? 0), (int) $q);
        }
        foreach ($b['by_pid'] as $pid => $list) {
            foreach ($list as $k => $q) {
                $a['by_pid'][$pid][$k] = max((int) ($a['by_pid'][$pid][$k] ?? 0), (int) $q);
            }
        }

        return $a;
    }

    /**
     * Units sold per row KEY. A row counts as sold when its own SKU sold, or when a sale on its AliExpress product
     * could not be matched to any SKU of that product (booked under another spelling): then every unmatched row of the
     * product counts as sold, so a SKU that really sold is never cut.
     *
     * @param  list<array<string, mixed>>  $rows  rows with 'sku' and 'ae_product_id'
     * @param  array{by_sku: array<string, int>, by_pid: array<string, array<string, int>>}  $sales
     * @return array<string, int>
     */
    public static function soldByRowKey(array $rows, array $sales): array
    {
        $keysByPid = [];
        foreach ($rows as $r) {
            $pid = trim((string) ($r['ae_product_id'] ?? ''));
            if ($pid !== '') {
                $keysByPid[$pid][self::key((string) ($r['sku'] ?? ''))] = true;
            }
        }
        $ambiguous = [];
        foreach ($sales['by_pid'] as $pid => $list) {
            foreach (array_keys($list) as $k) {
                if (! isset($keysByPid[$pid][$k])) {
                    $ambiguous[$pid] = array_sum($list);

                    break;
                }
            }
        }
        $out = [];
        foreach ($rows as $r) {
            $k = self::key((string) ($r['sku'] ?? ''));
            $pid = trim((string) ($r['ae_product_id'] ?? ''));
            $own = (int) ($sales['by_sku'][$k] ?? 0);
            $out[$k] = $own > 0 ? $own : (int) ($pid !== '' ? ($ambiguous[$pid] ?? 0) : 0);
        }

        return $out;
    }
}
