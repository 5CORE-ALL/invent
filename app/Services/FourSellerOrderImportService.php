<?php

namespace App\Services;

use App\Models\FourSellerOrder;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlsDate;

/**
 * Imports the 4Seller order export (tab / comma separated text, .csv, .xlsx) into fourseller_orders.
 * Re-uploading the same file updates the rows instead of duplicating them.
 */
class FourSellerOrderImportService
{
    /** Sheet header => table column. Order is the order of the upload format. */
    public const COLUMNS = [
        'Platform' => 'platform',
        'Shop Name' => 'shop_name',
        'Order Number' => 'order_number',
        'Platform Order Status' => 'platform_order_status',
        'Product ID' => 'product_id',
        'Product Name' => 'product_name',
        'Shop SKU' => 'shop_sku',
        'Stock SKU' => 'stock_sku',
        'Title' => 'title',
        'Variant Name' => 'variant_name',
        'Unit Price' => 'unit_price',
        'Quantity' => 'quantity',
        'Sales Link' => 'sales_link',
        'Create Time' => 'create_time',
        'Paid Time' => 'paid_time',
        'Latest Ship Date' => 'latest_ship_date',
        'Shipped Time' => 'shipped_time',
        'Latest Delivery Date' => 'latest_delivery_date',
        'Cancel Time' => 'cancel_time',
        'Cancel Reason' => 'cancel_reason',
        'Fulfilment Option' => 'fulfilment_option',
        'Shipping warehouse' => 'shipping_warehouse',
        'Ship From' => 'ship_from',
        'Tracking No' => 'tracking_no',
        'Fulfilment Type' => 'fulfilment_type',
        'Shipping Service' => 'shipping_service',
        'Buyer Name' => 'buyer_name',
        'Recipient Name' => 'recipient_name',
        'Phone' => 'phone',
        'Email' => 'email',
        'Country' => 'country',
        'State Or Region' => 'state_or_region',
        'City' => 'city',
        'Zip Code' => 'zip_code',
        'Address1' => 'address1',
        'Address2' => 'address2',
        'Full Address' => 'full_address',
        'Weight Unit' => 'weight_unit',
        'Weight' => 'weight',
        'Length Unit' => 'length_unit',
        'Length' => 'length',
        'Width' => 'width',
        'Height' => 'height',
        'Buyer Notes' => 'buyer_notes',
        'Seller Notes' => 'seller_notes',
        'Subtotal' => 'subtotal',
        'Total Shipping Fee' => 'total_shipping_fee',
        'Total Tax' => 'total_tax',
        'Total Discount' => 'total_discount',
        'Order Total' => 'order_total',
        'Currency' => 'currency',
        'Platform Marker' => 'platform_marker',
        'Source URL' => 'source_url',
        'Product picture' => 'product_picture',
        'Package Number' => 'package_number',
        'Internal Notes' => 'internal_notes',
        'Logistics shipping fee' => 'logistics_shipping_fee',
        'Platform Number' => 'platform_number',
        'Fba Order ID' => 'fba_order_id',
        'delivery Instructions' => 'delivery_instructions',
    ];

    private const DATE_COLUMNS = ['create_time', 'paid_time', 'latest_ship_date', 'shipped_time', 'latest_delivery_date', 'cancel_time'];

    private const DECIMAL_COLUMNS = [
        'unit_price', 'weight', 'length', 'width', 'height', 'subtotal',
        'total_shipping_fee', 'total_tax', 'total_discount', 'order_total', 'logistics_shipping_fee',
    ];

    /** Max length per string column so one long value does not fail the whole upload. */
    private const MAX_LENGTH = [
        'platform' => 32, 'shop_name' => 128, 'order_number' => 64, 'platform_order_status' => 64,
        'product_id' => 64, 'shop_sku' => 191, 'stock_sku' => 191, 'variant_name' => 191,
        'sales_link' => 512, 'cancel_reason' => 255, 'fulfilment_option' => 64, 'shipping_warehouse' => 128,
        'ship_from' => 255, 'tracking_no' => 128, 'fulfilment_type' => 64, 'shipping_service' => 128,
        'buyer_name' => 191, 'recipient_name' => 191, 'phone' => 64, 'email' => 191, 'country' => 16,
        'state_or_region' => 64, 'city' => 128, 'zip_code' => 32, 'address1' => 255, 'address2' => 255,
        'weight_unit' => 16, 'length_unit' => 16, 'currency' => 8, 'platform_marker' => 64,
        'source_url' => 512, 'product_picture' => 512, 'package_number' => 64, 'platform_number' => 64,
        'fba_order_id' => 64,
    ];

    private const SPOOL_DIR = 'app/fourseller_uploads';

    /**
     * Whole file in one go (used by the artisan command).
     *
     * @return array{batch: string, total: int, created: int, updated: int, skipped: int, errors: array<int, string>}
     */
    public function import(string $path, ?string $extension = null): array
    {
        $prep = $this->prepare($path, $extension);
        $result = [
            'batch' => $prep['token'], 'total' => $prep['total'] + $prep['skipped'],
            'created' => 0, 'updated' => 0, 'skipped' => $prep['skipped'], 'errors' => $prep['errors'],
        ];

        $offset = 0;
        do {
            $chunk = $this->processChunk($prep['token'], $offset, 500);
            $result['created'] += $chunk['created'];
            $result['updated'] += $chunk['updated'];
            $offset = $chunk['next_offset'];
        } while (! $chunk['done']);

        return $result;
    }

    /**
     * Step 1 of a chunked upload: parse + clean the file once and spool the valid rows to disk
     * (one JSON line per row) so each chunk request only has to read its own slice.
     *
     * @return array{token: string, total: int, skipped: int, errors: array<int, string>}
     */
    public function prepare(string $path, ?string $extension = null): array
    {
        $rows = $this->readRows($path, $extension ?? strtolower(pathinfo($path, PATHINFO_EXTENSION)));

        $header = array_shift($rows) ?? [];
        $map = $this->mapHeader($header);

        if (! in_array('order_number', $map, true)) {
            throw new \InvalidArgumentException('Missing the "Order Number" column. Use the 4Seller order export format (see the template).');
        }

        $dir = storage_path(self::SPOOL_DIR);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException('Cannot create the upload spool folder.');
        }

        $token = (string) Str::uuid();
        $out = fopen($this->spoolPath($token), 'wb');
        $total = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $i => $row) {
            if ($this->isBlankRow($row)) {
                continue;
            }

            $data = [];
            foreach ($map as $index => $column) {
                if ($column !== null) {
                    $data[$column] = $this->castValue($column, $row[$index] ?? null);
                }
            }

            if (($data['order_number'] ?? null) === null) {
                $skipped++;
                if (count($errors) < 20) {
                    $errors[] = 'Row '.($i + 2).': empty Order Number';
                }

                continue;
            }

            fwrite($out, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n");
            $total++;
        }
        fclose($out);

        return ['token' => $token, 'total' => $total, 'skipped' => $skipped, 'errors' => $errors];
    }

    /**
     * Step 2: save rows [offset, offset + limit) of a prepared upload.
     *
     * @return array{created: int, updated: int, processed: int, next_offset: int, done: bool}
     */
    public function processChunk(string $token, int $offset, int $limit = 200): array
    {
        $path = $this->spoolPath($token);
        if (! is_file($path)) {
            throw new \RuntimeException('Upload session expired. Please upload the file again.');
        }

        $file = new \SplFileObject($path, 'r');
        $file->setFlags(\SplFileObject::DROP_NEW_LINE | \SplFileObject::SKIP_EMPTY | \SplFileObject::READ_AHEAD);
        $file->seek($offset);

        $created = 0;
        $updated = 0;
        $processed = 0;

        DB::transaction(function () use ($file, $limit, $token, &$created, &$updated, &$processed) {
            while ($processed < $limit && $file->valid()) {
                $line = $file->current();
                $file->next();
                $data = is_string($line) && $line !== '' ? json_decode($line, true) : null;
                if (! is_array($data)) {
                    continue;
                }

                $hash = sha1(implode('|', [
                    strtolower((string) ($data['platform'] ?? '')),
                    strtolower((string) ($data['shop_name'] ?? '')),
                    $data['order_number'],
                    (string) ($data['product_id'] ?? ''),
                    (string) ($data['shop_sku'] ?? ''),
                    strtolower((string) ($data['variant_name'] ?? '')),
                ]));

                $data['upload_batch'] = $token;
                $model = FourSellerOrder::updateOrCreate(['row_hash' => $hash], $data);
                $model->wasRecentlyCreated ? $created++ : $updated++;
                $processed++;
            }
        });

        $done = ! $file->valid();
        if ($done) {
            @unlink($path);
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'processed' => $processed,
            'next_offset' => $offset + $processed,
            'done' => $done,
        ];
    }

    private function spoolPath(string $token): string
    {
        if (! preg_match('/^[a-f0-9\-]{36}$/', $token)) {
            throw new \InvalidArgumentException('Invalid upload token.');
        }

        return storage_path(self::SPOOL_DIR.'/'.$token.'.jsonl');
    }

    /** Header row + (optionally) a sample row, tab separated, exactly like the 4Seller export. */
    public function templateContents(): string
    {
        $sample = [
            'AMAZON', 'Amazon_US', '114-0000000-0000000', 'Shipped', 'B0XXXXXXXX', 'Product name', 'SKU-1', 'SKU-1',
            'Listing title', 'Pink', '24.990', '1', 'https://amazon.com/dp/B0XXXXXXXX', '2026-12-01 21:59:43',
            '2026-12-01 21:59:43', '2026-12-02 23:59:59', '2026-12-02 04:35:34', '2026-12-11 23:59:59', '', '',
            'FULFILLMENT_BY_SELLER', 'Gofo', 'Warehouse address', 'GFUS00000000000', 'STANDARD', 'Parcel Pickup',
            'Buyer Name', 'Recipient Name', '+1 555-000-0000', 'buyer@example.com', 'US', 'NY', 'CITY', '00000',
            'Address line 1', '', 'Full address', 'lb', '5.82', 'inch', '23', '12', '4', '', '', '24.99', '0', '1.5',
            '0', '26.49', 'USD', '-', '', '', 'S00000000000000', '', '3.952', '', '', '',
        ];

        return implode("\t", array_keys(self::COLUMNS))."\n".implode("\t", $sample)."\n";
    }

    /** @return array<int, array<int, mixed>> */
    private function readRows(string $path, string $extension): array
    {
        if (in_array($extension, ['xlsx', 'xls', 'xlsm'], true)) {
            $sheet = IOFactory::load($path)->getActiveSheet();

            return $sheet->toArray(null, true, false, false);
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Cannot open the uploaded file.');
        }
        $first = (string) fgets($handle);
        rewind($handle);
        // Strip UTF-8 BOM; pick tab unless the header line clearly uses commas.
        $delimiter = substr_count($first, "\t") >= substr_count($first, ',') ? "\t" : ',';
        if (fread($handle, 3) !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $rows = [];
        while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    /** @return array<int, string|null> column index => table column */
    private function mapHeader(array $header): array
    {
        $lookup = [];
        foreach (self::COLUMNS as $label => $column) {
            $lookup[$this->normalize($label)] = $column;
        }

        $map = [];
        foreach ($header as $index => $label) {
            $map[$index] = $lookup[$this->normalize((string) $label)] ?? null;
        }

        return $map;
    }

    private function normalize(string $label): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/i', '', $label) ?? '');
    }

    private function isBlankRow(array $row): bool
    {
        foreach ($row as $v) {
            if (trim((string) $v) !== '') {
                return false;
            }
        }

        return true;
    }

    private function castValue(string $column, mixed $value): mixed
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        if ($value === null || $value === '' || ($value === '-' && $column !== 'platform_marker')) {
            return null;
        }

        if (in_array($column, self::DATE_COLUMNS, true)) {
            return $this->parseDate($value);
        }
        if (in_array($column, self::DECIMAL_COLUMNS, true)) {
            $clean = str_replace([',', '$'], '', (string) $value);

            return is_numeric($clean) ? $clean : null;
        }
        if ($column === 'quantity') {
            return is_numeric($value) ? (int) $value : null;
        }

        $value = (string) $value;
        if (isset(self::MAX_LENGTH[$column])) {
            $value = mb_substr($value, 0, self::MAX_LENGTH[$column]);
        }

        return $value;
    }

    private function parseDate(mixed $value): ?string
    {
        try {
            if (is_numeric($value)) {
                return Carbon::instance(XlsDate::excelToDateTimeObject((float) $value))->format('Y-m-d H:i:s');
            }

            return Carbon::parse((string) $value)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }
}
