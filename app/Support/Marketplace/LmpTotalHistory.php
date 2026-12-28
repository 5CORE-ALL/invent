<?php

namespace App\Support\Marketplace;

use App\Models\BadgeData;
use App\Models\BadgeDataHistory;
use App\Support\Badges\LmpMissingBadgeCalculator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Daily history of the LMP total badges on /price-gt-lmp and /lmp-missing-data.
 * One value per Pacific day in badges_data_histories; the latest value of the day wins.
 */
class LmpTotalHistory
{
    private function __construct(
        private readonly string $page,
        private readonly string $field,
        private readonly bool $saveBadge = false,
    ) {}

    public static function lmpIssues(): self
    {
        return new self('price-gt-lmp', 'lmp_issues');
    }

    /** Same series the home dashboard LMP M. badge uses. */
    public static function lmpMissing(): self
    {
        return new self(LmpMissingBadgeCalculator::PAGE_NAME, 'lmp_missing', true);
    }

    public function record(int $total): void
    {
        $data = [$this->field => max(0, $total)];
        try {
            if ($this->saveBadge) {
                BadgeData::saveForPage($this->page, $data);
            } else {
                BadgeDataHistory::recordPage($this->page, $data);
            }
        } catch (\Throwable $e) {
            // History must never block the page.
            Log::warning('LMP history snapshot failed ('.$this->page.'): '.$e->getMessage());
        }
    }

    /**
     * Latest saved value from a day before today.
     *
     * @return array{date: string, value: int}|null
     */
    public function previous(): ?array
    {
        try {
            if (! Schema::hasTable('badges_data_histories')) {
                return null;
            }

            $row = $this->query()
                ->whereDate('snapshot_date', '<', self::today())
                ->orderByDesc('snapshot_date')
                ->first(['snapshot_date', 'value']);

            return $row ? [
                'date' => Carbon::parse($row->snapshot_date)->toDateString(),
                'value' => (int) round((float) $row->value),
            ] : null;
        } catch (\Throwable $e) {
            Log::warning('LMP history lookup failed ('.$this->page.'): '.$e->getMessage());

            return null;
        }
    }

    /**
     * @param  int  $days  0 = lifetime
     * @return list<array{date: string, full_date: string, value: int}>
     */
    public function series(int $days): array
    {
        if (! Schema::hasTable('badges_data_histories')) {
            return [];
        }

        $q = $this->query()->orderBy('snapshot_date');
        if ($days > 0) {
            $q->whereDate('snapshot_date', '>=', now(BadgeDataHistory::TZ)->subDays($days - 1)->toDateString());
        }

        $out = [];
        foreach ($q->get(['snapshot_date', 'value']) as $row) {
            $day = Carbon::parse($row->snapshot_date);
            $out[] = [
                'date' => $day->format('M j'),
                'full_date' => $day->toDateString(),
                'value' => (int) round((float) $row->value),
            ];
        }

        return $out;
    }

    public static function today(): string
    {
        return now(BadgeDataHistory::TZ)->toDateString();
    }

    private function query()
    {
        return BadgeDataHistory::query()
            ->where('page_name', $this->page)
            ->where('field', $this->field)
            ->whereNotNull('value');
    }
}
