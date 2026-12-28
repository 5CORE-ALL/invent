<?php

namespace Tests\Unit;

use App\Services\AmazonOtdrReportService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class AmazonOtdrReportServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.amazon_sp.marketplace_id' => 'ATVPDKIKX0DER',
            'services.amazon_sp.endpoint' => 'https://sellingpartnerapi-na.amazon.com',
        ]);
        // A cached token, so no sign-in request is made.
        Cache::put('amazon_spapi_access_token_data', ['token' => 'test-token', 'timestamp' => now()], 600);
        Sleep::fake();
        Http::preventStrayRequests();
    }

    public function test_requests_downloads_and_reads_the_report(): void
    {
        $document = [
            'accountStatuses' => [],
            'performanceMetrics' => [[
                'marketplaceId' => 'ATVPDKIKX0DER',
                'unitOnTimeDeliveryRate' => [
                    'reportingDateRange' => ['reportingDateFrom' => '2026-12-08T00:00Z', 'reportingDateTo' => '2026-12-21T23:59Z'],
                    'status' => 'BAD', 'targetValue' => 0.9, 'unitOnTimeDeliveryCount' => 146, 'totalUnitCount' => 165, 'rate' => 0.8848,
                ],
            ]],
        ];
        Http::fake([
            '*/reports/2021-06-30/reports' => Http::sequence()->push([], 429)->push(['reportId' => 'R1'], 202),
            '*/reports/2021-06-30/reports/R1' => Http::sequence()
                ->push(['processingStatus' => 'IN_PROGRESS'])
                ->push(['processingStatus' => 'DONE', 'reportDocumentId' => 'D1']),
            '*/reports/2021-06-30/documents/D1' => Http::response(['url' => 'https://files.example/doc', 'compressionAlgorithm' => 'GZIP']),
            'https://files.example/doc' => Http::response(gzencode(json_encode($document))),
        ]);

        $result = (new AmazonOtdrReportService)->fetch();

        $this->assertSame(0.8848, $result['unit_rate']);
        $this->assertSame(146, $result['unit_on_time_count']);
        $this->assertSame(165, $result['unit_total_count']);
        $this->assertSame('2026-12-21', $result['unit_to']);
        $this->assertSame('R1', $result['report_id']);
        $this->assertNull($result['shipment_rate']);
    }

    public function test_a_missing_role_is_explained(): void
    {
        Http::fake(['*' => Http::response(['errors' => [['message' => 'Access to requested resource is denied.']]], 403)]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Selling Partner Insights');

        (new AmazonOtdrReportService)->fetch();
    }
}
