<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Reads eBay's "Item not received" report from Seller Hub (CSV or Excel) into rows for ebay_item_not_received_records.
 * Columns are matched by header name, so their order does not matter.
 */
class EbayItemNotReceivedReportImport
{
    private const FIELDS = [
        'listingsite' => 'listing_site',
        'transactionid' => 'transaction_id',
        'transactiondate' => 'transaction_date',
        'buyerid' => 'buyer_id',
        'itemnumber' => 'item_id',
        'itemid' => 'item_id',
        'itemtitle' => 'item_title',
        'itemprice' => 'item_price',
        'itemcategory' => 'category',
        'shippingcategory' => 'shipping_category',
        'estimateddeliverydate' => 'estimated_delivery_date',
        'handlebydate' => 'handle_by_date',
        'statedhandlingtime' => 'stated_handling_time',
        'trackingnumber' => 'tracking_number',
        'delivereddate' => 'delivered_date',
        'caseid' => 'case_id',
        'casefiledate' => 'case_file_date',
        'includedinratecalculation' => 'included_in_rate',
    ];

    private const DATES = ['transaction_date', 'estimated_delivery_date', 'handle_by_date', 'delivered_date', 'case_file_date'];

    private const LENGTHS = [
        'listing_site' => 64, 'transaction_id' => 64, 'buyer_id' => 100, 'item_id' => 32, 'item_title' => 500,
        'category' => 191, 'shipping_category' => 64, 'tracking_number' => 128, 'case_id' => 64,
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, skipped: int}
     *
     * @throws \RuntimeException when the file is not the item not received report
     */
    public function parse(UploadedFile $file, int $channel = 1): array
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $lines = in_array($ext, ['xlsx', 'xls'], true)
            ? IOFactory::load($file->getRealPath())->getActiveSheet()->toArray(null, true, false, false)
            : $this->readDelimited((string) file_get_contents($file->getRealPath()));

        [$headerIndex, $columns] = $this->findHeader($lines);
        $headers = array_map(fn ($h) => trim((string) $h), $lines[$headerIndex]);

        $rows = [];
        $skipped = 0;
        foreach (array_slice($lines, $headerIndex + 1) as $line) {
            $get = fn (string $field): string => isset($columns[$field])
                ? $this->clean((string) ($line[$columns[$field]] ?? ''))
                : '';
            if ($get('transaction_id') === '' && $get('case_id') === '') {
                $skipped++;

                continue;
            }

            $row = [];
            foreach (array_unique(array_values(self::FIELDS)) as $field) {
                $value = $get($field);
                if (in_array($field, self::DATES, true)) {
                    $row[$field] = $this->parseDate($value);
                } elseif ($field === 'included_in_rate') {
                    $row[$field] = $value === '' ? null : in_array(strtolower($value), ['yes', 'y', 'true', '1'], true);
                } elseif ($field === 'stated_handling_time') {
                    $row[$field] = is_numeric($value) ? (int) $value : null;
                } elseif ($field === 'item_price') {
                    $number = preg_replace('/[^0-9.\-]/', '', $value);
                    $row[$field] = is_numeric($number) && $number !== '' ? round((float) $number, 2) : null;
                } else {
                    $value = mb_substr($value, 0, self::LENGTHS[$field] ?? 191);
                    $row[$field] = $value !== '' ? $value : null;
                }
            }
            $row['channel'] = $channel;
            $row['row_key'] = sha1(mb_strtolower(($channel > 1 ? $channel.'|' : '').($row['transaction_id'] ?? '').'|'.($row['item_id'] ?? '').'|'.($row['case_id'] ?? '')));

            $raw = [];
            foreach ($headers as $i => $header) {
                if ($header !== '') {
                    $raw[$header] = $line[$i] ?? null;
                }
            }
            $row['raw'] = json_encode($raw, JSON_INVALID_UTF8_SUBSTITUTE);
            // The same case twice in one file: the last one wins.
            $rows[$row['row_key']] = $row;
        }

        return ['rows' => array_values($rows), 'skipped' => $skipped];
    }

    /** Takes out Excel's ="123" wrapper, which eBay uses for IDs and tracking numbers. */
    private function clean(string $value): string
    {
        return trim((string) preg_replace('/^="(.*)"$/s', '$1', trim($value)));
    }

    /** @return list<list<string>> */
    private function readDelimited(string $body): array
    {
        if (str_starts_with($body, "\xFF\xFE") || str_starts_with($body, "\xFE\xFF")) {
            $body = mb_convert_encoding($body, 'UTF-8', 'UTF-16');
        } elseif (! mb_check_encoding($body, 'UTF-8')) {
            $body = mb_convert_encoding($body, 'UTF-8', 'Windows-1252');
        }
        $body = (string) preg_replace('/^\xEF\xBB\xBF/', '', $body);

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
     * @return array{0: int, 1: array<string, int>}
     */
    private function findHeader(array $lines): array
    {
        foreach (array_slice($lines, 0, 20) as $i => $line) {
            $columns = [];
            foreach ($line as $col => $header) {
                $key = strtolower((string) preg_replace('/[^a-z0-9]/i', '', (string) $header));
                if (isset(self::FIELDS[$key])) {
                    $columns[self::FIELDS[$key]] ??= $col;
                }
            }
            if (isset($columns['transaction_id']) && (isset($columns['case_id']) || isset($columns['item_id']))) {
                return [$i, $columns];
            }
        }

        $first = implode(', ', array_filter(array_map(fn ($c) => trim((string) $c), $lines[0] ?? [])));

        throw new \RuntimeException(
            'This does not look like eBay\'s Item not received report (no "Transaction ID" and "Case ID" columns found). '
            .'Header row seen: '.($first !== '' ? mb_substr($first, 0, 400) : '(empty)')
        );
    }

    /** "Oct 05, 2026 16:08:41 PDT" is kept as written (eBay shows Pacific time); a blank or " " is no date. */
    private function parseDate(string $value): ?string
    {
        if (preg_match('/\d/', $value) !== 1) {
            return null;
        }
        try {
            if (is_numeric($value)) {
                $serial = (float) $value;

                return $serial < 20000 || $serial > 80000
                    ? null
                    : Carbon::create(1899, 12, 30)->addSeconds((int) round($serial * 86400))->format('Y-m-d H:i:s');
            }
            $value = trim((string) preg_replace('/\s*P[SD]T$/i', '', trim($value)));

            return Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }
}