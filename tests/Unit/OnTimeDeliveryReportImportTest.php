<?php

namespace Tests\Unit;

use App\Services\OnTimeDeliveryReportImport;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\TestCase;

class OnTimeDeliveryReportImportTest extends TestCase
{
    private const HEADERS = [
        'Order ID', 'SKU', 'Unit count', 'Order date', 'Promised ship date', 'Ship confirmation date',
        'Carrier first scan date', 'Promised delivery date without a promise extension',
        'Promised delivery date with a promise extension', 'Actual delivery date',
        'Delivered after the promised delivery date without a promise extension',
        'Delivered after the promised delivery date with a promise extension',
        'Carrier name', 'Ship method', 'Shipping option', 'Tracking ID', 'Origin country',
    ];

    private function parse(array $lines, string $delimiter = ','): array
    {
        $path = tempnam(sys_get_temp_dir(), 'otd');
        $handle = fopen($path, 'w');
        foreach ($lines as $line) {
            fputcsv($handle, $line, $delimiter, '"', '');
        }
        fclose($handle);

        try {
            return (new OnTimeDeliveryReportImport)->parse(new UploadedFile($path, 'report.csv', null, null, true));
        } finally {
            unlink($path);
        }
    }

    private function line(string $orderId, string $lateWithout, string $lateWith, int $units = 1): array
    {
        return [
            $orderId, 'SKU-1', $units, '11/26/26 07:00', '11/27/26', '11/27/26', '11/27/26',
            '12/12/26 07:59:59 GMT (12/11/26 23:59:59 PST)', '12/18/26 07:59:59 GMT',
            '12/13/26 20:00:00 GMT', $lateWithout, $lateWith, 'USPS', 'Ground', 'Std', 'T-'.$orderId, 'US',
        ];
    }

    public function test_reads_the_late_flags_and_both_promise_dates(): void
    {
        foreach ([',', "\t"] as $delimiter) {
            $result = $this->parse([self::HEADERS, $this->line('111-1', 'X', '', 16), $this->line('111-2', 'X', 'X')], $delimiter);
            [$first, $second] = $result['rows'];

            $this->assertSame(16, $first['unit_count']);
            $this->assertFalse($first['late_with_extension']);
            $this->assertTrue($second['late_with_extension']);
            $this->assertSame('2026-12-11 23:59:59', $first['promised_delivery_date']);
            $this->assertSame('2026-12-17 23:59:59', $first['promised_delivery_extended_date']);
            $this->assertSame('2026-12-13 12:00:00', $first['actual_delivery_date']);
        }
    }

    public function test_removes_the_excel_text_wrapper_from_tracking_ids(): void
    {
        $line = $this->line('111-1', 'X', '');
        $line[15] = '="9334610990370327934039"';

        $result = $this->parse([self::HEADERS, $line]);

        $this->assertSame('9334610990370327934039', $result['rows'][0]['tracking_id']);
    }

    public function test_skips_rows_that_are_not_marked_late_without_extension(): void
    {
        $result = $this->parse([self::HEADERS, $this->line('111-1', 'X', ''), $this->line('111-2', '', '')]);

        $this->assertCount(1, $result['rows']);
        $this->assertSame(1, $result['not_late']);
    }

    public function test_rejects_a_file_without_the_late_flag_column(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('without a promise extension');

        $this->parse([['Order ID', 'Unit count'], ['111-1', 1]]);
    }
}
