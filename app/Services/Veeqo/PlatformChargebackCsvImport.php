<?php

namespace App\Services\Veeqo;

use App\Models\VeeqoChargeback;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shipping label charge exports from platforms with no label-billing API.
 *
 * Shopify bill export (Charge category, Description, Amount, Order, Charge date, Bill #, ...):
 *   shipping_fee rows are label purchases ("Ground Advantage to Bronx, New York") or
 *   "Shipping Label Price Adjustment" (carrier chargebacks). Amounts are positive charges.
 * Temu "Transactions by custom date range" (Date, Transaction type, Order ID, Other, Total, ...):
 *   "Shipping label purchase adjustment" rows keyed by the label order (DO...). Totals are signed.
 *
 * Shippo "export_user_<id>_<hash>.csv" (Creation Date, Type, Description, Credit, Amount, Currency,
 *   Transaction Object ID, Tracking Number, ..., Carrier, Order Number, Invoice Number, Paid, ...):
 *   every row is a label surcharge / correction billed by the carrier (LABEL_SURCHARGE). Amounts are
 *   positive charges; Credit = True marks a refund. Shippo's Order Number is usually empty, so the order
 *   is found from the tracking number afterwards.
 *
 * None of these exports has a transaction id, so rows are keyed by their content plus the occurrence
 * number of identical rows in the file; re-importing the same or an overlapping file upserts.
 */
class PlatformChargebackCsvImport
{
    public const PLATFORMS = [
        'shopify' => ['source' => 'shopify_csv', 'name' => 'Shopify', 'required' => ['Charge category', 'Description', 'Amount', 'Order', 'Charge date']],
        'temu1' => ['source' => 'temu1_csv', 'name' => 'Temu 1', 'required' => ['Date', 'Transaction type', 'Order ID', 'Total']],
        'temu2' => ['source' => 'temu2_csv', 'name' => 'Temu 2', 'required' => ['Date', 'Transaction type', 'Order ID', 'Total']],
        'temu3' => ['source' => 'temu3_csv', 'name' => 'Temu 3', 'required' => ['Date', 'Transaction type', 'Order ID', 'Total']],
        // UPS Billing Center invoice data (headers are matched ignoring case, spaces and punctuation).
        'ups' => ['source' => 'ups_csv', 'name' => 'UPS', 'required' => ['Charge Description', 'Net Amount', 'Tracking Number']],
        'shippo' => ['source' => 'shippo_csv', 'name' => 'Shippo', 'required' => ['Creation Date', 'Type', 'Description', 'Amount', 'Tracking Number']],
    ];

    public const SHIPPO_SURCHARGE = 'Shippo Label Surcharge';

    public const UPS_ADJUSTMENT = 'UPS Billing Adjustment';

    public const SHOPIFY_LABEL = 'Shopify Shipping Label';

    public const SHOPIFY_ADJUSTMENT = 'Shopify Label Price Adjustment';

    public const TEMU_ADJUSTMENT = 'Temu Label Purchase Adjustment';

    /**
     * @return array{ok: bool, message: string, rows: int, saved: int}
     */
    public function import(string $platform, string $path): array
    {
        $cfg = self::PLATFORMS[$platform] ?? null;
        if (! $cfg) {
            return ['ok' => false, 'message' => 'Unknown platform '.$platform.'.', 'rows' => 0, 'saved' => 0];
        }
        $fh = @fopen($path, 'r');
        if (! $fh) {
            return ['ok' => false, 'message' => 'Could not open the CSV file.', 'rows' => 0, 'saved' => 0];
        }
        $head = array_map(fn ($h) => trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)), (array) fgetcsv($fh));
        $origHead = $head;
        $upsAdjustments = false;
        if ($platform === 'ups') {
            $head = array_map(fn ($h) => $this->norm($h), $head);
            // Two UPS layouts: the Adjustments report (one line per corrected package, an invoice total line
            // without a tracking number) and the invoice detail download (one line per charge).
            $upsAdjustments = in_array('netamountdue', $head, true) && in_array('adjustment', $head, true);
            $cfg['required'] = $upsAdjustments
                ? ['invoicenumber', 'invoicedate', 'trackingnumber', 'adjustment', 'netamountdue']
                : array_map(fn ($h) => $this->norm($h), $cfg['required']);
        }
        $missing = array_diff($cfg['required'], $head);
        if ($missing !== [] && $platform === 'ups') {
            fclose($fh);

            return ['ok' => false, 'message' => 'This is not a UPS invoice file with a header row. Expected the UPS adjustments CSV (Invoice Number, Invoice Date, Tracking Number, Adjustment, Net Amount Due) or the invoice detail CSV (Charge Description, Net Amount, Tracking Number).', 'rows' => 0, 'saved' => 0];
        }
        if ($missing !== []) {
            fclose($fh);

            return ['ok' => false, 'message' => 'This is not a '.$cfg['name'].' file (missing columns: '.implode(', ', $missing).').', 'rows' => 0, 'saved' => 0];
        }

        $now = now()->format('Y-m-d H:i:s');
        $seen = [];
        $batch = [];
        $rows = 0;
        $saved = 0;
        $skipped = 0;
        $undated = 0;
        while (($line = fgetcsv($fh)) !== false) {
            if ($line === [null]) {
                continue;
            }
            $rows++;
            $r = array_combine($head, array_slice(array_pad($line, count($head), ''), 0, count($head)));
            $row = match (true) {
                str_starts_with($platform, 'temu') => $this->temuRow($cfg, $r),
                $platform === 'ups' && $upsAdjustments => $this->upsAdjustmentRow($r),
                $platform === 'ups' => $this->upsRow($r),
                $platform === 'shippo' => $this->shippoRow($r),
                default => $this->shopifyRow($cfg, $r),
            };
            if ($row === null) {
                $skipped++;

                continue;
            }
            if (($row['posted_at'] ?? null) === null) {
                $undated++;
            }
            $key = sha1($cfg['source'].'|'.$row['_key']);
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            unset($row['_key']);
            $batch[] = $row + [
                'transaction_id' => mb_substr($cfg['source'].':'.$key.':'.$seen[$key], 0, 128),
                'source' => $cfg['source'],
                'marketplace_name' => $cfg['name'],
                'currency' => 'USD',
                // UPS keeps the file's own column names so the UPS sheet view can show them as they are.
                'raw' => json_encode($platform === 'ups'
                    ? array_filter(array_combine($origHead, array_slice(array_pad($line, count($origHead), ''), 0, count($origHead))), fn ($v) => trim((string) $v) !== '')
                    : $r),
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (count($batch) >= 500) {
                $saved += $this->flush($batch);
                $batch = [];
            }
        }
        fclose($fh);
        $saved += $this->flush($batch);
        if ($platform === 'shopify') {
            $this->fillAdjustmentCarriers($cfg['source']);
        }
        if ($platform === 'shippo') {
            $this->fillShippoOrders($cfg['source']);
        }
        Cache::forget('veeqo_chargeback_component_types');

        $note = ($skipped > 0 ? ' '.number_format($skipped).' row(s) were not shipping charges and were skipped.' : '')
            .($undated > 0 ? ' '.number_format($undated).' row(s) have no readable date, so date filters hide them.' : '');

        return ['ok' => true, 'message' => 'Read '.number_format($rows).' rows; imported '.number_format($saved).' '.$cfg['name'].' shipping charges.'.$note, 'rows' => $rows, 'saved' => $saved];
    }

    /**
     * Shippo transactions export. Amount is positive for a charge; Credit = True is a refund.
     * The file's own wording ("Postage - Shipping Charge Correction: Billed Weight ...") stays in the stored row;
     * the Reason column gets the short name ("Postage - Shipping Charge Correction", "Noncompliance Fee", ...).
     *
     * @param  array<string, mixed>  $r  row keyed by the file's header names
     */
    private function shippoRow(array $r): ?array
    {
        $amount = trim((string) ($r['Amount'] ?? ''));
        $tracking = trim((string) ($r['Tracking Number'] ?? ''));
        if ($amount === '' || ! is_numeric($amount)) {
            return null;
        }
        $type = trim((string) ($r['Type'] ?? ''));
        $description = trim((string) ($r['Description'] ?? ''));
        $isCredit = strcasecmp(trim((string) ($r['Credit'] ?? '')), 'true') === 0;
        $total = round($isCredit ? (float) $amount : -(float) $amount, 2);
        $order = trim((string) ($r['Order Number'] ?? ''));
        if (in_array(strtolower($order), ['', 'none', 'null', '0'], true)) {
            $order = '';
        }
        $invoice = trim((string) ($r['Invoice Number'] ?? ''));
        $paid = strtolower(trim((string) ($r['Paid'] ?? '')));
        $created = trim((string) ($r['Creation Date'] ?? ''));

        $reason = trim((string) preg_replace('/\s*(>|<|\d).*$/u', '', explode(':', $description, 2)[0]), " \t-");

        return [
            '_key' => implode('|', [$r['Transaction Object ID'] ?? '', $type, $description, $amount, $created, $tracking]),
            'transaction_type' => $this->str($type !== '' ? $type : 'LABEL_SURCHARGE', 64),
            'description' => strcasecmp($type, 'LABEL_SURCHARGE') === 0 || $type === ''
                ? self::SHIPPO_SURCHARGE
                : mb_substr('Shippo '.ucwords(strtolower(str_replace('_', ' ', $type))), 0, 100),
            'reason' => $this->str($reason !== '' ? $reason : $description, 150),
            'transaction_status' => $paid === 'true' ? 'Paid' : ($paid === 'false' ? 'Not paid yet' : null),
            'posted_at' => $this->timestamp($created),
            'order_number' => $this->str($order, 100),
            'settlement_id' => $this->str($invoice, 64),
            'total_amount' => $total,
            'direction' => $total < 0 ? 'debit' : 'credit',
            'carrier' => $this->str($r['Carrier'] ?? null, 100),
            'service' => $this->str($r['Service Level'] ?? null, 150),
            // Like the UPS sheet, the tracking number is kept here so the SKU and order can be found from it.
            'item_types' => $this->str($tracking, 500),
        ];
    }

    /** Full timestamp such as "2026-10-23 04:27:34.958208+00:00" in the app time zone; null when unreadable. */
    private function timestamp(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Shippo rows carry no order number. Find it from the tracking number: the marketplace order the label was
     * saved against (Order Fulfillment), else the Veeqo shipment with the same tracking number.
     */
    private function fillShippoOrders(string $source): void
    {
        $trackings = VeeqoChargeback::query()
            ->where('source', $source)
            ->where(fn ($q) => $q->whereNull('order_number')->orWhere('order_number', ''))
            ->whereNotNull('item_types')->where('item_types', '!=', '')
            ->distinct()->pluck('item_types')->map(fn ($t) => (string) $t)->all();
        if ($trackings === []) {
            return;
        }

        $orders = [];
        foreach (array_chunk($trackings, 500) as $chunk) {
            if (Schema::hasTable('order_fulfillment_trackings')) {
                DB::table('order_fulfillment_trackings')
                    ->whereIn('tracking_number', $chunk)
                    ->whereNotNull('order_id')->where('order_id', '!=', '')
                    ->get(['tracking_number', 'order_id'])
                    ->each(function ($t) use (&$orders) {
                        $orders[(string) $t->tracking_number] ??= (string) $t->order_id;
                    });
            }
            if (Schema::hasTable('veeqo_billing_shipments')) {
                DB::table('veeqo_billing_shipments')
                    ->whereIn('tracking_number', $chunk)
                    ->whereNotNull('order_number')->where('order_number', '!=', '')
                    ->get(['tracking_number', 'order_number'])
                    ->each(function ($t) use (&$orders) {
                        $orders[(string) $t->tracking_number] ??= (string) $t->order_number;
                    });
            }
        }

        foreach ($orders as $tracking => $order) {
            VeeqoChargeback::query()
                ->where('source', $source)
                ->where('item_types', (string) $tracking)
                ->where(fn ($q) => $q->whereNull('order_number')->orWhere('order_number', ''))
                ->update(['order_number' => mb_substr($order, 0, 100)]);
        }
    }

    private function shopifyRow(array $cfg, array $r): ?array
    {
        $amount = $r['Amount'] ?? '';
        if (! is_numeric($amount) || trim((string) $r['Charge category']) !== 'shipping_fee') {
            return null;
        }
        $description = trim((string) $r['Description']);
        $isAdjustment = stripos($description, 'adjustment') !== false;
        $service = $isAdjustment ? null : trim((string) preg_replace('/\s+to\s+.*$/u', '', $description));
        $total = round(-(float) $amount, 2);
        $bill = trim((string) ($r['Bill #'] ?? ''));
        $order = trim((string) $r['Order']);
        $date = $this->date((string) $r['Charge date'], ['d-m-Y', 'Y-m-d', 'm/d/Y']);

        return [
            '_key' => implode('|', [$description, $amount, $order, $r['Charge date']]),
            'transaction_type' => 'shipping_fee',
            'description' => $isAdjustment ? self::SHOPIFY_ADJUSTMENT : self::SHOPIFY_LABEL,
            'reason' => $isAdjustment ? 'Shipping label price adjustment' : null,
            'transaction_status' => $bill !== '' ? 'Billed' : 'Not billed yet',
            'posted_at' => $date,
            'order_number' => $this->str($order === '0' ? null : $order, 100),
            'settlement_id' => $this->str($bill, 64),
            'total_amount' => $total,
            'direction' => $total < 0 ? 'debit' : 'credit',
            'carrier' => $service ? $this->carrier($service) : null,
            'service' => $this->str($service, 150),
            'item_types' => $this->str($isAdjustment ? null : preg_replace('/^.*?\s+to\s+/u', '', $description), 500),
        ];
    }

    private function temuRow(array $cfg, array $r): ?array
    {
        $total = $r['Total'] ?? '';
        if (! is_numeric($total)) {
            return null;
        }
        $type = trim((string) $r['Transaction type']);
        $total = round((float) $total, 2);
        $order = trim((string) $r['Order ID']);

        return [
            '_key' => implode('|', [$r['Date'], $type, $order, $r['Other'] ?? '', $r['Total']]),
            'transaction_type' => $this->str($type, 64),
            'description' => strcasecmp($type, 'Shipping label purchase adjustment') === 0 ? self::TEMU_ADJUSTMENT : mb_substr('Temu '.$type, 0, 100),
            'reason' => $this->str($r['Product details'] ?? null, 150),
            'transaction_status' => null,
            'posted_at' => $this->date((string) $r['Date'], ['Y/m/d', 'Y-m-d', 'm/d/Y']),
            'order_number' => $this->str($order, 100),
            'settlement_id' => null,
            'total_amount' => $total,
            'direction' => $total < 0 ? 'debit' : 'credit',
            'carrier' => null,
            'service' => null,
            'item_types' => null,
        ];
    }

    /**
     * UPS invoice data: one line per charge. Only carrier adjustments are kept (Charge Category Code ADJ,
     * or a description such as "Address Correction" / "... Adjustment"); the normal freight lines are not.
     * Net Amount is positive for a charge and negative for a credit.
     *
     * @param  array<string, mixed>  $r  row keyed by normalised header
     */
    private function upsRow(array $r): ?array
    {
        $net = trim((string) ($r['netamount'] ?? ''));
        if ($net === '' || ! is_numeric($net)) {
            return null;
        }
        $description = trim((string) ($r['chargedescription'] ?? ''));
        $category = strtoupper(trim((string) ($r['chargecategorycode'] ?? '')));
        $class = strtoupper(trim((string) ($r['chargeclassificationcode'] ?? '')));
        $invoiceType = strtoupper(trim((string) ($r['invoicetypedetailcode'] ?? '')));
        $isAdjustment = $category === 'ADJ' || $class === 'ADJ' || $invoiceType === 'ADJ'
            || preg_match('/adjust|correction|audit|dispute|chargeback/i', $description);
        if (! $isAdjustment) {
            return null;
        }

        $tracking = trim((string) ($r['trackingnumber'] ?? ''));
        $order = trim((string) ($r['packagereferencenumber1'] ?? ''));
        if ($order === '') {
            $order = trim((string) ($r['shipmentreferencenumber1'] ?? ''));
        }
        $invoice = trim((string) ($r['invoicenumber'] ?? ''));
        $dateRaw = trim((string) ($r['transactiondate'] ?? '')) ?: trim((string) ($r['invoicedate'] ?? ''));
        $total = round(-(float) $net, 2);
        $service = trim((string) ($r['originalservicedescription'] ?? '')) ?: trim((string) ($r['servicedescription'] ?? ''));

        return [
            '_key' => implode('|', [$invoice, $tracking, $category, $class, $description, $net, $dateRaw, $order]),
            'transaction_type' => $this->str($category !== '' ? $category : 'ADJ', 64),
            'description' => self::UPS_ADJUSTMENT,
            'reason' => $this->str($description, 150),
            'transaction_status' => null,
            'posted_at' => $this->date($dateRaw, ['Y-m-d', 'm/d/Y', 'Y/m/d', 'm/d/y', 'd-m-Y', 'Ymd']),
            'order_number' => $this->str($order, 100),
            'settlement_id' => $this->str($invoice, 64),
            'total_amount' => $total,
            'direction' => $total < 0 ? 'debit' : 'credit',
            'carrier' => 'UPS',
            'service' => $this->str($service, 150),
            'item_types' => $this->str($tracking, 500),
        ];
    }

    /**
     * UPS adjustments report: one line per corrected package (Adjustment = "Shipping Charge Corrections",
     * Original/Corrected Address, Published Charge, Incentives, Net Amount Due). The line without a tracking
     * number is the invoice total (already the sum of its package lines), so it is skipped.
     * Net Amount Due is positive when UPS charged more and negative for a credit.
     *
     * @param  array<string, mixed>  $r  row keyed by normalised header
     */
    private function upsAdjustmentRow(array $r): ?array
    {
        $tracking = trim((string) ($r['trackingnumber'] ?? ''));
        if ($tracking === '') {
            return null;
        }
        $net = $this->money((string) ($r['netamountdue'] ?? ''));
        if ($net === null) {
            return null;
        }
        $adjustment = trim((string) ($r['adjustment'] ?? ''));
        $invoice = trim((string) ($r['invoicenumber'] ?? ''));
        $dateRaw = trim((string) ($r['invoicedate'] ?? ''));
        $ref1 = trim((string) ($r['referencenumber1'] ?? ''));
        $ref2 = trim((string) ($r['referencenumber2'] ?? ''));
        $order = trim((string) preg_replace('/^order\s*#?\s*/i', '', $ref2));
        $total = round(-$net, 2);

        return [
            '_key' => implode('|', [$invoice, $tracking, $adjustment, $net, $dateRaw, $ref1, $ref2]),
            'transaction_type' => 'ADJ',
            'description' => self::UPS_ADJUSTMENT,
            'reason' => $this->str($adjustment, 150),
            'transaction_status' => null,
            'posted_at' => $this->date($dateRaw, ['M d, Y', 'm/d/Y', 'Y-m-d']),
            'order_number' => $this->str($order, 100),
            'settlement_id' => $this->str($invoice, 64),
            'total_amount' => $total,
            'direction' => $total < 0 ? 'debit' : 'credit',
            'carrier' => 'UPS',
            'service' => $this->str($r['servicetype'] ?? null, 150),
            'item_types' => $this->str($tracking, 500),
        ];
    }

    /** "$1.40", "-$18.58", "($4.00)" or "1,234.50" as a float; null when it is not an amount. */
    private function money(string $value): ?float
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $negative = str_starts_with($value, '(') || str_contains($value, '-');
        $number = preg_replace('/[^0-9.]/', '', $value);
        if ($number === '' || ! is_numeric($number)) {
            return null;
        }

        return $negative ? -(float) $number : (float) $number;
    }

    private function norm(mixed $header): string
    {
        return strtolower((string) preg_replace('/[^a-z0-9]/i', '', (string) $header));
    }

    /**
     * Shopify adjustment lines carry no service; take carrier and service from the label bought for the same order.
     */
    private function fillAdjustmentCarriers(string $source): void
    {
        DB::statement(
            'UPDATE veeqo_chargebacks a
             JOIN (SELECT order_number, MAX(carrier) AS carrier, MAX(service) AS service
                   FROM veeqo_chargebacks
                   WHERE source = ? AND description = ? AND carrier IS NOT NULL AND order_number IS NOT NULL
                   GROUP BY order_number) l ON l.order_number = a.order_number
             SET a.carrier = l.carrier, a.service = COALESCE(a.service, l.service)
             WHERE a.source = ? AND a.description = ? AND a.carrier IS NULL',
            [$source, self::SHOPIFY_LABEL, $source, self::SHOPIFY_ADJUSTMENT]
        );
    }

    private function carrier(string $service): ?string
    {
        return match (true) {
            stripos($service, 'fedex') !== false => 'FedEx',
            stripos($service, 'ups') === 0 => 'UPS',
            stripos($service, 'dhl') !== false => 'DHL',
            (bool) preg_match('/ground advantage|priority mail|first[- ]class|media mail|parcel select|usps/i', $service) => 'USPS',
            default => null,
        };
    }

    private function flush(array $batch): int
    {
        if ($batch === []) {
            return 0;
        }
        $update = array_values(array_diff(array_keys($batch[0]), ['transaction_id', 'created_at']));
        VeeqoChargeback::query()->upsert($batch, ['transaction_id'], $update);

        return count($batch);
    }

    /**
     * @param  list<string>  $formats
     */
    private function date(string $value, array $formats): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        foreach ($formats as $format) {
            try {
                $d = Carbon::createFromFormat('!'.$format, $value, config('app.timezone'));
                if ($d && $d->format($format) === $value) {
                    return $d->setTime(12, 0)->format('Y-m-d H:i:s');
                }
            } catch (\Throwable $e) {
            }
        }

        // The exact formats missed (a time after the date, a 2-digit month or day, "Nov 14, 2026 ..."): a row without a
        // date is saved with no posted_at and then never shows under a date filter, so read the date part leniently.
        $datePart = trim((string) preg_replace('/[T\s]+\d{1,2}:\d{2}(:\d{2})?(\.\d+)?\s*(am|pm)?\s*(Z|[+-]\d{2}:?\d{2}|[A-Z]{2,4})?$/i', '', $value));
        try {
            if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $datePart, $m)) {
                $d = Carbon::create((int) $m[1], (int) $m[2], (int) $m[3], 12, 0, 0, config('app.timezone'));
            } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2}|\d{4})$/', $datePart, $m)) {
                // Month first (US exports); a first number above 12 can only be the day.
                $a = (int) $m[1];
                $b = (int) $m[2];
                $y = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];
                $d = $a > 12 ? Carbon::create($y, $b, $a, 12, 0, 0, config('app.timezone')) : Carbon::create($y, $a, $b, 12, 0, 0, config('app.timezone'));
            } else {
                $d = Carbon::parse($datePart, config('app.timezone'))->setTime(12, 0);
            }
            if ($d && (int) $d->format('Y') >= 2000 && (int) $d->format('Y') <= 2100) {
                return $d->format('Y-m-d H:i:s');
            }
        } catch (\Throwable $e) {
        }

        return null;
    }

    private function str(mixed $value, int $max): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
