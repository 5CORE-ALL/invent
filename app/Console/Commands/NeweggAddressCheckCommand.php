<?php

namespace App\Console\Commands;

use App\Services\MarketplaceManager\NeweggOrderDetailService;
use App\Services\NeweggApiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Why some Newegg orders have a ship-to and some do not:
 *   php artisan newegg:address-check            (pattern over the last 60 days)
 *   php artisan newegg:address-check 599831433  (one order: saved data and what Newegg answers right now)
 */
class NeweggAddressCheckCommand extends Command
{
    protected $signature = 'newegg:address-check {order? : Newegg order number}';

    protected $description = 'Compare Newegg orders with and without a ship-to address';

    public function handle(): int
    {
        if (! Schema::hasTable('newegg_orders')) {
            $this->error('newegg_orders table is missing.');

            return self::FAILURE;
        }

        $this->info('Pattern: Newegg orders of the last 60 days, with / without a saved ship-to (newegg_orders)');
        $rows = DB::table('newegg_orders')->where('order_date', '>=', now()->subDays(60))->get([
            'order_number', 'order_date', 'order_status', 'order_status_description', 'order_downloaded', 'fulfillment_option', 'sales_channel',
            'ship_service', 'customer_name', 'ship_to_address1', 'ship_to_zip_code', 'is_auto_void',
        ]);
        $groups = [];
        foreach ($rows as $r) {
            $has = trim((string) $r->ship_to_address1) !== '' && trim((string) $r->ship_to_zip_code) !== '';
            $k = 'status='.$r->order_status_description.' | downloaded='.(int) $r->order_downloaded.' | fulfillment_option='.$r->fulfillment_option.' | sales_channel='.$r->sales_channel.' | ship_service='.$r->ship_service;
            $groups[$k][$has ? 'with' : 'without'] = ($groups[$k][$has ? 'with' : 'without'] ?? 0) + 1;
        }
        ksort($groups);
        foreach ($groups as $k => $c) {
            $this->line(sprintf('  with=%-3d without=%-3d  %s', $c['with'] ?? 0, $c['without'] ?? 0, $k));
        }
        $this->line('  ('.count($rows).' orders)');

        $no = trim((string) $this->argument('order'));
        if ($no === '') {
            $this->line('Give an order number to see one order in detail.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->info('Saved row (newegg_orders)');
        $o = DB::table('newegg_orders')->where('order_number', $no)->first();
        $this->line($o === null ? '  not found' : '  '.json_encode(array_filter((array) $o, static fn ($v, $k) => $k !== 'raw_json' && $v !== null && $v !== '', ARRAY_FILTER_USE_BOTH)));
        if ($o !== null && $o->raw_json !== null) {
            $raw = json_decode((string) $o->raw_json, true);
            $this->line('  raw_json keys: '.implode(', ', array_keys(is_array($raw) ? $raw : [])));
        }

        $this->info('Asked Newegg right now');
        $res = app(NeweggApiService::class)->getOrders(['OrderNumberList' => ['OrderNumber' => [$no]]], 1, 10);
        $this->line('  ok='.json_encode($res['ok'] ?? null).' error='.json_encode($res['error'] ?? null).' cloudflare='.json_encode($res['blocked_by_cloudflare'] ?? false));
        $orders = app(NeweggOrderDetailService::class)->extractOrders($res['json'] ?? null);
        foreach ($orders as $ord) {
            $flat = [];
            foreach ($ord as $k => $v) {
                if (is_scalar($v) || $v === null) {
                    $flat[$k] = $v;
                } else {
                    $flat[$k] = '['.gettype($v).(is_array($v) ? ' '.count($v) : '').']';
                }
            }
            foreach (['CustomerPhoneNumber', 'ShipToPhoneNumber', 'CustomerEmailAddress'] as $mask) {
                if (! empty($flat[$mask])) {
                    $flat[$mask] = '(present)';
                }
            }
            $this->line('  '.json_encode($flat, JSON_UNESCAPED_SLASHES));
        }
        if ($orders === []) {
            $this->line('  Newegg returned no order: '.mb_substr(json_encode($res['json'] ?? null), 0, 600));
        }

        return self::SUCCESS;
    }
}
