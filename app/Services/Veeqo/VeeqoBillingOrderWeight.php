<?php

namespace App\Services\Veeqo;

use App\Models\ProductMaster;
use App\Services\ShippingSlabRateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SKU, quantity, actual/declared weight, and Shipping Master ship rate for Veeqo billing rows.
 *
 * Total weight is Qty × ACT wt (summed across the order's lines). Ship Recd is the
 * Shipping Master ship rate for that total weight.
 */
class VeeqoBillingOrderWeight
{
    private const KG_TO_LB = 2.2046226218;

    public function __construct(private ?ShippingSlabRateService $slabs = null) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function apply(array $rows): array
    {
        $rows = array_values($rows);
        $orders = [];
        $fallback = [];
        $stored = [];
        foreach ($rows as $i => $row) {
            $own = $this->collapse($this->storedLines($row['order_lines'] ?? null));
            if ($own !== []) {
                $stored[$i] = $own;

                continue;
            }
            $order = trim((string) ($row['order_number'] ?? ''));
            if ($order === '') {
                continue;
            }
            $orders[$order] = $order;
            if (trim((string) ($fallback[$order] ?? '')) === '') {
                $fallback[$order] = (string) ($row['skus'] ?? '');
            }
        }

        $linesByOrder = $this->linesFor(array_values($orders), $fallback);
        $skuList = [];
        foreach ([$stored, $linesByOrder] as $groups) {
            foreach ($groups as $lines) {
                foreach ($lines as $line) {
                    $skuList[$line['sku']] = $line['sku'];
                }
            }
        }
        $weights = $this->weightsFor(array_values($skuList));
        $rates = $this->slabs()->getAllSlabCarrierRates('ship');

        foreach ($rows as $i => $row) {
            $order = trim((string) ($row['order_number'] ?? ''));
            $lines = $stored[$i] ?? ($linesByOrder[$order] ?? []);
            $metrics = $this->measure($lines, $weights, $rates);
            $rows[$i] = array_merge($row, $metrics);
            $spent = is_numeric($row['total_cost'] ?? null) ? (float) $row['total_cost'] : null;
            $rec = $metrics['ship_recd'];
            // Expedited orders: the buyer's shipping payment also counts as received (T RECD = Buyer paid + Ship 2B Recd).
            if ($rec !== null && self::isExpedited($row['delivery_method'] ?? null) && is_numeric($row['order_delivery_cost'] ?? null)) {
                $rec = round($rec + (float) $row['order_delivery_cost'], 2);
            }
            $rows[$i]['ship_diff'] = ($rec === null || $spent === null) ? null : round($rec - $spent, 2);
            $rows[$i]['ship_short'] = self::shipShort($rec, $spent);
        }

        return $rows;
    }

    /**
     * @param  list<array{sku: string, qty: int}>  $lines
     * @param  array<string, array{act: ?float, decl: ?float}>  $weights  keyed by skuKey()
     * @param  array<string, array<string, mixed>>  $slabRates
     * @return array{sku: ?string, qty: int|string|null, act_wt: float|string|null, decl_wt: float|string|null, total_weight: ?float, ship_recd: ?float, ship_recd_tip: ?string}
     */
    public function measure(array $lines, array $weights, array $slabRates): array
    {
        $empty = [
            'sku' => null,
            'qty' => null,
            'act_wt' => null,
            'decl_wt' => null,
            'total_weight' => null,
            'ship_recd' => null,
            'ship_recd_tip' => null,
        ];
        $lines = $this->collapse($lines);
        if ($lines === []) {
            return $empty;
        }

        $skus = [];
        $qtys = [];
        $acts = [];
        $decls = [];
        $shipLines = [];
        $extra = 0.0;
        $sum = 0.0;
        $hasAct = false;
        foreach ($lines as $line) {
            $sku = trim((string) ($line['sku'] ?? ''));
            $qty = (int) ($line['qty'] ?? 0);
            if ($sku === '' || $qty < 1) {
                continue;
            }
            $w = $weights[$this->skuKey($sku)] ?? ['act' => null, 'decl' => null];
            $act = isset($w['act']) && is_numeric($w['act']) ? (float) $w['act'] : null;
            $decl = isset($w['decl']) && is_numeric($w['decl']) ? (float) $w['decl'] : null;
            $shipLines[] = [
                'qty' => $qty,
                'ship' => isset($w['ship']) && is_numeric($w['ship']) && (float) $w['ship'] > 0 ? (float) $w['ship'] : null,
            ];
            // o-size + PR charges are added on top of the slab rate in Product Master "Ship".
            $extra += $qty * (isset($w['sur']) && is_numeric($w['sur']) ? (float) $w['sur'] : 0.0);
            $skus[] = $sku;
            $qtys[] = $qty;
            $acts[] = $act;
            $decls[] = $decl;
            if ($act !== null && $act > 0) {
                $hasAct = true;
                $sum += $qty * $act;
            }
        }
        if ($skus === []) {
            return $empty;
        }

        $total = $hasAct ? round($sum, 2) : null;
        $ship = null;
        $tip = null;
        if ($total !== null && $total > 0) {
            $key = $this->slabs()->slabKeyForActWeight($total);
            $info = $slabRates[$key] ?? null;
            $rate = is_array($info) ? ($info['rate'] ?? null) : null;
            if (is_numeric($rate)) {
                $ship = round((float) $rate, 2);
            }
            $label = is_array($info) ? (string) ($info['slab_label'] ?? $key) : $key;
            $tip = 'Shipping Master '.$label.' rate for '.$this->fmtWt($total).' lb total weight';
            if ($ship !== null && $extra > 0) {
                $tip .= ' + o-size / PR charges $'.number_format($extra, 2);
                $ship = round($ship + $extra, 2);
            }
        }
        // One unit of one SKU: use the SKU's own Product Master Ship (slab + o-size + PR), exactly as Shipping Master shows it.
        if (count($shipLines) === 1 && $shipLines[0]['qty'] === 1 && $shipLines[0]['ship'] !== null) {
            $ship = round($shipLines[0]['ship'], 2);
            $tip = 'Shipping Master Ship for '.$skus[0].' (slab rate + o-size + PR charges)';
        }

        return [
            'sku' => implode(', ', $skus),
            'qty' => count($qtys) === 1 ? $qtys[0] : implode(', ', $qtys),
            'act_wt' => $this->listOrOne($acts, true),
            'decl_wt' => $this->listOrOne($decls, true),
            'total_weight' => $total,
            'ship_recd' => $ship,
            'ship_recd_tip' => $tip,
        ];
    }

    public static function isExpedited(mixed $deliveryMethod): bool
    {
        return strcasecmp(trim((string) $deliveryMethod), 'Expedited') === 0;
    }

    public static function shipShort(?float $received, ?float $spent): bool
    {
        return $received !== null && $spent !== null && $received < $spent;
    }

    /**
     * @param  list<string>  $orderNumbers
     * @param  array<string, string>  $fallbackSkus  order number => comma-separated SKUs
     * @return array<string, list<array{sku: string, qty: int}>>
     */
    public function linesFor(array $orderNumbers, array $fallbackSkus = []): array
    {
        $orders = array_values(array_unique(array_filter(array_map(fn ($o) => trim((string) $o), $orderNumbers))));
        $found = [];
        if ($orders === []) {
            return [];
        }

        $alias = [];
        foreach ($orders as $order) {
            foreach ($this->variants($order) as $variant) {
                $alias[$variant][] = $order;
            }
            if (preg_match('/^\d{3}-\d{7}-\d{7}$/', $order)) {
                $alias['Amz'.$order][] = $order;
            }
        }

        $this->absorb($found, $alias, $this->amazon(array_keys($alias)));
        $this->absorb($found, $alias, $this->qtyPairs('shopify_raw_orders', 'order_number', 'sku', 'quantity', array_keys($alias)));
        foreach (['ebay1_order_metrics', 'ebay2_order_metrics', 'ebay3_order_metrics'] as $table) {
            $this->absorb($found, $alias, $this->qtyPairs($table, 'order_number', 'sku', 'quantity', array_keys($alias)));
        }
        $this->absorb($found, $alias, $this->tiktok('tiktok_orders', '#TT-', $orders));
        $this->absorb($found, $alias, $this->tiktok('tiktok2_orders', '#TT2-', $orders));

        foreach ($orders as $order) {
            if (isset($found[$order])) {
                continue;
            }
            $lines = $this->fallbackLines($fallbackSkus[$order] ?? '');
            if ($lines !== []) {
                $found[$order] = $lines;
            }
        }

        return $found;
    }

    public function skuKey(string $sku): string
    {
        return strtoupper(str_replace(' ', '', str_replace("\xC2\xA0", ' ', trim($sku))));
    }

    /**
     * @param  array<string, list<array{sku: string, qty: int}>>  $found
     * @param  array<string, list<string>>  $alias
     * @param  list<array{0: string, 1: string, 2: int}>  $hits
     */
    private function absorb(array &$found, array $alias, array $hits): void
    {
        $grouped = [];
        foreach ($hits as [$key, $sku, $qty]) {
            $sku = trim((string) $sku);
            $qty = (int) $qty;
            if ($sku === '') {
                continue;
            }
            if ($qty < 1) {
                $qty = 1;
            }
            foreach ($alias[(string) $key] ?? [] as $order) {
                if (isset($found[$order])) {
                    continue;
                }
                $grouped[$order][$sku] = ($grouped[$order][$sku] ?? 0) + $qty;
            }
        }
        foreach ($grouped as $order => $skus) {
            if (isset($found[$order]) || $skus === []) {
                continue;
            }
            $lines = [];
            foreach ($skus as $sku => $qty) {
                $lines[] = ['sku' => $sku, 'qty' => $qty];
            }
            $found[$order] = $lines;
        }
    }

    /**
     * @return list<string>
     */
    private function variants(string $order): array
    {
        $variants = [$order];
        if (preg_match('/^\d+$/', $order)) {
            $variants[] = '#'.$order;
        } elseif (preg_match('/^#\d+$/', $order)) {
            $variants[] = substr($order, 1);
        }

        return $variants;
    }

    /**
     * @return list<array{sku: string, qty: int}>
     */
    private function storedLines(mixed $value): array
    {
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($value)) {
            return [];
        }
        $lines = [];
        foreach ($value as $line) {
            if (! is_array($line)) {
                continue;
            }
            $sku = trim((string) ($line['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $qty = (int) ($line['qty'] ?? $line['quantity'] ?? 0);
            $lines[] = ['sku' => $sku, 'qty' => $qty < 1 ? 1 : $qty];
        }

        return $lines;
    }

    /**
     * @param  list<array{sku?: string, qty?: int}>  $lines
     * @return list<array{sku: string, qty: int}>
     */
    private function collapse(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            $sku = trim((string) ($line['sku'] ?? ''));
            $qty = (int) ($line['qty'] ?? 0);
            if ($sku === '' || $qty < 1) {
                continue;
            }
            if (! isset($out[$sku])) {
                $out[$sku] = ['sku' => $sku, 'qty' => 0];
            }
            $out[$sku]['qty'] += $qty;
        }

        return array_values($out);
    }

    /**
     * @return list<array{sku: string, qty: int}>
     */
    private function fallbackLines(string $skus): array
    {
        $lines = [];
        foreach (preg_split('/\s*,\s*/', $skus) ?: [] as $sku) {
            $sku = trim((string) $sku);
            if ($sku !== '') {
                $lines[] = ['sku' => $sku, 'qty' => 1];
            }
        }

        return $lines;
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{0: string, 1: string, 2: int}>
     */
    private function amazon(array $keys): array
    {
        $keys = array_values(array_filter($keys, fn ($o) => (bool) preg_match('/^\d{3}-\d{7}-\d{7}$/', (string) $o)));
        if ($keys === [] || ! $this->has('amazon_order_items', ['amazon_order_id', 'sku', 'quantity']) || ! $this->has('amazon_orders', ['id', 'amazon_order_id'])) {
            return [];
        }

        $hits = [];
        foreach (array_chunk($keys, 500) as $chunk) {
            try {
                $rows = DB::table('amazon_order_items as i')
                    ->join('amazon_orders as o', 'o.id', '=', 'i.amazon_order_id')
                    ->whereIn('o.amazon_order_id', $chunk)
                    ->whereNotNull('i.sku')->where('i.sku', '!=', '')
                    ->get(['o.amazon_order_id as order_number', 'i.sku', 'i.quantity']);
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            foreach ($rows as $row) {
                $hits[] = [(string) $row->order_number, (string) $row->sku, (int) $row->quantity];
            }
        }

        return $hits;
    }

    /**
     * @param  list<string>  $orders
     * @return list<array{0: string, 1: string, 2: int}>
     */
    private function tiktok(string $table, string $prefix, array $orders): array
    {
        $alias = [];
        foreach ($orders as $order) {
            if (str_starts_with($order, $prefix)) {
                $alias[substr($order, strlen($prefix))][] = $order;
            }
        }
        if ($alias === []) {
            return [];
        }

        $hits = $this->qtyPairs($table, 'order_id', 'seller_sku', 'quantity', array_keys($alias));
        $mapped = [];
        foreach ($hits as [$key, $sku, $qty]) {
            foreach ($alias[$key] ?? [] as $order) {
                $mapped[] = [$order, $sku, $qty];
            }
        }

        return $mapped;
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{0: string, 1: string, 2: int}>
     */
    private function qtyPairs(string $table, string $orderCol, string $skuCol, string $qtyCol, array $keys): array
    {
        if ($keys === [] || ! $this->has($table, [$orderCol, $skuCol, $qtyCol])) {
            return [];
        }

        $hits = [];
        foreach (array_chunk(array_values(array_unique(array_map('strval', $keys))), 500) as $chunk) {
            try {
                $rows = DB::table($table)
                    ->whereIn($orderCol, $chunk)
                    ->whereNotNull($skuCol)->where($skuCol, '!=', '')
                    ->get([$orderCol, $skuCol, $qtyCol]);
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            foreach ($rows as $row) {
                $hits[] = [(string) $row->{$orderCol}, (string) $row->{$skuCol}, (int) $row->{$qtyCol}];
            }
        }

        return $hits;
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, array{act: ?float, decl: ?float}>
     */
    private function weightsFor(array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map(fn ($s) => trim((string) $s), $skus))));
        if ($skus === [] || ! Schema::hasTable('product_master')) {
            return [];
        }

        $map = [];
        foreach (array_chunk($skus, 500) as $chunk) {
            try {
                $products = ProductMaster::query()->whereIn('sku', $chunk)->get(['sku', 'Values']);
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            foreach ($products as $product) {
                $values = is_array($product->Values) ? $product->Values : [];
                $act = $this->positive($values['wt_act'] ?? null);
                if ($act === null) {
                    $kg = $this->positive($values['wt_act_kg'] ?? null);
                    if ($kg !== null) {
                        $act = round($kg * self::KG_TO_LB, 4);
                    }
                }
                $map[$this->skuKey((string) $product->sku)] = [
                    'act' => $act,
                    'decl' => $this->numeric($values['wt_decl'] ?? null),
                    // Product Master "Ship" = slab rate + o-size charge + PR charge.
                    'ship' => $this->money($values['ship'] ?? null),
                    'sur' => ($this->money($values['o_size_charge'] ?? null) ?? 0.0) + ($this->money($values['pr_charge'] ?? null) ?? 0.0),
                ];
            }
        }

        return $map;
    }

    /**
     * @param  list<int|float|null>  $values
     */
    private function listOrOne(array $values, bool $asWeight): int|float|string|null
    {
        if ($values === []) {
            return null;
        }
        if (count($values) === 1) {
            $one = $values[0];
            if ($one === null) {
                return null;
            }

            return $asWeight ? round((float) $one, 2) : $one;
        }

        return implode(', ', array_map(function ($v) use ($asWeight) {
            if ($v === null || $v === '') {
                return '';
            }

            return $asWeight ? $this->fmtWt((float) $v) : (string) $v;
        }, $values));
    }

    private function fmtWt(float $n): string
    {
        $s = number_format($n, 2, '.', '');

        return rtrim(rtrim($s, '0'), '.') ?: '0';
    }

    /** A money value that may be stored as 8, "8.00" or "$8.00". */
    private function money(mixed $value): ?float
    {
        if (is_string($value)) {
            $value = trim(str_replace(['$', ' ', ','], '', $value));
        }

        return $this->numeric($value);
    }

    private function numeric(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }
        $n = (float) $value;

        return is_finite($n) ? $n : null;
    }

    private function positive(mixed $value): ?float
    {
        $n = $this->numeric($value);

        return ($n !== null && $n > 0) ? $n : null;
    }

    private function slabs(): ShippingSlabRateService
    {
        return $this->slabs ??= new ShippingSlabRateService;
    }

    /**
     * @param  list<string>  $columns
     */
    private function has(string $table, array $columns): bool
    {
        static $cache = [];
        $key = $table.':'.implode(',', $columns);
        if (! array_key_exists($key, $cache)) {
            try {
                $cache[$key] = Schema::hasTable($table) && Schema::hasColumns($table, $columns);
            } catch (\Throwable $e) {
                $cache[$key] = false;
            }
        }

        return $cache[$key];
    }
}
