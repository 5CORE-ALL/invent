<?php

namespace App\Services\Support;

use App\Models\ChannelMaster;
use App\Models\ChannelMasterCalculatedData;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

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

    /**
     * Saved measured margins for the current Eastern day, keyed by snapshot key. Read from disk and
     * memoized for a few seconds per process so the per-row overlay does not re-read the file once
     * per channel.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function savedMap(): array
    {
        $ymd = self::easternToday();
        if (self::$memo !== null && self::$memoYmd === $ymd && (time() - self::$memoAt) < 10) {
            return self::$memo;
        }
        try {
            // Disk only (storage/app/today_profit/<date>.json). The Laravel cache is NOT used: every
            // deploy runs optimize:clear, which wiped it and left the badges on "—".
            $map = self::readFile($ymd);
            // Today's entry is empty until channel:refresh-today-profit has run for this Eastern day
            // (new day, scheduler down). Rather than show "—" everywhere, borrow the previous
            // Eastern day's measured margins and flag them like the other "yesterday" basis.
            if ($map === []) {
                $prevYmd = Carbon::parse($ymd, ChannelTodaySalesService::TZ)->subDay()->toDateString();
                $prev = self::readFile($prevYmd);
                // Still nothing (e.g. scheduler was down for days): the newest saved day.
                if ($prev === []) {
                    $prev = self::readLatestFile($ymd);
                }
                $map = [];
                if (is_array($prev)) {
                    foreach ($prev as $k => $entry) {
                        if (is_array($entry)) {
                            $entry['basis'] = 'yesterday';
                            $map[$k] = $entry;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            $map = [];
        }
        self::$memo = is_array($map) ? $map : [];
        self::$memoYmd = $ymd;
        self::$memoAt = time();

        return self::$memo;
    }

    /** Disk copy of the measured map (survives php artisan cache:clear / optimize:clear on deploy). */
    public static function filePath(string $ymd): string
    {
        return storage_path('app/today_profit/'.$ymd.'.json');
    }

    /**
     * @param  array<string, array<string, mixed>>  $map
     */
    private static function writeFile(string $ymd, array $map): void
    {
        try {
            $file = self::filePath($ymd);
            $dir = dirname($file);
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            file_put_contents($file, json_encode($map, JSON_UNESCAPED_SLASHES), LOCK_EX);
            @chmod($file, 0664);
            // Keep the folder small: the newest 7 days.
            $files = glob($dir.'/*.json') ?: [];
            rsort($files);
            foreach (array_slice($files, 7) as $old) {
                @unlink($old);
            }
        } catch (\Throwable $e) {
            Log::warning('Today profit file save failed: '.$e->getMessage());
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function readFile(string $ymd): array
    {
        try {
            $file = self::filePath($ymd);
            if (! is_file($file)) {
                return [];
            }
            $data = json_decode((string) file_get_contents($file), true);

            return is_array($data) ? $data : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Newest saved day before $beforeYmd.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function readLatestFile(string $beforeYmd): array
    {
        try {
            $files = glob(dirname(self::filePath($beforeYmd)).'/*.json') ?: [];
            rsort($files);
            foreach ($files as $f) {
                $day = basename($f, '.json');
                if ($day < $beforeYmd) {
                    $data = json_decode((string) file_get_contents($f), true);
                    if (is_array($data) && $data !== []) {
                        return $data;
                    }
                }
            }
        } catch (\Throwable $e) {
            // fall through
        }

        return [];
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

        // Keep the last good measurement when a run measured nothing (e.g. a DB hiccup), so the
        // columns do not blank out; a genuinely new Eastern day starts from an empty cache key.
        if ($out !== []) {
            self::writeFile($ymd, $out);
        }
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
