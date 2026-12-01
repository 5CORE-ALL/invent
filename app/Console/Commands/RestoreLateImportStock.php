<?php

namespace App\Console\Commands;

use App\Services\ShopifyOhioLocationResolver;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * TikTok orders that sat in a stuck import queue were pushed to Shopify days late. Their stock had already been
 * counted, so the late Shopify order took it off a second time ("double minus"). This finds those orders, gives the
 * quantity back on Shopify (Main Warehouse) and keeps a record of every SKU in late_import_stock_restores.
 *
 *   php artisan tiktok:restore-late-import-stock                       (dry run: lists SKUs, saves a CSV, changes nothing)
 *   php artisan tiktok:restore-late-import-stock --record-only         (writes the record, changes no stock)
 *   php artisan tiktok:restore-late-import-stock --apply               (gives the stock back and records it)
 *
 * An order is "late" when its Shopify order was created more than --late-hours after the buyer placed it. Orders
 * that were linked to a Shopify order that already existed are therefore never touched. Each (order, variant) is
 * restored once: the record table makes the command safe to run again.
 */
class RestoreLateImportStock extends Command
{
    private const TABLES = ['tiktok2' => 'tiktok2_orders', 'tiktok1' => 'tiktok_orders'];

    protected $signature = 'tiktok:restore-late-import-stock
        {--channel=both : tiktok2, tiktok1 or both}
        {--created-from=2026-11-27 : only orders the buyer placed on/after this date}
        {--imported-from= : only orders pushed to Shopify on/after this date-time (default: same as --created-from)}
        {--late-hours=6 : an order is late when Shopify created it this many hours after the buyer placed it}
        {--location= : Shopify location id to add the stock back to (default: Main Warehouse)}
        {--record-only : save the record but do not change any stock}
        {--apply : give the stock back on Shopify (without it nothing is changed)}';

    protected $description = 'Give back the Shopify stock that late-imported TikTok orders took off twice, and record those SKUs';

    /** @var array<string, string|null> */
    private array $inventoryItemCache = [];

    public function handle(): int
    {
        @set_time_limit(0);

        if (! Schema::hasTable('late_import_stock_restores')) {
            $this->error('Table late_import_stock_restores is missing. Run: php artisan migrate --force');

            return self::FAILURE;
        }

        $channelOpt = strtolower(trim((string) $this->option('channel')));
        $channels = $channelOpt === 'both' ? array_keys(self::TABLES) : [$channelOpt];
        foreach ($channels as $c) {
            if (! isset(self::TABLES[$c])) {
                $this->error('--channel must be tiktok2, tiktok1 or both.');

                return self::FAILURE;
            }
        }

        $createdFrom = Carbon::parse((string) $this->option('created-from'), config('app.timezone'))->startOfDay();
        $importedFrom = trim((string) $this->option('imported-from')) !== ''
            ? Carbon::parse((string) $this->option('imported-from'), config('app.timezone'))
            : $createdFrom->copy();
        $lateHours = max(1, (int) $this->option('late-hours'));
        $apply = (bool) $this->option('apply');
        $recordOnly = (bool) $this->option('record-only');

        $domain = (string) config('services.shopify.store_url');
        $token = (string) (config('services.shopify.access_token') ?: config('services.shopify.password'));
        if ($domain === '' || $token === '') {
            $this->error('Shopify store url / access token are not configured.');

            return self::FAILURE;
        }

        $locationId = trim((string) $this->option('location'));
        if ($locationId === '' && $apply && ! $recordOnly) {
            $locationId = (string) ShopifyOhioLocationResolver::mainWarehouseLocationId();
            if ($locationId === '') {
                $this->error('Could not find the Shopify "Main Warehouse" location. Pass --location=ID.');

                return self::FAILURE;
            }
        }

        $this->line(sprintf(
            'Looking at %s orders placed since %s and pushed to Shopify since %s, late = more than %dh after placing.',
            implode(' + ', $channels),
            $createdFrom->toDateString(),
            $importedFrom->toDateTimeString(),
            $lateHours
        ));

        $candidates = [];
        foreach ($channels as $channel) {
            $candidates = array_merge($candidates, $this->collect($channel, $createdFrom, $importedFrom, $lateHours, $domain, $token));
        }

        if ($candidates === []) {
            $this->info('No late-imported orders found. Nothing to restore.');

            return self::SUCCESS;
        }

        // One row per (channel, order, variant).
        $already = DB::table('late_import_stock_restores')
            ->get(['channel', 'channel_order_id', 'variant_id', 'status'])
            ->mapWithKeys(fn ($r) => [$r->channel.'|'.$r->channel_order_id.'|'.$r->variant_id => $r->status])
            ->all();

        $rows = [];
        $perSku = [];
        foreach ($candidates as $c) {
            $key = $c['channel'].'|'.$c['channel_order_id'].'|'.$c['variant_id'];
            $c['previous'] = $already[$key] ?? '';
            $rows[] = $c;
            if ($c['previous'] !== 'restored') {
                $perSku[$c['sku'] !== '' ? $c['sku'] : 'variant '.$c['variant_id']] = ($perSku[$c['sku'] !== '' ? $c['sku'] : 'variant '.$c['variant_id']] ?? 0) + $c['quantity'];
            }
        }

        $this->table(
            ['Channel', 'Order', 'Shopify', 'SKU', 'Qty', 'Placed', 'Shopify created', 'Record'],
            array_map(fn ($c) => [$c['channel'], $c['channel_order_id'], $c['shopify_order_name'], $c['sku'], $c['quantity'], $c['placed'], $c['shopify_created'], $c['previous'] ?: '-'], $rows)
        );

        ksort($perSku);
        $this->newLine();
        $this->info('Stock to give back, per SKU (orders not yet restored):');
        $this->table(['SKU', 'Qty to add back'], array_map(fn ($sku, $q) => [$sku, $q], array_keys($perSku), array_values($perSku)));

        $csv = storage_path('app/late_import_stock_'.now()->format('Ymd_His').'.csv');
        if (($fh = @fopen($csv, 'w')) !== false) {
            fputcsv($fh, ['channel', 'tiktok_order_id', 'shopify_order', 'sku', 'qty', 'placed_at', 'shopify_created_at', 'record']);
            foreach ($rows as $c) {
                fputcsv($fh, [$c['channel'], $c['channel_order_id'], $c['shopify_order_name'], $c['sku'], $c['quantity'], $c['placed'], $c['shopify_created'], $c['previous']]);
            }
            fclose($fh);
            $this->line('CSV saved: '.$csv);
        }

        if (! $apply && ! $recordOnly) {
            $this->warn('Dry run: nothing was changed. Add --apply to give the stock back, or --record-only to only save the record.');

            return self::SUCCESS;
        }

        $restored = $failed = $skipped = 0;
        foreach ($rows as $c) {
            if ($c['previous'] === 'restored') {
                $skipped++;
                continue;
            }

            $status = 'recorded';
            $message = $recordOnly ? 'Recorded only, stock not changed.' : '';
            $restoredAt = null;
            if ($apply && ! $recordOnly) {
                $itemId = $c['inventory_item_id'];
                if (! $itemId) {
                    $status = 'failed';
                    $message = 'Could not find the Shopify inventory item for this variant.';
                    $failed++;
                } else {
                    [$ok, $message] = $this->adjust($domain, $token, $locationId, (string) $itemId, (int) $c['quantity']);
                    $status = $ok ? 'restored' : 'failed';
                    $restoredAt = $ok ? now() : null;
                    $ok ? $restored++ : $failed++;
                }
            }

            DB::table('late_import_stock_restores')->updateOrInsert(
                ['channel' => $c['channel'], 'channel_order_id' => $c['channel_order_id'], 'variant_id' => $c['variant_id']],
                [
                    'shopify_order_id' => $c['shopify_order_id'],
                    'shopify_order_name' => $c['shopify_order_name'],
                    'sku' => $c['sku'],
                    'inventory_item_id' => $c['inventory_item_id'],
                    'quantity' => $c['quantity'],
                    'order_placed_at' => Carbon::parse($c['placed'])->utc()->toDateTimeString(),
                    'shopify_created_at' => Carbon::parse($c['shopify_created'])->utc()->toDateTimeString(),
                    'status' => $status,
                    'message' => mb_substr((string) $message, 0, 1000),
                    'restored_at' => $restoredAt,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
            usleep(550000);
        }

        $this->info(sprintf('Done. Restored %d, failed %d, already restored %d. Record: late_import_stock_restores.', $restored, $failed, $skipped));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collect(string $channel, Carbon $createdFrom, Carbon $importedFrom, int $lateHours, string $domain, string $token): array
    {
        $table = self::TABLES[$channel];
        if (! Schema::hasTable($table)) {
            return [];
        }

        // One row per order: the first line carries the Shopify id and raw payload.
        $orders = DB::table($table)
            ->whereNotNull('shopify_order_id')
            ->where('shopify_order_id', '!=', '')
            ->whereNotNull('pushed_to_shopify_at')
            ->where('pushed_to_shopify_at', '>=', $importedFrom->copy()->timezone(config('app.timezone'))->toDateTimeString())
            ->where('order_created_at', '>=', $createdFrom->toDateTimeString())
            ->orderBy('id')
            ->get(['order_id', 'shopify_order_id', 'order_created_at', 'raw_json'])
            ->unique('order_id');

        $this->line(sprintf('%s: %d imported order(s) to check against Shopify...', $channel, $orders->count()));

        $out = [];
        $done = 0;
        foreach ($orders as $o) {
            if ($done > 0 && $done % 20 === 0) {
                $this->line(sprintf('%s: %d / %d checked, %d late line(s) so far...', $channel, $done, $orders->count(), count($out)));
            }
            $done++;
            $order = $this->shopifyOrder($domain, $token, (string) $o->shopify_order_id);
            usleep(550000);
            if ($order === null || ! empty($order['cancelled_at'])) {
                continue;
            }

            $placed = $this->placedAt($o);
            $shopifyCreated = ! empty($order['created_at']) ? Carbon::parse($order['created_at']) : null;
            if ($placed === null || $shopifyCreated === null) {
                continue;
            }
            // Late = Shopify created the order long after the buyer placed it (orders linked to an existing
            // Shopify order were created at the time, so they never qualify).
            if ($shopifyCreated->diffInHours($placed, false) > -$lateHours) {
                continue;
            }

            $byVariant = [];
            foreach (($order['line_items'] ?? []) as $li) {
                $variantId = (string) ($li['variant_id'] ?? '');
                $qty = (int) ($li['quantity'] ?? 0);
                if ($variantId === '' || $qty <= 0) {
                    continue;
                }
                $byVariant[$variantId]['qty'] = ($byVariant[$variantId]['qty'] ?? 0) + $qty;
                $byVariant[$variantId]['sku'] = $byVariant[$variantId]['sku'] ?? trim((string) ($li['sku'] ?? ''));
            }

            foreach ($byVariant as $variantId => $info) {
                $sku = (string) ($info['sku'] ?? '');
                $out[] = [
                    'channel' => $channel,
                    'channel_order_id' => (string) $o->order_id,
                    'shopify_order_id' => (string) $o->shopify_order_id,
                    'shopify_order_name' => (string) ($order['name'] ?? ''),
                    'sku' => $sku,
                    'variant_id' => (string) $variantId,
                    'inventory_item_id' => $this->inventoryItemId($domain, $token, (string) $variantId),
                    'quantity' => (int) $info['qty'],
                    'placed' => $placed->toDateTimeString(),
                    'shopify_created' => $shopifyCreated->toDateTimeString(),
                ];
            }
        }

        $this->line(sprintf('%s: %d late line(s) found.', $channel, count($out)));

        return $out;
    }

    /** The moment the buyer placed the order (TikTok create_time, Unix seconds), else the stored date. */
    private function placedAt(object $row): ?Carbon
    {
        $raw = $row->raw_json ?? null;
        for ($i = 0; $i < 3 && is_string($raw) && $raw !== ''; $i++) {
            $decoded = json_decode($raw, true);
            if ($decoded === null) {
                break;
            }
            $raw = $decoded;
        }
        if (is_array($raw)) {
            $ts = $raw['create_time'] ?? ($raw['order']['create_time'] ?? null);
            if (is_numeric($ts) && (int) $ts > 0) {
                return Carbon::createFromTimestampUTC((int) $ts);
            }
        }
        if (! empty($row->order_created_at)) {
            return Carbon::parse((string) $row->order_created_at, config('app.timezone'));
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    private function shopifyOrder(string $domain, string $token, string $id): ?array
    {
        $res = $this->get($domain, $token, "orders/{$id}.json", ['fields' => 'id,name,created_at,cancelled_at,line_items']);

        return is_array($res['order'] ?? null) ? $res['order'] : null;
    }

    private function inventoryItemId(string $domain, string $token, string $variantId): ?string
    {
        if (array_key_exists($variantId, $this->inventoryItemCache)) {
            return $this->inventoryItemCache[$variantId];
        }
        $res = $this->get($domain, $token, "variants/{$variantId}.json", ['fields' => 'id,inventory_item_id']);
        usleep(550000);
        $id = isset($res['variant']['inventory_item_id']) ? (string) $res['variant']['inventory_item_id'] : null;

        return $this->inventoryItemCache[$variantId] = $id;
    }

    /** @return array<string, mixed> */
    private function get(string $domain, string $token, string $path, array $query = []): array
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $res = Http::withHeaders(['X-Shopify-Access-Token' => $token])
                ->timeout(40)
                ->get("https://{$domain}/admin/api/2025-01/{$path}", $query);
            if ($res->status() === 429) {
                sleep(2 + $attempt);
                continue;
            }

            return $res->successful() ? (array) $res->json() : [];
        }

        return [];
    }

    /** @return array{0: bool, 1: string} */
    private function adjust(string $domain, string $token, string $locationId, string $inventoryItemId, int $qty): array
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $res = Http::withHeaders(['X-Shopify-Access-Token' => $token])
                ->timeout(40)
                ->post("https://{$domain}/admin/api/2025-01/inventory_levels/adjust.json", [
                    'location_id' => $locationId,
                    'inventory_item_id' => $inventoryItemId,
                    'available_adjustment' => $qty,
                ]);
            if ($res->status() === 429) {
                sleep(2 + $attempt);
                continue;
            }
            if ($res->successful()) {
                $now = $res->json('inventory_level.available');

                return [true, 'Added '.$qty.' back'.($now !== null ? ", available now {$now}" : '').'.'];
            }

            return [false, 'Shopify '.$res->status().': '.mb_substr((string) $res->body(), 0, 300)];
        }

        return [false, 'Shopify kept rate limiting (429).'];
    }
}
