<?php

namespace App\Services\Veeqo;

use App\Services\ShippingPinZoneService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customer postal code and shipping zone (1–9) for Veeqo billing rows.
 * Zone is the distance from warehouse pin 43311, same bands as Shipping Master pin lookup.
 */
class VeeqoBillingCustomerZone
{
    public function __construct(private ?ShippingPinZoneService $zones = null) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function apply(array $rows): array
    {
        $rows = array_values($rows);
        $byOrder = [];
        foreach ($rows as $row) {
            $order = trim((string) ($row['order_number'] ?? ''));
            $stored = trim((string) ($row['customer_zip'] ?? ''));
            if ($order === '' || $stored !== '' || isset($byOrder[$order])) {
                continue;
            }
            $byOrder[$order] = '';
        }

        $found = $this->pinsFor(array_keys($byOrder));
        $pins = [];
        foreach ($rows as $row) {
            $order = trim((string) ($row['order_number'] ?? ''));
            $pin = trim((string) ($row['customer_zip'] ?? ''));
            if ($pin === '' && $order !== '') {
                $pin = $found[$order] ?? '';
            }
            if ($pin !== '') {
                $pins[] = $pin;
            }
        }

        $zones = $pins === [] ? [] : $this->zones()->lookupMany($pins);

        foreach ($rows as $i => $row) {
            $order = trim((string) ($row['order_number'] ?? ''));
            $raw = trim((string) ($row['customer_zip'] ?? ''));
            if ($raw === '' && $order !== '') {
                $raw = $found[$order] ?? '';
            }
            $pin = $raw === '' ? '' : $this->zones()->normalizeZip($raw);
            $zone = $pin !== '' ? ($zones[$pin]['zone'] ?? null) : null;
            $rows[$i]['cust_pin'] = $pin !== '' ? $pin : null;
            $rows[$i]['zone'] = $zone;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $order
     */
    public static function zipFromOrder(array $order): ?string
    {
        $deliver = is_array($order['deliver_to'] ?? null) ? $order['deliver_to'] : [];
        $zip = trim((string) ($deliver['zip'] ?? $deliver['postcode'] ?? $deliver['postal_code'] ?? ''));

        return $zip !== '' ? mb_substr($zip, 0, 20) : null;
    }

    /**
     * @param  list<string>  $orderNumbers
     * @return array<string, string> order number => postal code
     */
    public function pinsFor(array $orderNumbers): array
    {
        $orders = array_values(array_unique(array_filter(array_map(fn ($o) => trim((string) $o), $orderNumbers))));
        $found = [];
        if ($orders === []) {
            return [];
        }

        $this->take($found, $this->tiktok('tiktok_orders', $orders));
        $this->take($found, $this->tiktok('tiktok2_orders', $orders));
        foreach (['ebay_orders', 'ebay2_orders', 'ebay3_orders'] as $table) {
            $this->take($found, $this->ebay($table, $orders));
        }
        $this->take($found, $this->amazon($orders));
        $this->take($found, $this->column('walmart_daily_data', 'purchase_order_id', 'shipping_postal_code', $orders));
        $this->take($found, $this->column('walmart_daily_data', 'customer_order_id', 'shipping_postal_code', $orders));
        $this->take($found, $this->column('wayfair_daily_data', 'po_number', 'customer_postal_code', $orders));
        $this->take($found, $this->column('newegg_orders', 'order_number', 'ship_to_zip_code', $orders));
        foreach (['temu2_daily_data', 'temu3_daily_data', 'temu2_daily_data_l60', 'temu3_daily_data_l60'] as $table) {
            $this->take($found, $this->column($table, 'order_id', 'ship_postal_code', $orders));
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function postalFromPayload(array $payload): ?string
    {
        foreach ($payload as $key => $value) {
            if (is_string($key) && strcasecmp($key, 'postalCode') === 0 && is_scalar($value)) {
                $zip = trim((string) $value);
                if ($zip !== '') {
                    return $zip;
                }
            }
            if (is_array($value)) {
                $found = self::postalFromPayload($value);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $found
     * @param  array<string, string>  $hits
     */
    private function take(array &$found, array $hits): void
    {
        foreach ($hits as $order => $zip) {
            $zip = trim($zip);
            if ($zip === '' || isset($found[$order])) {
                continue;
            }
            $found[$order] = $zip;
        }
    }

    /**
     * @param  list<string>  $orders
     * @return array<string, string>
     */
    private function tiktok(string $table, array $orders): array
    {
        if (! $this->has($table, ['order_id', 'raw_json'])) {
            return [];
        }
        $alias = [];
        foreach ($orders as $order) {
            $alias[$order][] = $order;
            if (str_starts_with($order, '#TT2-')) {
                $alias[substr($order, 5)][] = $order;
            } elseif (str_starts_with($order, '#TT-')) {
                $alias[substr($order, 4)][] = $order;
            }
        }

        $hits = [];
        foreach (array_chunk(array_keys($alias), 200) as $chunk) {
            try {
                $rows = DB::table($table)->whereIn('order_id', $chunk)->get(['order_id', 'raw_json']);
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            foreach ($rows as $row) {
                $raw = json_decode((string) $row->raw_json, true);
                $address = is_array($raw) ? ($raw['recipient_address'] ?? null) : null;
                $zip = is_array($address) ? trim((string) ($address['postal_code'] ?? '')) : '';
                if ($zip === '') {
                    continue;
                }
                foreach ($alias[(string) $row->order_id] ?? [] as $order) {
                    $hits[$order] = $zip;
                }
            }
        }

        return $hits;
    }

    /**
     * @param  list<string>  $orders
     * @return array<string, string>
     */
    private function ebay(string $table, array $orders): array
    {
        if (! $this->has($table, ['ebay_order_id', 'raw_data'])) {
            return [];
        }
        $want = array_values(array_filter($orders, fn ($o) => (bool) preg_match('/^\d{2}-\d{5}-\d{5}$/', $o)));
        $hits = [];
        foreach (array_chunk($want, 100) as $chunk) {
            try {
                $rows = DB::table($table)->whereIn('ebay_order_id', $chunk)->get(['ebay_order_id', 'raw_data']);
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            foreach ($rows as $row) {
                $payload = json_decode((string) $row->raw_data, true);
                if (is_string($payload)) {
                    $payload = json_decode($payload, true);
                }
                $zip = is_array($payload) ? self::postalFromPayload($payload) : null;
                if ($zip) {
                    $hits[(string) $row->ebay_order_id] = $zip;
                }
            }
        }

        return $hits;
    }

    /**
     * @param  list<string>  $orders
     * @return array<string, string>
     */
    private function amazon(array $orders): array
    {
        $want = array_values(array_filter($orders, fn ($o) => (bool) preg_match('/^\d{3}-\d{7}-\d{7}$/', $o)));
        if ($want === [] || ! $this->has('amazon_orders', ['amazon_order_id', 'raw_data'])) {
            return [];
        }
        $hits = [];
        foreach (array_chunk($want, 100) as $chunk) {
            try {
                $rows = DB::table('amazon_orders')->whereIn('amazon_order_id', $chunk)->get(['amazon_order_id', 'raw_data']);
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            foreach ($rows as $row) {
                $raw = json_decode((string) $row->raw_data, true);
                $zip = is_array($raw) ? trim((string) ($raw['ShippingAddress']['PostalCode'] ?? '')) : '';
                if ($zip !== '') {
                    $hits[(string) $row->amazon_order_id] = $zip;
                }
            }
        }

        return $hits;
    }

    /**
     * @param  list<string>  $orders
     * @return array<string, string>
     */
    private function column(string $table, string $orderCol, string $zipCol, array $orders): array
    {
        if ($orders === [] || ! $this->has($table, [$orderCol, $zipCol])) {
            return [];
        }
        $hits = [];
        foreach (array_chunk($orders, 400) as $chunk) {
            try {
                $rows = DB::table($table)
                    ->whereIn($orderCol, $chunk)
                    ->whereNotNull($zipCol)
                    ->where($zipCol, '!=', '')
                    ->get([$orderCol, $zipCol]);
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            foreach ($rows as $row) {
                $hits[(string) $row->{$orderCol}] = (string) $row->{$zipCol};
            }
        }

        return $hits;
    }

    private function zones(): ShippingPinZoneService
    {
        return $this->zones ??= new ShippingPinZoneService;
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
