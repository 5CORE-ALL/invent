<?php

namespace App\Console\Commands;

use App\Models\CjOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only: shows what our Shopify copy (shopify_raw_orders) says about the orders saved from CJ, grouped by
 * the Shopify source and tags, so it is clear which ones really come from the CJdropshipping channel.
 */
class CjDropshippingOrderSources extends Command
{
    protected $signature = 'cjdropshipping:order-sources {--limit=40 : Rows to print}';

    protected $description = 'Group the saved CJ orders by Shopify source_name / tags (to tell CJdropshipping orders from other marketplaces).';

    public function handle(): int
    {
        if (! Schema::hasTable('cj_orders') || ! Schema::hasTable('shopify_raw_orders')) {
            $this->error('cj_orders or shopify_raw_orders table is missing.');

            return self::FAILURE;
        }

        $total = CjOrder::query()->count();
        $this->info("Saved CJ orders: {$total}");

        $rows = DB::table('cj_orders as c')
            ->leftJoin('shopify_raw_orders as s', 's.order_number', '=', 'c.order_num')
            ->selectRaw("COALESCE(s.source_name, '(no Shopify order found)') as source_name, COALESCE(SUBSTRING(s.tags, 1, 90), '') as tags, COUNT(DISTINCT c.id) as orders, MIN(c.order_num) as example")
            ->groupBy('source_name', 'tags')
            ->orderByDesc('orders')
            ->limit(max(5, (int) $this->option('limit')))
            ->get();

        $this->table(
            ['Shopify source_name', 'Shopify tags', 'CJ orders', 'Example order'],
            $rows->map(fn ($r) => [$r->source_name, $r->tags, $r->orders, $r->example])->all()
        );

        $prefix = DB::table('cj_orders')
            ->selectRaw("CASE WHEN order_num LIKE '#TT2-%' THEN '#TT2-' WHEN order_num LIKE '#TT-%' THEN '#TT-' WHEN order_num REGEXP '^#[0-9]+$' THEN '#number' ELSE 'other' END as kind, COUNT(*) as orders")
            ->groupBy('kind')->get();
        $this->table(['Order name pattern', 'CJ orders'], $prefix->map(fn ($r) => [$r->kind, $r->orders])->all());

        return self::SUCCESS;
    }
}
