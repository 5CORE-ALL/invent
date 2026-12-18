<?php

namespace App\Services\Veeqo;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Saves each shipment's customer zone (1-9, 0 = unknown) on veeqo_billing_shipments.customer_zone,
 * so the Zone filter is a plain indexed query instead of a postal-code lookup on every request.
 */
class VeeqoBillingZoneFill
{
    private const TABLE = 'veeqo_billing_shipments';

    /** Add the customer_zone column on first use (also in a migration). */
    public static function ensureColumn(): bool
    {
        static $ok = null;
        if ($ok !== null) {
            return $ok;
        }
        try {
            if (! Schema::hasTable(self::TABLE)) {
                return $ok = false;
            }
            if (! Schema::hasColumn(self::TABLE, 'customer_zone')) {
                Schema::table(self::TABLE, function ($table) {
                    $table->unsignedTinyInteger('customer_zone')->nullable()->index();
                });
            }

            return $ok = true;
        } catch (\Throwable $e) {
            report($e);

            return $ok = false;
        }
    }

    /**
     * Work out and save the zone for rows that do not have one yet.
     * Progress is saved chunk by chunk, so an interrupted run carries on where it stopped.
     */
    public function fill(Builder $base): void
    {
        if (! self::ensureColumn()) {
            return;
        }
        $missing = fn () => (clone $base)->whereNull('customer_zone');
        if ($missing()->exists()) {
            $lock = null;
            $got = false;
            try {
                $lock = Cache::lock('veeqo_billing_zone_fill', 600);
                $lock->block(300); // another run is already filling: wait, then only the rest is left
                $got = true;
            } catch (\Throwable $e) {
                // no lock support / timed out: carry on without it
            }
            try {
                @set_time_limit(600);
                $this->fillRows($missing());
            } finally {
                if ($got && $lock) {
                    $lock->release();
                }
            }
        }

        // Recent rows with no zone yet may get their postal code from the marketplace tables a little later.
        if (Cache::add('veeqo_billing_zone_recheck', 1, 600)) {
            $this->fillRows(
                (clone $base)->where('customer_zone', 0)->where('shipment_created_at', '>=', now()->subDays(3))
            );
        }
    }

    /** Columns that hold the saved Ship 2B Recd / weight / qty, so those columns can be sorted. */
    public static function ensureCalcColumns(): bool
    {
        static $ok = null;
        if ($ok !== null) {
            return $ok;
        }
        try {
            if (! Schema::hasTable(self::TABLE)) {
                return $ok = false;
            }
            Schema::table(self::TABLE, function ($table) {
                if (! Schema::hasColumn(self::TABLE, 'calc_ship_recd')) {
                    $table->decimal('calc_ship_recd', 10, 2)->nullable();
                }
                if (! Schema::hasColumn(self::TABLE, 'calc_total_weight')) {
                    $table->decimal('calc_total_weight', 10, 2)->nullable();
                }
                if (! Schema::hasColumn(self::TABLE, 'calc_qty')) {
                    $table->unsignedInteger('calc_qty')->nullable();
                }
                if (! Schema::hasColumn(self::TABLE, 'calc_at')) {
                    $table->timestamp('calc_at')->nullable()->index();
                }
            });

            return $ok = true;
        } catch (\Throwable $e) {
            report($e);

            return $ok = false;
        }
    }

    /**
     * Work out and save Ship 2B Recd, Total Weight and Qty for rows that do not have them yet.
     * Diff is Ship 2B Recd minus Ship spent, so it is worked out in SQL from these.
     */
    public function fillCalc(Builder $base): void
    {
        if (! self::ensureCalcColumns()) {
            return;
        }
        $missing = fn () => (clone $base)->whereNull('calc_at');
        if ($missing()->exists()) {
            $lock = null;
            $got = false;
            try {
                $lock = Cache::lock('veeqo_billing_calc_fill', 900);
                $lock->block(300);
                $got = true;
            } catch (\Throwable $e) {
                // no lock support / timed out: carry on without it
            }
            try {
                @set_time_limit(900);
                $this->fillCalcRows($missing());
            } finally {
                if ($got && $lock) {
                    $lock->release();
                }
            }
        }

        // Recent shipments: SKUs / order lines can arrive after the label, so look again for a few days.
        if (Cache::add('veeqo_billing_calc_recheck', 1, 600)) {
            $this->fillCalcRows((clone $base)->where('shipment_created_at', '>=', now()->subDays(3)));
        }
    }

    private function fillCalcRows(Builder $rows): void
    {
        $columns = ['id', 'order_number', 'skus', 'total_cost'];
        if (Schema::hasColumn(self::TABLE, 'order_lines')) {
            $columns[] = 'order_lines';
        }
        $weights = app(VeeqoBillingOrderWeight::class);
        $rows->reorder()
            ->select($columns)
            ->toBase()
            ->orderBy('id')
            ->chunkById(1000, function ($chunk) use ($weights) {
                $batch = [];
                foreach ($chunk as $row) {
                    $batch[] = [
                        'id' => $row->id,
                        'order_number' => $row->order_number,
                        'skus' => $row->skus,
                        'order_lines' => $row->order_lines ?? null,
                        'total_cost' => $row->total_cost,
                    ];
                }
                // Same as the table: rows with no SKU take it from the marketplace order.
                $noSku = [];
                foreach ($batch as $r) {
                    if (trim((string) ($r['skus'] ?? '')) === '' && ! empty($r['order_number'])) {
                        $noSku[] = $r['order_number'];
                    }
                }
                if ($noSku !== []) {
                    $found = app(OrderSkuLookup::class)->forOrders(array_values(array_unique($noSku)));
                    foreach ($batch as $i => $r) {
                        if (trim((string) ($r['skus'] ?? '')) === '' && isset($found[$r['order_number'] ?? ''])) {
                            $batch[$i]['skus'] = $found[$r['order_number']];
                        }
                    }
                }
                $now = now();
                DB::transaction(function () use ($weights, $batch, $now) {
                    foreach ($weights->apply($batch) as $r) {
                        $qty = $r['qty'] ?? null;
                        if ($qty !== null && ! is_int($qty)) {
                            $qty = array_sum(array_map('intval', preg_split('/\s*,\s*/', (string) $qty)));
                        }
                        DB::table(self::TABLE)->where('id', $r['id'])->update([
                            'calc_ship_recd' => $r['ship_recd'] ?? null,
                            'calc_total_weight' => $r['total_weight'] ?? null,
                            'calc_qty' => $qty,
                            'calc_at' => $now,
                        ]);
                    }
                });
            }, 'id');
    }

    private function fillRows(Builder $rows): void
    {
        $columns = ['id', 'order_number'];
        if (Schema::hasColumn(self::TABLE, 'customer_zip')) {
            $columns[] = 'customer_zip';
        }
        $zoneService = app(VeeqoBillingCustomerZone::class);
        $rows->reorder()
            ->select($columns)
            ->toBase()
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use ($zoneService) {
                $batch = [];
                foreach ($chunk as $row) {
                    $batch[] = [
                        'id' => $row->id,
                        'order_number' => $row->order_number,
                        'customer_zip' => $row->customer_zip ?? null,
                    ];
                }
                $byZone = [];
                foreach ($zoneService->apply($batch) as $row) {
                    $zone = $row['zone'] ?? null;
                    // The zone can come back as 5, "5" or "Zone 5".
                    $code = ($zone !== null && preg_match('/(\d+)/', (string) $zone, $m)) ? (int) $m[1] : 0;
                    $byZone[$code][] = (int) $row['id'];
                }
                foreach ($byZone as $code => $ids) {
                    DB::table(self::TABLE)->whereIn('id', $ids)->update(['customer_zone' => $code]);
                }
            }, 'id');
    }
}
