<?php

namespace App\Services;

use App\Models\BadgeDataHistory;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use Carbon\Carbon;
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

    /** @return array{total: int, missing_images: int, with_images: int} */
    public function counts(): array
    {
        $inv = [];
        ShopifySku::query()->orderBy('id')->get(['sku', 'inv'])->each(function ($row) use (&$inv) {
            $inv[str_replace("\u{00a0}", ' ', (string) $row->sku)] = (float) ($row->inv ?? 0);
        });

        $columns = array_merge(['id', 'sku'], array_map(fn ($i) => 'image'.$i, range(1, 20)));
        $total = 0;
        $missing = 0;
        ProductMaster::query()
            ->whereRaw("UPPER(sku) NOT LIKE '%PARENT%'")
            ->orderBy('id')
            ->select($columns)
            ->chunkById(1000, function ($products) use (&$total, &$missing, $inv) {
                foreach ($products as $p) {
                    $sku = str_replace("\u{00a0}", ' ', (string) $p->sku);
                    if (($inv[$sku] ?? 0) <= 0) {
                        continue;
                    }
                    $total++;
                    $filled = 0;
                    for ($i = 1; $i <= 20; $i++) {
                        if (trim((string) ($p->{'image'.$i} ?? '')) !== '') {
                            $filled++;
                        }
                    }
                    if ($filled < self::REQUIRED_IMAGES) {
                        $missing++;
                    }
                }
            });

        return ['total' => $total, 'missing_images' => $missing, 'with_images' => $total - $missing];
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
