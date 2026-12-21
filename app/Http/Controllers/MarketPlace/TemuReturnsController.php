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
 * Temu 1 / Temu 2 Returns: returns per SKU (temu_returns, filled by `temu:sync-returns`).
 * First 8 columns are CP Master, then Reviews (Review Master), then the return data for the chosen period.
 */
class TemuReturnsController extends Controller
{
    private const PERIODS = ['l30' => 30, 'l90' => 90, 'lifetime' => null];

    /** account => [page title, order table, reviews marketplace key] */
    private const ACCOUNTS = [
        'temu1' => ['Temu 1 Returns', 'temu_orders', 'temu'],
        'temu2' => ['Temu 2 Returns', 'temu2_orders', 'temu2'],
        'temu3' => ['Temu 3 Returns', null, 'temu3'],
    ];

    public function index(string $account)
    {
        abort_unless(isset(self::ACCOUNTS[$account]), 404);
        $route = ['temu1' => 'temu.returns.data', 'temu2' => 'temu2.returns.data', 'temu3' => 'temu3.returns.data'][$account];

        return view('market-places.ebay_returns', [
            'account' => $account,
            'title' => self::ACCOUNTS[$account][0],
            'dataUrl' => route($route),
            'reviewMarketplace' => self::ACCOUNTS[$account][2],
            'subTitle' => 'Temu customer returns by SKU',
            'syncCommand' => 'php artisan temu:sync-returns --lifetime --account='.$account,
            'channel' => 'Temu',
        ]);
    }

    public function data(Request $request, string $account): JsonResponse
    {
        abort_unless(isset(self::ACCOUNTS[$account]), 404);
        $orderTable = self::ACCOUNTS[$account][1];

        $period = (string) $request->query('period', 'l30');
        if (! array_key_exists($period, self::PERIODS)) {
            $period = 'l30';
        }

        if (! Schema::hasTable('temu_returns')) {
            return response()->json([
                'ok' => false,
                'message' => 'The returns table is missing. Run php artisan migrate, then php artisan temu:sync-returns --probe.',
                'rows' => [],
            ]);
        }

        $norm = static fn ($v): string => strtoupper(str_replace("\u{00a0}", ' ', trim((string) $v)));
        $days = self::PERIODS[$period];
        $since = $days === null ? null : now()->subDays($days)->startOfDay();

        $lines = DB::table('temu_returns')
            ->where('account', $account)
            ->when($since !== null, fn ($q) => $q->where('return_date', '>=', $since))
            ->get(['return_id', 'order_sn', 'parent_order_sn', 'sku_id', 'sku', 'quantity', 'reason', 'status', 'refund_amount', 'return_date']);

        // Rows saved without a SKU: look the order up (order_sn, then the SKU id on the parent order).
        $bySn = [];
        $byParentSku = [];
        if ($orderTable !== null && Schema::hasTable($orderTable)) {
            $need = $lines->filter(fn ($l) => trim((string) $l->sku) === '');
            $sns = $need->pluck('order_sn')->filter()->unique()->values()->all();
            foreach (array_chunk($sns, 1000) as $chunk) {
                foreach (DB::table($orderTable)->whereIn('order_sn', $chunk)->whereNotNull('ext_code')->where('ext_code', '!=', '')->get(['order_sn', 'ext_code']) as $o) {
                    $bySn[$o->order_sn] ??= (string) $o->ext_code;
                }
            }
            $parents = $need->pluck('parent_order_sn')->filter()->unique()->values()->all();
            foreach (array_chunk($parents, 1000) as $chunk) {
                foreach (DB::table($orderTable)->whereIn('parent_order_sn', $chunk)->whereNotNull('ext_code')->where('ext_code', '!=', '')->get(['parent_order_sn', 'sku_id', 'product_sku_id', 'ext_code']) as $o) {
                    foreach ([$o->sku_id, $o->product_sku_id] as $sid) {
                        if ($sid) {
                            $byParentSku[$o->parent_order_sn.'|'.$sid] ??= (string) $o->ext_code;
                        }
                    }
                }
            }
        }

        $agg = [];
        foreach ($lines as $l) {
            $sku = trim((string) $l->sku);
            if ($sku === '' && $l->order_sn && isset($bySn[$l->order_sn])) {
                $sku = $bySn[$l->order_sn];
            }
            if ($sku === '' && $l->parent_order_sn && $l->sku_id && isset($byParentSku[$l->parent_order_sn.'|'.$l->sku_id])) {
                $sku = $byParentSku[$l->parent_order_sn.'|'.$l->sku_id];
            }
            $unresolved = $sku === '';
            if ($unresolved) {
                $sku = 'Order '.($l->order_sn ?: $l->return_id);
            }

            $key = $norm($sku);
            $a = &$agg[$key];
            $a ??= ['sku' => $sku, 'qty' => 0, 'returns' => [], 'refund' => 0.0, 'open' => [], 'last' => null, 'reasons' => [], 'unresolved' => $unresolved];
            $a['qty'] += (int) $l->quantity;
            $a['returns'][$l->return_id] = true;
            $a['refund'] += (float) $l->refund_amount;
            if (! preg_match('/complete|closed|finish|reject|cancel|refunded|success|done/i', (string) $l->status)) {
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
            'total_rows' => DB::table('temu_returns')->where('account', $account)->count(),
            'earliest' => DB::table('temu_returns')->where('account', $account)->min('return_date'),
            'last_sync' => DB::table('temu_returns')->where('account', $account)->max('updated_at'),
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
