<?php

namespace App\Http\Controllers\MarketPlace\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * For the Temu Data pages (Temu 1, 2, 3): a blank cell of a category column takes the value the SKU already has on
 * Amz Data or eBay 1 Data for a column of the same field (same name, or a known alias: Brand = Brand Name,
 * Color = Colour, MPN = Part Number ...). Amazon is read first, then eBay 1.
 *
 * Only the columns a SKU already has are filled (never a second column for the same field), and a value Temu holds is kept.
 * Needs aspectKey() and skuKey() of Ebay1DataController.
 */
trait FillsSpecificsFromOtherChannels
{
    /** @var array<string, array<string, string>>|null SKU key => match key => value */
    private ?array $otherChannelValuesMemo = null;

    /**
     * The item-specific tables read, in the order they win.
     *
     * @return array<string, string> table => label
     */
    protected function specificsSourceTables(): array
    {
        return ['amz1_item_specifics' => 'Amz Data', 'ebay1_item_specifics' => 'eBay 1 Data'];
    }

    /** Names the same field goes by on the marketplaces: the first of each group is the shared key. */
    protected static function specificFieldAliases(): array
    {
        return [
            'mpn' => ['manufacturerpartnumber', 'partnumber', 'mfrpartnumber', 'manufacturerpart', 'manufacturerpartno'],
            'model' => ['modelnumber', 'modelname', 'modelno'],
            'countryoforigin' => ['countryregionofmanufacture', 'countryofmanufacture', 'countryofmanufacturer', 'countryregionoforigin', 'madein'],
            'numberofitems' => ['numberinpack', 'itempackagequantity', 'unitcount', 'quantityinpack', 'packquantity', 'piececount'],
            'color' => ['colour', 'colorname', 'colorfamily'],
            'brand' => ['brandname'],
            'manufacturer' => ['manufacturername', 'maker'],
            'material' => ['materialtype', 'materialcomposition', 'majormaterial'],
            'itemweight' => ['weight', 'productweight'],
            'itemlength' => ['length', 'productlength'],
            'itemwidth' => ['width', 'productwidth'],
            'itemheight' => ['height', 'productheight'],
        ];
    }

    protected function isBlankSpecificValue(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['', 'does not apply', 'not applicable', '—'], true);
    }

    /**
     * The keys a column name can be matched by, best first: its own key, the same without a leading "Item" or a
     * trailing "Name" / "Number", then the shared key of its alias group, then the stems of its words.
     *
     * @return list<string>
     */
    protected function specificMatchKeys(string $name): array
    {
        $own = $this->aspectKey($name);
        if ($own === '') {
            return [];
        }
        $keys = [$own];
        $bare = $own;
        foreach (['item', 'product'] as $prefix) {
            if (strlen($bare) > strlen($prefix) + 4 && str_starts_with($bare, $prefix)) {
                $bare = substr($bare, strlen($prefix));
                $keys[] = $bare;
            }
        }
        foreach (['name', 'number'] as $suffix) {
            if (strlen($bare) > strlen($suffix) + 2 && str_ends_with($bare, $suffix)) {
                $keys[] = substr($bare, 0, -strlen($suffix));
            }
        }
        foreach ($keys as $candidate) {
            foreach (self::specificFieldAliases() as $shared => $aliases) {
                if ($candidate === $shared || in_array($candidate, $aliases, true)) {
                    $keys[] = $shared;
                    break 2;
                }
            }
        }

        // Last resort: the same words in a different form ("Water resistant" = "Water Resistance Level").
        $words = preg_split('/[^a-z0-9]+/', strtolower($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stems = [];
        foreach ($words as $word) {
            if (in_array($word, ['item', 'name', 'number', 'level', 'product', 'the', 'of', 'for', 'and', 'a', 'an'], true)) {
                continue;
            }
            $stems[substr($word, 0, 5)] = true;
        }
        if (count($stems) >= 2) {
            $stemList = array_keys($stems);
            sort($stemList);
            $keys[] = 'words:'.implode('+', $stemList);
        }

        // Plural and singular are the same field ("Materials" = "Material", "Features" = "Feature").
        foreach ($keys as $candidate) {
            if (str_starts_with($candidate, 'words:')) {
                continue;
            }
            if (strlen($candidate) > 5 && str_ends_with($candidate, 'ies')) {
                $keys[] = substr($candidate, 0, -3).'y';
            } elseif (strlen($candidate) > 4 && str_ends_with($candidate, 's') && ! str_ends_with($candidate, 'ss')) {
                $keys[] = substr($candidate, 0, -1);
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * The item specifics every SKU has on the source pages, by match key (blank and "Does not apply" left out).
     * The first source that has a value for a field keeps it.
     *
     * @return array<string, array<string, string>>
     */
    protected function otherChannelValuesBySku(): array
    {
        if ($this->otherChannelValuesMemo !== null) {
            return $this->otherChannelValuesMemo;
        }
        $this->otherChannelValuesMemo = [];
        foreach (array_keys($this->specificsSourceTables()) as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach (DB::table($table)->select(['sku', 'specifics'])->get() as $row) {
                $decoded = json_decode((string) $row->specifics, true);
                if (! is_array($decoded)) {
                    continue;
                }
                $key = $this->skuKey((string) $row->sku);
                foreach ($decoded as $name => $value) {
                    $name = (string) $name;
                    $value = is_scalar($value) ? trim((string) $value) : '';
                    if ($name === '' || str_starts_with($name, '__') || $this->isBlankSpecificValue($value)) {
                        continue;
                    }
                    foreach ($this->specificMatchKeys($name) as $matchKey) {
                        if (! isset($this->otherChannelValuesMemo[$key][$matchKey])) {
                            $this->otherChannelValuesMemo[$key][$matchKey] = $value;
                        }
                    }
                }
            }
        }

        return $this->otherChannelValuesMemo;
    }

    /**
     * A blank Temu cell takes the value Amz Data / eBay 1 Data has for the column of the same field.
     *
     * @param  array<string, mixed>  $specifics
     * @return array<string, mixed>
     */
    protected function fillSpecificsFromElsewhere(array $specifics, string $skuKey, string $sku = '', string $category = ''): array
    {
        $others = $this->otherChannelValuesBySku()[$skuKey] ?? [];
        if ($others === []) {
            return $specifics;
        }
        $filled = [];
        foreach ($specifics as $name => $value) {
            $name = (string) $name;
            if ($name === '' || str_starts_with($name, '__') || ! $this->isBlankSpecificValue(is_scalar($value) ? (string) $value : '')) {
                continue;
            }
            $keys = $this->specificMatchKeys($name);
            // The first column of a field takes the value; a repeated spelling of it stays as it is.
            if ($keys === [] || isset($filled[$keys[0]])) {
                continue;
            }
            foreach ($keys as $matchKey) {
                if (isset($others[$matchKey])) {
                    $filled[$keys[0]] = true;
                    $specifics[$name] = $others[$matchKey];
                    break;
                }
            }
        }

        return $specifics;
    }
}
