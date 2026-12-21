<?php

namespace App\Http\Controllers\MarketPlace\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The rows of a page that mirrors a main page (TikTok 2 = TikTok 1): the shop's own rows, but the item specifics and the
 * category tab of every SKU are exactly the ones the main page shows for it (same columns, same values). A value only this
 * shop has for a column the main page leaves blank is kept. Title, price, listing state, product ID and pending edits stay
 * the shop's own. Nothing is loaded from the marketplace (the attribute lists are the main page's).
 *
 * The host class extends the main page's controller (aspectKey() ...).
 */
trait MirrorsMainRows
{
    /** Class of the controller whose rows are copied. */
    abstract protected function mainRowsController(): string;

    public function rows(Request $request)
    {
        $own = parent::rows($request);
        try {
            $ownJson = $own->getData(true);
            if (! is_array($ownJson) || ! isset($ownJson['data']) || ! is_array($ownJson['data'])) {
                return $own;
            }
            $mainJson = app($this->mainRowsController())->rows($request)->getData(true);
            if (! is_array($mainJson) || ! isset($mainJson['data']) || ! is_array($mainJson['data'])) {
                return $own;
            }
            $main = [];
            foreach ($mainJson['data'] as $row) {
                $main[mb_strtolower(trim((string) ($row['sku'] ?? '')))] = $row;
            }
            $blank = static fn ($v): bool => $v === null || $v === '' || $v === [] || (is_string($v) && trim($v) === '');
            foreach ($ownJson['data'] as $i => $row) {
                $source = $main[mb_strtolower(trim((string) ($row['sku'] ?? '')))] ?? null;
                if ($source === null) {
                    continue;
                }
                $mine = [];
                foreach (is_array($row['specifics'] ?? null) ? $row['specifics'] : [] as $name => $value) {
                    if (! $blank($value)) {
                        $mine[$this->aspectKey((string) $name)] = $value;
                    }
                }
                $specifics = is_array($source['specifics'] ?? null) ? $source['specifics'] : [];
                foreach ($specifics as $name => $value) {
                    $key = $this->aspectKey((string) $name);
                    if ($blank($value) && isset($mine[$key])) {
                        $specifics[$name] = $mine[$key];
                    }
                }
                $ownJson['data'][$i]['specifics'] = $specifics;
                $ownJson['data'][$i]['category'] = (string) ($source['category'] ?? $row['category'] ?? '');
                $ownJson['data'][$i]['push_cols'] = array_values(array_filter(
                    (array) ($row['push_cols'] ?? []),
                    static fn ($col) => array_key_exists($col, $specifics)
                ));
            }
            $ownJson['temu_pending'] = [];
            $ownJson['attr_pending'] = [];
            $ownJson['cell_styles'] = (object) ($ownJson['cell_styles'] ?? []);

            return response()->json($ownJson);
        } catch (\Throwable $e) {
            Log::warning('Item data: could not copy the main page rows', ['page' => static::class, 'error' => $e->getMessage()]);

            return $own;
        }
    }
}
