<?php

namespace App\Services\Support;

use App\Models\ChannelMaster;
use App\Models\ChannelMasterCalculatedData;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Measured "Today" margins for /all-marketplace-master (T GPFT% / T GROI% / T NPFT% / T NROI%).
 *
 * Until now Today borrowed the channel's L30 Gprofit% / N PFT / COGS ratio, so every T profit
 * percentage was a copy of the L30 one. This service measures them from today's real orders with the
 * same per-channel order logic as the Y columns (YesterdayMarketplaceMetricsService): profit = price
 * after marketplace fee − LP − shipping per order line, COGS = LP × qty.
 *
 * Only the two ratios are kept (gross profit % and COGS % of the sales basis the profit was measured
 * on). The page applies them to the Eastern-day Today Sales, so a few hours of Pacific/Eastern window
 * difference never mixes two different days' dollars. Channels with no order-level profit source
 * (Shein, Depop, Vinted, ...) are simply absent here and show "—" instead of a copied L30 figure.
 */
class ChannelTodayProfitService
{
    private const PACIFIC = 'America/Los_Angeles';

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $memo = null;

    private static ?string $memoYmd = null;

    private static int $memoAt = 0;

    /**
     * Same key space as ChannelMasterController::allMarketplaceSnapshotKey().
     */
    public static function keyFor(?string $name): string
    {
        $key = strtolower(str_replace([' ', '-', '&', '/'], '', trim((string) $name)));

        return match ($key) {
            'ebay2', 'ebaytwo' => 'ebaytwo',
            'ebay3', 'ebaythree' => 'ebaythree',
            'shopify', 'shopifyb2c' => 'shopifyb2c',
            'tiktok', 'tiktokshop' => 'tiktokshop',
            'tiktok2', 'tiktokshop2' => 'tiktokshop2',
            'bestbuy', 'bestbuyusa' => 'bestbuyusa',
            'facebookmarketplace', 'fbmarketplace' => 'fbmarketplace',
            'temu3', 'temuthree' => 'temu3',
            'temu2', 'temutwo' => 'temu2',
            'business5core(b2b)', 'business5coreb2b', 'b5cb2b' => 'business5coreb2b',
            default => $key,
        };
    }

    public static function easternToday(): string
    {
        return Carbon::now(ChannelTodaySalesService::TZ)->toDateString();
    }

    public const TABLE = 'channel_today_profit';

    /**
     * Create the table on first use: a deploy is git pull + optimize:clear, and migrate may be skipped.
     */
    private static function ensureTable(): bool
    {
        try {
            if (Schema::hasTable(self::TABLE)) {
                return true;
            }
            Schema::create(self::TABLE, function (Blueprint $table) {
                $table->id();
                $table->date('ymd')->index();
                $table->string('channel_key', 64);
                $table->decimal('gp_pct', 12, 4)->default(0);
                $table->decimal('cogs_pct', 12, 4)->default(0);
                $table->decimal('sales', 15, 2)->default(0);
                $table->unsignedInteger('orders')->default(0);
                $table->string('basis', 16)->default('today');
                $table->dateTime('as_of')->nullable();
                $table->timestamps();
                $table->unique(['ymd', 'channel_key']);
            });

            return true;
        } catch (\Throwable $e) {
            Log::warning('channel_today_profit table unavailable: '.$e->getMessage());

            return false;
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function rowsForDay(string $ymd): array
    {
        $out = [];
        foreach (DB::table(self::TABLE)->where('ymd', $ymd)->get() as $r) {
            $out[(string) $r->channel_key] = [
                'gp_pct' => (float) $r->gp_pct,
                'cogs_pct' => (float) $r->cogs_pct,
                'sales' => (float) $r->sales,
                'orders' => (int) $r->orders,
                'as_of' => $r->as_of,
                'basis' => (string) $r->basis,
            ];
        }

        return $out;
    }

    /**
     * Saved measured margins for the current Eastern day, keyed by snapshot key.
     *
     * Read from the database table written by channel:refresh-today-profit (no cache, so a deploy's
     * optimize:clear cannot wipe it). Until today's run has saved anything, the newest earlier day is
     * shown and flagged with basis = yesterday. The result is held in memory for a few seconds per
     * process only so the per-row overlay does not query once per channel.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function savedMap(): array
    {
        $ymd = self::easternToday();
        if (self::$memo !== null && self::$memoYmd === $ymd && (time() - self::$memoAt) < 10) {
            return self::$memo;
        }
        $map = [];
        try {
            if (self::ensureTable()) {
                $map = self::rowsForDay($ymd);
                if ($map === []) {
                    $prevYmd = DB::table(self::TABLE)->where('ymd', '<', $ymd)->max('ymd');
                    if ($prevYmd) {
                        foreach (self::rowsForDay((string) $prevYmd) as $k => $entry) {
                            $entry['basis'] = 'yesterday';
                            $map[$k] = $entry;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Today profit read failed: '.$e->getMessage());
            $map = [];
        }
        self::$memo = $map;
        self::$memoYmd = $ymd;
        self::$memoAt = time();

        return self::$memo;
    }

    /**
     * Save this run's measurements for the Eastern day (upsert per channel).
     *
     * @param  array<string, array<string, mixed>>  $out
     */
    private static function saveDay(string $ymd, array $out): void
    {
        if ($out === [] || ! self::ensureTable()) {
            return;
        }
        $now = now();
        $rows = [];
        foreach ($out as $key => $e) {
            $rows[] = [
                'ymd' => $ymd,
                'channel_key' => (string) $key,
                'gp_pct' => (float) $e['gp_pct'],
                'cogs_pct' => (float) $e['cogs_pct'],
                'sales' => (float) ($e['sales'] ?? 0),
                'orders' => (int) ($e['orders'] ?? 0),
                'basis' => (string) ($e['basis'] ?? 'today'),
                'as_of' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table(self::TABLE)->upsert(
            $rows,
            ['ymd', 'channel_key'],
            ['gp_pct', 'cogs_pct', 'sales', 'orders', 'basis', 'as_of', 'updated_at']
        );
        // Keep the table small: last 14 days.
        DB::table(self::TABLE)->where('ymd', '<', Carbon::parse($ymd)->subDays(14)->toDateString())->delete();
    }

    /**
     * Put the measured T margin fields on one channel payload row (no-op when not measured).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function applyToRow(array $row): array
    {
        $row['T Profit Measured'] = false;
        $name = (string) ($row['Channel '] ?? $row['Channel'] ?? '');
        $hit = self::savedMap()[self::keyFor($name)] ?? null;
        if (! is_array($hit)) {
            return $row;
        }
        $row['T Profit Measured'] = true;
        $row['T GP %'] = (float) $hit['gp_pct'];
        $row['T COGS %'] = (float) $hit['cogs_pct'];
        $row['T Profit Sales'] = (float) ($hit['sales'] ?? 0);
        $row['T Profit As Of'] = $hit['as_of'] ?? null;
        $row['T Profit Basis'] = $hit['basis'] ?? 'today';

        return $row;
    }

    /**
     * Measure today's order-level profit per channel and save it for the page.
     *
     * @return array{date: string, measured: int, skipped: int, channels: array<string, array<string, mixed>>}
     */
    public function refreshAndPersist(): array
    {
        $ymd = self::easternToday();
        $pacificDay = Carbon::now(self::PACIFIC)->toDateString();
        $pacificPrev = Carbon::now(self::PACIFIC)->subDay()->toDateString();
        $svc = app(YesterdayMarketplaceMetricsService::class);

        $names = ChannelMaster::query()
            ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
            ->orderBy('id')
            ->pluck('channel')
            ->filter()
            ->unique()
            ->values();

        $out = [];
        $skipped = 0;
        foreach ($names as $name) {
            $name = (string) $name;
            try {
                $entry = $this->measure($svc->metricsForPacificDate($name, $pacificDay));
                // Today Sales is the Eastern day, the order source is measured per Pacific day. Eastern
                // 00:00-03:00 orders still sit on the previous Pacific day, so before a channel's first
                // Pacific-day order its Today Sales had no measured margin ("Today data not coming").
                // Until then use the channel's latest full Pacific day (real orders, flagged).
                if ($entry === null) {
                    $entry = $this->measure($svc->metricsForPacificDate($name, $pacificPrev));
                    if ($entry !== null) {
                        $entry['basis'] = 'yesterday';
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Today profit failed for '.$name.': '.$e->getMessage());
                $entry = null;
            }
            if ($entry === null) {
                $skipped++;

                continue;
            }
            $out[self::keyFor($name)] = $entry;
        }

        // A run that measured nothing (e.g. a DB hiccup) saves nothing, so the last good rows stay.
        self::saveDay($ymd, $out);
        self::$memo = null;
        ChannelMasterCalculatedData::bumpFastPayloadCache();

        return ['date' => $ymd, 'measured' => count($out), 'skipped' => $skipped, 'channels' => $out];
    }

    /**
     * Reduce one yesterday-service row to the two ratios. Null when profit is not meaningful:
     * not computed, sales-only channel (profit is reported as 0 on purpose) or no sales basis yet.
     *
     * @param  array<string, mixed>|null  $row
     * @return array<string, mixed>|null
     */
    private function measure(?array $row): ?array
    {
        if (! is_array($row) || ! ($row['computed'] ?? false)) {
            return null;
        }
        if ((float) ($row['gpft_sales'] ?? 0) <= 0) {
            return null;
        }
        // Same basis the Y columns and the channel's own L30 Gprofit% divide by.
        $basis = (float) ($row['pft_sales'] ?? 0);
        if ($basis <= 0) {
            $basis = (float) ($row['sales'] ?? 0);
        }
        if ($basis <= 0) {
            $basis = (float) $row['gpft_sales'];
        }
        $cogs = (float) ($row['cogs'] ?? 0);
        if ($basis <= 0 || $cogs <= 0) {
            return null;
        }

        return [
            'gp_pct' => round(((float) ($row['pft'] ?? 0) / $basis) * 100, 4),
            'cogs_pct' => round(($cogs / $basis) * 100, 4),
            'sales' => round($basis, 2),
            'orders' => (int) ($row['orders'] ?? 0),
            'as_of' => now()->toIso8601String(),
            'basis' => 'today',
        ];
    }
}
