<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Reads eBay's "Late shipment" report from Seller Hub (Performance > Seller dashboard > Late shipment > Download),
 * as CSV or Excel, into rows for ebay_late_shipment_records. eBay's API only gives the rate, not these transactions.
 * The lines above the header ("Evaluation Period: Dec 2026" ...) are read as well. Columns are matched by name.
 */
class EbayLateShipmentReportImport
{
    private const FIELDS = [
        'region' => 'region',
        'transactiondateandtime' => 'transaction_date',
        'paymentcleareddateandtime' => 'payment_cleared_date',
        'itemtitle' => 'item_title',
        'trackingindicateslatedelivery' => 'tracking_late',
        'buyerindicateslatedelivery' => 'buyer_late',
        'transactioncounted' => 'counted',
        'statedhandlingtime' => 'stated_handling_time',
        'handlebydate' => 'handle_by_date',
        'firstscandate' => 'first_scan_date',
        'handlingtimemissed' => 'handling_missed',
        'handlingtimemissedbyhours' => 'missed_hours',
        'latesttrackingnumber' => 'tracking_number',
        'trackinguploaddate' => 'tracking_upload_date',
        'transactiontype' => 'transaction_type',
        'maxestimateddeliverydate' => 'max_estimated_delivery_date',
        'deliveryscandate' => 'delivery_scan_date',
        'carrierused' => 'carrier',
        'carrierserviceused' => 'carrier_service',
        'itemid' => 'item_id',
        'category' => 'category',
        'buyerid' => 'buyer_id',
        'transactionid' => 'transaction_id',
        'listingevaluationsite' => 'listing_site',
        'order' => 'order_number',
    ];

    private const DATES = [
        'transaction_date', 'payment_cleared_date', 'handle_by_date', 'first_scan_date', 'tracking_upload_date',
        'max_estimated_delivery_date', 'delivery_scan_date',
    ];

    private const FLAGS = ['tracking_late', 'buyer_late', 'counted', 'handling_missed'];

    private const LENGTHS = [
        'region' => 64, 'item_title' => 500, 'tracking_number' => 128, 'transaction_type' => 64, 'carrier' => 100,
        'carrier_service' => 100, 'item_id' => 32, 'category' => 191, 'buyer_id' => 100, 'transaction_id' => 64,
        'listing_site' => 64, 'order_number' => 64,
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, skipped: int, evaluation_period: ?string, transaction_period: ?string}
     *
     * @throws \RuntimeException when the file is not the late shipment report
     */
    public function parse(UploadedFile $file, int $channel = 1): array
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $lines = in_array($ext, ['xlsx', 'xls'], true)
            ? IOFactory::load($file->getRealPath())->getActiveSheet()->toArray(null, true, false, false)
            : $this->readDelimited((string) file_get_contents($file->getRealPath()));

        [$headerIndex, $columns] = $this->findHeader($lines);
        $headers = array_map(fn ($h) => trim((string) $h), $lines[$headerIndex]);

        $evaluation = null;
        $period = null;
        foreach (array_slice($lines, 0, $headerIndex) as $line) {
            $first = trim((string) ($line[0] ?? ''));
            if (preg_match('/^Evaluation Period:\s*(.+)$/i', $first, $m) === 1) {
                $evaluation = trim($m[1]);
            } elseif (preg_match('/^Transaction Period:\s*(.+)$/i', $first, $m) === 1) {
                $period = trim($m[1]);
            }
        }

        $rows = [];
        $skipped = 0;
        foreach (array_slice($lines, $headerIndex + 1) as $line) {
            $get = fn (string $field): string => isset($columns[$field])
                ? $this->clean((string) ($line[$columns[$field]] ?? ''))
                : '';
            if ($get('transaction_id') === '' && $get('order_number') === '') {
                $skipped++;

                continue;
            }

            $row = [];
            foreach (self::FIELDS as $field) {
                $value = $get($field);
                if (in_array($field, self::DATES, true)) {
                    $row[$field] = $this->parseDate($value);
                } elseif (in_array($field, self::FLAGS, true)) {
                    $row[$field] = $value === '' ? null : $this->isYes($value);
                } elseif ($field === 'stated_handling_time') {
                    $row[$field] = is_numeric($value) ? (int) $value : null;
                } elseif ($field === 'missed_hours') {
                    $row[$field] = is_numeric($value) ? round((float) $value, 2) : null;
                } else {
                    $value = mb_substr($value, 0, self::LENGTHS[$field] ?? 191);
                    $row[$field] = $value !== '' ? $value : null;
                }
            }
            $row['evaluation_period'] = $evaluation;
            $row['transaction_period'] = $period;
            $row['channel'] = $channel;
            // eBay 1 keeps the key it always had; the other accounts add their number, so the same order ID cannot clash.
            $row['row_key'] = sha1(mb_strtolower(($channel > 1 ? $channel.'|' : '').($row['transaction_id'] ?? '').'|'.($row['item_id'] ?? '').'|'.($row['order_number'] ?? '')));

            $raw = [];
            foreach ($headers as $i => $header) {
                if ($header !== '') {
                    $raw[$header] = $line[$i] ?? null;
                }
            }
            $row['raw'] = json_encode($raw, JSON_INVALID_UTF8_SUBSTITUTE);
            // The same transaction twice in one file: the last one wins.
            $rows[$row['row_key']] = $row;
        }

        return ['rows' => array_values($rows), 'skipped' => $skipped, 'evaluation_period' => $evaluation, 'transaction_period' => $period];
    }

    /** Takes out Excel's ="123" wrapper and =HYPERLINK( "url" , "text" ) formulas, which eBay uses for IDs and titles. */
    private function clean(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^=HYPERLINK\(\s*"{1,2}[^"]*"{1,2}\s*,\s*"{1,2}(.*?)"{1,2}\s*\)$/is', $value, $m) === 1) {
            $value = $m[1];
        }
        $value = (string) preg_replace('/^="(.*)"$/s', '$1', $value);

        return trim($value);
    }

    private function isYes(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['yes', 'y', 'true', '1', 'x'], true);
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
            if (isset($columns['transaction_id']) || (isset($columns['order_number']) && isset($columns['item_id']))) {
                return [$i, $columns];
            }
        }

        $first = implode(', ', array_filter(array_map(fn ($c) => trim((string) $c), $lines[6] ?? $lines[0] ?? [])));

        throw new \RuntimeException(
            'This does not look like eBay\'s Late shipment report (no "Transaction ID" / "Order" columns found). '
            .'Header row seen: '.($first !== '' ? mb_substr($first, 0, 400) : '(empty)')
        );
    }

    /** "Oct 05, 2026 16:08:41 PDT" and "Oct 31, 2026 18:40:58" are both kept as written (eBay shows Pacific time). */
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