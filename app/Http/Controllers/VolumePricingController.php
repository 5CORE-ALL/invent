<?php

namespace App\Http\Controllers;

use App\Models\AmazonDataView;
use App\Models\ChannelMasterCalculatedData;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Support\VolumePricingRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VolumePricingController extends Controller
{
    public function index()
    {
        return view('pricing-master.volume_pricing_tabulator');
    }

    private static function key(?string $sku): string
    {
        return strtoupper(trim(str_replace("\xc2\xa0", ' ', (string) $sku)));
    }

    /**
     * Rows for the volume pricing table: Parent, SKU, INV, OV L30 (Dil is computed in the browser),
     * plus what the SPRICE $ column needs (LP, Ship, Amazon Ads %, saved SPRICE $).
     */
    public function data(): JsonResponse
    {
        $productMasters = ProductMaster::query()
            ->whereRaw("UPPER(TRIM(sku)) NOT LIKE 'PARENT%'")
            ->orderBy('parent', 'asc')
            ->orderBy('sku', 'asc')
            ->get(['sku', 'parent', 'Values'])
            // DC (discontinued) SKUs are not part of volume pricing
            ->reject(fn ($pm) => strtoupper(trim(ProductMaster::statusValueFromValues($pm->Values ?? []))) === 'DC')
            ->values();

        $skus = $productMasters->pluck('sku')->filter()->unique()->values()->all();
        $shopifyData = $skus === [] ? collect() : ShopifySku::mapByProductSkus($skus);

        // Same Amazon channel Ads% as /price-increase (used for NPFT / NROI)
        $amazonAds = 0.0;
        try {
            $ch = ChannelMasterCalculatedData::query()
                ->whereRaw('LOWER(TRIM(channel)) = ?', ['amazon'])
                ->first(['ads_percentage', 'tacos_percentage']);
            if ($ch) {
                if ($ch->ads_percentage !== null && $ch->ads_percentage !== '') {
                    $amazonAds = round((float) $ch->ads_percentage, 2);
                } elseif ($ch->tacos_percentage !== null && $ch->tacos_percentage !== '') {
                    $amazonAds = round((float) $ch->tacos_percentage, 2);
                }
            }
        } catch (\Throwable $e) {
            $amazonAds = 0.0;
        }

        // SPRICE $ box store shared with /price-increase (one row per SKU)
        $boxBySku = [];
        if (Schema::hasTable('price_increase_box_sprices')) {
            foreach (DB::table('price_increase_box_sprices')->where('sprice', '>', 0)->get(['sku', 'sprice']) as $r) {
                $boxBySku[self::key($r->sku)] = round((float) $r->sprice, 2);
            }
        }

        // Saved Amazon SPRICE: what the box shows for a SKU that never had its own box price
        $amazonSpriceBySku = [];
        if ($skus !== []) {
            try {
                foreach (AmazonDataView::query()->whereIn('sku', $skus)->get(['sku', 'value']) as $av) {
                    $val = is_array($av->value) ? $av->value : (json_decode((string) $av->value, true) ?: []);
                    $spr = $val['SPRICE'] ?? null;
                    if ($spr !== null && $spr !== '' && (float) $spr > 0) {
                        $amazonSpriceBySku[self::key($av->sku)] = round((float) $spr, 2);
                    }
                }
            } catch (\Throwable $e) {
                $amazonSpriceBySku = [];
            }
        }

        $rules = $this->loadRules();

        $rows = [];
        foreach ($productMasters as $pm) {
            $shopify = $shopifyData->get($pm->sku);
            $inv = (int) ($shopify->inv ?? 0);
            $ovL30 = (int) ($shopify->quantity ?? 0);

            $values = $pm->Values ?: [];
            $values = is_array($values) ? $values : (json_decode((string) $values, true) ?: []);
            $lp = 0.0;
            $ship = 0.0;
            $wtActLb = 0.0;
            $wtActKg = 0.0;
            foreach ($values as $k => $v) {
                if (strtolower((string) $k) === 'wt_act') {
                    $wtActLb = (float) $v;
                }
                if (strtolower((string) $k) === 'wt_act_kg') {
                    $wtActKg = (float) $v;
                }
                if (strtolower((string) $k) === 'lp') {
                    $lp = (float) $v;
                }
                if (strtolower((string) $k) === 'ship') {
                    $ship = (float) $v;
                }
            }

            // Shipping master "Item WT ACT": lb, else converted from Kg
            $weightLb = null;
            if ($wtActLb > 0) {
                $weightLb = round($wtActLb, 2);
            } elseif ($wtActKg > 0) {
                $weightLb = round($wtActKg * 2.2046226218, 2);
            }

            $dilPct = $inv > 0 ? round(($ovL30 / $inv) * 100, 2) : 0.0;

            // First active rule (lowest priority number) whose conditions fit this SKU
            $matchedRule = null;
            foreach ($rules as $rule) {
                if (! $rule['is_active']) {
                    continue;
                }
                $ctx = ['sku' => (string) $pm->sku, 'parent' => $pm->parent, 'weight_lb' => $weightLb, 'dil' => $dilPct];
                if (VolumePricingRule::matches($ctx, $rule['conditions'])) {
                    $matchedRule = $rule;
                    break;
                }
            }
            $slabRows = [];
            $maxQty = 0;
            if ($matchedRule) {
                $maxQty = VolumePricingRule::maxQty($weightLb, (float) $matchedRule['max_weight_lb']);
                $slabRows = VolumePricingRule::slabRows($weightLb, (float) $matchedRule['max_weight_lb'], $matchedRule['slabs']);
            }

            $k = self::key($pm->sku);
            $rows[] = [
                'rule_id' => $matchedRule['id'] ?? null,
                'rule_name' => $matchedRule['name'] ?? null,
                'rule_cap_lb' => $matchedRule['max_weight_lb'] ?? null,
                'max_qty' => $maxQty,
                'slabs' => $slabRows,
                'weight_lb' => $weightLb,
                'parent' => $pm->parent,
                'sku' => $pm->sku,
                'inv' => $inv,
                'ov_l30' => $ovL30,
                'dil' => $dilPct,
                'lp' => $lp,
                'ship' => $ship,
                'amazon_ads' => $amazonAds,
                'amazon_margin' => 0.80,
                'box_sprice' => $boxBySku[$k] ?? null,
                'amazon_sprice' => $amazonSpriceBySku[$k] ?? null,
            ];
        }

        return response()->json(['data' => $rows, 'rules' => $rules]);
    }

    // ==================== Volume rules (max 3 slabs, shipment <= 20 LB) ====================

    /**
     * @return list<array<string, mixed>>
     */
    private function loadRules(): array
    {
        if (! Schema::hasTable('volume_pricing_rules')) {
            return [];
        }

        return DB::table('volume_pricing_rules')
            ->orderBy('priority')
            ->orderBy('id')
            ->get()
            ->map(function ($r) {
                $slabs = json_decode((string) $r->slabs, true);
                $cond = json_decode((string) $r->conditions, true);

                return [
                    'id' => (int) $r->id,
                    'name' => $r->name,
                    'is_active' => (bool) $r->is_active,
                    'priority' => (int) $r->priority,
                    'max_weight_lb' => (float) $r->max_weight_lb,
                    'slabs' => is_array($slabs) ? $slabs : [],
                    'conditions' => is_array($cond) ? $cond : [],
                ];
            })
            ->all();
    }

    public function rules(): JsonResponse
    {
        return response()->json(['success' => true, 'rules' => $this->loadRules()]);
    }

    public function saveRule(Request $request): JsonResponse
    {
        if (! Schema::hasTable('volume_pricing_rules')) {
            return response()->json(['success' => false, 'message' => 'Run "php artisan migrate" first (volume_pricing_rules table is missing).'], 500);
        }

        try {
            $clean = VolumePricingRule::normalize($request->all());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $payload = [
            'name' => $clean['name'],
            'is_active' => $clean['is_active'],
            'priority' => $clean['priority'],
            'max_weight_lb' => $clean['max_weight_lb'],
            'slabs' => json_encode($clean['slabs']),
            'conditions' => json_encode($clean['conditions']),
            'updated_at' => now(),
        ];

        $id = (int) $request->input('id', 0);
        if ($id > 0 && DB::table('volume_pricing_rules')->where('id', $id)->exists()) {
            DB::table('volume_pricing_rules')->where('id', $id)->update($payload);
        } else {
            $payload['created_by'] = optional($request->user())->id;
            $payload['created_at'] = now();
            DB::table('volume_pricing_rules')->insert($payload);
        }

        return response()->json(['success' => true, 'message' => 'Rule saved.', 'rules' => $this->loadRules()]);
    }

    public function toggleRule(int $id): JsonResponse
    {
        if (! Schema::hasTable('volume_pricing_rules')) {
            return response()->json(['success' => false, 'message' => 'Rules table is missing.'], 500);
        }
        $row = DB::table('volume_pricing_rules')->where('id', $id)->first(['is_active']);
        if (! $row) {
            return response()->json(['success' => false, 'message' => 'Rule not found.'], 404);
        }
        DB::table('volume_pricing_rules')->where('id', $id)->update(['is_active' => ! $row->is_active, 'updated_at' => now()]);

        return response()->json(['success' => true, 'rules' => $this->loadRules()]);
    }

    public function deleteRule(int $id): JsonResponse
    {
        if (Schema::hasTable('volume_pricing_rules')) {
            DB::table('volume_pricing_rules')->where('id', $id)->delete();
        }

        return response()->json(['success' => true, 'message' => 'Rule deleted.', 'rules' => $this->loadRules()]);
    }
}
