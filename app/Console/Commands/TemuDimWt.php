<?php

namespace App\Console\Commands;

use App\Services\Temu2ApiService;
use App\Services\Temu3ApiService;
use App\Services\TemuApiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class TemuDimWt extends Command
{
    protected $signature = 'temu:dimwt {sku : Seller SKU}
                            {--shop=temu1 : temu1, temu2 or temu3}
                            {--raw : Print what the Temu product-detail call returns for this SKU}
                            {--probe : Try other Temu update call names that might accept package size}
                            {--send : Actually push the Dim/Wt Master weight and size to Temu}';

    protected $description = 'Show the Dim/Wt Master figures, the live Temu package size, and (with --send) push them with the exact Temu answer.';

    public function handle(): int
    {
        $sku = trim((string) $this->argument('sku'));
        $service = match (strtolower((string) $this->option('shop'))) {
            'temu2' => app(Temu2ApiService::class),
            'temu3' => app(Temu3ApiService::class),
            default => app(TemuApiService::class),
        };

        $row = DB::table('product_master')->where('sku', $sku)->first(['sku', 'Values']);
        $values = $row ? (is_string($row->Values) ? json_decode($row->Values, true) : $row->Values) : null;
        $values = is_array($values) ? $values : [];
        $num = static function (array $keys) use ($values): ?float {
            foreach ($keys as $key) {
                $v = $values[$key] ?? null;
                if (is_string($v)) {
                    $v = str_replace(',', '', trim($v));
                }
                if ($v !== null && $v !== '' && is_numeric($v) && (float) $v > 0) {
                    return round((float) $v, 3);
                }
            }

            return null;
        };
        $wt = $num(['wt_act', 'wt_decl']);
        if ($wt === null && ($kg = $num(['wt_act_kg'])) !== null) {
            $wt = round($kg * 2.20462, 3);
        }
        $l = $num(['l', 'l_decl']);
        $w = $num(['w', 'w_decl']);
        $h = $num(['h', 'h_decl']);

        $this->info('Dim/Wt Master (lb / inches): weight '.($wt ?? '-').'  L '.($l ?? '-').'  W '.($w ?? '-').'  H '.($h ?? '-'));
        if (! $row) {
            $this->warn('SKU is not in product_master.');
        }

        $goodsId = $service->getGoodsIdBySku($sku);
        $skuId = $goodsId ? $service->getSkuIdBySku($sku) : null;
        $this->line('Temu goodsId: '.($goodsId ?: '-').'   skuId: '.($skuId ?: '-'));
        if (! $goodsId || ! $skuId) {
            $this->error('Temu ids are missing for this SKU: that alone makes Push Dim/Wt fail. Sync the Temu listings first.');

            return self::FAILURE;
        }

        if ($this->option('raw')) {
            foreach (['bg.local.goods.detail.query', 'temu.local.goods.detail.retrieve'] as $type) {
                try {
                    $data = (fn () => $this->temuPostRaw(['type' => $type, 'goodsId' => (int) $goodsId]))->call($service);
                } catch (\Throwable $e) {
                    $this->line($type.': '.$e->getMessage());

                    continue;
                }
                $result = is_array($data['result'] ?? null) ? $data['result'] : [];
                $this->info($type.' -> success='.json_encode($data['success'] ?? null).' error='.json_encode($data['errorMsg'] ?? null));
                $this->line('  result keys: '.implode(', ', array_keys($result)));
                foreach (['skuList', 'skuInfoList'] as $listKey) {
                    foreach ((array) ($result[$listKey] ?? []) as $item) {
                        if (is_array($item) && (string) ($item['skuId'] ?? '') === (string) $skuId) {
                            $this->line('  '.$listKey.' row for this SKU: '.mb_substr((string) json_encode($item, JSON_UNESCAPED_SLASHES), 0, 1800));
                        }
                    }
                }
                foreach (['goodsBasic', 'goodsServicePromise', 'goodsProperty'] as $k) {
                    if (isset($result[$k])) {
                        $this->line('  '.$k.': '.mb_substr((string) json_encode($result[$k], JSON_UNESCAPED_SLASHES), 0, 600));
                    }
                }
            }
        }

        $live = (fn () => $this->temuLivePackage((string) $goodsId, (string) $skuId))->call($service);
        $this->line('Live Temu package: '.($live === [] ? 'could not be read' : json_encode($live)));

        if ($this->option('probe')) {
            $row = ['skuId' => (int) $skuId, 'outSkuSn' => $sku, 'productExpressInfo' => [
                'weightInfo' => ['unit' => 'lb', 'weight' => number_format((float) ($wt ?? 1), 2, '.', '')],
                'volumeInfo' => ['unit' => 'in', 'length' => number_format((float) ($l ?? 1), 2, '.', ''), 'width' => number_format((float) ($w ?? 1), 2, '.', ''), 'height' => number_format((float) ($h ?? 1), 2, '.', '')],
            ]];
            $this->info('Probing Temu update calls for package size (unknown call names answer "type not exists"):');
            foreach ([
                'bg.local.goods.sku.update', 'bg.local.goods.sku.info.update', 'bg.local.goods.sku.package.update',
                'bg.local.goods.sku.size.update', 'bg.local.goods.sku.weight.update', 'bg.local.goods.package.update',
                'bg.local.goods.sku.measure.update', 'bg.local.goods.sku.edit', 'bg.local.goods.edit',
            ] as $type) {
                try {
                    $data = (fn () => $this->temuPostRaw([
                        'type' => $type, 'goodsId' => (int) $goodsId, 'skuList' => [$row],
                    ]))->call($service);
                } catch (\Throwable $e) {
                    $this->line(sprintf('  %-40s %s', $type, $e->getMessage()));

                    continue;
                }
                $this->line(sprintf('  %-40s success=%s code=%s msg=%s', $type, json_encode($data['success'] ?? null), json_encode($data['errorCode'] ?? null), mb_substr((string) ($data['errorMsg'] ?? ''), 0, 120)));
            }
            sleep(5);
            $after = (fn () => $this->temuLivePackage((string) $goodsId, (string) $skuId))->call($service);
            $this->line('Live Temu package after probes: '.($after === [] ? 'could not be read' : json_encode($after)));

            return self::SUCCESS;
        }

        if (! $this->option('send')) {
            $this->comment('Add --send to push the figures.');

            return self::SUCCESS;
        }

        $result = $service->updateDimWt($sku, (float) ($l ?? 0), (float) ($w ?? 0), (float) ($h ?? 0), (float) ($wt ?? 0));
        $this->line(($result['success'] ? 'SENT: ' : 'FAILED: ').$result['message']);
        foreach ($service->lastDimWtDebug as $label => $answer) {
            $this->line('  Temu answer to "'.$label.'": '.$answer);
        }
        $after = (fn () => $this->temuLivePackage((string) $goodsId, (string) $skuId))->call($service);
        $this->line('Live Temu package now: '.($after === [] ? 'could not be read' : json_encode($after)));
        if (! $result['success']) {
            $this->line('Waiting 30s and reading again (Temu applies edits late) ...');
            sleep(30);
            $later = (fn () => $this->temuLivePackage((string) $goodsId, (string) $skuId))->call($service);
            $this->line('Live Temu package after 30s: '.($later === [] ? 'could not be read' : json_encode($later)));
        }

        return $result['success'] ? self::SUCCESS : self::FAILURE;
    }
}
