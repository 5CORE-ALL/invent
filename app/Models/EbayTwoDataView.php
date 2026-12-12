<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EbayTwoDataView extends Model
{
    use HasFactory;

    protected $table = 'ebay_two_data_views'; // Custom table name
    protected $fillable = ['sku', 'value'];

    protected $casts = [
        'value' => 'array',
    ];

    /** Match the saved-price lookup used by eBay pushes. Do not fold listing punctuation or condition suffixes. */
    public static function analyticsSkuKey(string $sku): string
    {
        return strtoupper(trim($sku));
    }

    public static function analyticsValues(array $catalogSkus, Collection $metrics): Collection
    {
        // Some OPEN BOX / USED listings have no base product and are rendered from metrics alone.
        $keys = collect($catalogSkus)->concat($metrics->pluck('sku'))
            ->map(fn ($sku) => self::analyticsSkuKey((string) $sku))
            ->filter(fn ($key) => $key !== '')->unique()->values();

        $values = collect();
        $rows = self::query()->select('sku', 'value')->whereIn(DB::raw('UPPER(TRIM(sku))'), $keys)
            ->orderBy('updated_at')->orderBy('id')->cursor();
        foreach ($rows as $row) {
            $key = self::analyticsSkuKey($row->sku);
            $data = $row->value;
            if (is_string($data)) {
                $data = json_decode($data, true);
            }
            if (is_array($data)) {
                // SKU is indexed, not unique. A status-only record must not erase SPRICE,
                // but a later explicit clear (zero or null) must win.
                $values->put($key, array_replace($values->get($key, []), $data));
            }
        }

        return $values;
    }
}
