<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Pulls Amazon customer returns into `amazon_returns` (shown on /amz-returns).
 *
 *   FBA  GET_FBA_FULFILLMENT_CUSTOMER_RETURNS_DATA   units returned to Amazon's warehouses
 *   MFN  GET_FLAT_FILE_RETURNS_DATA_BY_RETURN_DATE    merchant-fulfilled return requests
 *
 * Amazon answers one report request per date window (at most ~60 days), so a long range is cut into
 * windows. Rows are upserted by a hash, so re-running a range never duplicates anything.
 *
 *   php artisan amazon:sync-returns                 last 14 days (what the daily schedule runs)
 *   php artisan amazon:sync-returns --lifetime      everything Amazon still holds (about 18 months)
 *   php artisan amazon:sync-returns --days=120      last 120 days
 *   php artisan amazon:sync-returns --source=fba    only one of the two reports
 */
class AmazonSyncReturns extends Command
{
    protected $signature = 'amazon:sync-returns
        {--days=14 : How many days back to fetch}
        {--lifetime : Fetch as far back as Amazon keeps return data (about 18 months)}
        {--source=all : all | fba | mfn}';

    protected $description = 'Fetch Amazon customer returns (FBA + merchant fulfilled) into amazon_returns';

    private const API = 'https://sellingpartnerapi-na.amazon.com';

    private const WINDOW_DAYS = 59;

    private const REPORTS = [
        'fba' => 'GET_FBA_FULFILLMENT_CUSTOMER_RETURNS_DATA',
        'mfn' => 'GET_FLAT_FILE_RETURNS_DATA_BY_RETURN_DATE',
    ];

    /** Header (normalised: lower case, symbols -> one space) => column. First match wins. */
    private const HEADER_MAP = [
        'return_date' => ['return date', 'return request date'],
        'order_id' => ['order id', 'amazon order id'],
        'sku' => ['sku', 'merchant sku'],
        'asin' => ['asin'],
        'fnsku' => ['fnsku'],
        'product_name' => ['product name', 'item name'],
        'quantity' => ['quantity', 'return quantity'],
        'reason' => ['reason', 'return reason'],
        'disposition' => ['detailed disposition'],
        'status' => ['status', 'return request status'],
        'resolution' => ['resolution'],
        'fulfillment_center' => ['fulfillment center id'],
        'license_plate' => ['license plate number'],
        'customer_comments' => ['customer comments'],
        'rma' => ['amazon rma id', 'merchant rma id'],
    ];

    public function handle(): int
    {
        if (! Schema::hasTable('amazon_returns')) {
            $this->error('The amazon_returns table is missing. Run php artisan migrate.');

            return self::FAILURE;
        }

        $days = $this->option('lifetime') ? 548 : max(1, (int) $this->option('days'));
        $sources = $this->option('source') === 'all' ? ['fba', 'mfn'] : [(string) $this->option('source')];
        foreach ($sources as $s) {
            if (! isset(self::REPORTS[$s])) {
                $this->error('Unknown source "'.$s.'". Use all, fba or mfn.');

                return self::FAILURE;
            }
        }

        $marketplaceId = config('services.amazon_sp.marketplace_id');
        $end = Carbon::now('UTC')->subMinutes(5);
        $floor = Carbon::now('UTC')->subDays($days)->startOfDay();

        $total = 0;
        foreach ($sources as $source) {
            $cursor = $end->copy();
            while ($cursor->gt($floor)) {
                $start = $cursor->copy()->subDays(self::WINDOW_DAYS);
                if ($start->lt($floor)) {
                    $start = $floor->copy();
                }
                $this->line(strtoupper($source).' '.$start->toDateString().' -> '.$cursor->toDateString());
                $rows = $this->fetchWindow($source, $start, $cursor, (string) $marketplaceId);
                if ($rows === null) {
                    $this->warn('  could not be fetched (see storage/logs); continuing');
                } else {
                    $saved = $this->store($source, $rows);
                    $total += $saved;
                    $this->info('  '.count($rows).' rows, '.$saved.' saved');
                }
                $cursor = $start->copy()->subSecond();
                sleep(4); // report creation is throttled hard by Amazon
            }
        }

        $this->info('Done. '.$total.' return rows written.');

        return self::SUCCESS;
    }

    private function token(): ?string
    {
        $res = Http::asForm()->post('https://api.amazon.com/auth/o2/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => config('services.amazon_sp.refresh_token'),
            'client_id' => config('services.amazon_sp.client_id'),
            'client_secret' => config('services.amazon_sp.client_secret'),
        ]);

        return $res['access_token'] ?? null;
    }

    /**
     * @return list<array<string, string>>|null null when the report could not be had; [] when it has no rows
     */
    private function fetchWindow(string $source, Carbon $start, Carbon $end, string $marketplaceId): ?array
    {
        $token = $this->token();
        if (! $token) {
            Log::error('Amazon returns: no access token');

            return null;
        }
        $headers = ['x-amz-access-token' => $token];

        $reportId = null;
        for ($try = 0; $try < 3 && ! $reportId; $try++) {
            $res = Http::withHeaders($headers)->post(self::API.'/reports/2021-06-30/reports', [
                'reportType' => self::REPORTS[$source],
                'marketplaceIds' => [$marketplaceId],
                'dataStartTime' => $start->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                'dataEndTime' => $end->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            ]);
            $reportId = $res['reportId'] ?? null;
            if (! $reportId) {
                if ($res->status() === 429) {
                    sleep(65);

                    continue;
                }
                Log::error('Amazon returns: report request failed', ['source' => $source, 'status' => $res->status(), 'body' => $res->body()]);

                return null;
            }
        }
        if (! $reportId) {
            return null;
        }

        $status = null;
        $state = 'UNKNOWN';
        for ($i = 0; $i < 60; $i++) {
            sleep(15);
            $status = Http::withHeaders($headers)->get(self::API.'/reports/2021-06-30/reports/'.$reportId);
            $state = (string) ($status['processingStatus'] ?? 'UNKNOWN');
            if (in_array($state, ['DONE', 'CANCELLED', 'FATAL'], true)) {
                break;
            }
        }
        if ($state === 'CANCELLED') {
            return []; // Amazon cancels a report window that has no data
        }
        if ($state !== 'DONE') {
            Log::error('Amazon returns: report did not finish', ['source' => $source, 'state' => $state, 'reportId' => $reportId]);

            return null;
        }

        $documentId = $status['reportDocumentId'] ?? null;
        if (! $documentId) {
            return null;
        }
        $doc = Http::withHeaders($headers)->get(self::API.'/reports/2021-06-30/documents/'.$documentId);
        $url = $doc['url'] ?? null;
        if (! $url) {
            return null;
        }

        $download = Http::timeout(180)->get($url);
        if (! $download->ok()) {
            Log::error('Amazon returns: document download failed', ['status' => $download->status()]);

            return null;
        }
        $body = $download->body();
        if (($doc['compressionAlgorithm'] ?? '') === 'GZIP' || strncmp($body, "\x1f\x8b", 2) === 0) {
            $body = (string) @gzdecode($body);
        }
        if ($body !== '' && ! mb_check_encoding($body, 'UTF-8')) {
            $body = mb_convert_encoding($body, 'UTF-8', 'Windows-1252');
        }

        return $this->parseTsv($body);
    }

    /**
     * @return list<array<string, string>>
     */
    private function parseTsv(string $body): array
    {
        $lines = preg_split('/\r\n|\n|\r/', trim($body)) ?: [];
        if (count($lines) < 2) {
            return [];
        }

        $norm = static fn (string $h): string => trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(trim($h, "\xEF\xBB\xBF \t\""))) ?? '');
        $header = array_map($norm, explode("\t", $lines[0]));
        $index = [];
        foreach (self::HEADER_MAP as $col => $aliases) {
            foreach ($aliases as $alias) {
                $pos = array_search($alias, $header, true);
                if ($pos !== false) {
                    $index[$col] = $pos;
                    break;
                }
            }
        }

        $out = [];
        foreach (array_slice($lines, 1) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $cells = explode("\t", $line);
            $row = [];
            foreach ($index as $col => $pos) {
                $row[$col] = trim((string) ($cells[$pos] ?? ''), " \t\"");
            }
            if (($row['sku'] ?? '') === '' && ($row['asin'] ?? '') === '') {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @param  list<array<string, string>>  $rows
     */
    private function store(string $source, array $rows): int
    {
        $now = now();
        $batch = [];
        foreach ($rows as $r) {
            $date = null;
            if (($r['return_date'] ?? '') !== '') {
                try {
                    $date = Carbon::parse($r['return_date'], 'UTC')->format('Y-m-d H:i:s');
                } catch (\Throwable $e) {
                    $date = null;
                }
            }
            $qty = max(1, (int) ($r['quantity'] ?? 1));
            $hash = sha1(implode('|', [
                $source, $date, $r['order_id'] ?? '', $r['sku'] ?? '', $qty,
                $r['license_plate'] ?? '', $r['rma'] ?? '', $r['fnsku'] ?? '',
            ]));
            $batch[$hash] = [
                'row_hash' => $hash,
                'source' => $source,
                'return_date' => $date,
                'order_id' => mb_substr($r['order_id'] ?? '', 0, 40) ?: null,
                'sku' => mb_substr($r['sku'] ?? '', 0, 120) ?: null,
                'asin' => mb_substr($r['asin'] ?? '', 0, 20) ?: null,
                'fnsku' => mb_substr($r['fnsku'] ?? '', 0, 20) ?: null,
                'product_name' => mb_substr($r['product_name'] ?? '', 0, 500) ?: null,
                'quantity' => $qty,
                'reason' => mb_substr($r['reason'] ?? '', 0, 255) ?: null,
                'disposition' => mb_substr($r['disposition'] ?? '', 0, 120) ?: null,
                'status' => mb_substr($r['status'] ?? '', 0, 120) ?: null,
                'resolution' => mb_substr($r['resolution'] ?? '', 0, 120) ?: null,
                'fulfillment_center' => mb_substr($r['fulfillment_center'] ?? '', 0, 20) ?: null,
                'license_plate' => mb_substr($r['license_plate'] ?? '', 0, 60) ?: null,
                'customer_comments' => ($r['customer_comments'] ?? '') !== '' ? $r['customer_comments'] : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $saved = 0;
        foreach (array_chunk(array_values($batch), 500) as $chunk) {
            DB::table('amazon_returns')->upsert(
                $chunk,
                ['row_hash'],
                ['return_date', 'quantity', 'reason', 'disposition', 'status', 'resolution', 'customer_comments', 'updated_at']
            );
            $saved += count($chunk);
        }

        return $saved;
    }
}
