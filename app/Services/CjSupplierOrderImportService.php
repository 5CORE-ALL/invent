<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Reads the CJ supplier "Self-shipping orders" export
 * (自发货-商家自运订单.xls) into cj_supplier_orders.
 */
class CjSupplierOrderImportService
{
    private const HEADER_MAP = [
        'cjordernumber' => 'cj_order_number',
        'orderstatus' => 'status',
        'storetype' => 'store_type',
        'creationtime' => 'created_at_source',
        'timeofpayment' => 'paid_at',
        'logisticscompany' => 'logistic_name',
        'waybillnumber' => 'track_number',
        'orderamount' => 'order_amount',
        'refundamount' => 'refund_amount',
        'ordercommission' => 'commission',
        'orderpostage' => 'postage',
        'productname' => 'product_name',
        'sku' => 'cj_sku',
        'skuitemnumber' => 'sku',
        'quantityofgoods' => 'quantity',
        'itempricing' => 'item_price',
        'totalpriceoftheproduct' => 'sale_amount',
        'remark' => 'remark',
    ];

    /**
     * @return array{success: bool, message: string, imported: int, skipped: int}
     */
    public function importFile(UploadedFile|string $file): array
    {
        if (! Schema::hasTable('cj_supplier_orders')) {
            return ['success' => false, 'message' => 'The cj_supplier_orders table is missing. Run php artisan migrate.', 'imported' => 0, 'skipped' => 0];
        }

        $path = $file instanceof UploadedFile ? (string) $file->getRealPath() : $file;
        $extension = strtolower($file instanceof UploadedFile
            ? (string) $file->getClientOriginalExtension()
            : pathinfo($path, PATHINFO_EXTENSION));

        $rows = $this->readRows($path, $extension);
        if ($rows === []) {
            return ['success' => false, 'message' => 'The file is empty.', 'imported' => 0, 'skipped' => 0];
        }

        $headerIndex = $this->findHeaderRow($rows);
        if ($headerIndex === null) {
            return [
                'success' => false,
                'message' => 'Could not find the CJ self-shipping header row (expected "Cj order number" and "SKU item number").',
                'imported' => 0,
                'skipped' => 0,
            ];
        }

        $fieldByIndex = [];
        foreach ($rows[$headerIndex] as $i => $header) {
            $key = $this->normalizeHeader($header);
            if (isset(self::HEADER_MAP[$key]) && ! in_array(self::HEADER_MAP[$key], $fieldByIndex, true)) {
                $fieldByIndex[$i] = self::HEADER_MAP[$key];
            }
        }

        $now = now();
        $imported = 0;
        $skipped = 0;
        foreach (array_slice($rows, $headerIndex + 1) as $row) {
            $record = $this->buildRecord($row, $fieldByIndex);
            if ($record === null) {
                $skipped++;
                continue;
            }
            $record['uploaded_at'] = $now;
            $record['updated_at'] = $now;
            $existing = DB::table('cj_supplier_orders')->where('cj_order_number', $record['cj_order_number'])->first();
            if ($existing) {
                DB::table('cj_supplier_orders')->where('id', $existing->id)->update($record);
            } else {
                $record['created_at'] = $now;
                DB::table('cj_supplier_orders')->insert($record);
            }
            $imported++;
        }

        if ($imported === 0) {
            return ['success' => false, 'message' => 'No CJ order rows found in the file.', 'imported' => 0, 'skipped' => $skipped];
        }

        return [
            'success' => true,
            'message' => "Imported {$imported} CJ Dropshipping sales".($skipped ? " ({$skipped} skipped)" : '').'.',
            'imported' => $imported,
            'skipped' => $skipped,
        ];
    }

    /**
     * @return list<list<string>>
     */
    private function readRows(string $path, string $extension): array
    {
        if (in_array($extension, ['xlsx', 'xls'], true)) {
            $spreadsheet = IOFactory::load($path);
            $best = [];
            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $rows = [];
                foreach ($sheet->toArray(null, true, false, false) as $row) {
                    $row = array_map(fn ($v) => $this->cellString($v), $row);
                    if (array_filter($row, fn ($v) => $v !== '') !== []) {
                        $rows[] = $row;
                    }
                }
                if ($rows !== [] && $this->findHeaderRow($rows) !== null) {
                    return $rows;
                }
                if ($best === []) {
                    $best = $rows;
                }
            }

            return $best;
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }
        $firstLine = (string) fgets($handle);
        rewind($handle);
        $delimiter = substr_count($firstLine, "\t") >= substr_count($firstLine, ',') ? "\t" : ',';
        $rows = [];
        $first = true;
        while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            if ($first) {
                $first = false;
                if (isset($row[0])) {
                    $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]) ?? (string) $row[0];
                }
            }
            $row = array_map(fn ($v) => trim((string) $v), $row);
            if (array_filter($row, fn ($v) => $v !== '') !== []) {
                $rows[] = $row;
            }
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function findHeaderRow(array $rows): ?int
    {
        foreach (array_slice($rows, 0, 25, true) as $index => $row) {
            $keys = array_map(fn ($v) => $this->normalizeHeader($v), $row);
            if (in_array('cjordernumber', $keys, true) && (in_array('skuitemnumber', $keys, true) || in_array('sku', $keys, true))) {
                return $index;
            }
        }

        return null;
    }

    private function normalizeHeader(mixed $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower((string) $value)) ?? '';
    }

    /**
     * @param  list<string>  $row
     * @param  array<int, string>  $fieldByIndex
     * @return array<string, mixed>|null
     */
    private function buildRecord(array $row, array $fieldByIndex): ?array
    {
        $raw = [];
        foreach ($fieldByIndex as $i => $field) {
            $raw[$field] = trim((string) ($row[$i] ?? ''));
        }

        $orderNumber = trim((string) ($raw['cj_order_number'] ?? ''));
        if ($orderNumber === '') {
            return null;
        }

        $qty = (int) ($raw['quantity'] ?? 0);
        if ($qty <= 0) {
            $qty = 1;
        }
        $itemPrice = $this->money($raw['item_price'] ?? null);
        $sale = $this->money($raw['sale_amount'] ?? null);
        if ($sale <= 0 && $itemPrice > 0) {
            $sale = round($itemPrice * $qty, 2);
        }
        if ($sale <= 0) {
            $sale = $this->money($raw['order_amount'] ?? null);
        }
        if ($itemPrice <= 0 && $qty > 0 && $sale > 0) {
            $itemPrice = round($sale / $qty, 2);
        }

        $sku = trim((string) ($raw['sku'] ?? ''));
        $cjSku = trim((string) ($raw['cj_sku'] ?? ''));

        return [
            'cj_order_number' => mb_substr($orderNumber, 0, 60),
            'status' => $this->clip($raw['status'] ?? null, 60),
            'store_type' => $this->clip($raw['store_type'] ?? null, 40),
            'created_at_source' => $this->date($raw['created_at_source'] ?? null),
            'paid_at' => $this->date($raw['paid_at'] ?? null),
            'logistic_name' => $this->clip($raw['logistic_name'] ?? null, 80),
            'track_number' => $this->clip($raw['track_number'] ?? null, 80),
            'order_amount' => $this->moneyOrNull($raw['order_amount'] ?? null),
            'refund_amount' => $this->moneyOrNull($raw['refund_amount'] ?? null),
            'commission' => $this->moneyOrNull($raw['commission'] ?? null),
            'postage' => $this->moneyOrNull($raw['postage'] ?? null),
            'product_name' => $this->clip($raw['product_name'] ?? null, 500),
            'cj_sku' => $this->clip($cjSku !== '' ? $cjSku : null, 80),
            'sku' => $this->clip($sku !== '' ? $sku : $cjSku, 200),
            'quantity' => $qty,
            'item_price' => $itemPrice > 0 ? $itemPrice : null,
            'sale_amount' => $sale > 0 ? $sale : null,
            'remark' => $this->clip($raw['remark'] ?? null, 500),
        ];
    }

    private function cellString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_numeric($value) && ! is_string($value)) {
            return trim((string) $value);
        }

        return trim((string) $value);
    }

    private function date(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }
        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->format('Y-m-d H:i:s');
            } catch (\Throwable) {
                return null;
            }
        }
        try {
            return Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    private function money(mixed $value): float
    {
        $value = str_replace([',', '$'], '', trim((string) ($value ?? '')));

        return is_numeric($value) ? round((float) $value, 2) : 0.0;
    }

    private function moneyOrNull(mixed $value): ?float
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return null;
        }

        return $this->money($raw);
    }

    private function clip(mixed $value, int $max): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $max);
    }
}
