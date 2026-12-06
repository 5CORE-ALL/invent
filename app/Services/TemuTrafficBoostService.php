<?php

namespace App\Services;

use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Models\TemuMetric;
use App\Models\TemuOrder;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Temu Traffic Boost — Seller Center top-product restock.
 *
 * Estimated lost sales = out-of-stock days in the look-ahead window
 * × average items sold per day × base price.
 * Days of supply = sellable stock (ordinary + pre-sale) ÷ average daily sales.
 * Average daily sales = Temu units in the last 30 complete Pacific days ÷ 30.
 *
 * Pull reads temu.local.goods.sku.stock.query.
 * Push writes bg.local.goods.stock.edit (stockType 0 ordinary, stockType 1 pre-sale)
 * and only for rows the saved rules approve.
 */
class TemuTrafficBoostService
{
    public function __construct(private TemuApiService $api) {}

    /**
     * @return array<string, mixed>
     */
    public static function defaultRules(): array
    {
        return [
            'horizon_days' => 14,
            'approve_under_days' => 14,
            'min_lost_sales' => 1,
            'almost_sold_out_days' => 14,
            'cover_days' => 14,
            'raise_regular_to_inv' => true,
            'allow_presale' => true,
            'never_lower_regular' => true,
            'max_presale_qty' => 200,
            'max_target_qty' => 500,
            'max_pull' => 150,
            'max_push' => 80,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalizeRules(array $input): array
    {
        $base = self::defaultRules();
        $int = static function (string $key, int $min, int $max) use ($input, $base): int {
            $raw = $input[$key] ?? $base[$key];
            $n = is_numeric($raw) ? (int) $raw : (int) $base[$key];

            return max($min, min($max, $n));
        };
        $bool = static function (string $key) use ($input, $base): bool {
            $raw = $input[$key] ?? $base[$key];
            if (is_bool($raw)) {
                return $raw;
            }
            if (is_numeric($raw)) {
                return (int) $raw === 1;
            }

            return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes', 'on'], true);
        };
        $money = $input['min_lost_sales'] ?? $base['min_lost_sales'];
        $minLost = is_numeric($money) ? round((float) $money, 2) : (float) $base['min_lost_sales'];

        return [
            'horizon_days' => $int('horizon_days', 1, 60),
            'approve_under_days' => $int('approve_under_days', 1, 60),
            'min_lost_sales' => max(0, min(1000000, $minLost)),
            'almost_sold_out_days' => $int('almost_sold_out_days', 1, 60),
            'cover_days' => $int('cover_days', 1, 90),
            'raise_regular_to_inv' => $bool('raise_regular_to_inv'),
            'allow_presale' => $bool('allow_presale'),
            'never_lower_regular' => $bool('never_lower_regular'),
            'max_presale_qty' => $int('max_presale_qty', 0, 1000000),
            'max_target_qty' => $int('max_target_qty', 1, 1000000),
            'max_pull' => $int('max_pull', 1, 500),
            'max_push' => $int('max_push', 1, 200),
        ];
    }

    /**
     * Decide approval and the regular / pre-sale quantities the rules would push.
     *
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    public static function plan(int $ordinary, int $presale, float $l30, float $basePrice, int $warehouseInv, array $rules): array
    {
        $rules = self::normalizeRules($rules);
        $ordinary = max(0, $ordinary);
        $presale = max(0, $presale);
        $sellable = $ordinary + $presale;
        $daily = $l30 > 0 ? $l30 / 30 : 0.0;
        $daysExact = $daily > 0 ? $sellable / $daily : null;
        $days = $daysExact === null ? null : round($daysExact, 1);
        $horizon = (int) $rules['horizon_days'];
        $oosExact = $daysExact === null ? 0.0 : max(0.0, $horizon - $daysExact);
        $lost = round($oosExact * $daily * max(0.0, $basePrice), 2);

        $target = $sellable;
        if ($daily > 0) {
            $need = (int) ceil($daily * (int) $rules['cover_days']);
            $need = min($need, (int) $rules['max_target_qty']);
            $target = max($need, 0);
        }

        $regular = $ordinary;
        if ($rules['raise_regular_to_inv'] && $target > $ordinary) {
            $raised = min($target, max($ordinary, max(0, $warehouseInv)));
            if ($rules['never_lower_regular']) {
                $raised = max($raised, $ordinary);
            }
            $regular = $raised;
        }
        if ($rules['never_lower_regular']) {
            $regular = max($regular, $ordinary);
        }

        $newPresale = $presale;
        if ($rules['allow_presale']) {
            $newPresale = min(max(0, $target - $regular), (int) $rules['max_presale_qty']);
        }

        $updated = $regular + $newPresale;
        $almost = $daysExact !== null && $daysExact <= (float) $rules['almost_sold_out_days'];

        $approved = false;
        if ($daily <= 0) {
            $reason = 'No sales in the last 30 days, so demand cannot be projected.';
        } elseif ($basePrice <= 0) {
            $reason = 'No base price on this SKU.';
        } elseif ($daysExact !== null && $daysExact >= (float) $rules['approve_under_days']) {
            $reason = 'Days of supply are already '.$days.'.';
        } elseif ($lost < (float) $rules['min_lost_sales']) {
            $reason = 'Estimated lost sales are under the minimum.';
        } elseif ($regular === $ordinary && $newPresale === $presale) {
            $reason = 'Stock already covers the rule. Nothing to push.';
        } else {
            $approved = true;
            $reason = 'Days of supply '.$days.', $'.number_format($lost, 2).' at risk in the next '.$horizon.' days.';
        }

        return [
            'daily' => round($daily, 4),
            'days_of_supply' => $days,
            'oos_days' => round($oosExact, 2),
            'lost_sales' => $lost,
            'target_qty' => $target,
            'regular_qty' => $regular,
            'presale_qty' => $newPresale,
            'updated_total' => $updated,
            'almost_sold_out' => $almost,
            'approved' => $approved,
            'reason' => $reason,
        ];
    }

    /**
     * @return array<string, array{sku_id: string, out_sku: string, ordinary: int, presale: int}>
     */
    public static function parseStockResult(mixed $result): array
    {
        if (! is_array($result)) {
            return [];
        }

        $blocks = [];
        if (isset($result['stockList']) && is_array($result['stockList'])) {
            $blocks = $result['stockList'];
        } elseif (isset($result['skuStockInfoList']) && is_array($result['skuStockInfoList'])) {
            $blocks = [$result];
        } elseif (array_is_list($result)) {
            $blocks = $result;
        }

        $out = [];
        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }
            $infos = $block['skuStockInfoList'] ?? null;
            if (! is_array($infos)) {
                $infos = isset($block['skuId']) ? [$block] : [];
            }
            foreach ($infos as $info) {
                if (! is_array($info)) {
                    continue;
                }
                $skuId = trim((string) ($info['skuId'] ?? ''));
                if ($skuId === '') {
                    continue;
                }
                $out[$skuId] = [
                    'sku_id' => $skuId,
                    'out_sku' => trim((string) ($info['outSkuSn'] ?? '')),
                    'ordinary' => self::stockAmount($info['selfOrdinaryStock'] ?? null),
                    'presale' => self::stockAmount($info['selfPreSaleStock'] ?? null),
                ];
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if (! Schema::hasTable('temu_traffic_boost_settings')) {
            return self::defaultRules();
        }
        $row = DB::table('temu_traffic_boost_settings')->orderBy('id')->first();
        if ($row === null || $row->rules === null || $row->rules === '') {
            return self::defaultRules();
        }
        $decoded = is_array($row->rules) ? $row->rules : json_decode((string) $row->rules, true);

        return self::normalizeRules(is_array($decoded) ? $decoded : []);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function saveRules(array $input): array
    {
        $rules = self::normalizeRules($input);
        if (! Schema::hasTable('temu_traffic_boost_settings')) {
            return $rules;
        }
        $payload = json_encode($rules);
        $exists = DB::table('temu_traffic_boost_settings')->where('id', 1)->exists();
        if ($exists) {
            DB::table('temu_traffic_boost_settings')->where('id', 1)->update([
                'rules' => $payload,
                'updated_at' => now(),
            ]);
        } else {
            DB::table('temu_traffic_boost_settings')->insert([
                'id' => 1,
                'rules' => $payload,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $rules;
    }

    /**
     * @return array{ok: bool, message: string, rules: array<string, mixed>, rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function rows(): array
    {
        if (! $this->tablesReady()) {
            return $this->emptyPayload('Run the Temu Traffic Boost migration, then reload this page.');
        }

        $rules = $this->rules();
        $rows = $this->displayRows($this->assemble($rules));

        return [
            'ok' => true,
            'message' => '',
            'rules' => $rules,
            'rows' => $rows,
            'summary' => $this->summary($rows),
        ];
    }

    /**
     * @return array{ok: bool, message: string, rules: array<string, mixed>, rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function pull(): array
    {
        if (! $this->tablesReady()) {
            return $this->emptyPayload('Run the Temu Traffic Boost migration, then pull again.');
        }
        if (! $this->api->isConfigured()) {
            return $this->emptyPayload('Temu API credentials are missing. Set TEMU_APP_KEY, TEMU_SECRET_KEY, and TEMU_ACCESS_TOKEN.');
        }

        $rules = $this->rules();
        $all = $this->assemble($rules);
        $picked = $this->pullPool($all, $rules);
        if ($picked === []) {
            $rows = $this->displayRows($all);

            return [
                'ok' => true,
                'message' => 'No Temu goods to pull.',
                'rules' => $rules,
                'rows' => $rows,
                'summary' => $this->summary($rows),
            ];
        }

        $bySkuId = [];
        foreach ($picked as $row) {
            $bySkuId[(string) $row['sku_id']] = $row;
        }

        $parsed = [];
        $errors = [];
        $chunks = array_chunk(array_keys($bySkuId), 30);
        foreach ($chunks as $chunk) {
            $ids = array_map(fn (string $id) => $this->temuId($id), $chunk);
            $res = $this->api->callOpenApi('temu.local.goods.sku.stock.query', [
                'skuIdList' => array_values($ids),
            ], 30);
            $got = self::parseStockResult($res['result'] ?? null);
            if ($got === [] && empty($res['success'])) {
                $fallback = $this->pullPerGoods($chunk, $bySkuId);
                $got = $fallback['parsed'];
                if ($got === [] && ($fallback['error'] ?? '') !== '') {
                    $errors[] = $fallback['error'];
                } elseif ($got === [] && ($res['message'] ?? $res['errorMsg'] ?? '') !== '') {
                    $errors[] = (string) ($res['message'] ?? $res['errorMsg']);
                }
            }
            foreach ($got as $skuId => $stock) {
                $parsed[(string) $skuId] = $stock;
            }
        }

        $now = now();
        $updated = 0;
        foreach ($parsed as $skuId => $stock) {
            $row = $bySkuId[$skuId] ?? null;
            if ($row === null) {
                continue;
            }
            $this->storeStock(
                (string) $row['sku'],
                (string) $row['goods_id'],
                (string) $skuId,
                (int) $stock['ordinary'],
                (int) $stock['presale'],
                $now
            );
            TemuMetric::query()->where('sku', $row['sku'])->update([
                'quantity' => (int) $stock['ordinary'],
            ]);
            $updated++;
        }

        $rows = $this->displayRows($this->assemble($rules));
        $message = 'Pulled live stock for '.$updated.' of '.count($picked).' SKU(s).';
        if ($errors !== []) {
            $message .= ' '.implode(' ', array_slice(array_unique($errors), 0, 2));
        }

        return [
            'ok' => $updated > 0 || $errors === [],
            'message' => $message,
            'rules' => $rules,
            'rows' => $rows,
            'summary' => $this->summary($rows),
        ];
    }

    /**
     * Push regular and pre-sale quantities for rows the rules still approve.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array{ok: bool, message: string, results: list<array<string, mixed>>, rows: list<array<string, mixed>>, summary: array<string, mixed>, rules: array<string, mixed>}
     */
    public function push(array $items): array
    {
        $rules = $this->rules();
        if (! $this->tablesReady()) {
            return [
                'ok' => false,
                'message' => 'Run the Temu Traffic Boost migration, then push again.',
                'results' => [],
                'rows' => [],
                'summary' => $this->summary([]),
                'rules' => $rules,
            ];
        }
        if (! $this->api->isConfigured()) {
            return [
                'ok' => false,
                'message' => 'Temu API credentials are missing.',
                'results' => [],
                'rows' => $this->displayRows($this->assemble($rules)),
                'summary' => $this->summary([]),
                'rules' => $rules,
            ];
        }

        $bySku = [];
        foreach ($this->assemble($rules) as $row) {
            $bySku[$this->norm((string) $row['sku'])] = $row;
        }

        $accepted = [];
        $results = [];
        $seen = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $sku = trim((string) ($item['sku'] ?? ''));
            $key = $this->norm($sku);
            if ($sku === '' || $key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $row = $bySku[$key] ?? null;
            if ($row === null || empty($row['approved'])) {
                $results[] = [
                    'sku' => $sku,
                    'ok' => false,
                    'message' => $row === null ? 'This SKU is not on the Traffic Boost list.' : (string) ($row['reason'] ?? 'Not approved.'),
                ];

                continue;
            }
            if (count($accepted) >= (int) $rules['max_push']) {
                $results[] = [
                    'sku' => $sku,
                    'ok' => false,
                    'message' => 'Over the push limit of '.$rules['max_push'].'. Push this batch, then run again.',
                ];

                continue;
            }

            $regular = max(0, (int) ($item['regular_qty'] ?? $row['regular_qty']));
            $presale = max(0, (int) ($item['presale_qty'] ?? $row['presale_qty']));
            $regular = min($regular, (int) $rules['max_target_qty']);
            $presale = min($presale, (int) $rules['max_presale_qty']);
            if ($rules['never_lower_regular']) {
                $regular = max($regular, (int) $row['current_qty']);
            }
            if (! $rules['allow_presale']) {
                $presale = (int) $row['current_presale'];
            }
            if ($regular === (int) $row['current_qty'] && $presale === (int) $row['current_presale']) {
                $results[] = [
                    'sku' => $sku,
                    'ok' => false,
                    'message' => 'Nothing to push. Quantity already matches Temu.',
                ];

                continue;
            }
            if ((string) $row['goods_id'] === '' || (string) $row['sku_id'] === '') {
                $results[] = [
                    'sku' => $sku,
                    'ok' => false,
                    'message' => 'Missing Temu goods id or SKU id.',
                ];

                continue;
            }

            $accepted[] = [
                'sku' => (string) $row['sku'],
                'goods_id' => (string) $row['goods_id'],
                'sku_id' => (string) $row['sku_id'],
                'regular_qty' => $regular,
                'current_qty' => (int) $row['current_qty'],
                'presale_qty' => $presale,
                'current_presale' => (int) $row['current_presale'],
            ];
        }

        if ($accepted === []) {
            $rows = $this->displayRows($this->assemble($rules));

            return [
                'ok' => false,
                'message' => $results === [] ? 'No approved rows to push.' : 'Nothing was pushed.',
                'results' => $results,
                'rows' => $rows,
                'summary' => $this->summary($rows),
                'rules' => $rules,
            ];
        }

        $sent = $this->sendStock($accepted);
        $byResult = [];
        foreach ($sent as $line) {
            $byResult[$this->norm((string) $line['sku'])] = $line;
        }

        $okCount = 0;
        foreach ($accepted as $line) {
            $lineResult = $byResult[$this->norm($line['sku'])] ?? ['ok' => false, 'message' => 'No response from Temu.'];
            $results[] = [
                'sku' => $line['sku'],
                'ok' => (bool) $lineResult['ok'],
                'message' => (string) $lineResult['message'],
            ];
            if (! empty($lineResult['ok'])) {
                $okCount++;
                $ordinary = array_key_exists('ordinary', $lineResult) ? (int) $lineResult['ordinary'] : $line['regular_qty'];
                $presale = array_key_exists('presale', $lineResult) ? (int) $lineResult['presale'] : $line['presale_qty'];
                $this->storeStock($line['sku'], $line['goods_id'], $line['sku_id'], $ordinary, $presale, now(), 'pushed', (string) $lineResult['message']);
                TemuMetric::query()->where('sku', $line['sku'])->update(['quantity' => $ordinary]);
            } else {
                $this->rememberPush($line['sku'], 'failed', (string) $lineResult['message']);
            }
        }

        $rows = $this->displayRows($this->assemble($rules));

        return [
            'ok' => $okCount > 0,
            'message' => 'Pushed '.$okCount.' of '.count($accepted).' approved SKU(s) to Temu.',
            'results' => $results,
            'rows' => $rows,
            'summary' => $this->summary($rows),
            'rules' => $rules,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{sku: string, ok: bool, message: string, ordinary?: int, presale?: int}>
     */
    public function sendStock(array $lines): array
    {
        if ($lines === []) {
            return [];
        }
        if (! $this->api->isConfigured()) {
            return array_map(static fn (array $line): array => [
                'sku' => (string) ($line['sku'] ?? ''),
                'ok' => false,
                'message' => 'Temu API credentials are missing.',
            ], $lines);
        }

        $state = [];
        foreach ($lines as $line) {
            $sku = (string) ($line['sku'] ?? '');
            $state[$sku] = [
                'sku' => $sku,
                'ok' => true,
                'message' => 'Stock updated on Temu.',
                'ordinary' => (int) ($line['regular_qty'] ?? $line['current_qty'] ?? 0),
                'presale' => (int) ($line['presale_qty'] ?? $line['current_presale'] ?? 0),
                'ordinary_sent' => false,
                'presale_sent' => false,
            ];
        }

        $groups = [
            0 => [],
            1 => [],
        ];
        foreach ($lines as $line) {
            $goodsId = (string) ($line['goods_id'] ?? '');
            $sku = (string) ($line['sku'] ?? '');
            if ($goodsId === '' || $sku === '') {
                $state[$sku]['ok'] = false;
                $state[$sku]['message'] = 'Missing Temu goods id.';

                continue;
            }
            if ((int) $line['regular_qty'] !== (int) $line['current_qty']) {
                $groups[0][$goodsId][$sku] = [
                    'skuId' => $this->temuId((string) $line['sku_id']),
                    'stockTarget' => (int) $line['regular_qty'],
                ];
            }
            if ((int) $line['presale_qty'] !== (int) $line['current_presale']) {
                $groups[1][$goodsId][$sku] = [
                    'skuId' => $this->temuId((string) $line['sku_id']),
                    'stockTarget' => (int) $line['presale_qty'],
                ];
            }
        }

        foreach ($groups as $stockType => $byGoods) {
            foreach ($byGoods as $goodsId => $skuMap) {
                $res = $this->api->callOpenApi('bg.local.goods.stock.edit', [
                    'goodsId' => $this->temuId((string) $goodsId),
                    'stockType' => $stockType,
                    'skuStockTargetList' => array_values($skuMap),
                ], 45);
                $check = $this->stockEditOk($res);
                foreach (array_keys($skuMap) as $sku) {
                    if (! isset($state[$sku])) {
                        continue;
                    }
                    if ($stockType === 0) {
                        $state[$sku]['ordinary_sent'] = true;
                        if ($check['ok']) {
                            $state[$sku]['ordinary'] = (int) $skuMap[$sku]['stockTarget'];
                        }
                    } else {
                        $state[$sku]['presale_sent'] = true;
                        if ($check['ok']) {
                            $state[$sku]['presale'] = (int) $skuMap[$sku]['stockTarget'];
                        }
                    }
                    if (! $check['ok']) {
                        $state[$sku]['ok'] = false;
                        $state[$sku]['message'] = ($stockType === 0 ? 'Regular qty: ' : 'Pre-sale qty: ').$check['message'];
                    }
                }
                usleep(100000);
            }
        }

        $out = [];
        foreach ($state as $line) {
            if ($line['ok'] && ! $line['ordinary_sent'] && ! $line['presale_sent']) {
                $line['ok'] = false;
                $line['message'] = 'Nothing to push.';
            }
            unset($line['ordinary_sent'], $line['presale_sent']);
            $out[] = $line;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $res
     * @return array{ok: bool, message: string}
     */
    private function stockEditOk(array $res): array
    {
        if (empty($res['success'])) {
            return ['ok' => false, 'message' => (string) ($res['message'] ?? $res['errorMsg'] ?? 'Temu rejected the stock update.')];
        }
        $result = is_array($res['result'] ?? null) ? $res['result'] : [];
        if (array_key_exists('operateResult', $result) && $result['operateResult'] === false) {
            return ['ok' => false, 'message' => (string) ($result['msg'] ?? 'Temu did not apply the stock update.')];
        }
        $failed = [];
        foreach ($result['skuStockEditStatusInfoList'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (array_key_exists('stockEditStatus', $row) && $row['stockEditStatus'] === false) {
                $failed[] = trim((string) ($row['skuId'] ?? '').' '.($row['errorMsg'] ?? 'failed'));
            }
        }
        if ($failed !== []) {
            return ['ok' => false, 'message' => implode('; ', array_slice($failed, 0, 3))];
        }

        return ['ok' => true, 'message' => 'Stock updated on Temu.'];
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return list<array<string, mixed>>
     */
    private function assemble(array $rules): array
    {
        $metrics = TemuMetric::query()
            ->whereNotNull('goods_id')
            ->where('goods_id', '!=', '')
            ->whereNotNull('sku_id')
            ->where('sku_id', '!=', '')
            ->get(['sku', 'sku_id', 'goods_id', 'base_price', 'quantity', 'quantity_purchased_l30', 'listing_status']);

        $best = [];
        foreach ($metrics as $metric) {
            $sku = trim((string) $metric->sku);
            if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                continue;
            }
            $status = strtolower(trim((string) $metric->listing_status));
            if (in_array($status, ['removed', 'deleted', 'delete', 'draft'], true)) {
                continue;
            }
            $key = $this->norm($sku);
            if ($key === '') {
                continue;
            }
            $price = (float) ($metric->base_price ?? 0);
            if (! isset($best[$key]) || ($price > 0 && (float) ($best[$key]->base_price ?? 0) <= 0)) {
                $best[$key] = $metric;
            }
        }
        if ($best === []) {
            return [];
        }

        $skus = [];
        foreach ($best as $metric) {
            $skus[] = (string) $metric->sku;
        }
        $l30 = $this->l30ByNormalizedSku($skus);
        $stocks = $this->stockByNormalizedSku($skus);

        $scored = [];
        foreach ($best as $key => $metric) {
            $stock = $stocks[$key] ?? null;
            $ordinary = $stock !== null ? (int) $stock['ordinary_qty'] : (int) ($metric->quantity ?? 0);
            $presale = $stock !== null ? (int) $stock['presale_qty'] : 0;
            $sold = (int) ($l30[$key] ?? 0);
            if ($sold <= 0) {
                $sold = (int) ($metric->quantity_purchased_l30 ?? 0);
            }
            $plan = self::plan($ordinary, $presale, (float) $sold, (float) ($metric->base_price ?? 0), 0, $rules);
            $show = $plan['approved']
                || ($plan['days_of_supply'] !== null && $plan['days_of_supply'] <= max((int) $rules['approve_under_days'], (int) $rules['almost_sold_out_days']));
            if (! $show && $sold <= 0) {
                continue;
            }
            if (! $show) {
                continue;
            }
            $scored[] = [
                'sku' => (string) $metric->sku,
                'norm' => $key,
                'goods_id' => trim((string) $metric->goods_id),
                'sku_id' => trim((string) $metric->sku_id),
                'base_price' => round((float) ($metric->base_price ?? 0), 2),
                'current_qty' => $ordinary,
                'current_presale' => $presale,
                'l30' => $sold,
                'pulled_at' => $stock['pulled_at'] ?? null,
                'push_status' => $stock['last_push_status'] ?? '',
                'push_message' => $stock['last_push_message'] ?? '',
                'plan' => $plan,
            ];
        }

        usort($scored, function (array $a, array $b): int {
            $lost = ($b['plan']['lost_sales'] <=> $a['plan']['lost_sales']);
            if ($lost !== 0) {
                return $lost;
            }

            return ((float) ($a['plan']['days_of_supply'] ?? 9999)) <=> ((float) ($b['plan']['days_of_supply'] ?? 9999));
        });
        $scored = array_slice($scored, 0, 1000);
        if ($scored === []) {
            return [];
        }

        $skuList = array_map(static fn (array $row): string => $row['sku'], $scored);
        $products = $this->productsByNormalizedSku($skuList);
        $shopify = ShopifySku::mapByProductSkus($skuList);

        $rows = [];
        foreach ($scored as $row) {
            $product = $products[$row['norm']] ?? null;
            $shop = $shopify->get($row['sku']);
            $inv = $shop !== null ? (int) ($shop->inv ?? 0) : 0;
            $plan = self::plan(
                (int) $row['current_qty'],
                (int) $row['current_presale'],
                (float) $row['l30'],
                (float) $row['base_price'],
                $inv,
                $rules
            );
            $title = '';
            $image = '';
            if ($product !== null) {
                $title = trim((string) ($product['title'] ?? ''));
                $image = $this->imageUrl((string) ($product['image'] ?? ''));
            }
            if ($title === '') {
                $title = $row['sku'];
            }
            $rows[] = [
                'sku' => $row['sku'],
                'title' => $title,
                'image' => $image,
                'goods_id' => $row['goods_id'],
                'sku_id' => $row['sku_id'],
                'base_price' => $row['base_price'],
                'current_qty' => (int) $row['current_qty'],
                'current_presale' => (int) $row['current_presale'],
                'l30' => (int) $row['l30'],
                'inv' => $inv,
                'daily' => $plan['daily'],
                'days_of_supply' => $plan['days_of_supply'],
                'oos_days' => $plan['oos_days'],
                'lost_sales' => $plan['lost_sales'],
                'regular_qty' => $plan['regular_qty'],
                'presale_qty' => $plan['presale_qty'],
                'updated_total' => $plan['updated_total'],
                'almost_sold_out' => $plan['almost_sold_out'],
                'approved' => $plan['approved'],
                'reason' => $plan['reason'],
                'picked' => (bool) $plan['approved'],
                'pulled_at' => $row['pulled_at'],
                'push_status' => (string) $row['push_status'],
                'push_message' => (string) $row['push_message'],
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function displayRows(array $rows): array
    {
        return array_values(array_filter($rows, static function (array $row): bool {
            return ! empty($row['approved'])
                || ($row['days_of_supply'] !== null && (float) $row['days_of_supply'] <= 60);
        }));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $rules
     * @return list<array<string, mixed>>
     */
    private function pullPool(array $rows, array $rules): array
    {
        $limit = (int) $rules['max_pull'];
        $horizon = (float) $rules['horizon_days'];
        $picked = [];
        foreach ($rows as $row) {
            if ((string) ($row['goods_id'] ?? '') === '' || (string) ($row['sku_id'] ?? '') === '') {
                continue;
            }
            $days = $row['days_of_supply'];
            $near = $days !== null && (float) $days <= $horizon * 2;
            $low = (int) ($row['current_qty'] ?? 0) <= 20 && (int) ($row['l30'] ?? 0) > 0;
            if (! empty($row['approved']) || $near || $low) {
                $picked[] = $row;
            }
            if (count($picked) >= $limit) {
                break;
            }
        }

        return $picked;
    }

    /**
     * @param  list<string>  $skuIds
     * @param  array<string, array<string, mixed>>  $bySkuId
     * @return array{parsed: array<string, array<string, mixed>>, error: string}
     */
    private function pullPerGoods(array $skuIds, array $bySkuId): array
    {
        $parsed = [];
        $error = '';
        $byGoods = [];
        foreach ($skuIds as $skuId) {
            $row = $bySkuId[(string) $skuId] ?? null;
            if ($row === null) {
                continue;
            }
            $byGoods[(string) $row['goods_id']][] = (string) $skuId;
        }
        $calls = 0;
        foreach ($byGoods as $goodsId => $ids) {
            if ($calls >= 40) {
                $error = 'Stopped after 40 per-goods stock calls.';
                break;
            }
            $calls++;
            $res = $this->api->callOpenApi('temu.local.goods.sku.stock.query', [
                'goodsId' => $this->temuId($goodsId),
                'skuIdList' => array_map(fn (string $id) => $this->temuId($id), $ids),
            ], 25);
            $got = self::parseStockResult($res['result'] ?? null);
            if ($got === [] && $error === '' && empty($res['success'])) {
                $error = (string) ($res['message'] ?? $res['errorMsg'] ?? 'Temu stock query failed.');
            }
            foreach ($got as $skuId => $stock) {
                $parsed[(string) $skuId] = $stock;
            }
        }

        return ['parsed' => $parsed, 'error' => $error];
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, int>
     */
    private function l30ByNormalizedSku(array $skus): array
    {
        $out = [];
        $compact = [];
        foreach ($skus as $sku) {
            $n = $this->norm($sku);
            if ($n === '') {
                continue;
            }
            $out[$n] = 0;
            $compact[str_replace(' ', '', $n)] = $n;
        }
        if ($out === [] || ! Schema::hasTable('temu_orders')) {
            return $out;
        }

        [$start, $end] = TemuShopifySalesService::channelMasterL30Window();
        $appTz = config('app.timezone');
        $rows = TemuOrder::query()
            ->whereBetween('parent_order_time', [
                $start->copy()->setTimezone($appTz),
                $end->copy()->setTimezone($appTz),
            ])
            ->where(function ($q) {
                $q->whereNull('order_status_text')
                    ->orWhereRaw('UPPER(order_status_text) NOT IN (?, ?)', ['CANCELED', 'CANCELLED']);
            })
            ->selectRaw('ext_code, display_sku, SUM(quantity) as units')
            ->groupBy('ext_code', 'display_sku')
            ->get();

        foreach ($rows as $row) {
            $sku = trim((string) ($row->ext_code ?? ''));
            if ($sku === '') {
                $sku = trim((string) ($row->display_sku ?? ''));
            }
            if ($sku === '') {
                continue;
            }
            $n = $this->norm($sku);
            $qty = (int) $row->units;
            if (isset($out[$n])) {
                $out[$n] += $qty;

                continue;
            }
            $flat = str_replace(' ', '', $n);
            if (isset($compact[$flat])) {
                $out[$compact[$flat]] += $qty;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, array<string, mixed>>
     */
    private function stockByNormalizedSku(array $skus): array
    {
        if (! Schema::hasTable('temu_traffic_boost_stocks') || $skus === []) {
            return [];
        }
        $out = [];
        foreach (array_chunk($skus, 500) as $chunk) {
            $rows = DB::table('temu_traffic_boost_stocks')->whereIn('sku', $chunk)->get();
            foreach ($rows as $row) {
                $key = $this->norm((string) $row->sku);
                if ($key === '') {
                    continue;
                }
                $out[$key] = [
                    'ordinary_qty' => (int) $row->ordinary_qty,
                    'presale_qty' => (int) $row->presale_qty,
                    'pulled_at' => $row->pulled_at ? (string) $row->pulled_at : null,
                    'last_push_status' => (string) ($row->last_push_status ?? ''),
                    'last_push_message' => (string) ($row->last_push_message ?? ''),
                ];
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, array{title: string, image: string}>
     */
    private function productsByNormalizedSku(array $skus): array
    {
        $out = [];
        foreach (array_chunk($skus, 500) as $chunk) {
            $rows = ProductMaster::query()
                ->whereIn('sku', $chunk)
                ->get(['sku', 'title150', 'title100', 'title80', 'main_image']);
            foreach ($rows as $row) {
                $key = $this->norm((string) $row->sku);
                if ($key === '' || isset($out[$key])) {
                    continue;
                }
                $title = trim((string) ($row->title150 ?: $row->title100 ?: $row->title80 ?: ''));
                $out[$key] = [
                    'title' => $title,
                    'image' => (string) ($row->main_image ?? ''),
                ];
            }
        }

        return $out;
    }

    private function storeStock(string $sku, string $goodsId, string $skuId, int $ordinary, int $presale, Carbon $pulledAt, ?string $status = null, ?string $message = null): void
    {
        if (! Schema::hasTable('temu_traffic_boost_stocks')) {
            return;
        }
        $existing = DB::table('temu_traffic_boost_stocks')->where('sku', $sku)->first();
        $data = [
            'goods_id' => $goodsId,
            'sku_id' => $skuId,
            'ordinary_qty' => max(0, $ordinary),
            'presale_qty' => max(0, $presale),
            'pulled_at' => $pulledAt,
            'updated_at' => now(),
        ];
        if ($status !== null) {
            $data['last_push_status'] = $status;
            $data['last_push_message'] = $message;
        }
        if ($existing) {
            DB::table('temu_traffic_boost_stocks')->where('sku', $sku)->update($data);
        } else {
            $data['sku'] = $sku;
            $data['created_at'] = now();
            if ($status === null) {
                $data['last_push_status'] = null;
                $data['last_push_message'] = null;
            }
            DB::table('temu_traffic_boost_stocks')->insert($data);
        }
    }

    private function rememberPush(string $sku, string $status, string $message): void
    {
        if (! Schema::hasTable('temu_traffic_boost_stocks')) {
            return;
        }
        DB::table('temu_traffic_boost_stocks')->where('sku', $sku)->update([
            'last_push_status' => $status,
            'last_push_message' => $message,
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function summary(array $rows): array
    {
        $lost = 0.0;
        $approved = 0;
        foreach ($rows as $row) {
            if (! empty($row['approved'])) {
                $approved++;
                $lost += (float) ($row['lost_sales'] ?? 0);
            }
        }

        return [
            'count' => count($rows),
            'approved' => $approved,
            'lost_sales' => round($lost, 2),
        ];
    }

    /**
     * @return array{ok: bool, message: string, rules: array<string, mixed>, rows: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function emptyPayload(string $message): array
    {
        return [
            'ok' => false,
            'message' => $message,
            'rules' => self::defaultRules(),
            'rows' => [],
            'summary' => $this->summary([]),
        ];
    }

    private function tablesReady(): bool
    {
        return Schema::hasTable('temu_metrics') && Schema::hasTable('temu_traffic_boost_settings') && Schema::hasTable('temu_traffic_boost_stocks');
    }

    private function norm(string $sku): string
    {
        $sku = strtoupper(trim($sku));
        $sku = preg_replace('/(\d+)\s*(PCS?|PIECES?)$/i', '$1PC', $sku) ?? $sku;
        $sku = preg_replace('/\s+/', ' ', $sku) ?? $sku;

        return $sku;
    }

    private function temuId(string $id): int|string
    {
        if ($id !== '' && ctype_digit($id) && (float) $id <= PHP_INT_MAX) {
            return (int) $id;
        }

        return $id;
    }

    private function imageUrl(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '';
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '//')) {
            return $path;
        }

        return asset('storage/'.ltrim($path, '/'));
    }

    private static function stockAmount(mixed $node): int
    {
        if (is_array($node)) {
            return max(0, (int) ($node['stock'] ?? 0));
        }
        if (is_numeric($node)) {
            return max(0, (int) $node);
        }

        return 0;
    }
}
