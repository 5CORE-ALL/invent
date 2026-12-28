<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Gets Amazon's official On-Time Delivery Rate from GET_V2_SELLER_PERFORMANCE_REPORT (needs the
 * "Selling Partner Insights" role). It asks Amazon to generate a report; nothing on the account changes.
 */
class AmazonOtdrReportService
{
    private const REPORT_TYPE = 'GET_V2_SELLER_PERFORMANCE_REPORT';

    private const POLL_SECONDS = 15;

    private const POLL_LIMIT = 40;

    /**
     * @return array<string, mixed> columns of amazon_otdr_snapshots, without snapshot_date
     *
     * @throws \RuntimeException
     */
    public function fetch(): array
    {
        $marketplaceId = (string) config('services.amazon_sp.marketplace_id', 'ATVPDKIKX0DER');
        $base = rtrim((string) config('services.amazon_sp.endpoint', 'https://sellingpartnerapi-na.amazon.com'), '/').'/reports/2021-06-30';
        $token = app(AmazonSpApiService::class)->getAccessToken();
        $api = fn () => Http::withHeaders(['x-amz-access-token' => $token])->timeout(60);

        // Amazon limits report requests tightly, and other jobs share the same allowance.
        for ($attempt = 1; ; $attempt++) {
            $response = $api()->post($base.'/reports', ['reportType' => self::REPORT_TYPE, 'marketplaceIds' => [$marketplaceId]]);
            if ($response->status() !== 429 || $attempt >= 4) {
                break;
            }
            Sleep::for(65)->seconds();
        }
        $reportId = (string) $this->checked($response, 'request the report')->json('reportId');

        $documentId = null;
        for ($poll = 1; $poll <= self::POLL_LIMIT && $documentId === null; $poll++) {
            Sleep::for(self::POLL_SECONDS)->seconds();
            $status = $api()->get($base.'/reports/'.$reportId);
            if ($status->status() === 429) {
                continue;
            }
            $state = (string) $this->checked($status, 'check the report')->json('processingStatus');
            if (in_array($state, ['CANCELLED', 'FATAL'], true)) {
                throw new \RuntimeException("Amazon could not produce the report (status {$state}).");
            }
            if ($state === 'DONE') {
                $documentId = (string) $status->json('reportDocumentId');
            }
        }
        if ($documentId === null) {
            throw new \RuntimeException("The report {$reportId} was not ready in time.");
        }

        $meta = $this->checked($api()->get($base.'/documents/'.$documentId), 'open the report')->json();
        // A pre-signed download link: it takes no token, and is not written to logs.
        $download = Http::timeout(120)->get((string) ($meta['url'] ?? ''));
        if (! $download->successful()) {
            throw new \RuntimeException('Could not download the report (HTTP '.$download->status().').');
        }
        $body = $download->body();
        if (($meta['compressionAlgorithm'] ?? '') === 'GZIP') {
            $body = (string) gzdecode($body);
        }
        $document = json_decode($body, true);
        if (! is_array($document)) {
            throw new \RuntimeException('The report was not readable JSON.');
        }

        return $this->extract($document, $marketplaceId) + ['report_id' => $reportId];
    }

    /**
     * @param  array<string, mixed>  $document  accountHealthReport-2020-11-18
     * @return array<string, mixed>
     */
    public function extract(array $document, string $marketplaceId): array
    {
        $metrics = collect($document['performanceMetrics'] ?? [])->firstWhere('marketplaceId', $marketplaceId);
        $units = $metrics['unitOnTimeDeliveryRate'] ?? null;
        $shipments = $metrics['onTimeDeliveryRate'] ?? null;
        if ($units === null && $shipments === null) {
            throw new \RuntimeException("The report has no on-time delivery figures for marketplace {$marketplaceId}.");
        }
        $day = fn ($value) => $value ? substr((string) $value, 0, 10) : null;

        return [
            'marketplace_id' => $marketplaceId,
            'unit_rate' => $units['rate'] ?? null,
            'unit_on_time_count' => $units['unitOnTimeDeliveryCount'] ?? null,
            'unit_total_count' => $units['totalUnitCount'] ?? null,
            'unit_from' => $day($units['reportingDateRange']['reportingDateFrom'] ?? null),
            'unit_to' => $day($units['reportingDateRange']['reportingDateTo'] ?? null),
            'unit_status' => $units['status'] ?? null,
            'unit_target' => $units['targetValue'] ?? null,
            'shipment_rate' => $shipments['rate'] ?? null,
            'shipment_on_time_count' => $shipments['onTimeDeliveryCount'] ?? null,
            'shipment_tracked_count' => $shipments['shipmentCountWithValidTracking'] ?? null,
            'shipment_from' => $day($shipments['reportingDateRange']['reportingDateFrom'] ?? null),
            'shipment_to' => $day($shipments['reportingDateRange']['reportingDateTo'] ?? null),
            'raw' => ['unitOnTimeDeliveryRate' => $units, 'onTimeDeliveryRate' => $shipments],
        ];
    }

    private function checked(Response $response, string $step): Response
    {
        if ($response->successful()) {
            return $response;
        }
        $reason = (string) ($response->json('errors.0.message') ?? '');
        $hint = $response->status() === 403 ? ' Check that the SP-API app has the "Selling Partner Insights" role.' : '';

        throw new \RuntimeException(trim("Amazon refused to {$step} (HTTP {$response->status()}). {$reason}{$hint}"));
    }
}
