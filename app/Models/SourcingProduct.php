<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

/**
 * A product that is still being sourced.
 *
 * Deliberately NOT stored in product_master: that keeps these SKUs out of CP Masters and every other
 * page. Purchase Forecast Analysis (and Purchase Order, which is built from it) add them back through
 * forecastRows().
 */
class SourcingProduct extends Model
{
    use SoftDeletes;

    protected $table = 'sourcing_products';

    protected $fillable = [
        'sku',
        'parent',
        'title',
        'supplier',
        'image_path',
        'item_link',
        'cp',
        'moq',
        'cbm',
        'remark',
        'created_by',
    ];

    /** Fields the sourcing page may edit inline. */
    public const EDITABLE = ['sku', 'parent', 'title', 'supplier', 'image_path', 'item_link', 'cp', 'moq', 'cbm', 'remark'];

    public static function normalizeSku(?string $sku): string
    {
        return strtoupper(trim(str_replace("\u{00a0}", ' ', (string) $sku)));
    }

    public static function tableReady(): bool
    {
        try {
            return Schema::hasTable('sourcing_products');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Product Master `Values`-shaped array, so Forecast / Order read it exactly like a CP Master row. */
    public function toValues(): array
    {
        $values = [];
        foreach (['cp' => $this->cp, 'moq' => $this->moq, 'cbm' => $this->cbm] as $key => $val) {
            if ($val !== null && $val !== '') {
                $values[$key] = $val + 0;
            }
        }
        if (filled($this->image_path)) {
            $values['image_path'] = $this->image_path;
        }
        $values['status'] = 'Sourcing';

        return $values;
    }

    /**
     * Rows shaped like the `DB::table('product_master')->get(['sku','parent','Values'])` rows that the
     * Forecast Analysis grid walks. SKUs already present in $excludeNormalizedSkus (i.e. they exist in
     * CP Master) are skipped so a SKU can never appear twice.
     *
     * @param  array<string, mixed>  $excludeNormalizedSkus  keys = normalized SKUs
     * @return \Illuminate\Support\Collection<int, \stdClass>
     */
    public static function forecastRows(array $excludeNormalizedSkus = [])
    {
        if (! self::tableReady()) {
            return collect();
        }

        return self::query()->orderBy('id')->get()
            ->reject(fn (self $p) => isset($excludeNormalizedSkus[self::normalizeSku($p->sku)]))
            ->map(fn (self $p) => (object) [
                'sku' => $p->sku,
                'parent' => (string) ($p->parent ?? ''),
                'Values' => json_encode($p->toValues()),
                'is_sourcing' => true,
            ])
            ->values();
    }

    /** @return array<string, self> normalized SKU => row */
    public static function mapBySku(): array
    {
        if (! self::tableReady()) {
            return [];
        }
        $map = [];
        foreach (self::query()->get() as $p) {
            $map[self::normalizeSku($p->sku)] = $p;
        }

        return $map;
    }
}
