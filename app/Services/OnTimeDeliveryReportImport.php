<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Reads Amazon's On-Time Delivery Rate defect report (CSV, tab-delimited TXT or Excel) into rows for
 * on_time_delivery_records. The report lists late deliveries only, so it cannot give a rate on its own.
 * Columns are matched by header name, so their order does not matter.
 */
class OnTimeDeliveryReportImport
{
    private const TEXT_FIELDS = [
        'order_id' => 64, 'sku' => 191, 'carrier_name' => 100, 'ship_method' => 100,
        'shipping_option' => 100, 'tracking_id' => 128, 'origin_country' => 32,
    ];

    private const DATE_FIELDS = [
        'order_date', 'promised_ship_date', 'ship_confirm_date', 'carrier_first_scan_date',
        'promised_delivery_date', 'promised_delivery_extended_date', 'actual_delivery_date',
    ];

    private const EXACT_HEADERS = [
        'order_id' => ['orderid', 'amazonorderid', 'ordernumber'],
        'sku' => ['sku', 'merchantsku', 'sellersku'],
        'unit_count' => ['unitcount', 'units', 'quantity', 'qty'],
        'order_date' => ['orderdate', 'purchasedate'],
        'carrier_name' => ['carriername', 'carrier'],
        'ship_method' => ['shipmethod', 'shippingmethod'],
        'shipping_option' => ['shippingoption', 'shipoption', 'shippingservice'],
        'tracking_id' => ['trackingid', 'trackingnumber', 'tracking'],
        'origin_country' => ['origincountry', 'countryoforigin', 'shipfromcountry'],
    ];

    private const REQUIRED = [
        'order_id' => 'Order ID',
        'unit_count' => 'Unit count',
        'late_without_extension' => 'Delivered after the promised delivery date without a promise extension',
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, skipped: int, not_late: int, assumed_units: int}
     *
     * @throws \RuntimeException when the file is not the defect report
     */
    public function parse(UploadedFile $file): array
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $lines = in_array($ext, ['xlsx', 'xls'], true)
            ? $this->readExcel($file->getRealPath())
            : $this->readDelimited((string) file_get_contents($file->getRealPath()));

        [$headerIndex, $columns] = $this->findHeader($lines);
        $headers = array_map(fn ($h) => trim((string) $h), $lines[$headerIndex]);

        $rows = [];
        $skipped = 0;
        $notLate = 0;
        $assumedUnits = 0;
        foreach (array_slice($lines, $headerIndex + 1) as $line) {
            // Long numbers such as tracking IDs can be written as ="9334…" so Excel keeps every digit.
            $get = fn (string $field): string => isset($columns[$field])
                ? trim((string) preg_replace('/^="(.*)"$/s', '$1', trim((string) ($line[$columns[$field]] ?? ''))))
                : '';
            if ($get('order_id') === '') {
                $skipped++;

                continue;
            }
            if (! $this->isFlagged($get('late_without_extension'))) {
                $notLate++;

                continue;
            }
            if (! is_numeric($get('unit_count'))) {
                $assumedUnits++;
            }
            $row = $this->mapRow($line, $columns, $headers, $get);
            // The same line twice in one file: the last one wins.
            $rows[$row['row_key']] = $row;
        }

        return ['rows' => array_values($rows), 'skipped' => $skipped, 'not_late' => $notLate, 'assumed_units' => $assumedUnits];
    }

    /** @return list<list<mixed>> */
    private function readExcel(string $path): array
    {
        // Unformatted values, so dates arrive as serial numbers instead of locale-dependent text.
        return IOFactory::load($path)->getActiveSheet()->toArray(null, true, false, false);
    }

    /** @return list<list<string>> */
    private function readDelimited(string $body): array
    {
        if (str_starts_with($body, "\xFF\xFE") || str_starts_with($body, "\xFE\xFF")) {
            $body = mb_convert_encoding($body, 'UTF-8', 'UTF-16');
        } elseif (! mb_check_encoding($body, 'UTF-8')) {
            $body = mb_convert_encoding($body, 'UTF-8', 'Windows-1252');
        }
        $body = preg_replace('/^\xEF\xBB\xBF/', '', $body);

        $sample = substr($body, 0, 4000);
        $delimiter = ',';
        foreach (["\t", ';'] as $candidate) {
            if (substr_count($sample, $candidate) > substr_count($sample, $delimiter)) {
                $delimiter = $candidate;
            }
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $body);
        rewind($handle);
        $lines = [];
        while (($line = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            if ($line !== [null]) {
                $lines[] = $line;
            }
        }
        fclose($handle);

        return $lines;
    }

    /**
     * @param  list<list<mixed>>  $lines
     * @return array{0: int, 1: array<string, int>} header line number and column number per field
     */
    private function findHeader(array $lines): array
    {
        $headerIndex = null;
        $columns = [];
        foreach (array_slice($lines, 0, 10) as $i => $line) {
            $columns = $this->mapHeader($line);
            if (isset($columns['order_id'])) {
                $headerIndex = $i;
                break;
            }
        }

        $missing = array_diff_key(self::REQUIRED, $headerIndex === null ? [] : $columns);
        if ($missing !== []) {
            $found = implode(', ', array_filter(array_map(fn ($c) => trim((string) $c), $lines[$headerIndex ?? 0] ?? [])));

            throw new \RuntimeException(
                'This does not look like the On-Time Delivery Rate defect report. Missing column: "'
                .implode('", "', $missing).'". The header row of this file is: '
                .($found !== '' ? mb_substr($found, 0, 600) : '(empty)')
            );
        }

        return [$headerIndex, $columns];
    }

    /**
     * @param  list<mixed>  $headers
     * @return array<string, int>
     */
    private function mapHeader(array $headers): array
    {
        $columns = [];
        foreach ($headers as $i => $header) {
            $key = strtolower((string) preg_replace('/[^a-z0-9]/i', '', (string) $header));
            if ($key === '') {
                continue;
            }
            $field = null;
            foreach (self::EXACT_HEADERS as $name => $aliases) {
                if (in_array($key, $aliases, true)) {
                    $field = $name;
                    break;
                }
            }
            $has = fn (string $pattern) => preg_match('/'.$pattern.'/', $key) === 1;
            // Late flags first: their names also contain "promised delivery date".
            $field ??= match (true) {
                $has('^(delivered(after|late)|late)') && $has('without') => 'late_without_extension',
                $has('^(delivered(after|late)|late)') && $has('with') => 'late_with_extension',
                $has('promis') && $has('deliver') && $has('without') => 'promised_delivery_date',
                $has('promis') && $has('deliver') && $has('with') => 'promised_delivery_extended_date',
                $has('promis') && $has('ship') => 'promised_ship_date',
                $has('ship(ment)?confirm') => 'ship_confirm_date',
                $has('firstscan') => 'carrier_first_scan_date',
                $has('actual') && $has('deliver') => 'actual_delivery_date',
                default => null,
            };
            if ($field !== null) {
                $columns[$field] ??= $i;
            }
        }

        return $columns;
    }

    /**
     * @param  list<mixed>  $line
     * @param  array<string, int>  $columns
     * @param  list<string>  $headers
     * @return array<string, mixed>
     */
    private function mapRow(array $line, array $columns, array $headers, \Closure $get): array
    {
        $row = [];
        foreach (self::TEXT_FIELDS as $field => $length) {
            $value = mb_substr($get($field), 0, $length);
            $row[$field] = $value !== '' ? $value : null;
        }
        foreach (self::DATE_FIELDS as $field) {
            $row[$field] = $this->parseDate($get($field));
        }
        $row['unit_count'] = is_numeric($get('unit_count')) ? max(0, (int) $get('unit_count')) : 1;
        $row['late_with_extension'] = isset($columns['late_with_extension'])
            ? $this->isFlagged($get('late_with_extension'))
            : null;
        $row['row_key'] = sha1(mb_strtolower($row['order_id'].'|'.$row['sku'].'|'.$row['tracking_id']));

        $raw = [];
        foreach ($headers as $i => $header) {
            if ($header !== '') {
                $raw[$header] = $line[$i] ?? null;
            }
        }
        $row['raw'] = json_encode($raw, JSON_INVALID_UTF8_SUBSTITUTE);

        return $row;
    }

    private function isFlagged(string $value): bool
    {
        return in_array(strtolower($value), ['x', 'y', 'yes', 'true', '1'], true);
    }

    /**
     * A time written with a zone is returned in Pacific time, which Amazon measures deadlines in.
     * A time without one is kept as written.
     */
    private function parseDate(string $value): ?string
    {
        // A value without any digit is not a date (Carbon would read "X" as a time zone and return now).
        if (preg_match('/\d/', $value) !== 1) {
            return null;
        }
        try {
            if (is_numeric($value)) {
                $serial = (float) $value;
                if ($serial < 20000 || $serial > 80000) {
                    return null;
                }

                return Carbon::create(1899, 12, 30)->addSeconds((int) round($serial * 86400))->format('Y-m-d H:i:s');
            }

            // "8/19/26 06:59:59 GMT (8/18/26 23:59:59 PDT)": the bracket already holds the Pacific time.
            if (preg_match('/\(([^)]*\d[^)]*P[SD]T)\)/i', $value, $pacific) === 1) {
                $value = $pacific[1];
            }
            if (preg_match('/^(.*\d)\s*P[SD]T$/i', trim($value), $local) === 1) {
                return Carbon::parse($local[1])->format('Y-m-d H:i:s');
            }
            $date = Carbon::parse($value);
            if (preg_match('/(GMT|UTC|\dZ|[+-]\d{2}:?\d{2})\s*$/i', $value) === 1) {
                $date->setTimezone('America/Los_Angeles');
            }

            return $date->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }
}
