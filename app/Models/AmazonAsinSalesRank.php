<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Best Sellers Rank per ASIN from the Amazon Catalog Items API, filled by amazon:pull-sales-ranks.
 */
class AmazonAsinSalesRank extends Model
{
    protected $table = 'amazon_asin_sales_ranks';

    protected $fillable = ['asin', 'sales_rank', 'sales_rank_category', 'sales_rank_text', 'fetched_at'];

    protected $casts = [
        'sales_rank' => 'integer',
        'fetched_at' => 'datetime',
    ];

    /**
     * @param  list<string>  $asins
     * @return array<string, self>
     */
    public static function forAsins(array $asins): array
    {
        $asins = array_values(array_unique(array_filter(array_map(fn ($a) => strtoupper(trim((string) $a)), $asins))));
        if ($asins === []) {
            return [];
        }

        $out = [];
        try {
            if (! Schema::hasTable('amazon_asin_sales_ranks')) {
                return [];
            }
            foreach (array_chunk($asins, 500) as $chunk) {
                foreach (self::query()->whereIn('asin', $chunk)->get() as $row) {
                    $out[strtoupper((string) $row->asin)] = $row;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Amazon ASIN sales rank lookup failed', ['error' => $e->getMessage()]);
        }

        return $out;
    }

    /** Whether this rank should replace a live product pull taken at $pulledAt. */
    public function isNewerThan(mixed $pulledAt): bool
    {
        if (! $pulledAt) {
            return true;
        }
        if (! $this->fetched_at) {
            return false;
        }

        return $this->fetched_at->greaterThanOrEqualTo(Carbon::parse($pulledAt));
    }

    /**
     * @return array{sales_rank: int, sales_rank_category: ?string, sales_rank_text: ?string}
     */
    public function rankInfo(): array
    {
        return [
            'sales_rank' => (int) $this->sales_rank,
            'sales_rank_category' => $this->sales_rank_category,
            'sales_rank_text' => $this->sales_rank_text,
        ];
    }
}
