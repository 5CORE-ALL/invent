<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Pulls eBay returns (Post-Order API: GET /post-order/v2/return/search) for eBay 1, 2 and 3 into `ebay_returns`.
 *
 *   php artisan ebay:sync-returns                    last 90 days, all three accounts (the daily schedule; it also
 *                                                    refreshes the state/refund of returns that were still open)
 *   php artisan ebay:sync-returns --lifetime         about the last 2 years
 *   php artisan ebay:sync-returns --account=ebay2    one account only
 */
class EbaySyncReturns extends Command
{
    protected $signature = 'ebay:sync-returns
        {--days=90 : How many days back to fetch}
        {--lifetime : Fetch about the last 2 years}
        {--account=all : all | ebay1 | ebay2 | ebay3}';

    protected $description = 'Fetch eBay returns (Post-Order API) for eBay 1, 2 and 3 into ebay_returns';

    private const BASE = 'https://api.ebay.com';

    private const WINDOW_DAYS = 30;

    private const ACCOUNTS = [
        'ebay1' => 'services.ebay1',
        'ebay2' => 'services.ebay2',
        'ebay3' => 'services.ebay3',
    ];

    public function handle(): int
    {
        if (! Schema::hasTable('ebay_returns')) {
            $this->error('The ebay_returns table is missing. Run php artisan migrate.');

            return self::FAILURE;
        }

        $accounts = $this->option('account') === 'all' ? array_keys(self::ACCOUNTS) : [(string) $this->option('account')];
        foreach ($accounts as $a) {
            if (! isset(self::ACCOUNTS[$a])) {
                $this->error('Unknown account "'.$a.'". Use all, ebay1, ebay2 or ebay3.');

                return self::FAILURE;
            }
        }

        $days = $this->option('lifetime') ? 730 : max(1, (int) $this->option('days'));
        $total = 0;

        foreach ($accounts as $account) {
            $this->line('== '.$account);
            $token = $this->token(self::ACCOUNTS[$account]);
            if ($token === null) {
                $this->warn('  no access token (check the '.$account.' app id / cert id / refresh token in .env); skipped');

                continue;
            }

            $end = Carbon::now('UTC');
            $floor = Carbon::now('UTC')->subDays($days)->startOfDay();
            $cursor = $end->copy();
            while ($cursor->gt($floor)) {
                $start = $cursor->copy()->subDays(self::WINDOW_DAYS);
                if ($start->lt($floor)) {
                    $start = $floor->copy();
                }
                $members = $this->fetchWindow($token, $start, $cursor);
                if ($members === null) {
                    $this->warn('  '.$start->toDateString().' -> '.$cursor->toDateString().': could not be fetched; stopping this account');

                    break;
                }
                $saved = $this->store($account, $members);
                $total += $saved;
                $this->info('  '.$start->toDateString().' -> '.$cursor->toDateString().': '.count($members).' returns');
                $cursor = $start->copy()->subSecond();
            }
        }

        $this->info('Done. '.$total.' return rows written.');

        return self::SUCCESS;
    }

    private function token(string $configKey): ?string
    {
        $cfg = (array) config($configKey);
        $id = $cfg['app_id'] ?? null;
        $secret = $cfg['cert_id'] ?? null;
        $refresh = $cfg['refresh_token'] ?? null;
        if (! $id || ! $secret || ! $refresh) {
            return null;
        }

        try {
            // No scope parameter: the token gets every scope the refresh token was granted.
            $res = Http::asForm()->withBasicAuth($id, $secret)->timeout(30)
                ->post(self::BASE.'/identity/v1/oauth2/token', [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $refresh,
                ]);

            return $res->successful() ? ($res->json('access_token') ?: null) : null;
        } catch (\Throwable $e) {
            Log::error('eBay returns: token failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @return list<array<string, mixed>>|null null when eBay refused the call
     */
    private function fetchWindow(string $token, Carbon $start, Carbon $end): ?array
    {
        $members = [];
        $offset = 0;
        $limit = 200;

        for ($page = 0; $page < 200; $page++) {
            $res = Http::withHeaders([
                'Authorization' => 'IAF '.$token,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'X-EBAY-C-MARKETPLACE-ID' => 'EBAY_US',
            ])->timeout(60)->get(self::BASE.'/post-order/v2/return/search', [
                'creation_date_range_from' => $start->copy()->utc()->format('Y-m-d\TH:i:s.000\Z'),
                'creation_date_range_to' => $end->copy()->utc()->format('Y-m-d\TH:i:s.000\Z'),
                'limit' => $limit,
                'offset' => $offset,
            ]);

            if (! $res->successful()) {
                $this->warn('  eBay answered HTTP '.$res->status().': '.mb_substr(trim(preg_replace('/\s+/', ' ', $res->body()) ?? ''), 0, 300));
                Log::error('eBay returns: search failed', ['status' => $res->status(), 'body' => $res->body()]);

                return null;
            }

            $batch = $res->json('members') ?? [];
            if (! is_array($batch) || $batch === []) {
                break;
            }
            foreach ($batch as $m) {
                $members[] = $m;
            }

            $totalEntries = (int) ($res->json('paginationOutput.totalEntries') ?? $res->json('total') ?? 0);
            $offset += $limit;
            if (count($batch) < $limit || ($totalEntries > 0 && $offset >= $totalEntries)) {
                break;
            }
        }

        return $members;
    }

    /**
     * @param  list<array<string, mixed>>  $members
     */
    private function store(string $account, array $members): int
    {
        $now = now();
        $batch = [];
        foreach ($members as $m) {
            $returnId = (string) ($m['returnId'] ?? '');
            if ($returnId === '') {
                continue;
            }
            $item = (array) data_get($m, 'creationInfo.item', []);
            $itemId = (string) ($item['itemId'] ?? '');
            $transactionId = (string) ($item['transactionId'] ?? '');

            $dateRaw = data_get($m, 'creationInfo.creationDate.value');
            $date = null;
            if ($dateRaw) {
                try {
                    $date = Carbon::parse($dateRaw, 'UTC')->format('Y-m-d H:i:s');
                } catch (\Throwable $e) {
                    $date = null;
                }
            }

            $refund = data_get($m, 'sellerTotalRefund.actualRefundAmount.value')
                ?? data_get($m, 'sellerTotalRefund.estimatedRefundAmount.value')
                ?? data_get($m, 'buyerTotalRefund.actualRefundAmount.value')
                ?? data_get($m, 'buyerTotalRefund.estimatedRefundAmount.value');
            $currency = data_get($m, 'sellerTotalRefund.actualRefundAmount.currency')
                ?? data_get($m, 'sellerTotalRefund.estimatedRefundAmount.currency')
                ?? data_get($item, 'itemPrice.currency');

            $reason = data_get($m, 'creationInfo.reason');
            $comments = data_get($m, 'creationInfo.comments.content');
            $hash = sha1($account.'|'.$returnId.'|'.$itemId.'|'.$transactionId);

            $batch[$hash] = [
                'row_hash' => $hash,
                'account' => $account,
                'return_id' => mb_substr($returnId, 0, 40),
                'return_date' => $date,
                'order_id' => mb_substr((string) ($m['orderId'] ?? data_get($m, 'creationInfo.orderId') ?? ''), 0, 40) ?: null,
                'item_id' => mb_substr($itemId, 0, 40) ?: null,
                'transaction_id' => mb_substr($transactionId, 0, 40) ?: null,
                'sku' => mb_substr((string) ($item['sku'] ?? ''), 0, 128) ?: null,
                'quantity' => max(1, (int) ($item['returnQuantity'] ?? $item['quantity'] ?? 1)),
                'reason' => $reason ? mb_substr((string) $reason, 0, 255) : null,
                'return_type' => ($t = data_get($m, 'creationInfo.type')) ? mb_substr((string) $t, 0, 40) : null,
                'state' => ! empty($m['state']) ? mb_substr((string) $m['state'], 0, 60) : null,
                'status' => ! empty($m['status']) ? mb_substr((string) $m['status'], 0, 80) : null,
                'refund_amount' => is_numeric($refund) ? round((float) $refund, 2) : null,
                'currency' => $currency ? mb_substr((string) $currency, 0, 8) : null,
                'buyer' => ! empty($m['buyerLoginName']) ? mb_substr((string) $m['buyerLoginName'], 0, 120) : null,
                'comments' => $comments ? (string) $comments : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $saved = 0;
        foreach (array_chunk(array_values($batch), 500) as $chunk) {
            DB::table('ebay_returns')->upsert(
                $chunk,
                ['row_hash'],
                ['return_date', 'order_id', 'sku', 'quantity', 'reason', 'return_type', 'state', 'status', 'refund_amount', 'currency', 'comments', 'updated_at']
            );
            $saved += count($chunk);
        }

        return $saved;
    }
}
