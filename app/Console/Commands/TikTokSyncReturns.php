<?php

namespace App\Console\Commands;

use App\Services\TikTok2ShopService;
use App\Services\TikTokShopService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pulls TikTok Shop 1 / 2 returns (Return & Refund API, returns/search) into `tiktok_returns`.
 *
 *   php artisan tiktok:sync-returns                 last 90 days, both shops (the daily schedule)
 *   php artisan tiktok:sync-returns --lifetime      about the last 2 years
 *   php artisan tiktok:sync-returns --account=tiktok2
 */
class TikTokSyncReturns extends Command
{
    protected $signature = 'tiktok:sync-returns
        {--days=90 : How many days back to fetch}
        {--lifetime : Fetch about the last 2 years}
        {--account=all : all | tiktok1 | tiktok2}';

    protected $description = 'Fetch TikTok Shop 1 / 2 returns into tiktok_returns';

    private const WINDOW_DAYS = 14;

    private const ACCOUNTS = [
        'tiktok1' => TikTokShopService::class,
        'tiktok2' => TikTok2ShopService::class,
    ];

    public function handle(): int
    {
        if (! Schema::hasTable('tiktok_returns')) {
            $this->error('The tiktok_returns table is missing. Run php artisan migrate.');

            return self::FAILURE;
        }

        $accounts = $this->option('account') === 'all' ? array_keys(self::ACCOUNTS) : [(string) $this->option('account')];
        foreach ($accounts as $a) {
            if (! isset(self::ACCOUNTS[$a])) {
                $this->error('Unknown account "'.$a.'". Use all, tiktok1 or tiktok2.');

                return self::FAILURE;
            }
        }

        $days = $this->option('lifetime') ? 730 : max(1, (int) $this->option('days'));
        $total = 0;

        foreach ($accounts as $account) {
            $this->line('== '.$account);
            /** @var TikTokShopService $api */
            $api = app(self::ACCOUNTS[$account]);

            $floor = Carbon::now()->subDays($days)->startOfDay();
            $cursor = Carbon::now();
            while ($cursor->gt($floor)) {
                $start = $cursor->copy()->subDays(self::WINDOW_DAYS);
                if ($start->lt($floor)) {
                    $start = $floor->copy();
                }

                $returns = $this->fetchWindow($api, $start->timestamp, $cursor->timestamp);
                if ($returns === null) {
                    $this->warn('  '.$start->toDateString().' -> '.$cursor->toDateString().': could not be fetched; stopping this account');

                    break;
                }
                $saved = $this->store($account, $returns);
                $total += $saved;
                $this->info('  '.$start->toDateString().' -> '.$cursor->toDateString().': '.count($returns).' returns, '.$saved.' rows');
                $cursor = $start->copy()->subSecond();
            }
        }

        $this->info('Done. '.$total.' return rows written.');

        return self::SUCCESS;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function fetchWindow(TikTokShopService $api, int $ge, int $lt): ?array
    {
        $all = [];
        $pageToken = '';
        $seen = [];

        for ($page = 1; $page <= 200; $page++) {
            $query = ['page_size' => 50];
            if ($pageToken !== '') {
                $query['page_token'] = $pageToken;
            }
            $res = $api->searchReturns($query, ['create_time_ge' => $ge, 'create_time_lt' => $lt]);
            if ($res === null) {
                return null;
            }
            // Some library versions hand back the whole envelope, others only "data".
            if (isset($res['code']) && (int) $res['code'] !== 0) {
                $this->warn('  TikTok: code '.$res['code'].' '.mb_substr((string) ($res['message'] ?? ''), 0, 200));

                return null;
            }
            $data = isset($res['data']) && is_array($res['data']) ? $res['data'] : $res;
            $items = (array) ($data['return_orders'] ?? $data['returns'] ?? []);
            foreach ($items as $it) {
                if (is_array($it)) {
                    $all[] = $it;
                }
            }

            $next = (string) ($data['next_page_token'] ?? '');
            if ($next === '' || $items === [] || isset($seen[$next])) {
                break;
            }
            $seen[$next] = true;
            $pageToken = $next;
            usleep(200000);
        }

        return $all;
    }

    private function toDate(mixed $v): ?string
    {
        if (! is_numeric($v) || (float) $v <= 0) {
            return null;
        }
        $n = (float) $v;
        if ($n > 1e12) {
            $n /= 1000;
        }

        return Carbon::createFromTimestamp((int) $n)->format('Y-m-d H:i:s');
    }

    /**
     * @param  list<array<string, mixed>>  $returns
     */
    private function store(string $account, array $returns): int
    {
        $now = now();
        $batch = [];

        foreach ($returns as $r) {
            $returnId = (string) ($r['return_id'] ?? $r['id'] ?? '');
            if ($returnId === '') {
                continue;
            }
            $date = $this->toDate($r['create_time'] ?? null);
            $reason = $r['return_reason_text'] ?? $r['return_reason'] ?? null;
            $lines = array_values(array_filter((array) ($r['return_line_items'] ?? []), 'is_array'));
            $parentRefund = data_get($r, 'refund_amount.refund_total');
            $currency = data_get($r, 'refund_amount.currency');

            if ($lines === []) {
                $lines = [[]];
            }

            foreach ($lines as $i => $li) {
                $lineId = (string) ($li['return_line_item_id'] ?? $li['order_line_item_id'] ?? $i);
                $lineRefund = data_get($li, 'refund_amount.refund_total');
                if ($lineRefund === null && $parentRefund !== null) {
                    $lineRefund = (float) $parentRefund / max(1, count($lines));
                }
                $hash = sha1($account.'|'.$returnId.'|'.$lineId);

                $batch[$hash] = [
                    'row_hash' => $hash,
                    'account' => $account,
                    'return_id' => mb_substr($returnId, 0, 64),
                    'return_date' => $date,
                    'order_id' => ! empty($r['order_id']) ? mb_substr((string) $r['order_id'], 0, 64) : null,
                    'product_id' => ! empty($li['product_id']) ? mb_substr((string) $li['product_id'], 0, 64) : null,
                    'sku_id' => ! empty($li['sku_id']) ? mb_substr((string) $li['sku_id'], 0, 64) : null,
                    'sku' => ! empty($li['seller_sku']) ? mb_substr(trim((string) $li['seller_sku']), 0, 128) : null,
                    'quantity' => 1, // one return line item per returned unit
                    'reason' => $reason ? mb_substr((string) $reason, 0, 255) : null,
                    'return_type' => ! empty($r['return_type']) ? mb_substr((string) $r['return_type'], 0, 40) : null,
                    'status' => ! empty($r['return_status']) ? mb_substr((string) $r['return_status'], 0, 80) : null,
                    'refund_amount' => is_numeric($lineRefund) ? round((float) $lineRefund, 2) : null,
                    'currency' => $currency ? mb_substr((string) $currency, 0, 8) : null,
                    'raw_json' => json_encode(['return' => array_diff_key($r, ['return_line_items' => 1]), 'line' => $li], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        $saved = 0;
        foreach (array_chunk(array_values($batch), 300) as $chunk) {
            DB::table('tiktok_returns')->upsert(
                $chunk,
                ['row_hash'],
                ['return_date', 'order_id', 'product_id', 'sku_id', 'sku', 'quantity', 'reason', 'return_type', 'status', 'refund_amount', 'currency', 'raw_json', 'updated_at']
            );
            $saved += count($chunk);
        }

        return $saved;
    }
}
