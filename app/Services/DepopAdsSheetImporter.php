<?php

namespace App\Services;

use App\Models\DepopAdsSheetRow;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reads the Depop sales / fees export (tab, comma or semicolon separated text, or .xlsx) and saves it to
 * depop_ads_sheet_rows. Re-uploading the same (or an overlapping) sheet updates rows instead of duplicating
 * them. Buyer name and address columns are ignored on purpose.
 */
class DepopAdsSheetImporter
{
    /** Header (normalised) => column. */
    private const MAP = [
        'date_of_sale' => 'sale_date',
        'time_of_sale' => 'sale_time',
        'date_of_listing' => 'listing_date',
        'bundle' => 'bundle',
        'bundle_amount_of_items' => 'bundle_items',
        'buyer' => 'buyer',
        'brand' => 'brand',
        'sku' => 'sku',
        'description' => 'description',
        'size' => 'size',
        'item_price' => 'item_price',
        'buyer_shipping_cost' => 'buyer_shipping_cost',
        'total' => 'total',
        'usps_cost' => 'usps_cost',
        'depop_fee' => 'depop_fee',
        'depop_payments_fee' => 'depop_payments_fee',
        'buyer_marketplace_fee' => 'buyer_marketplace_fee',
        'boosting_fee' => 'boosting_fee',
        'payment_type' => 'payment_type',
        'estimated_payout_date' => 'estimated_payout_date',
        'payout_arrival_date' => 'payout_arrival_date',
        'category' => 'category',
        'us_sales_tax' => 'us_sales_tax',
        'refunded_to_buyer_amount' => 'refunded_to_buyer',
        'fees_refunded_to_seller' => 'fees_refunded_to_seller',
    ];

    private const DATES = ['sale_date', 'listing_date', 'estimated_payout_date', 'payout_arrival_date'];

    private const MONEY = ['item_price', 'buyer_shipping_cost', 'total', 'usps_cost', 'depop_fee', 'depop_payments_fee',
        'buyer_marketplace_fee', 'boosting_fee', 'us_sales_tax', 'refunded_to_buyer', 'fees_refunded_to_seller'];

    /**
     * @return array{rows: int, inserted: int, updated: int, skipped: int, boosted: int, boosting_fee: float}
     *
     * @throws \InvalidArgumentException when the file does not look like a Depop sheet
     */
    public function import(string $path, string $originalName, ?string $uploadedBy = null): array
    {
        $table = $this->readTable($path, $originalName);
        if (count($table) < 2) {
            throw new \InvalidArgumentException('The file has no data rows.');
        }

        $header = array_map(fn ($h) => trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(trim((string) $h))), '_'), array_shift($table));
        $index = [];
        foreach ($header as $i => $h) {
            if (isset(self::MAP[$h]) && ! isset($index[self::MAP[$h]])) {
                $index[self::MAP[$h]] = $i;
            }
        }
        if (! isset($index['sale_date']) || ! isset($index['item_price'])) {
            throw new \InvalidArgumentException('This does not look like a Depop sheet: the "Date of sale" and "Item price" columns were not found.');
        }

        $now = now();
        $batch = [];
        $skipped = 0;
        foreach ($table as $line) {
            $row = [];
            foreach ($index as $col => $i) {
                $v = $line[$i] ?? null;
                $v = $v === null ? null : trim((string) $v);
                if (in_array($col, self::DATES, true)) {
                    $row[$col] = $this->date($v);
                } elseif (in_array($col, self::MONEY, true)) {
                    $row[$col] = $this->money($v);
                } else {
                    $row[$col] = ($v === '' || $v === null) ? null : $v;
                }
            }
            if (($row['sale_date'] ?? null) === null && ($row['item_price'] ?? null) === null) {
                $skipped++; // blank / footer line

                continue;
            }
            $row['row_hash'] = sha1(implode('|', [
                $row['sale_date'] ?? '', $row['sale_time'] ?? '', $row['buyer'] ?? '', $row['sku'] ?? '',
                $row['item_price'] ?? '', $row['total'] ?? '',
            ]));
            $row['source_file'] = mb_substr($originalName, 0, 190);
            $row['uploaded_by'] = $uploadedBy !== null ? mb_substr($uploadedBy, 0, 120) : null;
            $row['updated_at'] = $now;
            $batch[$row['row_hash']] = $row; // the same line twice in one file counts once
        }

        $existing = [];
        foreach (array_chunk(array_keys($batch), 500) as $hashes) {
            foreach (DepopAdsSheetRow::whereIn('row_hash', $hashes)->pluck('row_hash') as $h) {
                $existing[$h] = true;
            }
        }
        $inserted = 0;
        $updated = 0;
        $boosted = 0;
        $boostFee = 0.0;
        $toWrite = [];
        foreach ($batch as $hash => $row) {
            isset($existing[$hash]) ? $updated++ : $inserted++;
            if (($row['boosting_fee'] ?? 0) > 0) {
                $boosted++;
                $boostFee += (float) $row['boosting_fee'];
            }
            $row['created_at'] = $now;
            $row += array_fill_keys(array_values(self::MAP), null);
            ksort($row); // upsert() needs the same column order in every row
            $toWrite[] = $row;
        }

        DB::transaction(function () use ($toWrite) {
            $cols = array_merge(array_values(self::MAP), ['source_file', 'uploaded_by', 'updated_at']);
            foreach (array_chunk($toWrite, 200) as $chunk) {
                DepopAdsSheetRow::upsert($chunk, ['row_hash'], $cols);
            }
        });

        DepopSheetSales::ensureExportOnSheet(true);

        return [
            'rows' => count($batch),
            'inserted' => $inserted,
            'updated' => $updated,
            'skipped' => $skipped,
            'boosted' => $boosted,
            'boosting_fee' => round($boostFee, 2),
        ];
    }

    /** @return list<list<string|null>> */
    private function readTable(string $path, string $name): array
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($ext, ['xlsx', 'xls'], true)) {
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();

            return array_map(
                fn ($r) => array_map(fn ($c) => $c === null ? null : (string) $c, array_values($r)),
                $sheet->toArray(null, true, true, false)
            );
        }

        $h = fopen($path, 'rb');
        if (! $h) {
            throw new \InvalidArgumentException('Could not read the uploaded file.');
        }
        $first = (string) fgets($h);
        rewind($h);
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $delims = ["\t" => substr_count($first, "\t"), ',' => substr_count($first, ','), ';' => substr_count($first, ';')];
        arsort($delims);
        $delim = (string) array_key_first($delims);
        if ($delims[$delim] === 0) {
            fclose($h);
            throw new \InvalidArgumentException('Could not detect the columns (expected a tab, comma or semicolon separated sheet).');
        }

        $rows = [];
        $firstRow = true;
        while (($r = fgetcsv($h, 0, $delim, '"', '')) !== false) {
            if ($firstRow) {
                $r[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($r[0] ?? ''));
                $firstRow = false;
            }
            if ($r === [null] || $r === []) {
                continue;
            }
            $rows[] = array_map(fn ($c) => $c === null ? null : (mb_check_encoding((string) $c, 'UTF-8') ? (string) $c : mb_convert_encoding((string) $c, 'UTF-8', 'Windows-1252')), $r);
        }
        fclose($h);

        return $rows;
    }

    private function money(?string $v): ?float
    {
        if ($v === null) {
            return null;
        }
        $v = trim(str_replace(['$', ',', ' '], '', $v));
        if ($v === '' || $v === '-' || strtoupper($v) === 'N/A') {
            return null;
        }
        $neg = str_starts_with($v, '(') && str_ends_with($v, ')');
        $v = trim($v, '()');

        return is_numeric($v) ? round(($neg ? -1 : 1) * (float) $v, 2) : null;
    }

    /** Depop exports US dates (month first): 11-12-2026, 11/13/2026. */
    private function date(?string $v): ?string
    {
        if ($v === null || $v === '' || $v === '-' || strtoupper($v) === 'N/A') {
            return null;
        }
        foreach (['m-d-Y', 'm/d/Y', 'n/j/Y', 'n-j-Y', 'Y-m-d', 'Y/m/d'] as $fmt) {
            try {
                $d = Carbon::createFromFormat('!'.$fmt, $v);
                if ($d && $d->format($fmt) === $v) {
                    return $d->toDateString();
                }
            } catch (\Throwable) {
                // try the next format
            }
        }
        $ts = strtotime($v);

        return $ts ? date('Y-m-d', $ts) : null;
    }
}
