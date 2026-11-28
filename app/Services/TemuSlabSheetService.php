<?php

namespace App\Services;

use App\Models\Temu2Metric;
use App\Models\Temu3Metric;
use App\Models\TemuMetric;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Temu 1 / 2 / 3: the Dil-slab discount as an Excel sheet to upload to Temu.
 *
 * Temu has no API to create a discount, so the slab result is handed over as a sheet with three columns:
 *   A  Goods ID     (Temu goods id from the store's listing; text so Excel keeps all digits; blank when the listing has none yet)
 *   B  SKU
 *   C  Discount %   (a plain number: 10 = 10% off)
 *
 * Rows = every SKU that is listed (not deleted) on that Temu store, has stock (INV > 0) and whose Dil falls in a slab with a
 * PRMT% above 0. SKU Dil = Shopify OV L30 / INV x 100 and the % comes from the shared Dil vs PRMT slabs
 * (the same ones Amazon / eBay / the other channels use).
 */
class TemuSlabSheetService
{
    public const CHANNELS = ['temu' => TemuMetric::class, 'temu2' => Temu2Metric::class, 'temu3' => Temu3Metric::class];

    /** Column titles of the sheet. */
    public const HEADER_SKU = 'SKU';

    public const HEADER_GOODS = 'Goods ID';

    public const HEADER_PCT = 'Discount %';

    public function __construct(
        private readonly PefDilPrmtAutoApplyService $rules,
        private readonly TemuDilPrmtApplyService $dil,
    ) {
    }

    public static function isSupported(string $channel): bool
    {
        return isset(self::CHANNELS[strtolower(trim($channel))]);
    }

    /**
     * @return list<array{sku: string, goods_id: string, pct: float, dil: float, inv: float}>
     */
    public function rows(string $channel): array
    {
        $channel = strtolower(trim($channel));
        if (! self::isSupported($channel)) {
            throw new \InvalidArgumentException('channel must be one of: '.implode(', ', array_keys(self::CHANNELS)));
        }

        $model = self::CHANNELS[$channel];
        $listed = [];
        $table = (new $model())->getTable();
        $hasStatus = Schema::hasColumn($table, 'listing_status');
        foreach ($model::query()->whereNotNull('sku')->get($hasStatus ? ['sku', 'goods_id', 'listing_status'] : ['sku', 'goods_id']) as $m) {
            $s = strtoupper(trim((string) $m->sku));
            if ($s === '') {
                continue;
            }
            // A listing Temu has deleted is not on the store any more (its goods id is cleared): nothing to discount.
            if ($hasStatus && strtolower(trim((string) $m->listing_status)) === 'deleted') {
                continue;
            }
            $g = trim((string) $m->goods_id);
            if (! isset($listed[$s]) || ($listed[$s] === '' && $g !== '')) {
                $listed[$s] = $g;
            }
        }

        $rules = $this->rules->loadRules();
        $out = [];
        foreach ($this->dil->skuRows() as $row) {
            $key = strtoupper(trim($row['sku']));
            if (! isset($listed[$key]) || $row['inv'] <= 0) {
                continue;
            }
            $pct = (float) $this->rules->prmtForDil($row['dil'], $rules);
            if ($pct <= 0) {
                continue;
            }
            $out[] = ['sku' => $row['sku'], 'goods_id' => $listed[$key], 'pct' => $pct, 'dil' => $row['dil'], 'inv' => $row['inv']];
        }

        return $out;
    }

    /**
     * Write the sheet.
     *
     * @return array{path: string, rows: int, missing_goods_id: int}
     */
    public function write(string $channel, string $path): array
    {
        $rows = $this->rows($channel);

        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Sheet1');
        $sheet->setCellValue('A1', self::HEADER_GOODS);
        $sheet->setCellValue('B1', self::HEADER_SKU);
        $sheet->setCellValue('C1', self::HEADER_PCT);
        $sheet->getStyle('A1:C1')->getFont()->setBold(true);

        $r = 2;
        foreach ($rows as $row) {
            // SKU is text on purpose: "20RF", "1/4M-3/8M ..." and numeric-looking SKUs must not be turned into numbers/dates.
            $sheet->setCellValueExplicit('B'.$r, $row['sku'], DataType::TYPE_STRING);
            // Goods ID is text too (15-16 digits: a number cell would lose precision / show as 6.1E+14).
            $sheet->setCellValueExplicit('A'.$r, $row['goods_id'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('C'.$r, $this->num($row['pct']), DataType::TYPE_NUMERIC);
            $r++;
        }
        if ($rows !== []) {
            $sheet->getStyle('A2:A'.($r - 1))->getNumberFormat()->setFormatCode('@');
            $sheet->getStyle('B2:B'.($r - 1))->getNumberFormat()->setFormatCode('@');
            $sheet->getStyle('C2:C'.($r - 1))->getNumberFormat()->setFormatCode('General');
            $sheet->getStyle('C2:C'.($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }
        $sheet->getColumnDimension('A')->setWidth(20);
        $sheet->getColumnDimension('B')->setWidth(36);
        $sheet->getColumnDimension('C')->setWidth(14);

        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return [
            'path' => $path,
            'rows' => count($rows),
            'missing_goods_id' => count(array_filter($rows, static fn ($x) => $x['goods_id'] === '')),
        ];
    }

    private function num(float $v): float|int
    {
        return abs($v - round($v)) < 0.00001 ? (int) round($v) : round($v, 2);
    }

    public static function fileName(string $channel): string
    {
        return 'temu-slab-discount-'.strtolower(trim($channel)).'-'.date('Ymd-Hi').'.xlsx';
    }
}
