<?php

namespace App\Services\Wayfair\Inventory;

use App\Services\Wayfair\WayfairPriceSyncService;
use Carbon\Carbon;

/**
 * Parses Partner Home's "All Inventory" CSV (Inventory Management > Export Inventory).
 *
 * Columns: Part Number, Wayfair MPLID, Warehouse Name, Warehouse Type, In Stock, Available,
 * Back In Stock Quantity, Back In Stock Date, Order Past 90 Days, In Stock Update, Retail Price, Priority Products.
 * A part number can appear once per warehouse; quantities are summed.
 */
class WayfairInventoryExportReader
{
    /**
     * @return array{rows: array<string, array{part: string, mplid: ?string, in_stock: int, available: int, updated_at: ?Carbon, warehouses: int}>, row_count: int, errors: list<string>}
     */
    public function read(string $path): array
    {
        $result = ['rows' => [], 'row_count' => 0, 'errors' => []];
        if (! is_file($path) || ! is_readable($path)) {
            $result['errors'][] = 'Inventory export is not readable: '.$path;

            return $result;
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            $result['errors'][] = 'Inventory export could not be opened.';

            return $result;
        }

        try {
            // Skip a UTF-8 BOM before parsing so a quoted first header is still recognised.
            if (fread($handle, 3) !== "\xEF\xBB\xBF") {
                rewind($handle);
            }
            $header = fgetcsv($handle);
            if (! is_array($header)) {
                $result['errors'][] = 'Inventory export is empty.';

                return $result;
            }
            $columns = [];
            foreach ($header as $i => $name) {
                $name = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $name)));
                if (str_starts_with($name, 'wayfair mplid')) {
                    $name = 'mplid';
                }
                $columns[$name] = $i;
            }
            foreach (['part number', 'in stock', 'available'] as $required) {
                if (! isset($columns[$required])) {
                    $result['errors'][] = 'Inventory export is missing the "'.$required.'" column. Wayfair may have changed the file layout.';
                }
            }
            if ($result['errors'] !== []) {
                return $result;
            }

            while (($line = fgetcsv($handle)) !== false) {
                if ($line === [null] || $line === []) {
                    continue;
                }
                $part = trim((string) ($line[$columns['part number']] ?? ''));
                if ($part === '') {
                    continue;
                }
                $result['row_count']++;
                $key = WayfairPriceSyncService::normalizeSku($part);
                $inStock = $this->int($line[$columns['in stock']] ?? null);
                $available = $this->int($line[$columns['available']] ?? null);
                $updated = $this->date($line[$columns['in stock update'] ?? -1] ?? null);
                $mplid = isset($columns['mplid']) ? trim((string) ($line[$columns['mplid']] ?? '')) : '';

                if (! isset($result['rows'][$key])) {
                    $result['rows'][$key] = [
                        'part' => $part,
                        'mplid' => $mplid !== '' ? $mplid : null,
                        'in_stock' => 0,
                        'available' => 0,
                        'updated_at' => null,
                        'warehouses' => 0,
                    ];
                }
                $row = &$result['rows'][$key];
                $row['in_stock'] += $inStock;
                $row['available'] += $available;
                $row['warehouses']++;
                if ($updated && (! $row['updated_at'] || $updated->gt($row['updated_at']))) {
                    $row['updated_at'] = $updated;
                }
                unset($row);
            }
        } finally {
            fclose($handle);
        }

        return $result;
    }

    private function int(mixed $value): int
    {
        $value = trim((string) $value);

        return is_numeric($value) ? (int) round((float) $value) : 0;
    }

    private function date(mixed $value): ?Carbon
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y/m/d H:i:s \U\T\C', $value, 'UTC') ?: null;
        } catch (\Throwable) {
            return null;
        }
    }
}
