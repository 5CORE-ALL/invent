<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * eBay 1 / eBay 2 / eBay 3 Returns: returns per SKU (ebay_returns, filled by `ebay:sync-returns`).
 * The first 8 columns come from CP Master; the rest is the return data for the chosen period.
 */
class EbayReturnsController extends Controller
{
    private const PERIODS = ['l30' => 30, 'l90' => 90, 'lifetime' => null];

    /** account => [page title, order table (order_id, sku), listing metrics table (item_id, sku)] */
    private const ACCOUNTS = [
        'ebay1' => ['eBay 1 Returns', 'ebay1_order_metrics', 'ebay_metrics'],
        'ebay2' => ['eBay 2 Returns', 'ebay2_order_metrics', 'ebay_2_metrics'],
        'ebay3' => ['eBay 3 Returns', 'ebay3_order_metrics', 'ebay_3_metrics'],
    ];

    public function index(string $account)
    {
        abort_unless(isset(self::ACCOUNTS[$account]), 404);
        $route = ['ebay1' => 'ebay.returns.data', 'ebay2' => 'ebay2.returns.data', 'ebay3' => 'ebay3.returns.data'][$account];

        return view('market-places.ebay_returns', [
            'account' => $account,
            'title' => self::ACCOUNTS[$account][0],
            'dataUrl' => route($route),
            'reviewMarketplace' => $account, // Review Master keys: ebay1 / ebay2 / ebay3
        ]);
    }

    public function data(Request $request, string $account): JsonResponse
    {
        abort_unless(isset(self::ACCOUNTS[$account]), 404);
        [, $orderTable, $metricsTable] = self::ACCOUNTS[$account];

        $period = (string) $request->query('period', 'l30');
        if (! array_key_exists($period, self::PERIODS)) {
            $period = 'l30';
        }

        if (! Schema::hasTable('ebay_returns')) {
            return response()->json([
                'ok' => false,
                'message' => 'The returns table is missing. Run php artisan migrate, then php artisan ebay:sync-returns --lifetime.',
                'rows' => [],
            ]);
        }

        $norm = static fn ($v): string => strtoupper(str_replace("\u{00a0}", ' ', trim((string) $v)));
        $days = self::PERIODS[$period];
        $since = $days === null ? null : now()->subDays($days)->startOfDay();

        $lines = DB::table('ebay_returns')
            ->where('account', $account)
            ->when($since !== null, fn ($q) => $q->where('return_date', '>=', $since))
            ->get(['return_id', 'order_id', 'item_id', 'sku', 'quantity', 'reason', 'state', 'refund_amount', 'return_date']);

        // SKU of each returned line: eBay's own sku, else the order's line, else the listing's SKU.
        $orderSkus = [];
        if (Schema::hasTable($orderTable)) {
            $ids = $lines->pluck('order_id')->filter()->unique()->values()->all();
            foreach (array_chunk($ids, 1000) as $chunk) {
                foreach (DB::table($orderTable)->whereIn('order_id', $chunk)->get(['order_id', 'sku', 'product_id']) as $o) {
                    $orderSkus[$o->order_id][] = ['sku' => (string) $o->sku, 'item' => (string) $o->product_id];
                }
            }
        }
        $itemSkus = [];
        if (Schema::hasTable($metricsTable)) {
            $ids = $lines->pluck('item_id')->filter()->unique()->values()->all();
            foreach (array_chunk($ids, 1000) as $chunk) {
                foreach (DB::table($metricsTable)->whereIn('item_id', $chunk)->get(['item_id', 'sku']) as $m) {
                    if ($m->sku !== null && $m->sku !== '' && ! isset($itemSkus[$m->item_id])) {
                        $itemSkus[$m->item_id] = (string) $m->sku;
                    }
                }
            }
        }

        $agg = [];
        foreach ($lines as $l) {
            $sku = trim((string) $l->sku);
            if ($sku === '' && $l->order_id && isset($orderSkus[$l->order_id])) {
                $cands = $orderSkus[$l->order_id];
                $hit = null;
                foreach ($cands as $c) {
                    if ($c['item'] !== '' && $c['item'] === (string) $l->item_id && $c['sku'] !== '') {
                        $hit = $c['sku'];
                        break;
                    }
                }
                if ($hit === null && count($cands) === 1 && $cands[0]['sku'] !== '') {
                    $hit = $cands[0]['sku'];
                }
                $sku = (string) $hit;
            }
            if ($sku === '' && $l->item_id && isset($itemSkus[$l->item_id])) {
                $sku = $itemSkus[$l->item_id];
            }
            $unresolved = $sku === '';
            if ($unresolved) {
                $sku = 'Item '.($l->item_id ?: '?');
            }

            $key = $norm($sku);
            $a = &$agg[$key];
            $a ??= ['sku' => $sku, 'qty' => 0, 'returns' => [], 'refund' => 0.0, 'open' => [], 'last' => null, 'reasons' => [], 'unresolved' => $unresolved];
            $a['qty'] += (int) $l->quantity;
            $a['returns'][$l->return_id] = true;
            $a['refund'] += (float) $l->refund_amount;
            if (! in_array(strtoupper((string) $l->state), ['CLOSED', 'CANCELLED'], true)) {
                $a['open'][$l->return_id] = true;
            }
            if ($l->return_date && ($a['last'] === null || $l->return_date > $a['last'])) {
                $a['last'] = $l->return_date;
            }
            if ($l->reason) {
                $a['reasons'][$l->reason] = ($a['reasons'][$l->reason] ?? 0) + (int) $l->quantity;
            }
            unset($a);
        }

        $productMasters = ProductMaster::orderBy('parent', 'asc')->orderBy('sku', 'asc')->get()
            ->filter(fn ($p) => stripos((string) $p->sku, 'PARENT') === false)
            ->values();
        $shopify = ShopifySku::mapByProductSkus($productMasters->pluck('sku')->filter()->unique()->values()->all());

        $rows = [];
        $matched = [];
        foreach ($productMasters as $pm) {
            $key = $norm($pm->sku);
            $matched[$key] = true;
            $values = is_array($pm->Values) ? $pm->Values : (is_string($pm->Values) ? (json_decode($pm->Values, true) ?: []) : []);
            $sh = $shopify[$pm->sku] ?? null;

            $rows[] = $this->row([
                'image' => ($sh->image_src ?? ($values['image_path'] ?? ($pm->image_path ?? null))) ?: null,
                'parent' => trim((string) ($pm->parent ?? '')) ?: null,
                'sku' => trim((string) $pm->sku),
                'inv' => $sh ? (int) ($sh->inv ?? 0) : 0,
                'ov_l30' => $sh ? (int) ($sh->quantity ?? 0) : 0,
                'status' => trim((string) ($values['status'] ?? '')),
                'cp' => isset($values['cp']) && $values['cp'] !== '' ? round((float) $values['cp'], 2) : null,
                'unit' => trim((string) ($values['unit'] ?? '')),
                'in_cp_master' => true,
            ], $agg[$key] ?? null);
        }
        foreach ($agg as $key => $a) {
            if (! isset($matched[$key])) {
                $rows[] = $this->row([
                    'image' => null, 'parent' => null, 'sku' => $a['sku'], 'inv' => 0, 'ov_l30' => 0,
                    'status' => '', 'cp' => null, 'unit' => '', 'in_cp_master' => false,
                ], $a);
            }
        }

        return response()->json([
            'ok' => true,
            'period' => $period,
            'rows' => $rows,
            'total_rows' => DB::table('ebay_returns')->where('account', $account)->count(),
            'earliest' => DB::table('ebay_returns')->where('account', $account)->min('return_date'),
            'last_sync' => DB::table('ebay_returns')->where('account', $account)->max('updated_at'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $cp
     * @param  array<string, mixed>|null  $a
     * @return array<string, mixed>
     */
    private function row(array $cp, ?array $a): array
    {
        $top = null;
        if ($a && $a['reasons']) {
            arsort($a['reasons']);
            $top = (string) array_key_first($a['reasons']);
        }

        return $cp + [
            'ret_qty' => $a['qty'] ?? 0,
            'ret_count' => $a ? count($a['returns']) : 0,
            'ret_open' => $a ? count($a['open']) : 0,
            'ret_refund' => $a ? round($a['refund'], 2) : 0,
            'top_reason' => $top,
            'last_return' => $a && $a['last'] ? substr((string) $a['last'], 0, 10) : null,
            'unresolved' => (bool) ($a['unresolved'] ?? false),
        ];
    }
}
