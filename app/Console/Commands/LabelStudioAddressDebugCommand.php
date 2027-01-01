<?php

namespace App\Console\Commands;

use App\Services\MarketplaceManager\MarketplaceShopifyStores;
use App\Services\MarketplaceManager\ShopifyRestClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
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
    protected $signature = 'label-studio:address-debug {ref? : marketplace order number or Shopify order number} {--temu : also ask Temu (saves what it returns)} {--missing : build the whole list now and explain every order that still has no address}';

    protected $description = 'Show the order claim, the Shopify copy, Veeqo and Temu answers for one order number, or (--missing) why orders have no address';

    public function handle(): int
    {
        if ($this->option('missing')) {
            return $this->missing();
        }
        $ref = trim((string) $this->argument('ref'));
        if ($ref === '') {
            $this->error('Give an order number, or use --missing.');

            return self::FAILURE;
        }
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

    /** Builds the order list exactly like the page (no cache) and explains each order that still has no address. */
    private function missing(): int
    {
        @set_time_limit(0);
        $this->info('Building the order list (this asks Shopify, the marketplaces and Veeqo; it can take a minute) ...');
        $ctl = app(\App\Http\Controllers\Channels\LabelStudioController::class);
        $m = new \ReflectionMethod($ctl, 'marketplaceSourceRows');
        $m->setAccessible(true);
        $res = $m->invoke($ctl);
        $rows = $res['rows'];
        $this->line('Note shown on the page: '.($res['error'] ?? 'none'));

        $bySource = [];
        $miss = [];
        foreach ($rows as $r) {
            if (! empty($r['no_address'])) {
                $miss[] = $r;
            } else {
                $s = (string) ($r['address_source'] ?? 'own');
                $bySource[$s] = ($bySource[$s] ?? 0) + 1;
            }
        }
        $this->line(count($rows).' orders, '.count($miss).' without an address. Addresses found by source: '.json_encode($bySource));
        $this->newLine();

        foreach ($miss as $r) {
            $key = strtolower(trim((string) ($r['claim_channel'] ?? '')));
            $key = trim(preg_replace('/[\s_-]*(order[\s_-]*)?push([\s_-]*service)?$/', '', $key) ?? $key, ' _-');
            $type = (string) ($r['channel_type'] ?? '');
            $slug = $type === 'shopify' ? $key : $type;
            $ref = trim((string) (($r['claim_ref'] ?? '') ?: ($r['number'] ?? '')));
            $this->line(sprintf('%s | type=%s claim=%s/%s | name="%s" | street="%s" zip="%s"', $r['number'], $type, (string) ($r['claim_channel'] ?? ''), (string) ($r['claim_ref'] ?? ''), $r['name'] ?? '', $r['street1'] ?? '', $r['zip'] ?? ''));
            $this->line('      -> '.$this->whyMissing($slug, $ref, (string) ($r['number'] ?? '')));
            $this->line('      veeqo: '.$this->veeqoAnswer([(string) ($r['claim_ref'] ?? ''), (string) ($r['number'] ?? ''), (string) ($r['shopify_copy_name'] ?? '')]));
        }

        return self::SUCCESS;
    }

    /** What Veeqo itself says about an order: every number the row is known by is searched and the first hits are described. */
    private function veeqoAnswer(array $cands): string
    {
        $key = trim((string) config('services.veeqo.api_key', ''));
        if ($key === '') {
            return 'Veeqo is not configured';
        }
        $out = [];
        $seen = [];
        foreach ($cands as $c) {
            $c = ltrim(trim($c), '#');
            if (strlen($c) < 6 || isset($seen[strtolower($c)])) {
                continue;
            }
            $seen[strtolower($c)] = true;
            for ($try = 0; $try < 3; $try++) {
                $res = Http::withoutVerifying()->timeout(30)->acceptJson()->withHeaders(['x-api-key' => $key])
                    ->get(rtrim((string) config('services.veeqo.api_base', 'https://api.veeqo.com'), '/').'/orders', ['query' => '"'.$c.'"', 'page_size' => 5]);
                usleep(700000);
                if ($res->status() !== 429) {
                    break;
                }
                sleep(2);
            }
            $list = $res->successful() && is_array($res->json()) ? $res->json() : [];
            $desc = [];
            foreach (array_slice($list, 0, 2) as $o) {
                $to = (array) ($o['deliver_to'] ?? []);
                $desc[] = '#'.($o['number'] ?? '').' status='.($o['status'] ?? '').' channel='.($o['channel']['name'] ?? '').' remote='.json_encode($o['remote_id'] ?? null).' to="'.trim(($to['first_name'] ?? '').' '.($to['last_name'] ?? '')).' / '.($to['address1'] ?? '').' / '.($to['zip'] ?? '').'"';
            }
            $out[] = '"'.$c.'" HTTP '.$res->status().' '.count($list).' order(s)'.($desc === [] ? '' : ' '.implode(' ; ', $desc));
        }

        return $out === [] ? 'no number to search' : implode(' || ', $out);
    }

    private function whyMissing(string $slug, string $ref, string $number): string
    {
        try {
            $digits = preg_replace('/\D/', '', $ref) ?? '';
            if ($slug === '') {
                return 'Shopify order with no marketplace claim: nothing tells which marketplace it came from, so only Shopify/Veeqo can supply the address.';
            }
            if (str_starts_with($slug, 'fluf')) {
                $id = preg_match('/(\d+)$/', $ref, $m) === 1 ? $m[1] : $ref;
                $o = Schema::hasTable('fluf_orders') ? \App\Models\FlufOrder::query()->where('order_id', $id)->first() : null;
                if ($o === null) {
                    return 'not in fluf_orders (looked for '.$id.')';
                }
                $raw = is_array($o->raw) ? $o->raw : [];

                return 'Fluf order data has these fields: '.implode(', ', array_keys($raw)).' (no buyer/address field unless listed)';
            }
            if ($slug === 'amazon') {
                $o = \App\Models\AmazonOrder::query()->where('amazon_order_id', $ref)->first();

                return $o === null ? 'not in amazon_orders (the Amazon sync does not have this order)' : 'in amazon_orders, but Amazon returned no ship-to (restricted data token / buyer data permission?)';
            }
            if ($slug === 'newegg') {
                $n = Schema::hasTable('newegg_order_metrics') ? DB::table('newegg_order_metrics')->where('order_id', $digits)->count() : -1;
                if ($n < 1) {
                    return 'not in newegg_order_metrics (the Newegg sync does not have order '.$digits.')';
                }
                $svc = app(\App\Services\MarketplaceManager\NeweggOrderDetailService::class);
                $resp = $svc->fetchAndPersistOrderDetail($digits);
                $line = \App\Models\NeweggOrderMetric::query()->where('order_id', $digits)->orderBy('id')->first();
                $ra = $line !== null ? (array) ($svc->resolveOrderRoot($line)['receipt_address'] ?? []) : [];

                return 'in newegg_order_metrics (status '.json_encode(DB::table('newegg_order_metrics')->where('order_id', $digits)->value('status')).'); asked Newegg now: '.json_encode(array_intersect_key($resp, ['success' => 1, 'message' => 1])).' ; ship-to now saved: '.mb_substr(json_encode(array_filter($ra, static fn ($v) => is_scalar($v) && trim((string) $v) !== '')), 0, 300);
            }
            if (str_starts_with($slug, 'temu')) {
                $sn = strtoupper($ref);
                $services = ['temu' => \App\Services\MarketplaceManager\TemuOrderDetailService::class, 'temu2' => \App\Services\MarketplaceManager\Temu2OrderDetailService::class, 'temu3' => \App\Services\MarketplaceManager\Temu3OrderDetailService::class];
                foreach ([\App\Models\TemuOrder::class => 'temu', \App\Models\Temu2Order::class => 'temu2', \App\Models\Temu3ApiOrder::class => 'temu3'] as $model => $acc) {
                    if ($model::query()->where('parent_order_sn', $sn)->exists()) {
                        $resp = app($services[$acc])->fetchAndPersistOrderDetail($sn);
                        $st = $model::query()->where('parent_order_sn', $sn)->get(['parent_order_status_text', 'order_status_text'])->map(fn ($l) => ($l->parent_order_status_text ?? '').'/'.($l->order_status_text ?? ''))->unique()->implode(', ');

                        return 'in '.$acc.' orders (status in our table: '.$st.'); asked Temu now: '.mb_substr(json_encode($resp), 0, 400);
                    }
                }

                return 'not in any Temu order table ('.$sn.')';
            }
            if (str_starts_with($slug, 'tiktok')) {
                $model = $slug === 'tiktok2' ? \App\Models\Tiktok2Order::class : \App\Models\TiktokOrder::class;
                $o = $model::query()->where('order_id', $digits)->first();
                if ($o === null) {
                    return 'not in the '.$slug.' orders table';
                }
                $svc = $slug === 'tiktok2' ? \App\Services\TikTok2ShopService::class : \App\Services\TikTokShopService::class;
                $resp = app($svc)->getOrderDetails([$digits]);
                $ord = null;
                foreach ((array) ($resp['orders'] ?? $resp['data']['orders'] ?? []) as $cand) {
                    if (is_array($cand)) {
                        $ord = $cand;
                        break;
                    }
                }
                $addr = (array) ($ord['recipient_address'] ?? []);
                $flags = array_intersect_key((array) $ord, array_flip(['status', 'delivery_option_name', 'delivery_option_id', 'shipping_provider', 'shipping_type', 'fulfillment_type', 'is_on_hold_order', 'collection_due_time', 'warehouse_id']));

                return 'in '.$slug.' orders; asked TikTok now: '.($resp === null ? 'no answer (token / shop cipher?)' : ('order found='.json_encode($ord !== null).' flags='.mb_substr(json_encode($flags), 0, 300).' recipient_address non-empty fields='.mb_substr(json_encode(array_filter($addr, static fn ($v) => is_scalar($v) && trim((string) $v) !== '')), 0, 400).' all keys='.implode(',', array_keys($addr))));
            }
            if ($slug === 'shein') {
                $n = Schema::hasTable('shein_order_metrics') ? DB::table('shein_order_metrics')->where('order_id', $ref)->count() : -1;
                if ($n < 1) {
                    return $n < 0 ? 'shein_order_metrics is missing' : 'not in shein_order_metrics (the Shein sync does not have '.$ref.')';
                }
                $svc = app(\App\Services\MarketplaceManager\SheinOrderDetailService::class);
                $resp = $svc->fetchAndPersistOrderDetail($ref);
                $line = \App\Models\SheinOrderMetric::query()->where('order_id', $ref)->orderBy('id')->first();
                $ra = $line !== null ? (array) ($svc->resolveOrderRoot($line)['receipt_address'] ?? []) : [];

                return 'in shein_order_metrics; asked Shein now: '.json_encode(array_intersect_key($resp, ['success' => 1, 'message' => 1])).' ; ship-to now saved: '.mb_substr(json_encode(array_filter($ra, static fn ($v) => is_scalar($v) && trim((string) $v) !== '')), 0, 300);
            }
            if (preg_match('/^ebay[123]$/', $slug) === 1) {
                $t = $slug.'_order_metrics';
                $n = Schema::hasTable($t) ? DB::table($t)->where('order_id', $ref)->orWhere('order_number', $ref)->count() : -1;
                if ($n < 1) {
                    return $n < 0 ? $t.' table is missing' : 'not in '.$t;
                }
                $oid = (string) (DB::table($t)->where('order_id', $ref)->orWhere('order_number', $ref)->value('order_id') ?: $ref);
                $svc = match ($slug) {
                    'ebay1' => \App\Services\MarketplaceManager\Ebay1OrderDetailService::class,
                    'ebay2' => \App\Services\MarketplaceManager\Ebay2OrderDetailService::class,
                    default => \App\Services\MarketplaceManager\Ebay3OrderDetailService::class,
                };
                $resp = app($svc)->fetchAndPersistOrderDetail($oid);
                $p = json_decode((string) DB::table($t)->where('order_id', $oid)->value('raw_payload'), true);
                $p = is_array($p) ? $p : [];

                return 'in '.$t.'; asked eBay now: '.mb_substr(json_encode($resp), 0, 200).' ; order status='.($p['orderFulfillmentStatus'] ?? '?').'/'.($p['orderPaymentStatus'] ?? '?').' cancel='.json_encode($p['cancelStatus']['cancelState'] ?? null).' ; shipTo now saved: '.mb_substr(json_encode($p['fulfillmentStartInstructions'][0]['shippingStep']['shipTo'] ?? null), 0, 300);
            }
            $tables = ['wayfair' => ['wayfair_daily_data', 'po_number'], 'bestbuy' => ['mirakl_daily_data', 'order_id'], 'macy' => ['mirakl_daily_data', 'order_id'], 'doba' => ['doba_daily_data', 'order_no']];
            if (isset($tables[$slug])) {
                [$t, $c] = $tables[$slug];
                $n = Schema::hasTable($t) ? DB::table($t)->where($c, $ref)->count() : -1;

                return $n < 0 ? $t.' table is missing' : ($n === 0 ? 'not in '.$t.' (column '.$c.')' : 'in '.$t.' but the street/zip columns are empty');
            }

            return 'no direct address source is built for "'.$slug.'"; Shopify copy and Veeqo had nothing.';
        } catch (\Throwable $e) {
            return 'check failed: '.$e->getMessage();
        }
    }
}
