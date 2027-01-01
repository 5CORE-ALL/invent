<?php

namespace App\Console\Commands;

use App\Services\MarketplaceManager\MarketplaceShopifyStores;
use App\Services\MarketplaceManager\ShopifyRestClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Shows where the ship-to of one order can come from, so a missing address in Label Studio can be traced:
 *   php artisan label-studio:address-debug PO-211-20437568522...
 *   php artisan label-studio:address-debug 111-3787789-1056215
 *   php artisan label-studio:address-debug 375482          (a Shopify order number)
 */
class LabelStudioAddressDebugCommand extends Command
{
    protected $signature = 'label-studio:address-debug {ref : marketplace order number or Shopify order number} {--temu : also ask Temu (saves what it returns)}';

    protected $description = 'Show the order claim, the Shopify copy, Veeqo and Temu answers for one order number';

    public function handle(): int
    {
        $ref = trim((string) $this->argument('ref'));
        $plain = ltrim($ref, '#');

        $this->info('1. Order claims (marketplace order -> Shopify order)');
        if (Schema::hasTable('marketplace_shopify_order_claims')) {
            $rows = DB::table('marketplace_shopify_order_claims')->whereRaw('LOWER(ref) = ?', [strtolower($plain)])->orWhere('shopify_order_id', $plain)->get();
            foreach ($rows as $c) {
                $this->line('   channel='.$c->channel.'  ref='.$c->ref.'  shopify_order_id='.$c->shopify_order_id);
            }
            if ($rows->isEmpty()) {
                $this->line('   none');
            }
        }

        $this->info('2. Shopify (every store the marketplaces import into)');
        foreach (MarketplaceShopifyStores::configs() as $cfg) {
            $res = ShopifyRestClient::request('GET', 'https://'.$cfg['store_url'].'/admin/api/2025-01/orders.json', $cfg['token'], ['status' => 'any', 'name' => $plain, 'limit' => 5], 30, 2);
            $orders = $res->successful() ? (array) $res->json('orders') : [];
            $this->line('   store '.$cfg['store_url'].': HTTP '.$res->status().', '.count($orders).' order(s) named '.$plain);
            foreach ($orders as $o) {
                $this->line('   #'.($o['order_number'] ?? '').' id='.$o['id'].' source='.($o['source_name'] ?? '').' fulfillment='.($o['fulfillment_status'] ?? 'null').' tags='.($o['tags'] ?? ''));
                $this->line('     shipping_address: '.json_encode($o['shipping_address'] ?? null));
                $this->line('     billing_address:  '.json_encode($o['billing_address'] ?? null));
                $this->line('     customer: '.json_encode(['name' => trim(($o['customer']['first_name'] ?? '').' '.($o['customer']['last_name'] ?? '')), 'default_address' => $o['customer']['default_address'] ?? null]));
            }
        }

        $this->info('3. Veeqo search');
        $key = trim((string) config('services.veeqo.api_key', ''));
        if ($key === '') {
            $this->line('   Veeqo is not configured.');
        } else {
            foreach (array_unique([$ref, $plain, preg_replace('/^PO-/i', '', $plain)]) as $q) {
                $res = Http::withoutVerifying()->timeout(30)->acceptJson()->withHeaders(['x-api-key' => $key])
                    ->get(rtrim((string) config('services.veeqo.api_base', 'https://api.veeqo.com'), '/').'/orders', ['query' => '"'.$q.'"', 'page_size' => 10]);
                $list = $res->successful() && is_array($res->json()) ? $res->json() : [];
                $this->line('   query "'.$q.'": HTTP '.$res->status().', '.count($list).' order(s)');
                foreach ($list as $o) {
                    $to = (array) ($o['deliver_to'] ?? []);
                    $this->line('   veeqo #'.($o['id'] ?? '').' number='.($o['number'] ?? '').' status='.($o['status'] ?? '').' remote_id='.json_encode($o['remote_id'] ?? null).' channel='.($o['channel']['name'] ?? ''));
                    $this->line('     deliver_to: '.json_encode(['name' => trim(($to['first_name'] ?? '').' '.($to['last_name'] ?? '')), 'address1' => $to['address1'] ?? '', 'city' => $to['city'] ?? '', 'state' => $to['state'] ?? '', 'zip' => $to['zip'] ?? '']));
                }
            }
        }

        if ($this->option('temu') && preg_match('/^PO-/i', $plain) === 1) {
            $this->info('4. Temu (asks the Temu API for the buyer address)');
            foreach ([[\App\Models\TemuOrder::class, \App\Services\MarketplaceManager\TemuOrderDetailService::class, 'temu'], [\App\Models\Temu2Order::class, \App\Services\MarketplaceManager\Temu2OrderDetailService::class, 'temu2'], [\App\Models\Temu3ApiOrder::class, \App\Services\MarketplaceManager\Temu3OrderDetailService::class, 'temu3']] as [$model, $service, $slug]) {
                try {
                    if (! $model::query()->where('parent_order_sn', strtoupper($plain))->exists()) {
                        continue;
                    }
                    $r = app($service)->fetchAndPersistOrderDetail(strtoupper($plain));
                    $this->line('   '.$slug.': '.json_encode($r));
                } catch (\Throwable $e) {
                    $this->line('   '.$slug.': error '.$e->getMessage());
                }
            }
        }

        return self::SUCCESS;
    }
}
