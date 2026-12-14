<?php

namespace App\Console\Commands;

use App\Services\Veeqo\OrderSkuLookup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class VeeqoChargebackSkuGapsCommand extends Command
{
    protected $signature = 'veeqo:chargeback-sku-gaps {--sample=8 : Order numbers to show per source}';

    protected $description = 'Per chargeback source: how many orders still have no SKU (after every local table and the tracking number), with samples';

    public function handle(OrderSkuLookup $lookup): int
    {
        $sample = max(1, (int) $this->option('sample'));
        $rows = DB::table('veeqo_chargebacks')
            ->where(fn ($q) => $q->whereNull('source')->orWhere('source', '!=', 'amazon_api'))
            ->get(['source', 'order_number', 'item_types']);

        $orders = $rows->pluck('order_number')->filter()->unique()->values()->all();
        $bySku = [];
        foreach (array_chunk($orders, 2000) as $chunk) {
            $bySku += $lookup->forOrders($chunk);
        }
        $trackings = $rows->filter(fn ($r) => in_array($r->source, ['ups_csv', 'shippo_csv'], true) && $r->item_types)->pluck('item_types')->unique()->values()->all();
        $byTracking = [];
        foreach (array_chunk($trackings, 2000) as $chunk) {
            $byTracking += $lookup->forTrackings($chunk);
        }

        $table = [];
        foreach ($rows->groupBy(fn ($r) => (string) ($r->source ?? '')) as $source => $group) {
            $keys = $group->map(fn ($r) => $r->order_number ?: ('track:'.$r->item_types))->filter(fn ($k) => $k !== 'track:')->unique();
            $missing = $keys->filter(function ($k) use ($bySku, $byTracking) {
                if (str_starts_with($k, 'track:')) {
                    return ! isset($byTracking[substr($k, 6)]);
                }

                return ! isset($bySku[$k]);
            })->values();
            $table[] = [$source ?: '(none)', $keys->count(), $keys->count() - $missing->count(), $missing->count(), $missing->take($sample)->implode(', ')];
        }
        $this->table(['source', 'orders', 'with SKU', 'no SKU', 'sample of orders without SKU'], $table);

        return self::SUCCESS;
    }
}
