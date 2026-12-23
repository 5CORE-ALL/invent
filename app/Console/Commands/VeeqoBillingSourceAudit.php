<?php

namespace App\Console\Commands;

use App\Services\Veeqo\LabelSourceSpendSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only: how complete each label source on /veeqo-billing is compared with Veeqo.
 */
class VeeqoBillingSourceAudit extends Command
{
    protected $signature = 'veeqo:source-audit {--days=60 : Only rows with a shipment date in the last N days (0 = all)}';

    protected $description = 'Compare Veeqo / Shopify / ShipStation / GOFO / 4Seller / GoShippo rows on the billing page (counts, dates, blank columns)';

    /** @var list<string> */
    private const CHECK = [
        'order_number', 'order_created_at', 'shipment_created_at', 'tracking_number', 'carrier_name', 'sub_carrier_id',
        'service_name', 'channel_name', 'skus', 'order_lines', 'customer_zip', 'shipment_weight',
        'label_cost', 'total_cost', 'order_total_price', 'order_delivery_cost', 'calc_ship_recd',
    ];

    public function handle(): int
    {
        $table = 'veeqo_billing_shipments';
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'label_source')) {
            $this->error('veeqo_billing_shipments / label_source is missing. Run php artisan migrate.');

            return self::FAILURE;
        }
        $days = (int) $this->option('days');
        $cols = array_values(array_filter(self::CHECK, fn ($c) => Schema::hasColumn($table, $c)));
        $missingCols = array_values(array_diff(self::CHECK, $cols));
        if ($missingCols !== []) {
            $this->line('Columns not in the table (skipped): '.implode(', ', $missingCols));
        }

        $sources = LabelSourceSpendSync::SOURCES;
        $rows = [];
        foreach ($sources as $source) {
            $q = DB::table($table);
            if ($source === 'Veeqo') {
                $q->where(function ($w) {
                    $w->whereNull('label_source')->orWhere('label_source', '')->orWhere('label_source', 'Veeqo');
                });
            } elseif ($source === 'GOFO') {
                $q->where(function ($w) {
                    $w->where('label_source', 'GOFO')->orWhere('carrier_name', 'GOFO')->orWhere('sub_carrier_id', 'GOFO');
                });
            } else {
                $q->where('label_source', $source);
            }
            if ($days > 0) {
                $q->where('shipment_created_at', '>=', now()->subDays($days)->format('Y-m-d 00:00:00'));
            }
            $select = ['COUNT(*) as n', 'MIN(shipment_created_at) as first_at', 'MAX(shipment_created_at) as last_at', 'COALESCE(SUM(total_cost),0) as spend'];
            foreach ($cols as $c) {
                $empty = in_array($c, ['order_lines'], true)
                    ? "SUM(CASE WHEN `{$c}` IS NULL OR `{$c}` = '' OR `{$c}` = '[]' THEN 1 ELSE 0 END)"
                    : "SUM(CASE WHEN `{$c}` IS NULL OR `{$c}` = '' THEN 1 ELSE 0 END)";
                $select[] = "{$empty} as `b_{$c}`";
            }
            $r = $q->selectRaw(implode(', ', $select))->first();
            $rows[$source] = $r;
        }

        $this->line('');
        $this->line('Window: '.($days > 0 ? 'last '.$days.' days' : 'all rows'));
        $this->table(
            ['Source', 'Rows', 'First label', 'Last label', 'Spend'],
            collect($rows)->map(fn ($r, $s) => [$s, (int) $r->n, (string) $r->first_at, (string) $r->last_at, number_format((float) $r->spend, 2)])->values()->all()
        );

        $this->line('Blank values per column (count of rows with nothing in it):');
        $header = array_merge(['Column'], $sources);
        $body = [];
        foreach ($cols as $c) {
            $line = [$c];
            foreach ($sources as $s) {
                $n = (int) ($rows[$s]->n ?? 0);
                $b = (int) ($rows[$s]->{'b_'.$c} ?? 0);
                $line[] = $n === 0 ? '-' : ($b === 0 ? 'ok' : $b.' ('.round($b * 100 / $n).'%)');
            }
            $body[] = $line;
        }
        $this->table($header, $body);

        // Sources that feed each other: a label with the same tracking number under two sources.
        $dup = DB::table($table)->whereNotNull('tracking_number')->where('tracking_number', '!=', '')
            ->select('tracking_number')->selectRaw('COUNT(DISTINCT COALESCE(NULLIF(label_source,\'\'),\'Veeqo\')) as s')
            ->groupBy('tracking_number')->havingRaw('s > 1')->limit(10)->get();
        $this->line('Tracking numbers counted under more than one source: '.($dup->isEmpty() ? 'none' : $dup->pluck('tracking_number')->implode(', ')));

        return self::SUCCESS;
    }
}
