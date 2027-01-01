<?php

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Models\ProductMaster;
use App\Models\ShippingLabelPurchase;
use App\Models\ShopifySku;
use App\Services\Shipping\ShippingRateAggregator;
use App\Services\VeeqoApiService;
use App\Support\Marketplace\ListingManagerAmazonHydrator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Label Studio: orders waiting to ship, every shipping API priced side by side (cheapest first), buy the label.
 */
class LabelStudioController extends Controller
{
    private const ORDERS_CACHE = 'label_studio_orders_v14'; // bumped: Temu / TopDawg / Fluf / Doba prepaid are no longer listed

    /** Best rate found for an order (key suffix = Veeqo order id), kept so a page reload shows it without asking the carriers again. */
    private const BEST_CACHE = 'label_studio_best_';

    private const BEST_CACHE_MINUTES = 20160; // 14 days; the database table (when migrated) keeps it for good

    /** Save the best rate of an order for every user: database first, cache as a fallback (works before the migration). */
    private function rememberBest(string $orderId, string $sig, float $amount, string $label): void
    {
        if ($orderId === '' || $amount <= 0) {
            return;
        }
        try {
            if (Schema::hasTable('label_studio_best_rates')) {
                $row = \Illuminate\Support\Facades\DB::table('label_studio_best_rates')->where('order_id', $orderId)->first();
                // A later partial answer can never be cheaper than the final one, so a dearer price for the same parcel is only
                // taken when the saved one is old (prices drift).
                if ($row && $row->sig === $sig && (float) $row->amount < $amount - 0.004 && $row->priced_at && now()->timestamp - (int) strtotime((string) $row->priced_at) < 6 * 3600) {
                    return;
                }
                \Illuminate\Support\Facades\DB::table('label_studio_best_rates')->updateOrInsert(
                    ['order_id' => $orderId],
                    ['sig' => $sig, 'amount' => round($amount, 2), 'label' => mb_substr($label, 0, 190), 'priced_at' => now(), 'updated_at' => now(), 'created_at' => now()]
                );

                return;
            }
        } catch (\Throwable $e) {
            report($e);
        }
        $old = Cache::get(self::BEST_CACHE.$orderId);
        if (is_array($old) && ($old['sig'] ?? '') === $sig && (float) ($old['amount'] ?? 0) < $amount - 0.004 && now()->timestamp - (int) ($old['at'] ?? 0) < 6 * 3600) {
            return;
        }
        Cache::put(self::BEST_CACHE.$orderId, ['sig' => $sig, 'amount' => $amount, 'label' => $label, 'at' => now()->timestamp], now()->addMinutes(self::BEST_CACHE_MINUTES));
    }

    /**
     * Saved best rates for these orders.
     *
     * @param  list<string>  $orderIds
     * @return array<string, array{sig: string, amount: float, label: string, at: int}>
     */
    private function recallBest(array $orderIds): array
    {
        $out = [];
        $orderIds = array_values(array_unique(array_filter($orderIds, static fn ($v) => $v !== '')));
        if ($orderIds === []) {
            return $out;
        }
        try {
            if (Schema::hasTable('label_studio_best_rates')) {
                foreach (array_chunk($orderIds, 500) as $chunk) {
                    foreach (\Illuminate\Support\Facades\DB::table('label_studio_best_rates')->whereIn('order_id', $chunk)->get() as $r) {
                        $out[(string) $r->order_id] = ['sig' => (string) $r->sig, 'amount' => (float) $r->amount, 'label' => (string) $r->label, 'at' => $r->priced_at ? strtotime((string) $r->priced_at) : 0];
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
        foreach ($orderIds as $id) {
            if (! isset($out[$id])) {
                $m = Cache::get(self::BEST_CACHE.$id);
                if (is_array($m) && isset($m['sig'], $m['amount'])) {
                    $out[$id] = ['sig' => (string) $m['sig'], 'amount' => (float) $m['amount'], 'label' => (string) ($m['label'] ?? ''), 'at' => (int) ($m['at'] ?? 0)];
                }
            }
        }

        return $out;
    }

    /** Same parcel + destination = same rate: a changed weight, size or ZIP drops the remembered best rate. */
    private static function rateSignature(float $weightOz, string $zip, float $length, float $width, float $height): string
    {
        return md5(round($weightOz, 2).'|'.self::zip5($zip).'|'.round($length, 2).'|'.round($width, 2).'|'.round($height, 2));
    }

    public function index(ShippingRateAggregator $aggregator)
    {
        return view('channels.label-studio', [
            'providers' => $aggregator->providerStatus(),
            'canBuy' => Schema::hasTable('shipping_label_purchases'),
            'shipFromZip' => (string) config('services.label_studio.ship_from.zip', ''),
            'fetchRules' => $this->loadFetchRules(),
        ]);
    }

    private const FETCH_RULES_FILE = 'label-studio/fetch-rules.json';

    /**
     * Fetch rules: for each weight slab, which shipping APIs the automatic "best rate" fetch asks.
     * A parcel that matches no slab is priced by every connected API.
     *
     * @return array{slabs: list<array{min_lb: float, max_lb: float|null, providers: list<string>}>, updated_by: string|null, updated_at: string|null}
     */
    private function loadFetchRules(): array
    {
        $empty = ['slabs' => [], 'updated_by' => null, 'updated_at' => null];
        try {
            if (! Storage::disk('local')->exists(self::FETCH_RULES_FILE)) {
                return $empty;
            }
            $data = json_decode((string) Storage::disk('local')->get(self::FETCH_RULES_FILE), true);
        } catch (\Throwable) {
            return $empty;
        }
        if (! is_array($data) || ! is_array($data['slabs'] ?? null)) {
            return $empty;
        }

        return [
            'slabs' => array_values($data['slabs']),
            'updated_by' => isset($data['updated_by']) ? (string) $data['updated_by'] : null,
            'updated_at' => isset($data['updated_at']) ? (string) $data['updated_at'] : null,
        ];
    }

    public function fetchRules()
    {
        return response()->json(['ok' => true] + $this->loadFetchRules());
    }

    public function saveFetchRules(Request $request, ShippingRateAggregator $aggregator)
    {
        $data = $request->validate([
            'slabs' => 'present|array|max:20',
            'slabs.*.min_lb' => 'required|numeric|min:0|max:1000',
            'slabs.*.max_lb' => 'nullable|numeric|min:0|max:1000',
            'slabs.*.providers' => 'required|array|min:1',
            'slabs.*.providers.*' => 'string|max:30',
        ]);
        $known = array_map(static fn ($p) => $p->key(), $aggregator->providers());
        $slabs = [];
        foreach ($data['slabs'] as $i => $slab) {
            $min = round((float) $slab['min_lb'], 3);
            $max = isset($slab['max_lb']) && $slab['max_lb'] !== '' ? round((float) $slab['max_lb'], 3) : null;
            if ($max !== null && $max <= $min) {
                return response()->json(['ok' => false, 'message' => 'Slab '.($i + 1).': "To" must be larger than "From".'], 422);
            }
            $providers = array_values(array_unique(array_filter(
                array_map('strval', $slab['providers']),
                static fn ($k) => in_array($k, $known, true)
            )));
            if ($providers === []) {
                return response()->json(['ok' => false, 'message' => 'Slab '.($i + 1).': pick at least one carrier.'], 422);
            }
            $slabs[] = ['min_lb' => $min, 'max_lb' => $max, 'providers' => $providers];
        }
        usort($slabs, static fn ($a, $b) => $a['min_lb'] <=> $b['min_lb']);
        $payload = ['slabs' => $slabs, 'updated_by' => (string) (Auth::user()->name ?? ''), 'updated_at' => now()->toDateTimeString()];
        Storage::disk('local')->put(self::FETCH_RULES_FILE, json_encode($payload, JSON_PRETTY_PRINT));
        // New rules = new prices for every order: the saved best rates are dropped and the background pricer fills them again.
        try {
            if (Schema::hasTable('label_studio_best_rates')) {
                \Illuminate\Support\Facades\DB::table('label_studio_best_rates')->delete();
            }
            Cache::forget('label_studio_pricer_kick');
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['ok' => true, 'message' => count($slabs) ? 'Fetch rules saved.' : 'Fetch rules cleared: every connected API is asked again.'] + $payload);
    }

    /** Orders waiting for a label (Veeqo is where every channel's orders land). */
    public function orders(Request $request, VeeqoApiService $veeqo)
    {
        if ($this->usesVeeqo() && ! $veeqo->isConfigured()) {
            return response()->json(['ok' => false, 'message' => 'Veeqo is not connected (VEEQO_API_KEY).', 'data' => []]);
        }
        $refresh = $request->boolean('refresh');
        $stale = false;
        $payload = $refresh ? null : Cache::get(self::ORDERS_CACHE);
        if (! is_array($payload)) {
            $old = $refresh ? null : Cache::get(self::ORDERS_CACHE.'_stale');
            if (is_array($old)) {
                // Show the last list at once and rebuild it after this response is sent.
                $payload = $old;
                $stale = true;
                app()->terminating(function () {
                    try {
                        $this->refreshOrders(false);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                });
            } else {
                $payload = $this->refreshOrders(true);
            }
        }
        // Labels already bought, by Veeqo order id and by the real order number (so a Shopify copy of the
        // same marketplace order counts as bought too).
        $boughtById = [];
        $boughtByKey = [];
        if (Schema::hasTable('shipping_label_purchases')) {
            foreach (ShippingLabelPurchase::query()->where('status', 'purchased')->get(['order_id', 'order_number', 'tracking_number', 'to_zip']) as $p) {
                $mark = $p->tracking_number ?: 'yes';
                if ($p->order_id) {
                    $boughtById[$p->order_id] = $mark;
                }
                $key = self::orderKey((string) $p->order_number);
                if ($key !== '') {
                    $boughtByKey[$key.'|'.self::zip5((string) $p->to_zip)] = $mark;
                }
            }
        }

        // Shopify copies of marketplace orders: the order-claims table says which marketplace (and which marketplace
        // order number) each Shopify order was created from, so those rows show the real marketplace.
        $payload['rows'] = $this->attachMarketplaceOrigin($payload['rows']);
        $payload['rows'] = $this->linkLooseShopifyCopies($payload['rows']);

        // One row per real order: marketplace copy first, Shopify copy only when there is no marketplace one.
        $groups = [];
        foreach ($payload['rows'] as $row) {
            $key = $row['order_key'] !== '' ? $row['order_key'].'|'.self::zip5((string) $row['zip']) : 'id:'.$row['order_id'];
            $groups[$key][] = $row;
        }
        $rows = [];
        $pending = 0;
        // Orders are priced as far back as the page's date range asks (L7 / L30 / L90 / custom), 7 to 90 days.
        $priceDays = max(7, min(90, (int) $request->query('days', 30)));
        Cache::put('label_studio_price_days', $priceDays, 86400);
        $pricingFrom = date('Y-m-d', strtotime('-'.$priceDays.' days'));
        $memos = $this->recallBest(array_map(static fn ($r) => (string) ($r['order_id'] ?? ''), $payload['rows']));
        foreach ($groups as $key => $members) {
            usort($members, static fn ($a, $b) => ((int) ($a['channel_type'] === 'shopify')) <=> ((int) ($b['channel_type'] === 'shopify')));
            $primary = $members[0];
            $primary['duplicates'] = array_map(static fn ($m) => ['number' => $m['number'], 'channel' => $m['channel'], 'order_id' => $m['order_id']], array_slice($members, 1));
            $primary['label_bought'] = null;
            foreach ($members as $m) {
                $primary['label_bought'] ??= $boughtById[$m['order_id']] ?? null;
            }
            foreach ($members as $m) {
                // an order that already carries a tracking number in Veeqo is not waiting for a label either
                if (($m['veeqo_tracking'] ?? '') !== '') {
                    $primary['label_bought'] ??= $m['veeqo_tracking'];
                }
            }
            $primary['label_bought'] ??= $boughtByKey[$key] ?? null;
            // The best rate already found for this parcel (same weight, size and ZIP), so it shows without a new fetch.
            $primary['best'] = null;
            if ($primary['label_bought'] === null) {
                $memo = $memos[(string) $primary['order_id']] ?? null;
                $sigNow = self::rateSignature((float) $primary['weight_oz'], (string) $primary['zip'], (float) $primary['length'], (float) $primary['width'], (float) $primary['height']);
                if (is_array($memo) && $memo['sig'] === $sigNow) {
                    $primary['best'] = ['amount' => $memo['amount'], 'label' => $memo['label'], 'at' => $memo['at']];
                }
                // The background pricer could not price this parcel (it tries again after 30 minutes): say why instead of "pricing...".
                $primary['best_err'] = '';
                if ($primary['best'] === null) {
                    $fail = Cache::get(self::FAIL_CACHE.$primary['order_id']);
                    if (is_array($fail) && ($fail['sig'] ?? '') === $sigNow) {
                        $primary['best_err'] = (string) ($fail['msg'] ?? 'No carrier returned a rate');
                    } elseif ((float) $primary['weight_oz'] <= 0) {
                        $primary['best_err'] = 'No declared weight: add it in Shipping Master';
                    } elseif (trim((string) $primary['zip']) === '') {
                        $primary['best_err'] = 'No destination ZIP';
                    } elseif (($primary['created_at'] ?? '') >= $pricingFrom) {
                        $pending++;
                    } else {
                        $primary['best_err'] = 'Older than '.$priceDays.' days: not priced automatically (open Rates to price it)';
                    }
                }
            }
            $rows[] = $primary;
        }
        // Orders still waiting for a price: start the background pricer (carrier APIs are asked on the server, not by this page).
        $pricing = ['pending' => $pending, 'running' => (bool) Cache::get(self::PRICER_ALIVE)];
        if ($pending > 0 && ! $request->attributes->get('no_kick')) {
            $this->kickPricer();
        }

        $counts = [];
        foreach ($rows as $r) {
            $counts[$r['channel_display']] = ($counts[$r['channel_display']] ?? 0) + 1;
        }
        // Every channel connected in Veeqo is listed, even with nothing waiting.
        $channels = [];
        $veeqoNames = array_map(static fn ($n) => self::marketplaceName((string) $n), (array) ($payload['channel_names'] ?? []));
        // ...and so is every marketplace of the All Marketplace Master list (Walmart, Temu, Shein ... often arrive as Shopify copies).
        $registryNames = [];
        try {
            foreach (app(\App\Services\Support\AllMarketplaceChannelRegistry::class)->channels() as $c) {
                if (($c['group'] ?? 'marketplaces') === 'marketplaces') {
                    $registryNames[] = (string) $c['label'];
                }
            }
        } catch (\Throwable) {
            // the list just stays shorter
        }
        $seen = [];
        $allNames = [];
        foreach (array_merge($veeqoNames, array_keys($counts), $registryNames) as $name) {
            $k = strtolower(trim((string) $name));
            if ($k !== '' && ! isset($seen[$k])) {
                $seen[$k] = true;
                $allNames[] = (string) $name;
            }
        }
        foreach ($allNames as $name) {
            $channels[] = ['name' => $name, 'count' => $counts[$name] ?? 0];
        }
        usort($channels, static fn ($a, $b) => $b['count'] <=> $a['count'] ?: strcasecmp($a['name'], $b['name']));

        return response()->json([
            'ok' => $payload['error'] === null || $rows !== [],
            'message' => $payload['error'],
            'at' => $payload['at'],
            'stale' => $stale,
            'data' => $rows,
            'channels' => $channels,
            'merged' => count($payload['rows']) - count($rows),
            'pricing' => $pricing,
        ]);
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Background pricer: the best rate of every waiting order is fetched on the server (not by the open page), saved
    // for every user, and the page just reads it. Started by the page (when orders have no price), by the scheduler,
    // or by hand: php artisan label-studio:price-orders
    // ---------------------------------------------------------------------------------------------------------------

    private const FAIL_CACHE = 'label_studio_price_fail_';

    private const PRICER_ALIVE = 'label_studio_pricer_alive';

    private const PRICE_DAYS = 30;

    private function kickPricer(): void
    {
        try {
            if (Cache::get(self::PRICER_ALIVE) || ! Cache::add('label_studio_pricer_kick', 1, 90)) {
                return;
            }
            $everRan = (bool) Cache::get('label_studio_pricer_ever');
            $spawnedBefore = (bool) Cache::get('label_studio_pricer_spawned');
            if (! $everRan && $spawnedBefore) {
                // The separate process never reported in on this server: run the pricer from this request instead (after the answer is sent).
                app()->terminating(function () {
                    try {
                        $this->priceUnpriced(0, 1, 900);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                });

                return;
            }
            if (! $this->spawnPricer()) {
                Cache::put('label_studio_pricer_spawned', 1, 3600);
                app()->terminating(function () {
                    try {
                        $this->priceUnpriced(0, 1, 900);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                });

                return;
            }
            Cache::put('label_studio_pricer_spawned', 1, 3600);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Start `php artisan label-studio:price-orders --launch` as a separate process that outlives this request. */
    private function spawnPricer(): bool
    {
        if (DIRECTORY_SEPARATOR === '\\' || ! function_exists('proc_open')) {
            return false;
        }
        try {
            $php = (new \Symfony\Component\Process\PhpExecutableFinder)->find(false) ?: 'php';
            $cmd = 'nohup '.escapeshellarg($php).' '.escapeshellarg(base_path('artisan')).' label-studio:price-orders --launch > /dev/null 2>&1 &';
            $p = \Symfony\Component\Process\Process::fromShellCommandline($cmd, base_path());
            $p->setTimeout(15);
            $p->run();

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Price every waiting order that has no saved rate. Several workers can run side by side: worker k of n takes
     * every n-th order of the (newest first) list.
     *
     * @return array{priced: int, failed: int, skipped: bool}
     */
    public function priceUnpriced(int $worker = 0, int $workers = 1, int $maxSeconds = 1500): array
    {
        $workers = max(1, $workers);
        $lock = Cache::lock('label_studio_pricer_'.$worker.'_of_'.$workers, $maxSeconds + 120);
        if (! $lock->get()) {
            return ['priced' => 0, 'failed' => 0, 'skipped' => true];
        }
        $priced = 0;
        $failed = 0;
        try {
            @set_time_limit($maxSeconds + 120);
            @ignore_user_abort(true);
            Cache::put('label_studio_pricer_ever', 1, 86400);
            Cache::put(self::PRICER_ALIVE, time(), 150);

            $days = max(7, min(90, (int) Cache::get('label_studio_price_days', self::PRICE_DAYS)));
            $req = Request::create('/label-studio/orders', 'GET', ['days' => $days]);
            $req->attributes->set('no_kick', true);
            $res = $this->orders($req, app(VeeqoApiService::class));
            $data = (array) (json_decode((string) $res->getContent(), true)['data'] ?? []);
            $from = date('Y-m-d', strtotime('-'.$days.' days'));
            $todo = array_values(array_filter($data, static fn ($r) => ($r['label_bought'] ?? null) === null
                && empty($r['best']) && ($r['best_err'] ?? '') === ''
                && (float) ($r['weight_oz'] ?? 0) > 0 && trim((string) ($r['zip'] ?? '')) !== ''
                && (string) ($r['created_at'] ?? '') >= $from));
            usort($todo, static fn ($a, $b) => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

            $aggregator = app(ShippingRateAggregator::class);
            $started = time();
            foreach ($todo as $i => $r) {
                if ($i % $workers !== $worker) {
                    continue;
                }
                if (time() - $started > $maxSeconds) {
                    break;
                }
                try {
                    $this->priceOne($aggregator, $r) ? $priced++ : $failed++;
                } catch (\Throwable $e) {
                    report($e);
                    $failed++;
                }
                Cache::put(self::PRICER_ALIVE, time(), 150);
            }
        } finally {
            try {
                $lock->release();
            } catch (\Throwable) {
                // expires by itself
            }
            Cache::forget(self::PRICER_ALIVE);
            Cache::forget('label_studio_pricer_kick');
        }

        return ['priced' => $priced, 'failed' => $failed, 'skipped' => false];
    }

    /** @param array<string, mixed> $r one row of the orders list */
    private function priceOne(ShippingRateAggregator $aggregator, array $r): bool
    {
        $orderId = (string) $r['order_id'];
        $sig = self::rateSignature((float) $r['weight_oz'], (string) $r['zip'], (float) $r['length'], (float) $r['width'], (float) $r['height']);
        $input = [
            'to' => ['name' => $r['name'], 'company' => $r['company'], 'street1' => $r['street1'], 'street2' => $r['street2'], 'city' => $r['city'], 'state' => $r['state'],
                'zip' => $r['zip'], 'country' => $r['country'], 'phone' => $r['phone'], 'email' => $r['email'], 'residential' => $r['residential']],
            'from' => [], 'weight_oz' => $r['weight_oz'], 'length' => $r['length'], 'width' => $r['width'], 'height' => $r['height'],
            'allocation_id' => $r['allocation_id'], 'order_id' => $orderId, 'order_number' => $r['number'],
        ];
        $warehouse = (array) ($r['warehouse'] ?? []);
        if (empty($warehouse['zip'])) {
            $warehouse = $this->veeqoWarehouses()['default'] ?? [];
        }
        $spec = $aggregator->normalize($input, $warehouse);
        $problems = $aggregator->validate($spec);
        if ($problems !== []) {
            Cache::put(self::FAIL_CACHE.$orderId, ['sig' => $sig, 'msg' => implode(' ', $problems)], now()->addMinutes(30));

            return false;
        }

        // The Fetch Rules (carriers per weight slab) decide who is asked.
        $providers = array_values(array_filter($aggregator->providers(), static fn ($p) => $p->isConfigured()));
        $lb = (float) $r['weight_oz'] / 16;
        foreach ($this->loadFetchRules()['slabs'] as $slab) {
            if ($lb >= (float) $slab['min_lb'] && ($slab['max_lb'] === null || $lb <= (float) $slab['max_lb'])) {
                $picked = array_values(array_filter($providers, static fn ($p) => in_array($p->key(), (array) $slab['providers'], true)));
                if ($picked !== []) {
                    $providers = $picked;
                }
                break;
            }
        }

        $sid = 'bg'.\Illuminate\Support\Str::random(16);
        $found = false;
        $errors = [];
        foreach ($providers as $p) {
            Cache::put(self::PRICER_ALIVE, time(), 150);
            try {
                $part = $aggregator->quoteProvider($spec, $sid, $p->key());
            } catch (\Throwable $e) {
                $errors[] = $p->label().': '.mb_substr($e->getMessage(), 0, 120);

                continue;
            }
            foreach ((array) ($part['providers'] ?? []) as $st) {
                if (($st['key'] ?? '') === $p->key() && empty($st['ok']) && ! empty($st['error'])) {
                    $errors[] = $p->label().': '.$st['error'];
                }
            }
            if (! empty($part['rates'][0]) && is_numeric($part['rates'][0]['amount'] ?? null)) {
                $top = $part['rates'][0];
                $this->rememberBest($orderId, $sig, (float) $top['amount'], trim((string) ($top['carrier_name'] ?? '').' '.(string) ($top['service'] ?? '')));
                $found = true;
            }
        }
        if (! $found) {
            Cache::put(self::FAIL_CACHE.$orderId, ['sig' => $sig, 'msg' => $errors !== [] ? mb_substr(implode(' | ', array_slice($errors, 0, 3)), 0, 300) : 'No carrier returned a rate'], now()->addMinutes(30));
        }

        return $found;
    }

    /**
     * Read every order waiting for a label from Veeqo (page 1 first, the rest at the same time) and cache it.
     *
     * @return array{rows: list<array<string, mixed>>, error: ?string, at: string, channel_names: list<string>}
     */
    private function refreshOrders(bool $wait): array
    {
        $lock = null;
        try {
            $lock = Cache::lock('label_studio_orders_refresh', 300);
            if (! $lock->get()) {
                $lock = null;
                if (! $wait) {
                    return ['rows' => [], 'error' => null, 'at' => now()->toIso8601String(), 'channel_names' => []];
                }
            }
        } catch (\Throwable) {
            $lock = null;
        }

        try {
            @set_time_limit(240);
            if (! $this->usesVeeqo()) {
                // Marketplace order tables first, then the Shopify orders that are not copies of them (no Veeqo).
                $built = $this->marketplaceSourceRows();
                $payload = [
                    'rows' => $built['rows'],
                    'error' => $built['error'],
                    'at' => now()->toIso8601String(),
                    'channel_names' => ['Shopify'],
                ];
                if ($payload['rows'] !== [] || $payload['error'] === null) {
                    Cache::put(self::ORDERS_CACHE, $payload, now()->addMinutes(3));
                    Cache::put(self::ORDERS_CACHE.'_stale', $payload, now()->addDay());
                }

                return $payload;
            }
            $veeqo = app(VeeqoApiService::class);
            $query = ['status' => 'awaiting_fulfillment', 'page_size' => 100];
            $rows = [];
            $error = null;
            $add = function (array $orders) use (&$rows): void {
                foreach ($orders as $order) {
                    $row = is_array($order) ? $this->orderRow($order) : null;
                    if ($row !== null) {
                        $rows[] = $row;
                    }
                }
            };

            $first = $veeqo->listOrdersPage($query + ['page' => 1]);
            if (! $first['ok']) {
                $error = $first['msg'];
            } else {
                $add($first['data']);
                // Every page Veeqo has (it used to stop at page 8 = 800 orders, so the rest never showed). Pages are
                // asked 6 at a time; with no page count from Veeqo we go on until a page comes back short.
                if (count($first['data']) >= 100) {
                    $known = $first['total_pages'] !== null ? (int) $first['total_pages'] : null;
                    $last = min(60, $known ?? 60);
                    $page = 2;
                    $done = false;
                    while ($page <= $last && ! $done) {
                        $batch = range($page, min($last, $page + 5));
                        foreach ($veeqo->listOrdersPagesParallel($query, $batch) as $p => $orders) {
                            if ($orders === null) {
                                $error = 'Veeqo page '.$p.' did not answer; press Refresh orders to retry.';

                                continue;
                            }
                            $add($orders);
                            if (count($orders) < 100) {
                                $done = true;
                            }
                        }
                        $page += 6;
                    }
                }
            }

            $payload = [
                'rows' => $rows,
                'error' => $error,
                'at' => now()->toIso8601String(),
                'channel_names' => $rows === [] && $error !== null ? [] : $this->veeqoChannelNames(),
            ];
            if ($rows !== [] || $error === null) {
                Cache::put(self::ORDERS_CACHE, $payload, now()->addMinutes(3));
                Cache::put(self::ORDERS_CACHE.'_stale', $payload, now()->addDay());
            }

            return $payload;
        } finally {
            if ($lock) {
                try {
                    $lock->release();
                } catch (\Throwable) {
                    // lock expires by itself
                }
            }
        }
    }

    public function quote(Request $request, ShippingRateAggregator $aggregator)
    {
        $data = $request->validate([
            'to' => 'required|array',
            'to.zip' => 'required|string|max:20',
            'weight_oz' => 'nullable|numeric|min:0',
            'weight_lb' => 'nullable|numeric|min:0',
            'length' => 'nullable|numeric|min:0',
            'width' => 'nullable|numeric|min:0',
            'height' => 'nullable|numeric|min:0',
        ]);
        $input = $request->all();
        $warehouse = $this->warehouseFor((int) ($input['allocation_id'] ?? 0));
        if (empty($warehouse['zip'])) {
            $warehouse = $this->veeqoWarehouses()['default'] ?? [];
        }
        $spec = $aggregator->normalize($input, $warehouse);
        $problems = $aggregator->validate($spec);
        if ($problems !== []) {
            return response()->json(['ok' => false, 'message' => implode(' ', $problems)], 422);
        }
        $providerKey = trim((string) $request->input('provider', ''));
        $sessionId = trim((string) $request->input('session', ''));
        if ($providerKey !== '' && preg_match('/^[A-Za-z0-9_-]{8,60}$/', $sessionId) === 1) {
            // Progressive mode: the page asks each provider separately and in parallel.
            try {
                $part = $aggregator->quoteProvider($spec, $sessionId, $providerKey, $request->boolean('fresh'));
            } catch (\InvalidArgumentException $e) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            // Remember the best rate of this order so the page shows it at once after a reload (see orders()).
            $bestOrderId = trim((string) ($input['order_id'] ?? ''));
            if ($bestOrderId !== '' && ! empty($part['rates'][0]) && is_numeric($part['rates'][0]['amount'] ?? null)) {
                $top = $part['rates'][0];
                $this->rememberBest(
                    $bestOrderId,
                    self::rateSignature((float) ($input['weight_oz'] ?? 0), (string) ($input['to']['zip'] ?? ''), (float) ($input['length'] ?? 0), (float) ($input['width'] ?? 0), (float) ($input['height'] ?? 0)),
                    (float) $top['amount'],
                    trim((string) ($top['carrier_name'] ?? '').' '.(string) ($top['service'] ?? ''))
                );
            }

            return response()->json([
                'ok' => true,
                'quote_id' => $part['quote_id'],
                'cached' => false,
                'done' => $part['done'],
                'rates' => $part['rates'],
                'providers' => $part['providers'],
                'assumed_dims' => (bool) ($part['spec']['assumed_dims'] ?? false),
                'from_zip' => $part['spec']['from']['zip'],
            ]);
        }

        $result = $aggregator->quote($spec, $request->boolean('fresh'));
        unset($result['spec']['from']['phone']);

        return response()->json([
            'ok' => true,
            'quote_id' => $result['quote_id'],
            'cached' => $result['cached'],
            'rates' => $result['rates'],
            'providers' => array_values($result['providers']),
            'assumed_dims' => (bool) ($result['spec']['assumed_dims'] ?? false),
            'from_zip' => $result['spec']['from']['zip'],
        ]);
    }

    public function purchase(Request $request, ShippingRateAggregator $aggregator)
    {
        if (! Schema::hasTable('shipping_label_purchases')) {
            return response()->json(['ok' => false, 'message' => 'Run php artisan migrate first (shipping_label_purchases table).'], 500);
        }
        $data = $request->validate(['quote_id' => 'required|string|max:60', 'rate_id' => 'required|string|max:30']);
        $quote = $aggregator->quoteById($data['quote_id']);
        if (! $quote) {
            return response()->json(['ok' => false, 'message' => 'This quote expired. Get the rates again, then buy.'], 410);
        }
        $rate = null;
        foreach ($quote['rates'] as $candidate) {
            if (($candidate['id'] ?? '') === $data['rate_id']) {
                $rate = $candidate;
                break;
            }
        }
        if (! $rate) {
            return response()->json(['ok' => false, 'message' => 'That rate is no longer in the quote.'], 404);
        }
        $provider = $aggregator->provider((string) $rate['provider']);
        if (! $provider || ! ($rate['can_buy'] ?? false)) {
            return response()->json(['ok' => false, 'message' => 'Label purchase is not set up for this API (missing .env keys). Pick the same carrier from another connected app to buy it.'], 422);
        }
        $spec = $quote['spec'];
        if ($rate['provider'] !== 'veeqo') {
            $missing = array_keys(array_filter(['street' => $spec['from']['street1'] ?? '', 'city' => $spec['from']['city'] ?? '', 'state' => $spec['from']['state'] ?? '', 'ZIP' => $spec['from']['zip'] ?? ''], static fn ($v) => trim((string) $v) === ''));
            if ($missing !== []) {
                return response()->json(['ok' => false, 'message' => 'Ship-from address is incomplete ('.implode(', ', $missing).' missing). Set SHIP_FROM_STREET1, SHIP_FROM_CITY, SHIP_FROM_STATE, SHIP_FROM_ZIP (and SHIP_FROM_NAME, SHIP_FROM_PHONE) in .env.'], 422);
            }
        }
        $orderId = (string) ($spec['order_id'] ?? '');
        $existing = $this->existingPurchase($orderId, (string) ($spec['order_number'] ?? ''), (string) ($spec['to']['zip'] ?? ''));
        if ($existing) {
            return response()->json(['ok' => false, 'duplicate' => true, 'message' => 'A label was already bought for this order ('.($existing->carrier ?: '').' '.($existing->service ?: '').', tracking '.($existing->tracking_number ?: 'n/a').', '.optional($existing->created_at)->format('Y-m-d H:i').'). Buying a second one is blocked.'], 409);
        }

        $cheapest = $quote['rates'][0]['amount'] ?? null;
        $record = new ShippingLabelPurchase([
            'quote_id' => $data['quote_id'], 'order_id' => $orderId ?: null, 'order_number' => ($spec['order_number'] ?? '') ?: null,
            'allocation_id' => ($spec['allocation_id'] ?? 0) ?: null, 'provider' => $rate['provider'], 'carrier' => $rate['carrier'],
            'service' => $rate['service'], 'amount' => $rate['amount'], 'currency' => $rate['currency'] ?? 'USD',
            'to_name' => $spec['to']['name'] ?: null, 'to_zip' => $spec['to']['zip'], 'weight_oz' => $spec['weight_oz'],
            'cheapest_amount' => $cheapest, 'user_id' => Auth::id(), 'status' => 'failed',
        ]);

        // The SKUs of the order go on the record (the column comes with the latest migration; labels work before it is run too).
        $hasSkus = Schema::hasColumn('shipping_label_purchases', 'skus');
        if ($hasSkus) {
            $record->skus = $this->skusOfOrder($orderId) ?: null;
        }

        $spec['skus'] = $this->skusOfOrder($orderId); // GOFO prints it at the bottom of the waybill
        $spec['sku_lines'] = $this->skuQtyLinesOfOrder($orderId);

        try {
            $bought = $provider->purchase($spec, $rate);
        } catch (\Throwable $e) {
            $record->error = mb_substr($e->getMessage(), 0, 1000);
            $record->save();

            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $record->tracking_number = $bought['tracking'] !== '' ? $bought['tracking'] : null;
        $record->label_url = $bought['label_url'];
        if ($bought['cost'] !== null) {
            $record->amount = $bought['cost'];
        }
        $record->status = 'purchased';
        $record->response = mb_substr((string) json_encode($bought['raw']), 0, 60000);
        $record->save();
        // Every bought label is kept on our server (Purchased labels tab), whichever carrier sold it.
        if (! empty($bought['label_base64'])) {
            $pdf = base64_decode((string) $bought['label_base64'], true);
            if ($pdf !== false && $pdf !== '') {
                $this->storeLabelFile($record, $pdf, strtolower((string) ($bought['label_ext'] ?? 'pdf')));
            }
        }
        if (! $record->label_path && $record->label_url) {
            $this->storeLabelFromUrl($record);
        }
        // Send the tracking number to Shopify and mark the order fulfilled (read the order list before it is cleared below).
        $shopify = $this->pushToShopify($record, $this->shopifyCarrierName((string) $record->carrier, (string) ($rate['carrier_name'] ?? '')));
        Cache::forget(self::ORDERS_CACHE);

        return response()->json([
            'ok' => true,
            'message' => 'Label bought: '.$rate['carrier_name'].' '.$rate['service'].' $'.number_format((float) $record->amount, 2).'. Shopify: '.$shopify['message'],
            'shopify' => $shopify,
            'purchase' => $this->purchaseRow($record),
        ]);
    }

    /** Try again to send the tracking number of a bought label to Shopify. */
    public function pushShopify(int $id)
    {
        $record = ShippingLabelPurchase::query()->findOrFail($id);
        if ($record->status !== 'purchased') {
            return response()->json(['ok' => false, 'message' => 'Only bought labels can be sent to Shopify.'], 422);
        }
        $shopify = $this->pushToShopify($record, $this->shopifyCarrierName((string) $record->carrier, (string) $record->carrier));

        return response()->json(['ok' => $shopify['status'] === 'fulfilled', 'message' => $shopify['message'], 'shopify' => $shopify, 'purchase' => $this->purchaseRow($record)]);
    }

    private function shopifyCarrierName(string $carrier, string $fallback): string
    {
        return match (strtolower(trim($carrier))) {
            'usps' => 'USPS',
            'ups' => 'UPS',
            'fedex' => 'FedEx',
            'dhl', 'dhl_express', 'dhlexpress' => 'DHL',
            'gofo' => 'GOFO',
            default => trim($fallback) !== '' ? trim($fallback) : 'Other',
        };
    }

    /**
     * Put the tracking number on the Shopify copy of the order and mark it fulfilled. Never throws: the label is already
     * bought, so a Shopify problem is saved on the purchase (and can be retried from the Purchased labels tab).
     *
     * @return array{status: string, message: string}
     */
    private function pushToShopify(ShippingLabelPurchase $record, string $carrierName): array
    {
        $result = ['status' => 'failed', 'message' => 'Not sent.'];
        try {
            $tracking = trim((string) $record->tracking_number);
            if ($tracking === '') {
                $result = ['status' => 'none', 'message' => 'the carrier gave no tracking number, so nothing was sent.'];
            } else {
                $saved = Schema::hasColumn('shipping_label_purchases', 'shopify_order_id') ? array_filter(explode(',', (string) $record->shopify_order_id)) : [];
                $ids = $saved !== [] ? array_values($saved) : $this->shopifyOrderIdsFor((string) $record->order_id, (string) $record->order_number, (string) $record->to_zip);
                if ($ids === []) {
                    $result = ['status' => 'none', 'message' => 'no Shopify copy of this order was found, so nothing was sent.'];
                } else {
                    $configs = \App\Services\MarketplaceManager\MarketplaceShopifyStores::configs();
                    if ($configs === []) {
                        $result = ['status' => 'failed', 'message' => 'Shopify store credentials are missing in .env.'];
                    } else {
                        $fulfiller = app(\App\Services\MarketplaceManager\ShopifyGraphqlFulfiller::class);
                        $ok = 0;
                        $notes = [];
                        foreach ($ids as $sid) {
                            // The order lives in one of the stores the marketplaces import into: the store seen when the list
                            // was read first, then the others.
                            $known = (string) Cache::get(\App\Services\Shipping\LabelStudioOrderSource::STORE_CACHE.$sid, '');
                            $ordered = $configs;
                            usort($ordered, static fn ($a, $b) => (int) (($b['store_url'] ?? '') === $known) <=> (int) (($a['store_url'] ?? '') === $known));
                            $r = ['status' => 'unavailable', 'message' => 'No Shopify store has this order.'];
                            foreach ($ordered as $config) {
                                $r = $fulfiller->fulfil($config, (string) $sid, $tracking, $carrierName);
                                if ($r['status'] !== 'unavailable') {
                                    break;
                                }
                            }
                            if (in_array($r['status'], ['fulfilled', 'already', 'no_open_lines'], true)) {
                                $ok++;
                            }
                            $notes[] = '#'.$sid.': '.$r['message'];
                        }
                        $result = $ok > 0
                            ? ['status' => 'fulfilled', 'message' => 'tracking sent and order marked fulfilled.']
                            : ['status' => 'failed', 'message' => mb_substr(implode(' | ', $notes), 0, 300)];
                        if ($ok > 0 && $notes !== []) {
                            $result['detail'] = implode(' | ', $notes);
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
            $result = ['status' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 300)];
        }
        try {
            if (Schema::hasColumn('shipping_label_purchases', 'shopify_status')) {
                $record->shopify_status = $result['status'];
                $record->shopify_note = mb_substr($result['message'], 0, 500);
                if (! empty($ids ?? [])) {
                    $record->shopify_order_id = mb_substr(implode(',', $ids), 0, 120);
                }
                $record->save();
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $result;
    }

    /**
     * Shopify order ids of the order a label was bought for: the Veeqo order itself when it is a Shopify order, plus
     * any Shopify copy of the same marketplace order (same order number and ZIP).
     *
     * @return list<string>
     */
    private function shopifyOrderIdsFor(string $orderId, string $orderNumber, string $zip): array
    {
        $payload = Cache::get(self::ORDERS_CACHE) ?: Cache::get(self::ORDERS_CACHE.'_stale');
        $rows = (array) ($payload['rows'] ?? []);
        if ($rows === []) {
            return [];
        }
        $rows = $this->linkLooseShopifyCopies($this->attachMarketplaceOrigin($rows));
        $me = null;
        foreach ($rows as $r) {
            if ((string) ($r['order_id'] ?? '') === $orderId && $orderId !== '') {
                $me = $r;
                break;
            }
        }
        $key = $me !== null ? (string) ($me['order_key'] ?? '') : self::orderKey($orderNumber);
        $zip5 = self::zip5($me !== null ? (string) ($me['zip'] ?? '') : $zip);
        $ids = [];
        foreach ($rows as $r) {
            if (($r['channel_type'] ?? '') !== 'shopify') {
                continue;
            }
            $same = ((string) ($r['order_id'] ?? '') === $orderId && $orderId !== '')
                || ($key !== '' && (string) ($r['order_key'] ?? '') === $key && self::zip5((string) ($r['zip'] ?? '')) === $zip5);
            if (! $same) {
                continue;
            }
            foreach ((array) ($r['remote_ids'] ?? []) as $rid) {
                if (preg_match('/^\d{8,}$/', (string) $rid) === 1) {
                    $ids[(string) $rid] = true;
                    break;
                }
            }
        }

        return array_keys($ids);
    }

    public function purchases()
    {
        if (! Schema::hasTable('shipping_label_purchases')) {
            return response()->json(['data' => []]);
        }
        $list = ShippingLabelPurchase::query()->latest('id')->limit(500)->get();
        // Labels bought before SKUs were saved: fill them in from the orders list when the order is still there.
        if (Schema::hasColumn('shipping_label_purchases', 'skus')) {
            foreach ($list as $r) {
                if (trim((string) $r->skus) === '' && $r->order_id) {
                    $found = $this->skusOfOrder((string) $r->order_id);
                    if ($found !== '') {
                        $r->skus = $found;
                        $r->save();
                    }
                }
            }
        }
        $rows = $list->map(fn ($r) => $this->purchaseRow($r))->all();

        return response()->json(['data' => $rows]);
    }

    /**
     * Delete failed purchase attempts from the Purchased labels list. Bought labels are never touched.
     * ids = the rows to remove; no ids = every failed row.
     */
    public function removeFailed(Request $request)
    {
        if (! Schema::hasTable('shipping_label_purchases')) {
            return response()->json(['ok' => true, 'removed' => 0]);
        }
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', [])), fn ($i) => $i > 0));
        $q = ShippingLabelPurchase::query()->where('status', '!=', 'purchased');
        if ($ids !== []) {
            $q->whereIn('id', $ids);
        }
        $removed = $q->delete();

        return response()->json(['ok' => true, 'removed' => $removed]);
    }

    /** @var array<string, string>|null Veeqo order id => "SKU x2, SKU" from the orders list */
    private ?array $skuIndex = null;

    private function skusOfOrder(string $orderId): string
    {
        if ($orderId === '') {
            return '';
        }
        if ($this->skuIndex === null) {
            $this->skuIndex = [];
            $payload = Cache::get(self::ORDERS_CACHE) ?: Cache::get(self::ORDERS_CACHE.'_stale');
            foreach ((array) ($payload['rows'] ?? []) as $row) {
                $parts = [];
                foreach ((array) ($row['item_lines'] ?? []) as $l) {
                    $sku = trim((string) ($l['sku'] ?? ''));
                    if ($sku !== '') {
                        $parts[] = $sku.((int) ($l['qty'] ?? 1) > 1 ? ' x'.(int) $l['qty'] : '');
                    }
                }
                if ($parts !== []) {
                    $this->skuIndex[(string) ($row['order_id'] ?? '')] = mb_substr(implode(', ', $parts), 0, 500);
                }
            }
        }

        return $this->skuIndex[$orderId] ?? '';
    }

    /**
     * "SKU * qty" lines of an order, for the text GOFO prints on the waybill.
     *
     * @return list<string>
     */
    private function skuQtyLinesOfOrder(string $orderId): array
    {
        if ($orderId === '') {
            return [];
        }
        $payload = Cache::get(self::ORDERS_CACHE) ?: Cache::get(self::ORDERS_CACHE.'_stale');
        foreach ((array) ($payload['rows'] ?? []) as $row) {
            if ((string) ($row['order_id'] ?? '') !== $orderId) {
                continue;
            }
            $lines = [];
            foreach ((array) ($row['item_lines'] ?? []) as $l) {
                $sku = trim((string) ($l['sku'] ?? ''));
                if ($sku !== '') {
                    $lines[] = $sku.' * '.max(1, (int) ($l['qty'] ?? 1));
                }
            }

            return $lines;
        }

        return [];
    }

    /** Save label bytes next to the purchase record. */
    private function storeLabelFile(ShippingLabelPurchase $record, string $bytes, string $ext): bool
    {
        if ($bytes === '') {
            return false;
        }
        // The real format wins over what the carrier says it is.
        if (str_starts_with($bytes, '%PDF')) {
            $ext = 'pdf';
        } elseif (str_starts_with($bytes, "\x89PNG")) {
            $ext = 'png';
        } elseif (str_starts_with($bytes, 'GIF8')) {
            $ext = 'gif';
        } else {
            $ext = in_array($ext, ['pdf', 'gif', 'png'], true) ? $ext : 'pdf';
        }
        $path = 'shipping-labels/'.$record->id.'.'.$ext;
        Storage::disk('local')->put($path, $bytes);
        $record->label_path = $path;
        $record->save();

        return true;
    }

    /** Download a label that only exists as a link (Veeqo, Shippo, FedEx) and keep a copy. */
    private function storeLabelFromUrl(ShippingLabelPurchase $record): bool
    {
        $url = trim((string) $record->label_url);
        if ($url === '') {
            return false;
        }
        try {
            $req = \Illuminate\Support\Facades\Http::withoutVerifying()->timeout(25)->retry(2, 800, throw: false);
            if (str_contains((string) parse_url($url, PHP_URL_HOST), 'veeqo')) {
                $req = $req->withHeaders(['x-api-key' => trim((string) config('services.veeqo.api_key', ''))]);
            }
            $res = $req->get($url);
            if (! $res->successful() || $res->body() === '') {
                return false;
            }
            $type = strtolower((string) $res->header('Content-Type'));
            $ext = str_contains($type, 'png') ? 'png' : (str_contains($type, 'gif') ? 'gif' : 'pdf');
            // a web page (login or error) is not a label
            if (str_contains($type, 'html') || str_starts_with(ltrim($res->body()), '<')) {
                return false;
            }

            return $this->storeLabelFile($record, $res->body(), $ext);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Download labels of the given purchases (or all) as one ZIP file. */
    public function downloadAll(Request $request)
    {
        if (! Schema::hasTable('shipping_label_purchases')) {
            abort(404, 'No labels yet.');
        }
        @set_time_limit(300);
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $request->input('ids', '')))));
        $q = ShippingLabelPurchase::query()->where('status', 'purchased')->orderBy('id');
        $tracked = Schema::hasColumn('shipping_label_purchases', 'downloaded_at');
        // only_new = skip the labels that were already downloaded (they stay in the list and can be downloaded again on purpose).
        if ($request->boolean('only_new')) {
            if (! $tracked) {
                abort(422, 'Run php artisan migrate first: the downloaded column is missing, so new labels cannot be told apart yet.');
            }
            $q->whereNull('downloaded_at');
        }
        if ($ids !== []) {
            $q->whereIn('id', array_slice($ids, 0, 1000));
        } else {
            $q->limit(1000);
        }
        $rows = $q->get();

        $dir = storage_path('app/tmp');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $zipPath = $dir.'/labels-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.zip';
        $zip = new \ZipArchive;
        if ($zip->open($zipPath, \ZipArchive::CREATE) !== true) {
            abort(500, 'Could not create the ZIP file.');
        }
        $added = 0;
        $used = [];
        $packed = [];
        foreach ($rows as $r) {
            if ((! $r->label_path || ! Storage::disk('local')->exists($r->label_path)) && $r->label_url) {
                $this->storeLabelFromUrl($r);
            }
            if (! $r->label_path || ! Storage::disk('local')->exists($r->label_path)) {
                continue;
            }
            $ext = strtolower(pathinfo($r->label_path, PATHINFO_EXTENSION)) ?: 'pdf';
            $skuPart = mb_substr(trim((string) ($r->skus ?? '')), 0, 40);
            $base = preg_replace('/[^A-Za-z0-9._-]+/', '_', trim(($r->order_number ?: 'order'.$r->id).'_'.$skuPart.'_'.($r->carrier ?: '').'_'.($r->tracking_number ?: ''), '_')) ?: 'label'.$r->id;
            $base = trim((string) preg_replace('/_+/', '_', $base), '_');
            $name = $base.'.'.$ext;
            for ($n = 2; isset($used[$name]); $n++) {
                $name = $base.'-'.$n.'.'.$ext;
            }
            $used[$name] = true;
            $zip->addFile(Storage::disk('local')->path($r->label_path), $name);
            $added++;
            $packed[] = $r->id;
        }
        if ($added === 0) {
            $zip->close();
            @unlink($zipPath);
            abort(404, $request->boolean('only_new') ? 'There are no new labels to download: every label in this list was downloaded before.' : 'None of the selected purchases has a label file stored.');
        }
        $zip->close();
        // Remember what went into this ZIP, so the next 'download new' leaves these labels out.
        if ($tracked && $packed !== []) {
            try {
                ShippingLabelPurchase::query()->whereIn('id', $packed)->update(['downloaded_at' => now(), 'downloaded_count' => \Illuminate\Support\Facades\DB::raw('downloaded_count + 1')]);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->download($zipPath, 'labels-'.date('Y-m-d-His').'.zip')->deleteFileAfterSend(true);
    }

    /** Mark labels as downloaded (state "downloaded") or as new again (state "new"). Nothing is deleted. */
    public function markDownloaded(Request $request)
    {
        if (! Schema::hasTable('shipping_label_purchases') || ! Schema::hasColumn('shipping_label_purchases', 'downloaded_at')) {
            return response()->json(['ok' => false, 'message' => 'Run php artisan migrate first (the downloaded column is missing).'], 422);
        }
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:2000',
            'ids.*' => 'integer',
            'state' => 'required|in:downloaded,new',
        ]);
        $q = ShippingLabelPurchase::query()->where('status', 'purchased')->whereIn('id', $data['ids']);
        $n = $data['state'] === 'downloaded'
            ? $q->whereNull('downloaded_at')->update(['downloaded_at' => now()])
            : $q->update(['downloaded_at' => null]);

        return response()->json(['ok' => true, 'changed' => $n, 'message' => $n.' label'.($n === 1 ? '' : 's').' marked as '.($data['state'] === 'downloaded' ? 'downloaded' : 'new').'.']);
    }
    public function label(int $id)
    {
        $row = ShippingLabelPurchase::query()->findOrFail($id);
        // Older purchases only kept a link: save the file the first time it is opened.
        if ((! $row->label_path || ! Storage::disk('local')->exists($row->label_path)) && $row->label_url) {
            $this->storeLabelFromUrl($row);
        }
        if ($row->label_path && Storage::disk('local')->exists($row->label_path)) {
            $type = match (strtolower(pathinfo($row->label_path, PATHINFO_EXTENSION))) {
                'gif' => 'image/gif',
                'png' => 'image/png',
                default => 'application/pdf',
            };

            return response()->file(Storage::disk('local')->path($row->label_path), ['Content-Type' => $type]);
        }
        if ($row->label_url) {
            return redirect()->away($row->label_url);
        }
        abort(404, 'This purchase has no label file stored (Veeqo keeps its labels inside Veeqo).');
    }

    /** @return array<string, mixed> */
    private function purchaseRow(ShippingLabelPurchase $r): array
    {
        return [
            'id' => $r->id, 'created_at' => optional($r->created_at)->format('Y-m-d H:i'), 'order_number' => $r->order_number, 'skus' => (string) ($r->skus ?? ''),
            'provider' => $r->provider, 'carrier' => $r->carrier, 'service' => $r->service, 'amount' => $r->amount,
            'cheapest_amount' => $r->cheapest_amount, 'tracking_number' => $r->tracking_number, 'status' => $r->status,
            'error' => $r->error, 'to_name' => $r->to_name, 'to_zip' => $r->to_zip,
            'shopify_status' => (string) ($r->shopify_status ?? ''), 'shopify_note' => (string) ($r->shopify_note ?? ''),
            'downloaded_at' => $r->downloaded_at ? \Illuminate\Support\Carbon::parse($r->downloaded_at)->format('Y-m-d H:i') : '',
            'downloaded_count' => (int) ($r->downloaded_count ?? 0),
            'has_label' => (bool) ($r->label_path || $r->label_url),
            'label_href' => ($r->label_path || $r->label_url) ? route('label.studio.label', $r->id) : null,
        ];
    }

    /** @return array<string, string> */
    private function warehouseFor(int $allocationId): array
    {
        if ($allocationId <= 0) {
            return [];
        }
        $hit = Cache::get(self::ORDERS_CACHE) ?: Cache::get(self::ORDERS_CACHE.'_stale');
        foreach ((array) ($hit['rows'] ?? []) as $row) {
            if ((int) ($row['allocation_id'] ?? 0) === $allocationId) {
                return (array) ($row['warehouse'] ?? []);
            }
        }

        return [];
    }

    /**
     * The real order number: "#TT2-577783990475330448" (Shopify copy) and "577783990475330448" (TikTok) are one order.
     */
    public static function orderKey(string $number): string
    {
        $n = strtoupper(trim($number));
        $n = ltrim($n, '#');
        // Shopify copies of marketplace orders carry a channel prefix such as TT2-, TT1-, AMZ-, EB2-.
        if (preg_match('/^[A-Z]{1,6}\d{0,2}-(.{6,})$/', $n, $m) === 1 && preg_match('/\d/', $m[1]) === 1) {
            $n = $m[1];
        }

        return preg_replace('/\s+/', '', $n) ?? $n;
    }

    /**
     * The marketplace a Veeqo channel stands for. Channel names are seller accounts or short names, so they are
     * normalised: Kaneer Kaur / Ebay 3 => eBay 3, AmarjitK / "eBay channel" => eBay 1, ProLight / Ebay 2 => eBay 2.
     * Manual channels (Phone, Reship, a store) and anything unknown keep their own name.
     */
    public static function marketplaceName(string $channel, string $type = ''): string
    {
        $c = strtolower(trim($channel));
        if ($c === '') {
            return $channel;
        }
        $map = [
            '/kaneer|\bebay\s*3\b|ebay3/' => 'eBay 3',
            '/prolight|\bebay\s*2\b|ebay2/' => 'eBay 2',
            '/amarjit|\bebay\s*1\b|ebay1|^ebay( channel)?$/' => 'eBay 1',
            '/tik\s*-?tok.*\b2\b|tiktok2/' => 'TikTok Shop 2',
            '/tik\s*-?tok/' => 'TikTok Shop',
            '/temu.*\b2\b|temu2/' => 'Temu 2',
            '/temu.*\b3\b|temu3/' => 'Temu 3',
            '/temu/' => 'Temu 1',
            '/amazon/' => 'Amazon',
            '/walmart/' => 'Walmart',
            '/wayfair/' => 'Wayfair',
            '/faire/' => 'Faire',
            '/newegg/' => 'Newegg',
            '/best\s*buy/' => 'Best Buy',
            '/macy/' => "Macy's",
            '/reverb/' => 'Reverb',
            '/doba/' => 'Doba',
            '/shein/' => 'Shein',
            '/purchasing\s*power/' => 'Purchasing Power',
            '/ali\s*express/' => 'AliExpress',
            '/alibaba/' => 'Alibaba',
        ];
        foreach ($map as $pattern => $name) {
            if (preg_match($pattern, $c) === 1) {
                return $name;
            }
        }
        $t = strtolower($type);
        if (str_contains($t, 'amazon')) {
            return 'Amazon';
        }
        if (str_contains($t, 'ebay')) {
            return 'eBay';
        }

        return $channel;
    }

    /** @return list<string> every channel name connected in Veeqo */
    private function veeqoChannelNames(): array
    {
        $names = Cache::get('label_studio_veeqo_channels');
        if (is_array($names)) {
            return $names;
        }
        $names = [];
        $api = app(VeeqoApiService::class);
        foreach (['/channels', '/stores'] as $path) {
            $res = $api->request('GET', $path);
            $list = is_array($res['data'] ?? null) ? $res['data'] : [];
            foreach ($list as $ch) {
                if (is_array($ch) && trim((string) ($ch['name'] ?? '')) !== '') {
                    $names[] = trim((string) $ch['name']);
                }
            }
            if ($names !== []) {
                break;
            }
        }
        $names = array_values(array_unique($names));
        if ($names !== []) {
            Cache::put('label_studio_veeqo_channels', $names, now()->addHours(2));
        }

        return $names;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function attachMarketplaceOrigin(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if ($row['channel_type'] === 'shopify') {
                foreach ($row['remote_ids'] as $id) {
                    $ids[$id] = true;
                }
            }
        }
        $claims = [];
        if ($ids !== [] && Schema::hasTable('marketplace_shopify_order_claims')) {
            try {
                foreach (\Illuminate\Support\Facades\DB::table('marketplace_shopify_order_claims')
                    ->whereIn('shopify_order_id', array_keys($ids))->get(['channel', 'ref', 'shopify_order_id']) as $claim) {
                    $claims[(string) $claim->shopify_order_id][] = $claim;
                }
            } catch (\Throwable) {
                $claims = [];
            }
        }
        $labels = [];
        try {
            foreach (app(\App\Services\Support\AllMarketplaceChannelRegistry::class)->channels() as $c) {
                $labels[strtolower((string) $c['key'])] = (string) $c['label'];
            }
        } catch (\Throwable) {
            // labels fall back to the claim channel key
        }
        $labels += ['ebay1' => 'eBay 1', 'tiktok' => 'TikTok Shop', 'purchasingpower' => 'Purchasing Power'];

        foreach ($rows as &$row) {
            $row['marketplace'] = '';
            $row['marketplace_ref'] = '';
            foreach ($row['remote_ids'] as $id) {
                if (! isset($claims[$id])) {
                    continue;
                }
                $claim = $claims[$id][0];
                $key = self::claimKey((string) $claim->channel);
                $row['marketplace'] = $labels[$key] ?? ucwords(str_replace(['_', '-'], ' ', $key));
                $row['marketplace_ref'] = (string) $claim->ref;
                // The marketplace's own order number is the real key: it merges with a direct marketplace copy.
                $refKey = self::orderKey((string) $claim->ref);
                if ($refKey !== '') {
                    $row['order_key'] = $refKey;
                }
                break;
            }
            // TikTok copies on Shopify are named #TT-{id} / #TT2-{id} even when no claim row exists.
            if ($row['marketplace'] === '' && $row['channel_type'] === 'shopify' && preg_match('/^#?TT(2)?-/i', (string) $row['number'], $m) === 1) {
                $row['marketplace'] = ! empty($m[1]) ? 'TikTok Shop 2' : 'TikTok Shop';
            }
            // Veeqo channels are often named after the seller account ("Kaneer Kaur" = eBay 3): show the marketplace.
            if ($row['marketplace'] === '') {
                $named = self::marketplaceName($row['channel'], (string) ($row['channel_type'] ?? ''));
                if ($named !== $row['channel']) {
                    $row['marketplace'] = $named;
                }
            }
            // Last resort: the order number itself (Amazon 111-1111111-1111111, eBay 11-11111-11111).
            if ($row['marketplace'] === '' && $row['channel_type'] === 'shopify') {
                $probe = (string) ($row['marketplace_ref'] ?: ($row['remote_ids'][3] ?? ''));
                if (preg_match('/^\d{3}-\d{7}-\d{7}$/', $probe) === 1) {
                    $row['marketplace'] = 'Amazon';
                } elseif (preg_match('/^\d{2}-\d{5}-\d{5}$/', $probe) === 1) {
                    $row['marketplace'] = 'eBay';
                }
            }
            $row['channel_display'] = $row['marketplace'] !== '' ? $row['marketplace'] : $row['channel'];
            $row['via'] = ($row['marketplace'] !== '' && $row['marketplace'] !== $row['channel'] && stripos($row['channel'], $row['marketplace']) === false) ? $row['channel'] : '';
        }
        unset($row);

        return $rows;
    }

    /**
     * A Shopify copy of a marketplace order that has no order-claim link (so it cannot be matched by number) is still
     * the same order when the marketplace copy has the same customer name, ZIP and items within a few days.
     * Such a Shopify row takes the marketplace order's key, so the two merge into one row (marketplace copy wins).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function linkLooseShopifyCopies(array $rows): array
    {
        $sig = static function (array $r): string {
            $name = preg_replace('/[^a-z]/', '', strtolower((string) ($r['name'] ?? ''))) ?? '';
            $lines = [];
            foreach ((array) ($r['item_lines'] ?? []) as $l) {
                $s = strtoupper(preg_replace('/\s+/', ' ', trim((string) ($l['sku'] ?? ''))) ?? '');
                if ($s !== '') {
                    $lines[] = $s.'x'.(int) ($l['qty'] ?? 1);
                }
            }
            sort($lines);
            $zip = self::zip5((string) ($r['zip'] ?? ''));
            if ($name === '' || $zip === '' || $lines === []) {
                return '';
            }

            return $name.'|'.$zip.'|'.implode(',', $lines);
        };

        $market = [];
        foreach ($rows as $r) {
            if (($r['channel_type'] ?? '') !== 'shopify' && ($r['order_key'] ?? '') !== '') {
                $s = $sig($r);
                if ($s !== '') {
                    $market[$s][] = $r;
                }
            }
        }
        if ($market === []) {
            return $rows;
        }
        foreach ($rows as &$r) {
            if (($r['channel_type'] ?? '') !== 'shopify') {
                continue;
            }
            $s = $sig($r);
            if ($s === '' || empty($market[$s])) {
                continue;
            }
            $mine = strtotime((string) ($r['created_at'] ?? '')) ?: 0;
            foreach ($market[$s] as $m) {
                $theirs = strtotime((string) ($m['created_at'] ?? '')) ?: 0;
                if ($mine === 0 || $theirs === 0 || abs($mine - $theirs) <= 4 * 86400) {
                    $r['order_key'] = $m['order_key'];
                    if (($r['marketplace'] ?? '') === '') {
                        $r['marketplace'] = (string) ($m['marketplace'] ?? '');
                        $r['channel_display'] = (string) ($m['channel_display'] ?? $r['channel_display'] ?? '');
                    }
                    break;
                }
            }
        }
        unset($r);

        return $rows;
    }

    private static function zip5(string $zip): string
    {
        return substr(preg_replace('/\D/', '', $zip) ?? '', 0, 5);
    }

    /** A label bought earlier for this order (by Veeqo id, or by the real order number going to the same ZIP). */
    private function existingPurchase(string $orderId, string $orderNumber, string $zip = ''): ?ShippingLabelPurchase
    {
        $q = ShippingLabelPurchase::query()->where('status', 'purchased');
        $key = self::orderKey($orderNumber);
        $q->where(function ($w) use ($orderId, $key) {
            if ($orderId !== '') {
                $w->orWhere('order_id', $orderId);
            }
            if ($key !== '') {
                $w->orWhere('order_number', 'like', '%'.$key.'%');
            }
            $w->orWhereRaw('1 = 0');
        });
        foreach ($q->latest('id')->limit(50)->get() as $p) {
            if (($orderId !== '' && (string) $p->order_id === $orderId)
                || ($key !== '' && self::orderKey((string) $p->order_number) === $key && self::zip5((string) $p->to_zip) === self::zip5($zip))) {
                return $p;
            }
        }

        return null;
    }

    /** One order, read fresh from Veeqo with its complete delivery address. */
    public function order(string $id, VeeqoApiService $veeqo)
    {
        $res = $veeqo->getOrder($id);
        if (empty($res['ok']) || ! is_array($res['data'] ?? null)) {
            return response()->json(['ok' => false, 'message' => 'Veeqo: '.($res['msg'] ?? 'could not read the order')], 502);
        }
        $row = $this->orderRow($res['data']);
        if ($row === null) {
            return response()->json(['ok' => false, 'message' => 'This order has no delivery address in Veeqo.'], 404);
        }

        return response()->json(['ok' => true, 'order' => $row]);
    }

    /** @param array<string, mixed> $wh  @return array<string, string> */
    private function normalizeWarehouse(array $wh): array
    {
        return array_filter([
            'name' => (string) ($wh['name'] ?? ''), 'street1' => (string) ($wh['address_line_1'] ?? $wh['address1'] ?? $wh['street'] ?? ''),
            'street2' => (string) ($wh['address_line_2'] ?? $wh['address2'] ?? ''), 'city' => (string) ($wh['city'] ?? ''),
            'state' => (string) ($wh['region'] ?? $wh['state'] ?? ''), 'zip' => (string) ($wh['post_code'] ?? $wh['postcode'] ?? $wh['postal_code'] ?? $wh['zip'] ?? ''),
            'country' => (string) ($wh['country'] ?? ''), 'phone' => (string) ($wh['phone'] ?? ''),
        ], static fn ($v) => $v !== '');
    }

    /** @return array{by_id: array<string, array<string,string>>, default: array<string,string>} */
    private function veeqoWarehouses(): array
    {
        $cached = Cache::get('label_studio_veeqo_warehouses');
        if (is_array($cached) && ! empty($cached['by_id'])) {
            return $cached;
        }
        $fresh = (function () {
            $res = app(VeeqoApiService::class)->request('GET', '/warehouses');
            $list = is_array($res['data'] ?? null) ? $res['data'] : [];
            $by = [];
            $default = [];
            foreach ($list as $wh) {
                if (! is_array($wh)) {
                    continue;
                }
                $norm = $this->normalizeWarehouse($wh);
                if (empty($norm['zip'])) {
                    continue;
                }
                $by[(string) ($wh['id'] ?? count($by))] = $norm;
                $default = $default ?: $norm;
            }

            return ['by_id' => $by, 'default' => $default];
        })();
        if (! empty($fresh['by_id'])) {
            Cache::put('label_studio_veeqo_warehouses', $fresh, now()->addHours(6));
        }

        return $fresh;
    }

    /**
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>|null
     */
    /**
     * Weight and size of one SKU exactly as /shipping-master shows them (product_master Values):
     * actual = Itm wt ACT; declared weight / L / W / H = the Decl field, or the ACT field when Decl is empty.
     *
     * @return array{actual_oz: float, decl_oz: float, length: float, width: float, height: float, act_length: float, act_width: float, act_height: float, ship: float, temu_ship: float}
     */
    private function shippingMasterParcel(string $sku): array
    {
        $values = [];
        try {
            $pm = ProductMaster::findByCompactSku($sku);
            $v = $pm ? $pm->Values : [];
            if (is_string($v)) {
                $v = json_decode($v, true);
            }
            $values = is_array($v) ? $v : [];
        } catch (\Throwable) {
            $values = [];
        }
        $num = static function (string $key) use ($values): float {
            $raw = $values[$key] ?? null;
            if (is_string($raw)) {
                $raw = str_replace(',', '', trim($raw));
            }

            return is_numeric($raw) && (float) $raw > 0 ? (float) $raw : 0.0;
        };

        $actLb = $num('wt_act');
        if ($actLb <= 0) {
            $actLb = $num('wt_act_kg') * 2.2046226;
        }
        $declLb = $num('wt_decl');
        if ($declLb <= 0) {
            $declLb = $actLb;
        }
        // Ship / Temu ship as /shipping-master shows them. The stored values already include the O-Size / PR charges
        // (they are written as slab base + charges), so only rebuild the total when the slab base is stored separately.
        $oSize = $num('o_size_charge');
        $pr = $num('pr_charge');
        $shipBase = $num('ship_base');
        $shipTotal = $shipBase > 0 ? $shipBase + $oSize + $pr : $num('ship');
        $temuBase = $num('temu_ship_base');
        if ($temuBase > 0) {
            $temuTotal = $temuBase + $oSize;
        } else {
            $temuRaw = $num('temu_ship');
            $labelType = strtolower((string) preg_replace('/[\s_-]+/', '', (string) ($values['label_type'] ?? '')));
            $half = $labelType === 'osize' ? round($oSize * 0.5, 2) : 0.0;
            $temuTotal = $temuRaw > 0 ? ($temuRaw - $half) + $oSize : 0.0;
        }
        $labelQty = $values['label_qty'] ?? null;
        $out = ['label_qty' => is_numeric($labelQty) && (int) $labelQty > 0 ? (int) $labelQty : 0, 'ship' => $shipTotal, 'temu_ship' => $temuTotal, 'actual_oz' => $actLb * 16, 'decl_oz' => $declLb * 16, 'length' => 0.0, 'width' => 0.0, 'height' => 0.0, 'act_length' => 0.0, 'act_width' => 0.0, 'act_height' => 0.0];
        foreach (['length' => 'l', 'width' => 'w', 'height' => 'h'] as $name => $key) {
            $d = $num($key.'_decl');
            $out[$name] = $d > 0 ? $d : $num($key);
            $out['act_'.$name] = $num($key); // the item size as measured (Item L / W / H IN), no Decl fallback
        }

        // Nothing on the SKU itself (for example a combo SKU): use the same fallback Dim/Wt Master uses.
        if ($out['decl_oz'] <= 0 || ($out['length'] <= 0 && $out['width'] <= 0 && $out['height'] <= 0)) {
            try {
                $pkg = ListingManagerAmazonHydrator::dimWtPackage($sku);
            } catch (\Throwable) {
                $pkg = [];
            }
            $oz = ((float) ($pkg['weight_lb'] ?? 0)) * 16 + (float) ($pkg['weight_oz'] ?? 0);
            if ($out['decl_oz'] <= 0 && $oz > 0) {
                $out['decl_oz'] = $oz;
                $out['actual_oz'] = $out['actual_oz'] > 0 ? $out['actual_oz'] : $oz;
            }
            if ($out['length'] <= 0 && $out['width'] <= 0 && $out['height'] <= 0) {
                foreach (['length', 'width', 'height'] as $k) {
                    $out[$k] = (float) ($pkg[$k] ?? 0);
                }
            }
        }

        return $out;
    }

    /** @var array<string, float|null> */
    private array $invMemo = [];

    /** Shopify ON HAND for a SKU (shopify_skus.on_hand, not the available-to-sell figure); null when the SKU is not there. */
    private function shopifyInv(string $sku): ?float
    {
        $key = strtoupper(trim(str_replace("\u{00a0}", ' ', $sku)));
        if (array_key_exists($key, $this->invMemo)) {
            return $this->invMemo[$key];
        }
        $val = null;
        try {
            if (Schema::hasTable('shopify_skus')) {
                $row = ShopifySku::query()->whereIn('sku', array_values(array_unique([$sku, str_replace(' ', "\u{00a0}", $sku), trim($sku)])))->first(['on_hand', 'available_to_sell', 'committed', 'unavailable']);
                // On hand as Shopify counts it; when that field is empty it is available + committed + unavailable.
                $raw = $row?->on_hand ?? ($row && $row->available_to_sell !== null
                    ? (int) $row->available_to_sell + (int) $row->committed + (int) $row->unavailable
                    : null);
                $val = $raw === null ? null : (float) $raw;
            }
        } catch (\Throwable) {
            $val = null;
        }

        return $this->invMemo[$key] = $val;
    }

    /**
     * Weight, size, SKU list and stock of an order's lines, from Shipping Master.
     *
     * @param  list<array{sku: string, qty: int, title: string}>  $lines
     * @return array<string, mixed>
     */
    private function parcelFromLines(array $lines): array
    {
        $items = [];
        $skus = [];
        $weightOz = 0.0;
        $actualOz = 0.0;
        $inv = null;
        $invShort = false;
        $actDims = ['length' => 0.0, 'width' => 0.0, 'height' => 0.0];
        $shipSum = 0.0;
        $temuSum = 0.0;
        $labelQtySum = 0;
        $dims = ['length' => 0.0, 'width' => 0.0, 'height' => 0.0];
        $masterMissing = false;
        foreach ($lines as $line) {
            $sku = trim((string) ($line['sku'] ?? ''));
            $qty = max(1, (int) ($line['qty'] ?? 1));
            $items[] = ['sku' => $sku, 'qty' => $qty, 'title' => mb_substr((string) ($line['title'] ?? ''), 0, 80)];
            if ($sku === '') {
                $masterMissing = true;

                continue;
            }
            $skus[] = $sku.($qty > 1 ? ' x'.$qty : '');
            // Same data as /shipping-master: the rate is priced on the Declared columns (Decl, or ACT when Decl is empty).
            $pkg = $this->shippingMasterParcel($sku);
            if ($pkg['decl_oz'] <= 0) {
                $masterMissing = true;
            }
            // ON HAND = Shopify on-hand stock (not available). The order shows its tightest SKU.
            $skuInv = $this->shopifyInv($sku);
            if ($skuInv !== null) {
                $inv = $inv === null ? $skuInv : min($inv, $skuInv);
                if ($skuInv < $qty) {
                    $invShort = true;
                }
            }
            $labelQtySum += (int) $pkg['label_qty'];
            $shipSum += $pkg['ship'] * $qty;
            $temuSum += $pkg['temu_ship'] * $qty;
            $weightOz += $pkg['decl_oz'] * $qty;
            $actualOz += $pkg['actual_oz'] * $qty;
            foreach (['length', 'width', 'height'] as $k) {
                $dims[$k] = max($dims[$k], $pkg[$k]);
                $actDims[$k] = max($actDims[$k], $pkg['act_'.$k]);
            }
        }

        return compact('items', 'skus', 'weightOz', 'actualOz', 'inv', 'invShort', 'actDims', 'shipSum', 'temuSum', 'labelQtySum', 'dims', 'masterMissing');
    }

    private function usesVeeqo(): bool
    {
        return strtolower((string) config('services.label_studio.source', 'marketplaces')) === 'veeqo';
    }

    /**
     * The order list without Veeqo: marketplace orders first, then the Shopify orders that are not copies of them.
     *
     * @return array{rows: list<array<string, mixed>>, error: ?string}
     */
    private function marketplaceSourceRows(): array
    {
        $src = $this->withoutExcludedChannels(app(\App\Services\Shipping\LabelStudioOrderSource::class)->fetch(90));
        $rows = [];
        foreach ($src['marketplace'] as $m) {
            try {
                $rows[] = $this->marketplaceOrderRow($m);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        foreach ($src['shopify'] as $o) {
            try {
                if (($row = $this->shopifyOrderRow($o)) !== null) {
                    $rows[] = $row;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
        // Delivery address, in this order (each step only touches rows that still have none):
        //   1. the marketplace's own data: saved orders (Best Buy, Macy's, Wayfair, Doba, Newegg, eBay) or its API (Amazon, Temu)
        //   2. the Shopify copy of the same order
        //   3. Veeqo, last resort
        $veeqoNote = null;
        $this->liveLeft = 12;
        $this->liveDeadline = microtime(true) + 40;
        $rows = $this->fillAddressesFromMarketplaceTables($rows);
        $rows = $this->fillAddressesFromTikTok($rows);
        $rows = $this->fillAddressesFromDetailService($rows, 'newegg', \App\Models\NeweggOrderMetric::class, \App\Services\MarketplaceManager\NeweggOrderDetailService::class, 'newegg_order_metrics', '/^\d{6,}$/');
        $rows = $this->fillAddressesFromDetailService($rows, 'shein', \App\Models\SheinOrderMetric::class, \App\Services\MarketplaceManager\SheinOrderDetailService::class, 'shein_order_metrics', '/^[A-Za-z0-9-]{6,}$/');
        $rows = $this->fillAddressesFromNewegg($rows);
        $rows = $this->fillAddressesFromAmazon($rows);
        $rows = $this->fillAddressesFromTemu($rows, 10);
        $rows = $this->shareAddressWithCopies($rows);
        $rows = $this->fillAddressesFromVeeqo($rows, $veeqoNote);
        $rows = $this->shareAddressWithCopies($rows);

        [$rows, $hidden] = $this->dropCancelledOrders($rows);

        $errors = array_values(array_filter([$src['error'], $src['shopify_error'], $veeqoNote,
            $hidden === [] ? null : 'Not listed because the marketplace cancelled / refunded them: '.implode(', ', array_slice($hidden, 0, 8)).(count($hidden) > 8 ? ' ...' : '').'.']));

        return ['rows' => $rows, 'error' => $errors === [] ? null : implode(' ', $errors)];
    }

    /** Marketplaces that are not shipped from Label Studio (matched on the channel name without spaces / punctuation). */
    private const EXCLUDED_CHANNELS = '/^(temu\d*|topdawg|fluf|depop|vinted)/';

    /**
     * Temu, TopDawg, Fluf (Depop / Vinted) and Doba "pickup with a prepaid label" orders do not get labels here: the marketplace
     * orders are removed, and so are their Shopify copies (found by the link to the order, the order claim, or the Shopify
     * order's source / tags / note / placeholder customer name).
     *
     * @param  array{marketplace: list<array<string, mixed>>, shopify: list<array<string, mixed>>, error: ?string, shopify_error: ?string}  $src
     * @return array{marketplace: list<array<string, mixed>>, shopify: list<array<string, mixed>>, error: ?string, shopify_error: ?string}
     */
    private function withoutExcludedChannels(array $src): array
    {
        $norm = static fn (string $s): string => preg_replace('/[^a-z0-9]/', '', strtolower($s)) ?? '';

        // Doba orders that are "Pickup with a prepaid label" (the buyer supplies the label)
        $dobaRefs = [];
        foreach ($src['marketplace'] as $m) {
            if ($norm((string) ($m['mm_slug'] ?? '')) === 'doba') {
                $dobaRefs[] = trim((string) ($m['order_id'] ?? ''));
            }
        }
        foreach ($src['shopify'] as $o) {
            if (self::claimKey((string) ($o['claim_channel'] ?? '')) === 'doba') {
                $dobaRefs[] = trim((string) ($o['claim_ref'] ?? ''));
            }
        }
        $dobaRefs = array_values(array_unique(array_filter($dobaRefs, static fn ($v) => $v !== '')));
        $prepaid = [];
        if ($dobaRefs !== []) {
            try {
                if (Schema::hasTable('doba_daily_data') && Schema::hasColumn('doba_daily_data', 'order_type')) {
                    foreach (array_chunk($dobaRefs, 300) as $chunk) {
                        foreach (DB::table('doba_daily_data')->whereRaw('LOWER(order_type) LIKE ?', ['%prepaid label%'])
                            ->where(function ($w) use ($chunk) {
                                $w->whereIn('order_no', $chunk)->orWhereIn('platform_order_no', $chunk);
                            })->get(['order_no', 'platform_order_no']) as $d) {
                            foreach ([(string) $d->order_no, (string) $d->platform_order_no] as $k) {
                                if (trim($k) !== '') {
                                    $prepaid[strtolower(trim($k))] = true;
                                }
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $dropShopify = [];
        $market = [];
        foreach ($src['marketplace'] as $m) {
            $slug = $norm((string) ($m['mm_slug'] ?? ''));
            $drop = preg_match(self::EXCLUDED_CHANNELS, $slug) === 1
                || ($slug === 'doba' && isset($prepaid[strtolower(trim((string) ($m['order_id'] ?? '')))]));
            if ($drop) {
                if (! empty($m['shopify_id'])) {
                    $dropShopify[(string) $m['shopify_id']] = true;
                }

                continue;
            }
            $market[] = $m;
        }
        $src['marketplace'] = $market;

        $shop = [];
        foreach ($src['shopify'] as $o) {
            $claim = self::claimKey((string) ($o['claim_channel'] ?? ''));
            $attrs = implode(' ', array_map(static fn ($a) => is_array($a) ? (string) ($a['name'] ?? '') : '', (array) ($o['note_attributes'] ?? [])));
            $signals = ($o['source_name'] ?? '').' '.($o['tags'] ?? '').' '.($o['note'] ?? '').' '.$attrs;
            $custName = trim((string) ($o['customer']['first_name'] ?? '').' '.(string) ($o['customer']['last_name'] ?? ''));
            $shipName = trim((string) ($o['shipping_address']['name'] ?? ''));
            $drop = isset($dropShopify[(string) ($o['id'] ?? '')])
                || preg_match(self::EXCLUDED_CHANNELS, $norm($claim)) === 1
                || ($claim === 'doba' && isset($prepaid[strtolower(trim((string) ($o['claim_ref'] ?? '')))]))
                || preg_match('/temu|fluf|depop|vinted|top\s?dawg/i', $signals) === 1
                || preg_match('/^temu\b/i', $custName) === 1
                || preg_match('/^temu\b/i', $shipName) === 1;
            if (! $drop) {
                $shop[] = $o;
            }
        }
        $src['shopify'] = $shop;

        return $src;
    }

    /**
     * An order the marketplace cancelled or refunded (Temu CANCELED, eBay CANCELED / FULLY_REFUNDED, Newegg voided) must not get a
     * label, even though its Shopify copy is still open: those rows are left out. A Temu order still PENDING has no address yet
     * (Temu only releases it once the order moves on), and so is a TikTok order ON_HOLD: such rows say so instead of "no address yet".
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array<string, mixed>>, 1: list<string>} rows, and the labels of the hidden ones
     */
    private function dropCancelledOrders(array $rows): array
    {
        $out = [];
        $hidden = [];
        foreach ($rows as $r) {
            $type = (string) ($r['channel_type'] ?? '');
            $slug = $type;
            $ref = trim((string) ($r['number'] ?? ''));
            if ($type === 'shopify') {
                $slug = self::claimKey((string) ($r['claim_channel'] ?? ''));
                $ref = trim((string) ($r['claim_ref'] ?? ''));
            }
            $isTemu = isset(self::TEMU_ACCOUNTS[$slug]);
            $isEbay = preg_match('/^ebay[123]$/', $slug) === 1;
            $isTikTok = in_array($slug, ['tiktok', 'tiktok2'], true);
            if ($isTikTok && preg_match('/(\d{12,})/', $ref.' '.(string) ($r['number'] ?? ''), $mm) === 1) {
                $ref = $mm[1];
            }
            if ($ref === '' || (! $isTemu && ! $isEbay && ! $isTikTok && $slug !== 'newegg')) {
                $out[] = $r;

                continue;
            }
            $cancelled = false;
            $pending = false;
            $onHold = false;
            try {
                if ($isTemu) {
                    $model = self::TEMU_ACCOUNTS[$slug][0];
                    $status = strtoupper((string) $model::query()->where('parent_order_sn', strtoupper($ref))->value('parent_order_status_text'));
                    $cancelled = str_contains($status, 'CANCEL');
                    $pending = $status === 'PENDING';
                } elseif ($isTikTok) {
                    $model = $slug === 'tiktok2' ? \App\Models\Tiktok2Order::class : \App\Models\TiktokOrder::class;
                    $status = strtoupper((string) $model::query()->where('order_id', $ref)->value('order_status'));
                    $cancelled = str_contains($status, 'CANCEL');
                    $onHold = $status === 'ON_HOLD';
                } elseif ($isEbay && Schema::hasTable($slug.'_order_metrics')) {
                    $p = json_decode((string) DB::table($slug.'_order_metrics')->where('order_id', $ref)->orWhere('order_number', $ref)->value('raw_payload'), true);
                    $p = is_array($p) ? $p : [];
                    $cancelled = in_array(strtoupper((string) ($p['cancelStatus']['cancelState'] ?? '')), ['CANCELED', 'CANCELLED'], true)
                        || strtoupper((string) ($p['orderPaymentStatus'] ?? '')) === 'FULLY_REFUNDED';
                } elseif ($slug === 'newegg') {
                    // Newegg status 4 = Voided (it also blanks the buyer and the ship-to). Saved as "4" in the metrics, as text in newegg_orders.
                    if (Schema::hasTable('newegg_orders')) {
                        $o = DB::table('newegg_orders')->where('order_number', $ref)->first(['order_status', 'order_status_description']);
                        $cancelled = $o !== null && ((int) $o->order_status === 4 || preg_match('/void|cancel/i', (string) $o->order_status_description) === 1);
                    }
                    if (! $cancelled && Schema::hasTable('newegg_order_metrics')) {
                        $status = strtoupper(trim((string) DB::table('newegg_order_metrics')->where('order_id', $ref)->value('status')));
                        $cancelled = $status === '4' || str_contains($status, 'VOID') || str_contains($status, 'CANCEL');
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
            if ($cancelled) {
                $hidden[] = ($r['number'] ?? '').' ('.($ref !== ($r['number'] ?? '') ? $ref : $slug).')';

                continue;
            }
            if ($pending && ! empty($r['no_address'])) {
                $r['address_wait'] = 'Temu has not released this order yet (status Pending), so it has no address';
            }
            if ($onHold && ! empty($r['no_address'])) {
                $r['address_wait'] = 'TikTok has this order ON HOLD (the buyer cancel window), and TikTok gives no address until it becomes Awaiting shipment';
                $r['address_wait_label'] = 'on hold at TikTok';
            }
            $out[] = $r;
        }

        return [$out, $hidden];
    }

    /** @var array<string, array{0: class-string, 1: class-string}> Temu account slug => [order model, detail service] */
    private const TEMU_ACCOUNTS = [
        'temu' => [\App\Models\TemuOrder::class, \App\Services\MarketplaceManager\TemuOrderDetailService::class],
        'temu2' => [\App\Models\Temu2Order::class, \App\Services\MarketplaceManager\Temu2OrderDetailService::class],
        'temu3' => [\App\Models\Temu3ApiOrder::class, \App\Services\MarketplaceManager\Temu3OrderDetailService::class],
    ];

    /** "temuorderpushservice" / "fluforderpush" (the claim channel of an order pushed to Shopify) -> "temu" / "fluf". */
    private static function claimKey(string $channel): string
    {
        $k = strtolower(trim($channel));
        $k = preg_replace('/[\s_-]*(order[\s_-]*)?push([\s_-]*service)?$/', '', $k) ?? $k;

        return trim($k, " _-");
    }

    /**
     * The Temu order a row stands for: a Temu marketplace row, or a Shopify copy whose order claim says it came from Temu.
     *
     * @param  array<string, mixed>  $r
     * @return array{0: string, 1: string}|null [Temu account slug or '' when unknown, parent order number]
     */
    private function temuTarget(array $r): ?array
    {
        $slug = (string) ($r['channel_type'] ?? '');
        if (isset(self::TEMU_ACCOUNTS[$slug])) {
            $sn = trim((string) ($r['number'] ?? ''));

            return $sn !== '' ? [$slug, $sn] : null;
        }
        if ($slug === 'shopify') {
            $key = self::claimKey((string) ($r['claim_channel'] ?? ''));
            $ref = trim((string) ($r['claim_ref'] ?? ''));
            if ($ref !== '' && str_starts_with($key, 'temu')) {
                return [isset(self::TEMU_ACCOUNTS[$key]) ? $key : '', strtoupper($ref)];
            }
        }

        return null;
    }

    /**
     * Temu hides the buyer address in the order list and on the Shopify copy. The address Temu gave out earlier is kept on the
     * order lines; for the rest Temu is asked directly (decrypt shipping info) and the answer is saved. Temu rows that still have
     * no address are flagged (temu_pending) so the page can finish them in the background.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  int  $liveCalls  how many orders Temu may be asked about now (each is a few seconds); the rest use what is saved
     * @return list<array<string, mixed>>
     */
    private function fillAddressesFromTemu(array $rows, int $liveCalls): array
    {
        $deadline = microtime(true) + 40;
        foreach ($rows as $i => $r) {
            $target = empty($r['no_address']) ? null : $this->temuTarget($r);
            if ($target === null) {
                continue;
            }
            $asked = false;
            $addr = $this->temuAddress($target[0], $target[1], $liveCalls > 0 && microtime(true) < $deadline, $asked);
            if ($asked) {
                $liveCalls--;
            }
            if ($addr === null) {
                $rows[$i]['temu_pending'] = true;

                continue;
            }
            $r['street1'] = $addr['street1'];
            $r['street2'] = $addr['street2'];
            $r['city'] = $addr['city'];
            $r['state'] = $addr['state'];
            $r['zip'] = $addr['zip'];
            $r['country'] = $addr['country'];
            $r['company'] = $addr['company'];
            if ($addr['name'] !== '') {
                $r['name'] = $addr['name'];
            }
            foreach (['phone', 'email'] as $f) {
                if (trim((string) ($r[$f] ?? '')) === '') {
                    $r[$f] = $addr[$f];
                }
            }
            $cityLine = trim($r['city'].($r['state'] !== '' ? ', '.$r['state'] : '').' '.$r['zip']);
            $r['address_full'] = implode(', ', array_filter([$r['street1'], $r['street2'], $cityLine, $r['country'] !== 'US' ? $r['country'] : ''], static fn ($v) => trim((string) $v) !== ''));
            $r['residential'] = trim((string) $r['company']) === '';
            $r['no_address'] = $r['street1'] === '' || $r['zip'] === '';
            $r['address_source'] = 'temu';
            $r['temu_pending'] = false;
            $rows[$i] = $r;
        }

        return $rows;
    }

    /**
     * The ship-to of one Temu parent order: saved on the order lines, else (when allowed) asked from Temu.
     * $slug '' = the account is not known: the accounts whose table holds the order are tried.
     *
     * @param  bool  $asked  set to true when Temu itself was called
     * @return array<string, string>|null
     */
    private function temuAddress(string $slug, string $parentSn, bool $live, ?bool &$asked = false): ?array
    {
        $asked = false;
        $parentSn = trim($parentSn);
        if ($parentSn === '') {
            return null;
        }
        $accounts = isset(self::TEMU_ACCOUNTS[$slug]) ? [$slug] : array_keys(self::TEMU_ACCOUNTS);
        $read = function (string $model) use ($parentSn): ?array {
            try {
                foreach ($model::query()->where('parent_order_sn', $parentSn)->orderBy('id')->get() as $line) {
                    $raw = is_array($line->raw_json) ? $line->raw_json : (json_decode((string) $line->raw_json, true) ?: []);
                    $a = is_array($raw['receipt_address'] ?? null) ? $raw['receipt_address'] : [];
                    if (trim((string) ($a['address'] ?? '')) !== '' && trim((string) ($a['zip'] ?? '')) !== '') {
                        return $a;
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }

            return null;
        };
        $a = null;
        foreach ($accounts as $acc) {
            if (($a = $read(self::TEMU_ACCOUNTS[$acc][0])) !== null) {
                break;
            }
        }
        // Temu had no address for this order a moment ago: do not ask again for 30 minutes.
        $noneKey = 'ls_temu_none:'.$parentSn;
        if ($a === null && $live && ! Cache::has($noneKey)) {
            foreach ($accounts as $acc) {
                [$model, $service] = self::TEMU_ACCOUNTS[$acc];
                try {
                    if (! $model::query()->where('parent_order_sn', $parentSn)->exists()) {
                        continue;
                    }
                    $asked = true;
                    app($service)->fetchAndPersistOrderDetail($parentSn);
                } catch (\Throwable $e) {
                    report($e);

                    continue;
                }
                if (($a = $read($model)) !== null) {
                    break;
                }
            }
        }
        if ($a === null) {
            if ($asked) {
                Cache::put($noneKey, 1, now()->addMinutes(30));
            }

            return null;
        }
        $s = static fn (string $k): string => trim((string) ($a[$k] ?? ''));
        $country = strtoupper($s('country'));
        if (strlen($country) !== 2) {
            $country = preg_match('/united states|^usa?$/i', $s('country_name') ?: $s('country')) === 1 ? 'US' : ($country !== '' ? $country : 'US');
        }

        return [
            'name' => $s('contact_person'),
            'company' => $s('company'),
            'street1' => $s('address'),
            'street2' => $s('address2'),
            'city' => $s('city'),
            'state' => self::stateCode($s('province')),
            'zip' => $s('zip'),
            'country' => $country,
            'phone' => $s('mobile_no') ?: $s('phone_number'),
            'email' => $s('email'),
        ];
    }

    /** "California" -> "CA"; codes and other countries' regions are returned as they are. */
    private static function stateCode(string $state): string
    {
        static $map = null;
        $state = trim($state);
        if ($state === '' || strlen($state) === 2) {
            return strtoupper($state);
        }
        $map ??= array_change_key_case(array_flip([
            'AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas', 'CA' => 'California', 'CO' => 'Colorado', 'CT' => 'Connecticut',
            'DE' => 'Delaware', 'DC' => 'District of Columbia', 'FL' => 'Florida', 'GA' => 'Georgia', 'HI' => 'Hawaii', 'ID' => 'Idaho', 'IL' => 'Illinois',
            'IN' => 'Indiana', 'IA' => 'Iowa', 'KS' => 'Kansas', 'KY' => 'Kentucky', 'LA' => 'Louisiana', 'ME' => 'Maine', 'MD' => 'Maryland',
            'MA' => 'Massachusetts', 'MI' => 'Michigan', 'MN' => 'Minnesota', 'MS' => 'Mississippi', 'MO' => 'Missouri', 'MT' => 'Montana',
            'NE' => 'Nebraska', 'NV' => 'Nevada', 'NH' => 'New Hampshire', 'NJ' => 'New Jersey', 'NM' => 'New Mexico', 'NY' => 'New York',
            'NC' => 'North Carolina', 'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma', 'OR' => 'Oregon', 'PA' => 'Pennsylvania',
            'RI' => 'Rhode Island', 'SC' => 'South Carolina', 'SD' => 'South Dakota', 'TN' => 'Tennessee', 'TX' => 'Texas', 'UT' => 'Utah',
            'VT' => 'Vermont', 'VA' => 'Virginia', 'WA' => 'Washington', 'WV' => 'West Virginia', 'WI' => 'Wisconsin', 'WY' => 'Wyoming',
            'PR' => 'Puerto Rico',
        ]), CASE_LOWER);

        return $map[strtolower($state)] ?? $state;
    }

    /**
     * Finishes the Temu addresses the list load had no time for (the page calls this by itself, one batch at a time, while
     * orders are flagged temu_pending): Temu is asked for the orders of the current list that still have no address, the
     * answers are saved, and the list is then rebuilt with them.
     */
    public function fetchTemuAddresses(Request $request)
    {
        @set_time_limit(240);
        $payload = Cache::get(self::ORDERS_CACHE) ?: Cache::get(self::ORDERS_CACHE.'_stale');
        $todo = [];
        foreach ((array) ($payload['rows'] ?? []) as $r) {
            $t = empty($r['no_address']) ? null : $this->temuTarget($r);
            if ($t !== null) {
                $todo[$t[0].'|'.$t[1]] = $t;
            }
        }
        $started = microtime(true);
        $found = 0;
        $tried = 0;
        $left = 0;
        foreach ($todo as [$slug, $sn]) {
            if (Cache::has('ls_temu_none:'.$sn)) {
                continue;
            }
            if ($tried >= 25 || microtime(true) - $started > 45) {
                $left++;

                continue;
            }
            $tried++;
            if ($this->temuAddress($slug, $sn, true) !== null) {
                $found++;
            }
        }
        // Once every order has been tried, rebuild the list from the saved addresses.
        if ($tried > 0 && $left === 0) {
            Cache::forget(self::ORDERS_CACHE);
            Cache::forget(self::ORDERS_CACHE.'_stale');
        }

        return response()->json(['ok' => true, 'tried' => $tried, 'found' => $found, 'left' => $left, 'total' => count($todo)]);
    }
    /**
     * A marketplace order and its Shopify copy are one order: when only one of them got an address, the other takes it
     * (otherwise they would not group together and the order would show twice).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function shareAddressWithCopies(array $rows): array
    {
        $have = [];
        foreach ($rows as $r) {
            $k = (string) ($r['order_key'] ?? '');
            if ($k !== '' && empty($r['no_address']) && ! isset($have[$k])) {
                $have[$k] = $r;
            }
        }
        foreach ($rows as $i => $r) {
            $k = (string) ($r['order_key'] ?? '');
            if ($k === '' || empty($r['no_address']) || ! isset($have[$k])) {
                continue;
            }
            foreach (['company', 'address_full', 'street1', 'street2', 'city', 'state', 'zip', 'country', 'residential'] as $f) {
                $r[$f] = $have[$k][$f] ?? ($r[$f] ?? '');
            }
            foreach (['name', 'phone', 'email'] as $f) {
                if (trim((string) ($r[$f] ?? '')) === '' || ($f === 'name' && preg_match('/^\s*([\w.]+\s+){0,3}customer\s*$/i', (string) $r[$f]) === 1)) {
                    $r[$f] = $have[$k][$f] ?? ($r[$f] ?? '');
                }
            }
            $r['no_address'] = false;
            $r['address_source'] = (string) ($have[$k]['address_source'] ?? 'copy');
            $rows[$i] = $r;
        }

        return $rows;
    }
    /** Marketplace slug => where its own saved orders keep the buyer ship-to. 'keys' = columns that hold the order number. */
    private const ADDRESS_TABLES = [
        'wayfair' => ['table' => 'wayfair_daily_data', 'keys' => ['po_number'], 'name' => ['customer_name'], 'street1' => 'customer_address1', 'street2' => 'customer_address2', 'city' => 'customer_city', 'state' => 'customer_state', 'zip' => 'customer_postal_code', 'country' => 'customer_country', 'phone' => 'customer_phone', 'email' => ''],
        'bestbuy' => ['table' => 'mirakl_daily_data', 'keys' => ['order_id', 'channel_order_id'], 'name' => ['shipping_first_name', 'shipping_last_name'], 'street1' => 'shipping_street', 'street2' => '', 'city' => 'shipping_city', 'state' => 'shipping_state', 'zip' => 'shipping_zip', 'country' => 'shipping_country', 'phone' => '', 'email' => ''],
        'macy' => ['table' => 'mirakl_daily_data', 'keys' => ['order_id', 'channel_order_id'], 'name' => ['shipping_first_name', 'shipping_last_name'], 'street1' => 'shipping_street', 'street2' => '', 'city' => 'shipping_city', 'state' => 'shipping_state', 'zip' => 'shipping_zip', 'country' => 'shipping_country', 'phone' => '', 'email' => ''],
        'doba' => ['table' => 'doba_daily_data', 'keys' => ['order_no', 'platform_order_no'], 'name' => ['receiver_name'], 'street1' => 'shipping_address1', 'street2' => 'shipping_address2', 'city' => 'shipping_city', 'state' => 'shipping_state', 'zip' => 'shipping_postal_code', 'country' => 'shipping_country', 'phone' => 'receiver_phone', 'email' => 'receiver_email'],
    ];

    /**
     * The marketplaces' own APIs do send the buyer and the ship-to, and our sync already saves them in each marketplace's order
     * table. Rows without an address read it from there (marketplace rows, and Shopify copies that an order claim ties to the
     * marketplace), so no other source is needed for those channels. eBay keeps it inside the saved order payload.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function fillAddressesFromMarketplaceTables(array $rows): array
    {
        // slug => [row index => order number]
        $want = [];
        foreach ($rows as $i => $r) {
            if (empty($r['no_address'])) {
                continue;
            }
            $slug = (string) ($r['channel_type'] ?? '');
            $number = trim((string) ($r['number'] ?? ''));
            if ($slug === 'shopify') {
                $slug = self::claimKey((string) ($r['claim_channel'] ?? ''));
                $number = trim((string) ($r['claim_ref'] ?? ''));
            }
            if ($number === '' || (! isset(self::ADDRESS_TABLES[$slug]) && ! preg_match('/^ebay[123]$/', $slug))) {
                continue;
            }
            $want[$slug][$i] = $number;
        }
        foreach ($want as $slug => $byRow) {
            try {
                $found = str_starts_with($slug, 'ebay') ? $this->ebayShipTos($slug, array_values(array_unique($byRow))) : $this->tableShipTos($slug, array_values(array_unique($byRow)));
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            $left = [];
            foreach ($byRow as $i => $number) {
                $hit = $found[strtolower($number)] ?? null;
                if ($hit !== null) {
                    $rows[$i] = $this->applyAddress($rows[$i], $hit, $slug);
                } else {
                    $left[$i] = $number;
                }
            }
            // eBay's order list does not carry the ship-to; the order itself does: ask eBay for those orders and read it again.
            if ($left !== [] && preg_match('/^ebay[123]$/', (string) $slug) === 1) {
                $rows = $this->refreshEbayAndFill($rows, (string) $slug, $left);
            }
        }

        return $rows;
    }

    /** How many live marketplace calls (eBay / Newegg order detail) one list build may still make, and until when. */
    private int $liveLeft = 0;

    private float $liveDeadline = 0.0;

    private function liveAllowed(string $key): bool
    {
        return $this->liveLeft > 0 && microtime(true) < $this->liveDeadline && ! Cache::has('ls_live_none:'.$key);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, string>  $left  row index => eBay order number that had no ship-to in the saved payload
     * @return list<array<string, mixed>>
     */
    private function refreshEbayAndFill(array $rows, string $slug, array $left): array
    {
        $service = match ($slug) {
            'ebay1' => \App\Services\MarketplaceManager\Ebay1OrderDetailService::class,
            'ebay2' => \App\Services\MarketplaceManager\Ebay2OrderDetailService::class,
            default => \App\Services\MarketplaceManager\Ebay3OrderDetailService::class,
        };
        $table = $slug.'_order_metrics';
        $asked = [];
        foreach (array_unique($left) as $number) {
            if (! $this->liveAllowed($slug.':'.strtolower($number))) {
                continue;
            }
            try {
                $orderId = (string) (DB::table($table)->where('order_id', $number)->orWhere('order_number', $number)->value('order_id') ?: $number);
                $this->liveLeft--;
                app($service)->fetchAndPersistOrderDetail($orderId);
                $asked[] = $number;
            } catch (\Throwable $e) {
                report($e);
            }
        }
        if ($asked === []) {
            return $rows;
        }
        try {
            $found = $this->ebayShipTos($slug, $asked);
        } catch (\Throwable $e) {
            report($e);

            return $rows;
        }
        foreach ($left as $i => $number) {
            if (! in_array($number, $asked, true)) {
                continue;
            }
            $hit = $found[strtolower($number)] ?? null;
            if ($hit !== null) {
                $rows[$i] = $this->applyAddress($rows[$i], $hit, $slug);
            } else {
                Cache::put('ls_live_none:'.$slug.':'.strtolower($number), 1, now()->addMinutes(30));
            }
        }

        return $rows;
    }

    /**
     * @param  list<string>  $numbers
     * @return array<string, array<string, string>> lower-case order number => ship-to
     */
    private function tableShipTos(string $slug, array $numbers): array
    {
        $cfg = self::ADDRESS_TABLES[$slug];
        if (! Schema::hasTable($cfg['table'])) {
            return [];
        }
        $cols = array_flip(Schema::getColumnListing($cfg['table']));
        $keys = array_values(array_filter($cfg['keys'], static fn ($k) => isset($cols[$k])));
        $need = array_values(array_filter(array_merge((array) $cfg['name'], [$cfg['street1'], $cfg['street2'], $cfg['city'], $cfg['state'], $cfg['zip'], $cfg['country'], $cfg['phone'], $cfg['email']]), static fn ($c) => $c !== '' && isset($cols[$c])));
        if ($keys === [] || ! isset($cols[$cfg['street1']]) || ! isset($cols[$cfg['zip']])) {
            return [];
        }
        $out = [];
        foreach (array_chunk($numbers, 400) as $chunk) {
            $q = DB::table($cfg['table'])->where(function ($w) use ($keys, $chunk) {
                foreach ($keys as $k) {
                    $w->orWhereIn($k, $chunk);
                }
            });
            foreach ($q->get(array_values(array_unique(array_merge($keys, $need)))) as $row) {
                $row = (array) $row;
                $v = static fn (string $c): string => $c !== '' && isset($row[$c]) ? trim((string) $row[$c]) : '';
                if ($v($cfg['street1']) === '' || $v($cfg['zip']) === '') {
                    continue;
                }
                $ship = [
                    'name' => trim(implode(' ', array_map($v, (array) $cfg['name']))),
                    'company' => '',
                    'street1' => $v($cfg['street1']),
                    'street2' => $v($cfg['street2']),
                    'city' => $v($cfg['city']),
                    'state' => self::stateCode($v($cfg['state'])),
                    'zip' => $v($cfg['zip']),
                    'country' => preg_match('/^(|us|usa|united states.*)$/i', $v($cfg['country'])) === 1 ? 'US' : $v($cfg['country']),
                    'phone' => $v($cfg['phone']),
                    'email' => $v($cfg['email']),
                ];
                foreach ($keys as $k) {
                    $key = strtolower(trim((string) ($row[$k] ?? '')));
                    if ($key !== '') {
                        $out[$key] ??= $ship;
                    }
                }
            }
        }

        return $out;
    }

    /**
     * eBay keeps the order as sent by eBay: fulfillmentStartInstructions[].shippingStep.shipTo.
     *
     * @param  list<string>  $numbers
     * @return array<string, array<string, string>>
     */
    private function ebayShipTos(string $slug, array $numbers): array
    {
        $table = $slug.'_order_metrics';
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'raw_payload')) {
            return [];
        }
        $out = [];
        foreach (array_chunk($numbers, 300) as $chunk) {
            $rows = DB::table($table)->where(function ($w) use ($chunk) {
                $w->whereIn('order_id', $chunk)->orWhereIn('order_number', $chunk);
            })->get(['order_id', 'order_number', 'raw_payload']);
            foreach ($rows as $row) {
                $p = json_decode((string) $row->raw_payload, true);
                if (! is_array($p)) {
                    continue;
                }
                $st = [];
                foreach ((array) ($p['fulfillmentStartInstructions'] ?? []) as $fi) {
                    if (is_array($fi['shippingStep']['shipTo'] ?? null)) {
                        $st = $fi['shippingStep']['shipTo'];
                        break;
                    }
                }
                if ($st === [] && is_array($p['shipTo'] ?? null)) {
                    $st = $p['shipTo'];
                }
                $a = is_array($st['contactAddress'] ?? null) ? $st['contactAddress'] : [];
                $street = trim((string) ($a['addressLine1'] ?? ''));
                $zip = trim((string) ($a['postalCode'] ?? ''));
                if ($street === '' || $zip === '') {
                    continue;
                }
                $ship = [
                    'name' => trim((string) ($st['fullName'] ?? '')),
                    'company' => '',
                    'street1' => $street,
                    'street2' => trim((string) ($a['addressLine2'] ?? '')),
                    'city' => trim((string) ($a['city'] ?? '')),
                    'state' => self::stateCode(trim((string) ($a['stateOrProvince'] ?? ''))),
                    'zip' => $zip,
                    'country' => strtoupper(trim((string) ($a['countryCode'] ?? 'US'))) ?: 'US',
                    'phone' => trim((string) ($st['primaryPhone']['phoneNumber'] ?? '')),
                    'email' => trim((string) ($st['email'] ?? '')),
                ];
                foreach ([(string) $row->order_id, (string) $row->order_number] as $k) {
                    if (trim($k) !== '') {
                        $out[strtolower(trim($k))] ??= $ship;
                    }
                }
            }
        }

        return $out;
    }
    /**
     * Newegg / Shein: the order the marketplace sync saved (<slug>_order_metrics, the ship-to sits in its payload); when that payload
     * has no ship-to the order is asked from the marketplace (its order detail call) and saved.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function fillAddressesFromDetailService(array $rows, string $slug, string $model, string $service, string $table, string $refPattern): array
    {
        $todo = [];
        foreach ($rows as $i => $r) {
            if (empty($r['no_address'])) {
                continue;
            }
            if (($r['channel_type'] ?? '') !== $slug && ! str_starts_with(self::claimKey((string) ($r['claim_channel'] ?? '')), $slug)) {
                continue;
            }
            foreach ([(string) ($r['claim_ref'] ?? ''), (string) ($r['number'] ?? '')] as $cand) {
                if (preg_match($refPattern, trim($cand)) === 1) {
                    $todo[$i] = trim($cand);
                    break;
                }
            }
        }
        if ($todo === [] || ! Schema::hasTable($table)) {
            return $rows;
        }
        try {
            $svc = app($service);
            $read = function (string $no) use ($svc, $model): ?array {
                foreach ($model::query()->where('order_id', $no)->orderBy('id')->get() as $line) {
                    $a = (array) ($svc->resolveOrderRoot($line)['receipt_address'] ?? []);
                    if (trim((string) ($a['address'] ?? '')) !== '' && trim((string) ($a['zip'] ?? '')) !== '') {
                        $s = static fn (string $k): string => trim((string) ($a[$k] ?? ''));

                        return [
                            'name' => $s('contact_person'), 'company' => $s('company'), 'street1' => $s('address'), 'street2' => $s('address2'),
                            'city' => $s('city'), 'state' => self::stateCode($s('province')), 'zip' => $s('zip'),
                            'country' => preg_match('/^(|us|usa|united states.*)$/i', $s('country')) === 1 ? 'US' : $s('country'),
                            'phone' => $s('phone_number') ?: $s('mobile_no'), 'email' => $s('email'),
                        ];
                    }
                }

                return null;
            };
        } catch (\Throwable $e) {
            report($e);

            return $rows;
        }
        foreach ($todo as $i => $no) {
            try {
                $ship = $read($no);
                if ($ship === null && $this->liveAllowed($slug.':'.$no)) {
                    $this->liveLeft--;
                    $svc->fetchAndPersistOrderDetail($no);
                    $ship = $read($no);
                    if ($ship === null) {
                        Cache::put('ls_live_none:'.$slug.':'.$no, 1, now()->addMinutes(30));
                    }
                }
                if ($ship !== null) {
                    $rows[$i] = $this->applyAddress($rows[$i], $ship, $slug);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $rows;
    }

    /**
     * TikTok Shop (1 and 2): the order detail TikTok returned is kept in tiktok_orders / tiktok2_orders (raw_json.recipient_address).
     * A Shopify copy is recognised by its claim (tiktokorderpushservice / tiktok2orderpushservice) or its #TT-… / #TT2-… name.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function fillAddressesFromTikTok(array $rows): array
    {
        $todo = [];
        foreach ($rows as $i => $r) {
            if (empty($r['no_address'])) {
                continue;
            }
            $slug = '';
            $cands = [(string) ($r['claim_ref'] ?? ''), (string) ($r['number'] ?? '')];
            $type = (string) ($r['channel_type'] ?? '');
            if ($type === 'tiktok' || $type === 'tiktok2') {
                $slug = $type;
            } elseif ($type === 'shopify') {
                $key = self::claimKey((string) ($r['claim_channel'] ?? ''));
                if ($key === 'tiktok' || $key === 'tiktok2') {
                    $slug = $key;
                } elseif (preg_match('/^#?TT(2)?-/i', (string) ($r['number'] ?? ''), $m) === 1) {
                    $slug = ! empty($m[1]) ? 'tiktok2' : 'tiktok';
                }
            }
            if ($slug === '') {
                continue;
            }
            foreach ($cands as $c) {
                if (preg_match('/(\d{12,})/', $c, $m) === 1) {
                    $todo[$slug][$i] = $m[1];
                    break;
                }
            }
        }
        if ($todo === []) {
            return $rows;
        }
        $helper = new class
        {
            use \App\Services\MarketplaceManager\ResolvesTikTokOrderRawJson;

            /** @return array<string, string>|null */
            public function shipTo(mixed $rawJson): ?array
            {
                $m = $this->mapTikTokAddressToShopify($this->tikTokAddressFromRaw($this->normalizeTikTokRawJson($rawJson)));
                if (trim((string) ($m['address1'] ?? '')) === '' || trim((string) ($m['zip'] ?? '')) === '') {
                    return null;
                }
                $first = trim((string) ($m['first_name'] ?? ''));
                $last = trim((string) ($m['last_name'] ?? ''));

                return [
                    'name' => $first === $last ? $first : trim($first.' '.$last),
                    'company' => '',
                    'street1' => trim((string) $m['address1']),
                    'street2' => trim((string) ($m['address2'] ?? '')),
                    'city' => trim((string) ($m['city'] ?? '')),
                    'state' => trim((string) ($m['province'] ?? '')),
                    'zip' => trim((string) $m['zip']),
                    'country' => strtoupper(trim((string) ($m['country_code'] ?? 'US'))) ?: 'US',
                    'phone' => trim((string) ($m['phone'] ?? '')),
                    'email' => '',
                ];
            }

            /** The ship-to from a Get Order Detail answer; the order itself (raw_json shape) is returned too so it can be saved. */
            public function fromDetail(mixed $response, string $id): ?array
            {
                $o = is_array($response) ? $this->extractTikTokOrderFromDetailResponse($response, $id) : null;
                $ship = $o !== null ? $this->shipTo($o) : null;

                return $ship === null ? null : ['ship' => $ship, 'order' => $o];
            }
        };
        foreach ($todo as $slug => $byRow) {
            $model = $slug === 'tiktok2' ? \App\Models\Tiktok2Order::class : \App\Models\TiktokOrder::class;
            try {
                if (! $model::tableReady()) {
                    continue;
                }
                $orders = $model::query()->whereIn('order_id', array_map('strval', array_values(array_unique($byRow))))->get(['order_id', 'raw_json'])->keyBy(fn ($o) => (string) $o->order_id);
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            foreach ($byRow as $i => $id) {
                $o = $orders[(string) $id] ?? null;
                $ship = $o !== null ? $helper->shipTo($o->raw_json) : null;
                // the order list keeps a blanked address: ask TikTok for the order itself (a few per refresh)
                if ($ship === null && $o !== null && $this->liveAllowed($slug.':'.$id)) {
                    $this->liveLeft--;
                    try {
                        $svc = $slug === 'tiktok2' ? \App\Services\TikTok2ShopService::class : \App\Services\TikTokShopService::class;
                        $hit = $helper->fromDetail(app($svc)->getOrderDetails([(string) $id]), (string) $id);
                        if ($hit !== null) {
                            $ship = $hit['ship'];
                            $existing = is_array($o->raw_json) ? $o->raw_json : (json_decode((string) $o->raw_json, true) ?: []);
                            $model::query()->where('order_id', (string) $id)->update(['raw_json' => array_replace_recursive($existing, $hit['order'])]);
                        } else {
                            Cache::put('ls_live_none:'.$slug.':'.$id, 1, now()->addMinutes(30));
                        }
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
                if ($ship !== null) {
                    $ship['state'] = self::stateCode($ship['state']);
                    $rows[$i] = $this->applyAddress($rows[$i], $ship, $slug);
                }
            }
        }

        return $rows;
    }

    /**
     * Newegg keeps the buyer's ship-to on its own order table, so Newegg orders (and their Shopify copies, found by the order
     * number in the claim / number) need no other source.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function fillAddressesFromNewegg(array $rows): array
    {
        $todo = [];
        foreach ($rows as $i => $r) {
            if (empty($r['no_address'])) {
                continue;
            }
            $isNewegg = ($r['channel_type'] ?? '') === 'newegg' || str_starts_with(self::claimKey((string) ($r['claim_channel'] ?? '')), 'newegg');
            if (! $isNewegg) {
                continue;
            }
            foreach ([(string) ($r['claim_ref'] ?? ''), (string) ($r['number'] ?? '')] as $cand) {
                if (preg_match('/^\d{6,}$/', trim($cand)) === 1) {
                    $todo[$i] = trim($cand);
                    break;
                }
            }
        }
        if ($todo === [] || ! Schema::hasTable('newegg_orders')) {
            return $rows;
        }
        try {
            $orders = \App\Models\NeweggOrder::query()->whereIn('order_number', array_values(array_unique($todo)))->get()->keyBy('order_number');
        } catch (\Throwable $e) {
            report($e);

            return $rows;
        }
        foreach ($todo as $i => $no) {
            $o = $orders[$no] ?? null;
            if ($o === null || trim((string) $o->ship_to_address1) === '' || trim((string) $o->ship_to_zip_code) === '') {
                continue;
            }
            $rows[$i] = $this->applyAddress($rows[$i], [
                'name' => trim(((string) $o->ship_to_first_name).' '.((string) $o->ship_to_last_name)),
                'company' => trim((string) $o->ship_to_company),
                'street1' => trim((string) $o->ship_to_address1),
                'street2' => trim((string) $o->ship_to_address2),
                'city' => trim((string) $o->ship_to_city_name),
                'state' => trim((string) $o->ship_to_state_code),
                'zip' => trim((string) $o->ship_to_zip_code),
                'country' => preg_match('/^(|us|usa|united states.*)$/i', trim((string) $o->ship_to_country_code)) === 1 ? 'US' : trim((string) $o->ship_to_country_code),
                'phone' => '',
                'email' => '',
            ], 'newegg');
        }

        return $rows;
    }
    /**
     * Amazon orders that still have no address after Shopify and Veeqo: read it from Amazon itself. The address saved with the
     * order is used first; otherwise Amazon is asked (restricted data token), a few orders per refresh, and the answer is saved.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function fillAddressesFromAmazon(array $rows): array
    {
        $todo = [];
        foreach ($rows as $i => $r) {
            if (empty($r['no_address'])) {
                continue;
            }
            // an Amazon marketplace row, or a Shopify copy whose order claim / number is an Amazon order id
            foreach ([(string) ($r['number'] ?? ''), (string) ($r['claim_ref'] ?? ''), (string) ($r['marketplace_ref'] ?? '')] as $cand) {
                if (preg_match('/^\d{3}-\d{7}-\d{7}$/', trim($cand)) === 1 && (($r['channel_type'] ?? '') === 'amazon' || str_starts_with(self::claimKey((string) ($r['claim_channel'] ?? '')), 'amazon'))) {
                    $todo[$i] = trim($cand);
                    break;
                }
            }
        }
        if ($todo === [] || ! Schema::hasTable('amazon_orders')) {
            return $rows;
        }
        try {
            $service = app(\App\Services\MarketplaceManager\AmazonOrderDetailService::class);
            $orders = \App\Models\AmazonOrder::query()->whereIn('amazon_order_id', array_values(array_unique($todo)))->get()->keyBy('amazon_order_id');
        } catch (\Throwable $e) {
            report($e);

            return $rows;
        }
        $live = 0;
        foreach ($todo as $i => $amazonId) {
            $order = $orders[$amazonId] ?? null;
            if ($order === null) {
                continue;
            }
            try {
                $root = $service->resolveOrderRoot($order);
                if (! $service->hasUsableShippingAddress($root) && $live < 25) {
                    $live++;
                    $res = $service->hydrateRestrictedPii($order, true);
                    $root = is_array($res['order'] ?? null) ? $res['order'] : $root;
                }
                if (! $service->hasUsableShippingAddress($root)) {
                    continue;
                }
                $a = is_array($root['ShippingAddress'] ?? null) ? $root['ShippingAddress'] : (array) ($root['shippingAddress'] ?? []);
                $pick = static function (array $keys) use ($a): string {
                    foreach ($keys as $k) {
                        if (isset($a[$k]) && is_scalar($a[$k]) && trim((string) $a[$k]) !== '') {
                            return trim((string) $a[$k]);
                        }
                    }

                    return '';
                };
                $r = $rows[$i];
                $r['street1'] = $pick(['AddressLine1', 'addressLine1']);
                $r['street2'] = trim($pick(['AddressLine2', 'addressLine2']).' '.$pick(['AddressLine3', 'addressLine3']));
                $r['city'] = $pick(['City', 'city']);
                $r['state'] = $pick(['StateOrRegion', 'stateOrRegion']);
                $r['zip'] = $pick(['PostalCode', 'postalCode']);
                $r['country'] = $pick(['CountryCode', 'countryCode']) ?: 'US';
                $name = $pick(['Name', 'name']);
                if ($name !== '' && (preg_match('/^\s*([\w.]+\s+){0,3}customer\s*$/i', (string) ($r['name'] ?? '')) === 1 || trim((string) ($r['name'] ?? '')) === '')) {
                    $r['name'] = $name;
                }
                if (trim((string) ($r['phone'] ?? '')) === '') {
                    $r['phone'] = $pick(['Phone', 'phone']);
                }
                $cityLine = trim($r['city'].($r['state'] !== '' ? ', '.$r['state'] : '').' '.$r['zip']);
                $r['address_full'] = implode(', ', array_filter([$r['street1'], $r['street2'], $cityLine, $r['country'] !== 'US' ? $r['country'] : ''], static fn ($v) => trim((string) $v) !== ''));
                $r['no_address'] = $r['street1'] === '' || $r['zip'] === '';
                $r['address_source'] = 'amazon';
                $rows[$i] = $r;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $rows;
    }
    /**
     * Every way one order number can be written ("113-123-456", "Amz113-123-456", "#TT2-577...", "PO-211-..."), so an order
     * is found whatever the channel put in front of it.
     *
     * @return list<string>
     */
    private static function refForms(string $ref): array
    {
        $s = strtolower(trim($ref));
        $s = ltrim($s, '# ');
        if ($s === '') {
            return [];
        }
        $forms = [];
        $alnum = preg_replace('/[^a-z0-9]/', '', $s) ?? '';
        $forms[] = $alnum;
        // a letters prefix: "amz113...", "po211..."
        if (preg_match('/^[a-z]{1,6}(?=\d{6})/', $alnum, $m) === 1) {
            $forms[] = substr($alnum, strlen($m[0]));
        }
        // a channel prefix before the first dash: "tt2-577...", "po-211-..."
        if (preg_match('/^[a-z]{1,8}\d{0,2}[-_:](.+)$/', $s, $m) === 1) {
            $forms[] = preg_replace('/[^a-z0-9]/', '', $m[1]) ?? '';
        }
        $digits = preg_replace('/\D/', '', $s) ?? '';
        if (strlen($digits) >= 9) {
            $forms[] = $digits;
        }

        return array_values(array_unique(array_filter($forms, static fn ($f) => strlen($f) >= 6)));
    }
    /** True for a row that still needs a delivery address (none, or only the placeholder name "Temu Customer" / "Amazon Customer"). */
    private static function needsAddress(array $r): bool
    {
        return ! empty($r['no_address']) || preg_match('/^\s*([\w.]+\s+){0,3}customer\s*$/i', (string) ($r['name'] ?? '')) === 1;
    }

    /**
     * Rows without a delivery address (or still carrying the placeholder name "Temu Customer" / "Amazon Customer") get it from
     * the same order in Veeqo, found by the order number: first in Veeqo's waiting orders, then (for the rest) by searching Veeqo
     * for each order number, which also finds orders in any other Veeqo status. Veeqo is only used for the address: the row keeps
     * its own marketplace name, items and channel, and orders that exist only in Veeqo are not added.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function fillAddressesFromVeeqo(array $rows, ?string &$note = null): array
    {
        $missing = 0;
        foreach ($rows as $r) {
            if (self::needsAddress($r)) {
                $missing++;
            }
        }
        if ($missing === 0) {
            return $rows;
        }
        $veeqo = app(VeeqoApiService::class);
        if (! $veeqo->isConfigured()) {
            return $rows;
        }

        // 1. Veeqo's waiting orders, indexed by every order number they carry.
        $index = [];
        $failed = false;
        $query = ['status' => 'awaiting_fulfillment', 'page_size' => 100];
        $first = $veeqo->listOrdersPage($query + ['page' => 1]);
        for ($try = 1; ! $first['ok'] && $try <= 2; $try++) {
            // usually "429 too many requests": wait a moment and ask again
            sleep(2 * $try);
            $first = $veeqo->listOrdersPage($query + ['page' => 1]);
        }
        if (! $first['ok']) {
            $note = 'Veeqo could not be read for the missing addresses: '.$first['msg'];
        } else {
            self::veeqoIndexAdd($index, $first['data']);
            if (count($first['data']) >= 100) {
                $last = min(60, $first['total_pages'] !== null ? (int) $first['total_pages'] : 60);
                $page = 2;
                $done = false;
                while ($page <= $last && ! $done) {
                    foreach ($veeqo->listOrdersPagesParallel($query, range($page, min($last, $page + 5))) as $p => $orders) {
                        if ($orders === null) {
                            // one more try for a page that did not answer
                            $again = $veeqo->listOrdersPage($query + ['page' => $p]);
                            if (! $again['ok']) {
                                $failed = true;

                                continue;
                            }
                            $orders = $again['data'];
                        }
                        self::veeqoIndexAdd($index, $orders);
                        if (count($orders) < 100) {
                            $done = true;
                        }
                    }
                    $page += 6;
                }
            }
            if ($failed) {
                $note = 'Some Veeqo pages did not answer, so a few addresses may still be missing.';
            }
        }
        $rows = $this->veeqoApplyIndex($rows, $index);

        // 2. What is still missing: search Veeqo for each order number (any status).
        $left = array_filter($rows, static fn ($r) => self::needsAddress($r));
        if ($left !== []) {
            $found = $this->veeqoSearch($left);
            if ($found !== []) {
                $rows = $this->veeqoApplyIndex($rows, $found);
            }
        }

        return $rows;
    }

    /** Every order-number cell of a row that Veeqo could know it by. @return list<string> */
    private static function veeqoCandidates(array $r): array
    {
        $cands = [(string) ($r['claim_ref'] ?? ''), (string) ($r['number'] ?? ''), (string) ($r['shopify_copy_name'] ?? ''), (string) ($r['order_key'] ?? ''), (string) ($r['shopify_copy_id'] ?? '')];
        foreach ((array) ($r['remote_ids'] ?? []) as $rid) {
            $cands[] = (string) $rid;
        }

        return array_values(array_filter(array_map('trim', $cands), static fn ($c) => $c !== ''));
    }

    /**
     * Index Veeqo orders (that have an address) by every form of every order-number field they carry.
     *
     * @param  array<string, array{to: array<string, mixed>, email: string}>  $index
     * @param  list<array<string, mixed>>  $orders
     */
    private static function veeqoIndexAdd(array &$index, array $orders): void
    {
        foreach ($orders as $o) {
            $to = is_array($o) && is_array($o['deliver_to'] ?? null) ? $o['deliver_to'] : [];
            if ($to === [] || trim((string) ($to['address1'] ?? '')) === '' || trim((string) ($to['zip'] ?? '')) === '') {
                continue;
            }
            // every order-number field Veeqo has on the order (Amazon shows as "Amz113-...", Temu without "PO-", Shopify as "#375200")
            $keys = [];
            foreach (['number', 'order_number', 'remote_id', 'remote_order_id', 'remote_order_number', 'channel_order_id', 'channel_order_number',
                'customer_reference_number', 'reference_number', 'marketplace_order_id', 'shopify_order_id', 'shopify_order_number', 'po_number', 'purchase_order_number'] as $f) {
                if (is_scalar($o[$f] ?? null)) {
                    $keys[] = (string) $o[$f];
                }
            }
            $email = (string) ($o['customer']['email'] ?? $o['email'] ?? '');
            foreach ($keys as $k) {
                foreach (self::refForms($k) as $form) {
                    if (! isset($index[$form])) {
                        $index[$form] = ['to' => $to, 'email' => $email];
                    }
                }
            }
        }
    }

    /**
     * Search Veeqo for the order numbers of the given rows (a few at a time, in parallel) and index what it returns.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, array{to: array<string, mixed>, email: string}>
     */
    private function veeqoSearch(array $rows): array
    {
        $base = rtrim((string) config('services.veeqo.api_base', 'https://api.veeqo.com'), '/');
        $key = trim((string) config('services.veeqo.api_key', ''));
        if ($key === '') {
            return [];
        }
        $queries = [];
        foreach ($rows as $r) {
            $n = 0;
            foreach (self::veeqoCandidates($r) as $c) {
                $c = ltrim($c, '#');
                // Shopify's own numeric id is not an order number Veeqo shows
                if ($c === (string) ($r['shopify_copy_id'] ?? '') || ($n === 0 && ($r['channel_type'] ?? '') === 'shopify' && $c === (string) (($r['remote_ids'][0] ?? '')))) {
                    continue;
                }
                if (strlen($c) < 6 || isset($queries[strtolower($c)])) {
                    continue;
                }
                $queries[strtolower($c)] = $c;
                if (++$n >= 2) {
                    break;
                }
            }
        }
        $queries = array_slice(array_values($queries), 0, 80);
        $index = [];
        $deadline = microtime(true) + 50;
        foreach (array_chunk($queries, 4) as $chunk) {
            // Veeqo answers 429 (too many requests) when asked quickly: the refused ones are asked again after a pause.
            $pending = $chunk;
            for ($attempt = 0; $attempt < 3 && $pending !== [] && microtime(true) < $deadline; $attempt++) {
                if ($attempt > 0) {
                    usleep(1_500_000 * $attempt);
                }
                $batch = array_values($pending);
                $pending = [];
                try {
                    $responses = \Illuminate\Support\Facades\Http::pool(function ($pool) use ($batch, $base, $key) {
                        $calls = [];
                        foreach ($batch as $n => $q) {
                            $calls[] = $pool->as('q'.$n)->withoutVerifying()->timeout(25)->acceptJson()
                                ->withHeaders(['x-api-key' => $key])
                                ->get($base.'/orders', ['query' => '"'.$q.'"', 'page_size' => 10, 'page' => 1]);
                        }

                        return $calls;
                    });
                } catch (\Throwable $e) {
                    report($e);

                    break;
                }
                foreach ($batch as $n => $q) {
                    $res = $responses['q'.$n] ?? null;
                    if ($res instanceof \Illuminate\Http\Client\Response && $res->status() === 429) {
                        $pending[] = $q;

                        continue;
                    }
                    $json = ($res instanceof \Illuminate\Http\Client\Response && $res->successful()) ? $res->json() : null;
                    if (is_array($json) && array_is_list($json)) {
                        self::veeqoIndexAdd($index, $json);
                    }
                }
            }
        }

        return $index;
    }

    /**
     * Give every row that needs an address the one of the Veeqo order it matches in the index.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, array{to: array<string, mixed>, email: string}>  $index
     * @return list<array<string, mixed>>
     */
    private function veeqoApplyIndex(array $rows, array $index): array
    {
        if ($index === []) {
            return $rows;
        }
        foreach ($rows as $i => $r) {
            if (! self::needsAddress($r)) {
                continue;
            }
            $hit = null;
            foreach (self::veeqoCandidates($r) as $cand) {
                foreach (self::refForms($cand) as $form) {
                    if (isset($index[$form])) {
                        $hit = $index[$form];
                        break 2;
                    }
                }
            }
            if ($hit === null) {
                continue;
            }
            $to = $hit['to'];
            $rows[$i] = $this->applyAddress($r, [
                'name' => trim(((string) ($to['first_name'] ?? '')).' '.((string) ($to['last_name'] ?? ''))),
                'company' => trim((string) ($to['company'] ?? '')),
                'street1' => trim((string) ($to['address1'] ?? '')),
                'street2' => trim((string) ($to['address2'] ?? '')),
                'city' => trim((string) ($to['city'] ?? '')),
                'state' => trim((string) ($to['state'] ?? '')),
                'zip' => trim((string) ($to['zip'] ?? '')),
                'country' => trim((string) ($to['country'] ?? '')) ?: 'US',
                'phone' => trim((string) ($to['phone'] ?? '')),
                'email' => trim((string) $hit['email']),
            ], 'veeqo');
        }

        return $rows;
    }

    /**
     * Put a found ship-to on a row: the address replaces an empty one; a real name / phone / email already on the row is kept.
     *
     * @param  array<string, mixed>  $r
     * @param  array<string, string>  $a  name, company, street1, street2, city, state, zip, country, phone, email
     * @return array<string, mixed>
     */
    private function applyAddress(array $r, array $a, string $source): array
    {
        if (! empty($r['no_address'])) {
            foreach (['street1', 'street2', 'city', 'state', 'zip', 'country', 'company'] as $f) {
                $r[$f] = (string) ($a[$f] ?? '');
            }
        }
        $placeholder = preg_match('/^\s*([\w.]+\s+){0,3}customer\s*$/i', (string) ($r['name'] ?? '')) === 1 || trim((string) ($r['name'] ?? '')) === '';
        if ($placeholder && trim((string) ($a['name'] ?? '')) !== '') {
            $r['name'] = (string) $a['name'];
        }
        foreach (['phone', 'email'] as $f) {
            if (trim((string) ($r[$f] ?? '')) === '') {
                $r[$f] = (string) ($a[$f] ?? '');
            }
        }
        $cityLine = trim($r['city'].($r['state'] !== '' ? ', '.$r['state'] : '').' '.$r['zip']);
        $r['address_full'] = implode(', ', array_filter([
            trim((string) $r['street1']), trim((string) $r['street2']), $cityLine,
            ($r['country'] !== 'US' && $r['country'] !== '') ? (string) $r['country'] : '',
        ], static fn ($v) => $v !== ''));
        $r['residential'] = trim((string) $r['company']) === '';
        $r['no_address'] = trim((string) $r['street1']) === '' || trim((string) $r['zip']) === '';
        $r['address_source'] = $source;

        return $r;
    }
    /** Ship-to block of a Shopify order in the shape the rows use. @param array<string, mixed> $order @return array<string, string> */
    private function shopifyShipTo(array $order): array
    {
        $a = is_array($order['shipping_address'] ?? null) ? $order['shipping_address'] : [];
        $cust = is_array($order['customer'] ?? null) ? $order['customer'] : [];
        // Some channels leave the shipping address empty but fill the billing address / the customer's saved address.
        foreach ([$order['billing_address'] ?? null, $cust['default_address'] ?? null] as $alt) {
            if (trim((string) ($a['address1'] ?? '')) === '' && is_array($alt) && trim((string) ($alt['address1'] ?? '')) !== '' && trim((string) ($alt['zip'] ?? '')) !== '') {
                $a = $alt;
            }
        }
        $name = trim((string) ($a['name'] ?? ''));
        if ($name === '') {
            $name = trim(((string) ($a['first_name'] ?? '')).' '.((string) ($a['last_name'] ?? '')));
        }
        if ($name === '') {
            $name = trim(((string) ($cust['first_name'] ?? '')).' '.((string) ($cust['last_name'] ?? '')));
        }

        return [
            'name' => $name,
            'company' => trim((string) ($a['company'] ?? '')),
            'address1' => trim((string) ($a['address1'] ?? '')),
            'address2' => trim((string) ($a['address2'] ?? '')),
            'city' => trim((string) ($a['city'] ?? '')),
            'state' => trim((string) (($a['province_code'] ?? '') ?: ($a['province'] ?? ''))),
            'zip' => trim((string) ($a['zip'] ?? '')),
            'country' => trim((string) (($a['country_code'] ?? '') ?: 'US')),
            'phone' => trim((string) (($a['phone'] ?? '') ?: ($order['phone'] ?? '') ?: ($cust['phone'] ?? ''))),
            'email' => trim((string) (($order['email'] ?? '') ?: ($cust['email'] ?? ''))),
        ];
    }

    /**
     * Order lines still to ship on a Shopify order.
     *
     * @param  array<string, mixed>  $order
     * @return list<array{sku: string, qty: int, title: string}>
     */
    private function shopifyOrderLines(array $order): array
    {
        $lines = [];
        foreach ((array) ($order['line_items'] ?? []) as $li) {
            if (! is_array($li) || (array_key_exists('requires_shipping', $li) && $li['requires_shipping'] === false)) {
                continue;
            }
            $qty = array_key_exists('fulfillable_quantity', $li) && $li['fulfillable_quantity'] !== null ? (int) $li['fulfillable_quantity'] : (int) ($li['quantity'] ?? 1);
            if ($qty < 1) {
                continue;
            }
            $lines[] = ['sku' => trim((string) ($li['sku'] ?? '')), 'qty' => $qty, 'title' => (string) ($li['title'] ?? $li['name'] ?? '')];
        }

        return $lines;
    }

    /**
     * One row from the pieces every source has.
     *
     * @param  array<string, mixed>  $meta
     * @param  array<string, string>  $to
     * @param  list<array{sku: string, qty: int, title: string}>  $lines
     * @return array<string, mixed>
     */
    private function sourceRow(array $meta, array $to, array $lines): array
    {
        [
            'items' => $items, 'skus' => $skus, 'weightOz' => $weightOz, 'actualOz' => $actualOz, 'inv' => $inv, 'invShort' => $invShort,
            'actDims' => $actDims, 'shipSum' => $shipSum, 'temuSum' => $temuSum, 'labelQtySum' => $labelQtySum, 'dims' => $dims, 'masterMissing' => $masterMissing,
        ] = $this->parcelFromLines($lines);
        $cityLine = trim(((string) ($to['city'] ?? '')).((($to['state'] ?? '') !== '') ? ', '.$to['state'] : '').' '.((string) ($to['zip'] ?? '')));
        $fullAddress = implode(', ', array_filter([
            trim((string) ($to['address1'] ?? '')), trim((string) ($to['address2'] ?? '')), $cityLine,
            (($to['country'] ?? 'US') !== 'US' && ($to['country'] ?? '') !== '') ? (string) $to['country'] : '',
        ], static fn ($v) => $v !== ''));

        return [
            'order_id' => (string) $meta['order_id'],
            'veeqo_tracking' => '',
            'number' => (string) $meta['number'],
            'order_key' => (string) $meta['order_key'],
            'remote_ids' => (array) ($meta['remote_ids'] ?? []),
            'channel' => (string) $meta['channel'],
            'channel_type' => (string) $meta['channel_type'],
            'created_at' => (string) ($meta['created_at'] ?? ''),
            'allocation_id' => 0,
            'name' => (string) ($to['name'] ?? ''),
            'company' => (string) ($to['company'] ?? ''),
            'address_full' => $fullAddress,
            'street1' => (string) ($to['address1'] ?? ''),
            'street2' => (string) ($to['address2'] ?? ''),
            'city' => (string) ($to['city'] ?? ''),
            'state' => (string) ($to['state'] ?? ''),
            'zip' => (string) ($to['zip'] ?? ''),
            'country' => (string) (($to['country'] ?? '') ?: 'US'),
            'phone' => (string) ($to['phone'] ?? ''),
            'email' => (string) ($to['email'] ?? ''),
            'residential' => trim((string) ($to['company'] ?? '')) === '',
            'items' => implode(', ', $skus),
            'item_lines' => $items,
            'weight_oz' => round($weightOz, 2),
            'actual_weight_oz' => round($actualOz, 2),
            'act_length' => round($actDims['length'], 2),
            'act_width' => round($actDims['width'], 2),
            'act_height' => round($actDims['height'], 2),
            'label_qty' => $labelQtySum > 0 ? $labelQtySum : null,
            'ship' => $shipSum > 0 ? round($shipSum, 2) : null,
            'temu_ship' => $temuSum > 0 ? round($temuSum, 2) : null,
            'inv' => $inv,
            'inv_short' => $invShort,
            'length' => round($dims['length'], 2),
            'width' => round($dims['width'], 2),
            'height' => round($dims['height'], 2),
            'size_missing' => $masterMissing || $dims['length'] <= 0 || $weightOz <= 0,
            'buyer_method' => (string) ($meta['buyer_method'] ?? ''),
            'buyer_paid' => $meta['buyer_paid'] ?? null,
            'order_total' => $meta['order_total'] ?? null,
            'warehouse' => [],
            'no_address' => trim((string) ($to['address1'] ?? '')) === '' || trim((string) ($to['zip'] ?? '')) === '',
        ];
    }

    /** @param array<string, mixed> $m a marketplace order from LabelStudioOrderSource @return array<string, mixed> */
    private function marketplaceOrderRow(array $m): array
    {
        $orderId = trim((string) $m['order_id']);
        $slug = strtolower((string) ($m['mm_slug'] ?? 'marketplace'));
        $copy = is_array($m['shopify'] ?? null) ? $m['shopify'] : null;
        $lines = [];
        foreach ((array) ($m['lines'] ?? []) as $l) {
            $lines[] = ['sku' => trim((string) ($l['sku'] ?? '')), 'qty' => max(1, (int) ($l['qty'] ?? 1)), 'title' => ''];
        }
        if ($lines === []) {
            $lines[] = ['sku' => trim((string) ($m['sku'] ?? '')), 'qty' => max(1, (int) ($m['qty'] ?? 1)), 'title' => ''];
        }
        $ts = strtotime((string) ($m['order_date'] ?? '')) ?: time();
        $id = 'mm:'.$slug.':'.$orderId;
        $ship = is_array($copy['shipping_lines'][0] ?? null) ? $copy['shipping_lines'][0] : [];
        $row = $this->sourceRow([
            'order_id' => strlen($id) > 58 ? 'mm:'.$slug.':'.md5($orderId) : $id,
            'number' => $orderId,
            'order_key' => self::orderKey($orderId),
            'remote_ids' => [],
            'channel' => (string) ($m['channel'] ?? $slug),
            'channel_type' => $slug,
            'created_at' => date('Y-m-d', $ts),
            'buyer_method' => (string) ($ship['title'] ?? ''),
            'buyer_paid' => isset($ship['price']) && is_numeric($ship['price']) ? round((float) $ship['price'], 2) : null,
            'order_total' => isset($copy['total_price']) && is_numeric($copy['total_price']) ? round((float) $copy['total_price'], 2) : (is_numeric($m['order_amt'] ?? null) ? round((float) $m['order_amt'], 2) : null),
        ], $copy !== null ? $this->shopifyShipTo($copy) : [], $lines);
        $row['marketplace_status'] = (string) ($m['status'] ?? '');
        $row['shopify_copy_id'] = (string) ($m['shopify_id'] ?? '');
        $row['shopify_copy_name'] = (string) ($copy['name'] ?? '');

        return $row;
    }

    /** @param array<string, mixed> $o an open Shopify order @return array<string, mixed>|null */
    private function shopifyOrderRow(array $o): ?array
    {
        $lines = $this->shopifyOrderLines($o);
        if ($lines === []) {
            return null;
        }
        $name = (string) ($o['name'] ?? ('#'.($o['order_number'] ?? $o['id'])));
        $linked = trim((string) ($o['marketplace_order_id'] ?? ''));
        $ship = is_array($o['shipping_lines'][0] ?? null) ? $o['shipping_lines'][0] : [];

        $row = $this->sourceRow([
            'order_id' => (string) $o['id'],
            'number' => $name,
            // A copy of a marketplace order takes that order's number, so the two are one order.
            'order_key' => $linked !== '' ? self::orderKey($linked) : self::orderKey($name),
            'remote_ids' => array_values(array_filter([(string) $o['id'], ltrim($name, '#')])),
            'channel' => 'Shopify',
            'channel_type' => 'shopify',
            'created_at' => substr((string) ($o['created_at'] ?? ''), 0, 10),
            'buyer_method' => (string) ($ship['title'] ?? ''),
            'buyer_paid' => isset($ship['price']) && is_numeric($ship['price']) ? round((float) $ship['price'], 2) : null,
            'order_total' => isset($o['total_price']) && is_numeric($o['total_price']) ? round((float) $o['total_price'], 2) : null,
        ], $this->shopifyShipTo($o), $lines);
        $row['claim_channel'] = (string) ($o['claim_channel'] ?? '');
        $row['claim_ref'] = (string) ($o['claim_ref'] ?? '');

        return $row;
    }

    private function orderRow(array $order): ?array
    {
        $allocation = null;
        foreach ((array) ($order['allocations'] ?? []) as $candidate) {
            if (is_array($candidate) && empty($candidate['shipment'])) {
                $allocation = $candidate;
                break;
            }
        }
        $allocation ??= is_array(($order['allocations'][0] ?? null)) ? $order['allocations'][0] : null;
        // Tracking number Veeqo already holds for this order (a shipment on any allocation).
        $veeqoTracking = '';
        foreach ((array) ($order['allocations'] ?? []) as $al) {
            $tn = is_array($al) ? ($al['shipment']['tracking_number'] ?? null) : null;
            $tn = is_array($tn) ? ($tn['tracking_number'] ?? '') : $tn;
            if (is_scalar($tn) && trim((string) $tn) !== '') {
                $veeqoTracking = trim((string) $tn);
                break;
            }
        }
        $to = is_array($order['deliver_to'] ?? null) ? $order['deliver_to'] : [];
        if ($to === []) {
            return null;
        }

        $lines = [];
        foreach ((array) ($order['line_items'] ?? []) as $line) {
            if (! is_array($line)) {
                continue;
            }
            $lines[] = [
                'sku' => trim((string) ($line['sellable']['sku_code'] ?? '')),
                'qty' => max(1, (int) ($line['quantity'] ?? 1)),
                'title' => mb_substr((string) ($line['sellable']['product_title'] ?? $line['sellable']['title'] ?? ''), 0, 80),
            ];
        }
        [
            'items' => $items, 'skus' => $skus, 'weightOz' => $weightOz, 'actualOz' => $actualOz, 'inv' => $inv, 'invShort' => $invShort,
            'actDims' => $actDims, 'shipSum' => $shipSum, 'temuSum' => $temuSum, 'labelQtySum' => $labelQtySum, 'dims' => $dims, 'masterMissing' => $masterMissing,
        ] = $this->parcelFromLines($lines);
        if ($weightOz <= 0 && $allocation) {
            $w = (float) ($allocation['total_weight'] ?? 0);
            $unit = strtolower((string) ($allocation['weight_unit'] ?? 'g'));
            $weightOz = match (true) {
                str_starts_with($unit, 'oz') || str_starts_with($unit, 'ounce') => $w,
                str_starts_with($unit, 'lb') || str_starts_with($unit, 'pound') => $w * 16,
                str_starts_with($unit, 'kg') => $w * 35.274,
                default => $w * 0.035274,
            };
        }

        $wh = is_array($allocation['warehouse'] ?? null) ? $allocation['warehouse'] : [];
        $warehouse = $this->normalizeWarehouse($wh);
        if (empty($warehouse['zip'])) {
            // The order only names the warehouse: read its address from Veeqo's warehouse list.
            $all = $this->veeqoWarehouses();
            $id = (string) ($wh['id'] ?? $order['channel']['default_warehouse']['id'] ?? '');
            $warehouse = ($id !== '' && isset($all['by_id'][$id])) ? $all['by_id'][$id] : ($all['default'] ?? $warehouse);
        }

        $name = trim(((string) ($to['first_name'] ?? '')).' '.((string) ($to['last_name'] ?? '')));
        $cityLine = trim(((string) ($to['city'] ?? '')).((($to['state'] ?? '') !== '') ? ', '.$to['state'] : '').' '.((string) ($to['zip'] ?? '')));
        $fullAddress = implode(', ', array_filter([
            trim((string) ($to['address1'] ?? '')), trim((string) ($to['address2'] ?? '')), $cityLine,
            (($to['country'] ?? 'US') !== 'US' && ($to['country'] ?? '') !== '') ? (string) $to['country'] : '',
        ], static fn ($v) => $v !== ''));

        return [
            'order_id' => (string) ($order['id'] ?? ''),
            'veeqo_tracking' => $veeqoTracking,
            'number' => (string) ($order['number'] ?? $order['id'] ?? ''),
            'order_key' => self::orderKey((string) ($order['number'] ?? '')),
            'remote_ids' => array_values(array_unique(array_filter(array_map(
                static fn ($v) => is_scalar($v) ? trim((string) $v) : '',
                [$order['remote_id'] ?? null, $order['remote_order_id'] ?? null, $order['channel_order_id'] ?? null, $order['remote_order_number'] ?? null]
            ), static fn ($v) => $v !== ''))),
            'channel' => (string) ($order['channel']['name'] ?? ''),
            'channel_type' => stripos((string) ($order['channel']['type_code'] ?? ''), 'shopify') !== false || stripos((string) ($order['channel']['name'] ?? ''), 'shopify') !== false ? 'shopify' : strtolower((string) ($order['channel']['type_code'] ?? 'other')),
            'created_at' => substr((string) ($order['created_at'] ?? ''), 0, 10),
            'allocation_id' => (int) ($allocation['id'] ?? 0),
            'name' => $name,
            'company' => (string) ($to['company'] ?? ''),
            'address_full' => $fullAddress,
            'street1' => (string) ($to['address1'] ?? ''),
            'street2' => (string) ($to['address2'] ?? ''),
            'city' => (string) ($to['city'] ?? ''),
            'state' => (string) ($to['state'] ?? ''),
            'zip' => (string) ($to['zip'] ?? ''),
            'country' => (string) ($to['country'] ?? 'US') ?: 'US',
            'phone' => (string) ($to['phone'] ?? ''),
            'email' => (string) ($order['customer']['email'] ?? $order['email'] ?? ''),
            'residential' => trim((string) ($to['company'] ?? '')) === '',
            'items' => implode(', ', $skus),
            'item_lines' => $items,
            'weight_oz' => round($weightOz, 2),
            'actual_weight_oz' => round($actualOz, 2),
            'act_length' => round($actDims['length'], 2),
            'act_width' => round($actDims['width'], 2),
            'act_height' => round($actDims['height'], 2),
            'label_qty' => $labelQtySum > 0 ? $labelQtySum : null,
            'ship' => $shipSum > 0 ? round($shipSum, 2) : null,
            'temu_ship' => $temuSum > 0 ? round($temuSum, 2) : null,
            'inv' => $inv,
            'inv_short' => $invShort,
            'length' => round($dims['length'], 2),
            'width' => round($dims['width'], 2),
            'height' => round($dims['height'], 2),
            'size_missing' => $masterMissing || $dims['length'] <= 0 || $weightOz <= 0,
            'buyer_method' => (string) ($order['delivery_method']['name'] ?? ''),
            'buyer_paid' => is_numeric($order['delivery_cost'] ?? null) ? round((float) $order['delivery_cost'], 2) : null,
            'order_total' => is_numeric($order['total_price'] ?? null) ? round((float) $order['total_price'], 2) : null,
            'warehouse' => $warehouse,
        ];
    }
}
