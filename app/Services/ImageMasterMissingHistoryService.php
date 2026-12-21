<?php

namespace App\Services;

use App\Models\BadgeDataHistory;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rolling history of the "Missing images" badge on /image-master.
 *
 * Same store as every other badge history: badges_data_histories, page 'image_master', one point per
 * California day (field missing_images, plus total / with_images). The page shows the same number in its default
 * view (SKU rows, Inv > 0, status All): a SKU is missing images when fewer than 14 of image1..image20 are filled.
 * Parent rows (SKU contains PARENT) are not counted.
 */
class ImageMasterMissingHistoryService
{
    public const PAGE = 'image_master';

    public const FIELD = 'missing_images';

    /** Same threshold as the red Images column on the page. */
    public const REQUIRED_IMAGES = 14;

    /**
     * Child SKUs with inventory > 0 and how many of image1..image20 are filled right now.
     *
     * @return array<string, int> normalized SKU => filled image slots
     */
    private function currentState(): array
    {
        $inv = [];
        ShopifySku::query()->orderBy('id')->get(['sku', 'inv'])->each(function ($row) use (&$inv) {
            $inv[str_replace("\u{00a0}", ' ', (string) $row->sku)] = (float) ($row->inv ?? 0);
        });

        $columns = array_merge(['id', 'sku'], array_map(fn ($i) => 'image'.$i, range(1, 20)));
        $state = [];
        ProductMaster::query()
            ->whereRaw("UPPER(sku) NOT LIKE '%PARENT%'")
            ->orderBy('id')
            ->select($columns)
            ->chunkById(1000, function ($products) use (&$state, $inv) {
                foreach ($products as $p) {
                    $sku = str_replace("\u{00a0}", ' ', (string) $p->sku);
                    if (($inv[$sku] ?? 0) <= 0) {
                        continue;
                    }
                    $filled = 0;
                    for ($i = 1; $i <= 20; $i++) {
                        if (trim((string) ($p->{'image'.$i} ?? '')) !== '') {
                            $filled++;
                        }
                    }
                    $state[strtoupper(trim($sku))] = $filled;
                }
            });

        return $state;
    }

    /** @return array{total: int, missing_images: int, with_images: int} */
    public function counts(): array
    {
        $state = $this->currentState();
        $total = count($state);
        $missing = count(array_filter($state, fn ($n) => $n < self::REQUIRED_IMAGES));

        return ['total' => $total, 'missing_images' => $missing, 'with_images' => $total - $missing];
    }

    /**
     * Fill the days before the history started, estimated from the Image Master activity log (every save / reorder /
     * Shopify pull stores how many images the SKU had before and after). A SKU's count on a day is the "after"
     * count of its last logged change up to that day; before its first logged change it is the "before" count;
     * after its last logged change it is today's count. Changes made outside Image Master are not in the log,
     * and inventory is today's, so these points are estimates. Real snapshots are never overwritten.
     *
     * @return int number of days written
     */
    public function backfill(): int
    {
        if (! Schema::hasTable('image_master_activity_logs') || ! Schema::hasTable('badges_data_histories')) {
            return 0;
        }

        $state = $this->currentState();
        if ($state === []) {
            return 0;
        }

        $appTz = (string) (config('app.timezone') ?: 'UTC');
        $events = []; // SKU => list of [ymd, before, after]
        DB::table('image_master_activity_logs')
            ->where('action', '!=', 'audit')
            ->whereNotNull('details')
            ->where('details', 'like', '%"after":[%')
            ->orderBy('id')
            ->select(['id', 'sku', 'created_at', 'details'])
            ->chunkById(500, function ($rows) use (&$events, $appTz) {
                foreach ($rows as $r) {
                    $d = json_decode((string) $r->details, true);
                    if (! is_array($d) || ! is_array($d['before'] ?? null) || ! is_array($d['after'] ?? null)) {
                        continue;
                    }
                    $key = strtoupper(trim(str_replace("\u{00a0}", ' ', (string) $r->sku)));
                    $ymd = Carbon::parse($r->created_at, $appTz)->setTimezone(BadgeDataHistory::TZ)->toDateString();
                    $events[$key][] = [$ymd, count($d['before']), count($d['after'])];
                }
            });
        if ($events === []) {
            return 0;
        }

        $first = null;
        foreach ($events as $list) {
            $first = $first === null ? $list[0][0] : min($first, $list[0][0]);
        }
        $today = now(BadgeDataHistory::TZ)->toDateString();
        if ($first === null || $first >= $today) {
            return 0;
        }

        $existing = BadgeDataHistory::query()
            ->where('page_name', self::PAGE)->where('field', self::FIELD)
            ->pluck('snapshot_date')
            ->map(fn ($d) => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : (string) $d)
            ->flip()->all();

        $constMissing = 0;
        foreach ($state as $sku => $filled) {
            if (! isset($events[$sku]) && $filled < self::REQUIRED_IMAGES) {
                $constMissing++;
            }
        }

        $written = 0;
        for ($day = Carbon::parse($first, BadgeDataHistory::TZ); $day->toDateString() < $today; $day->addDay()) {
            $ymd = $day->toDateString();
            if (isset($existing[$ymd])) {
                continue;
            }
            $missing = $constMissing;
            foreach ($events as $sku => $list) {
                if (! array_key_exists($sku, $state)) {
                    continue; // no inventory now: not counted, same as the page
                }
                $n = $list[0][1]; // before the first logged change
                $last = end($list);
                if ($ymd >= $last[0]) {
                    $n = $state[$sku];
                } else {
                    foreach ($list as $e) {
                        if ($e[0] <= $ymd) {
                            $n = $e[2];
                        }
                    }
                }
                if ($n < self::REQUIRED_IMAGES) {
                    $missing++;
                }
            }
            BadgeDataHistory::recordPage(self::PAGE, [self::FIELD => $missing, 'estimated' => 1, 'total' => count($state)], $day->copy());
            $written++;
        }

        return $written;
    }

    /** One-time automatic backfill (the first time the graph or the dot asks for history). */
    private function ensureBackfilled(): void
    {
        try {
            if (! Schema::hasTable('badges_data_histories')) {
                return;
            }
            $done = BadgeDataHistory::query()->where('page_name', self::PAGE)->where('field', 'backfill_done')->exists();
            if ($done) {
                return;
            }
            $this->backfill();
            BadgeDataHistory::recordPage(self::PAGE, ['backfill_done' => 1]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Save today's point from the server count. Never throws. */
    public function record(): ?array
    {
        try {
            $counts = $this->counts();
            BadgeDataHistory::recordPage(self::PAGE, $counts);

            return $counts;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Save the number the page shows (the browser computes it from the loaded rows). */
    public function recordFromPage(int $missing): void
    {
        BadgeDataHistory::recordPage(self::PAGE, [self::FIELD => max(0, $missing)]);
    }

    /**
     * @param  int  $days  0 = lifetime
     * @return list<array{date: string, full_date: string, value: float}>
     */
    public function series(int $days): array
    {
        if (! Schema::hasTable('badges_data_histories')) {
            return [];
        }

        $this->ensureBackfilled();
        $today = now(BadgeDataHistory::TZ)->toDateString();
        $hasToday = BadgeDataHistory::query()
            ->where('page_name', self::PAGE)->where('field', self::FIELD)
            ->whereDate('snapshot_date', $today)->exists();
        if (! $hasToday) {
            $this->record();
        }

        $query = BadgeDataHistory::query()
            ->where('page_name', self::PAGE)
            ->where('field', self::FIELD)
            ->orderBy('snapshot_date');
        if ($days > 0) {
            $query->whereDate('snapshot_date', '>=', now(BadgeDataHistory::TZ)->subDays($days - 1)->toDateString());
        }

        $out = [];
        foreach ($query->get(['snapshot_date', 'value']) as $row) {
            $ymd = $row->snapshot_date instanceof \DateTimeInterface ? $row->snapshot_date->format('Y-m-d') : (string) $row->snapshot_date;
            $out[] = [
                'date' => Carbon::parse($ymd, BadgeDataHistory::TZ)->format('M d'),
                'full_date' => $ymd,
                'value' => (float) $row->value,
            ];
        }

        return $out;
    }

    /** Value of the latest day before today (for the up / down / same dot). */
    public function previousDay(): ?array
    {
        if (! Schema::hasTable('badges_data_histories')) {
            return null;
        }

        $this->ensureBackfilled();
        $row = BadgeDataHistory::query()
            ->where('page_name', self::PAGE)
            ->where('field', self::FIELD)
            ->whereDate('snapshot_date', '<', now(BadgeDataHistory::TZ)->toDateString())
            ->orderByDesc('snapshot_date')
            ->first(['snapshot_date', 'value']);
        if (! $row) {
            return null;
        }

        return [
            'date' => $row->snapshot_date instanceof \DateTimeInterface ? $row->snapshot_date->format('Y-m-d') : (string) $row->snapshot_date,
            'value' => (float) $row->value,
        ];
    }
}
