<?php

namespace App\Services;

use App\Models\Temu2Metric;
use App\Models\Temu3Metric;
use App\Models\TemuMetric;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Temu 1 / 2 / 3: the Dil-slab discount as an Excel sheet to upload to Temu.
 *
 * Temu has no API to create a discount, so the slab result is handed over as a sheet with two columns:
 *   A  SKU
 *   B  Discount %   (a plain number: 10 = 10% off)
 *
 * Rows = every SKU that is listed on that Temu store, has stock (INV > 0) and whose Dil falls in a slab with a
 * PRMT% above 0. SKU Dil = Shopify OV L30 / INV x 100 and the % comes from the shared Dil vs PRMT slabs
 * (the same ones Amazon / eBay / the other channels use).
 */
class TemuSlabSheetService
{
    public const CHANNELS = ['temu' => TemuMetric::class, 'temu2' => Temu2Metric::class, 'temu3' => Temu3Metric::class];

    /** Column titles of the sheet. */
    public const HEADER_SKU = 'SKU';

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
     * @return list<array{sku: string, pct: float, dil: float, inv: float}>
     */
    public function rows(string $channel): array
    {
        $channel = strtolower(trim($channel));
        if (! self::isSupported($channel)) {
            throw new \InvalidArgumentException('channel must be one of: '.implode(', ', array_keys(self::CHANNELS)));
        }

        $model = self::CHANNELS[$channel];
        $listed = [];
        foreach ($model::query()->whereNotNull('sku')->pluck('sku') as $s) {
            $s = strtoupper(trim((string) $s));
            if ($s !== '') {
                $listed[$s] = true;
            }
        }

        $rules = $this->rules->loadRules();
        $out = [];
        foreach ($this->dil->skuRows() as $row) {
            if (! isset($listed[strtoupper(trim($row['sku']))]) || $row['inv'] <= 0) {
                continue;
            }
            $pct = (float) $this->rules->prmtForDil($row['dil'], $rules);
            if ($pct <= 0) {
                continue;
            }
            $out[] = ['sku' => $row['sku'], 'pct' => $pct, 'dil' => $row['dil'], 'inv' => $row['inv']];
        }

        return $out;
    }

    /**
     * Write the sheet.
     *
     * @return array{path: string, rows: int}
     */
    public function write(string $channel, string $path): array
    {
        $rows = $this->rows($channel);

        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Sheet1');
        $sheet->setCellValue('A1', self::HEADER_SKU);
        $sheet->setCellValue('B1', self::HEADER_PCT);
        $sheet->getStyle('A1:B1')->getFont()->setBold(true);

        $r = 2;
        foreach ($rows as $row) {
            // SKU is text on purpose: "20RF", "1/4M-3/8M ..." and numeric-looking SKUs must not be turned into numbers/dates.
            $sheet->setCellValueExplicit('A'.$r, $row['sku'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('B'.$r, $this->num($row['pct']), DataType::TYPE_NUMERIC);
            $r++;
        }
        if ($rows !== []) {
            $sheet->getStyle('A2:A'.($r - 1))->getNumberFormat()->setFormatCode('@');
            $sheet->getStyle('B2:B'.($r - 1))->getNumberFormat()->setFormatCode('General');
            $sheet->getStyle('B2:B'.($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }
        $sheet->getColumnDimension('A')->setWidth(36);
        $sheet->getColumnDimension('B')->setWidth(14);

        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return ['path' => $path, 'rows' => count($rows)];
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
