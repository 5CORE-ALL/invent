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
 * Walmart / Shopify B2C Returns: returns per SKU (marketplace_returns, filled by `returns:sync`).
 * First 8 columns are CP Master, then Reviews (Review Master), then the return data for the chosen period.
 */
class MarketplaceReturnsController extends Controller
{
    private const PERIODS = ['l30' => 30, 'l90' => 90, 'lifetime' => null];

    /** channel => [page title, reviews marketplace key, route-name prefix, sub title] */
    private const ACCOUNTS = [
        'walmart' => ['Walmart Returns', 'walmart', 'walmart', 'Walmart customer returns by SKU'],
        'shopifyb2c' => ['Shopify B2C Returns', 'shopifyb2c', 'shopifyb2c', 'Shopify B2C refunds by SKU'],
        'reverb' => ['Reverb Returns', 'reverb', 'reverb', 'Reverb refund requests by SKU'],
        'newegg' => ['Newegg Returns', 'newegg', 'newegg', 'Newegg RMAs (returns / refunds) by SKU'],
        'shein' => ['Shein Returns', 'shein', 'shein', 'Shein return orders by SKU'],
        'faire' => ['Faire Returns', 'faire', 'faire', 'Faire returned items by SKU (from stored orders)'],
        'macy' => ['Macys Returns', 'macy', 'macy', 'Macys refunded lines by SKU (from stored orders)'],
        'bestbuy' => ['Best Buy Returns', 'bestbuy', 'bestbuy', 'Best Buy refunded lines by SKU (from stored orders)'],
        'purchasingpower' => ['Purchasing Power Returns', 'purchasingpower', 'purchasingpower', 'Purchasing Power refunded lines by SKU (from stored orders)'],
    ];

    public function index(string $account)
    {
        abort_unless(isset(self::ACCOUNTS[$account]), 404);
        $route = self::ACCOUNTS[$account][2].'.returns.data';

        return view('market-places.ebay_returns', [
            'account' => $account,
            'title' => self::ACCOUNTS[$account][0],
            'dataUrl' => route($route),
            'reviewMarketplace' => self::ACCOUNTS[$account][1],
            'subTitle' => self::ACCOUNTS[$account][3],
            'syncCommand' => 'php artisan returns:sync --lifetime --channel='.$account,
        ]);
    }

    public function data(Request $request, string $account): JsonResponse
    {
        abort_unless(isset(self::ACCOUNTS[$account]), 404);

        $period = (string) $request->query('period', 'l30');
        if (! array_key_exists($period, self::PERIODS)) {
            $period = 'l30';
        }

        if (! Schema::hasTable('marketplace_returns')) {
            return response()->json([
                'ok' => false,
                'message' => 'The returns table is missing. Run php artisan migrate, then php artisan returns:sync --lifetime.',
                'rows' => [],
            ]);
        }

        $norm = static fn ($v): string => strtoupper(str_replace("\u{00a0}", ' ', trim((string) $v)));
        $days = self::PERIODS[$period];
        $since = $days === null ? null : now()->subDays($days)->startOfDay();

        $lines = DB::table('marketplace_returns')
            ->where('channel', $account)
            ->when($since !== null, fn ($q) => $q->where('return_date', '>=', $since))
            ->get(['return_id', 'order_id', 'sku', 'quantity', 'reason', 'status', 'refund_amount', 'return_date']);

        $agg = [];
        foreach ($lines as $l) {
            $sku = trim((string) $l->sku);
            $unresolved = $sku === '';
            if ($unresolved) {
                $sku = 'Order '.($l->order_id ?: $l->return_id);
            }

            $key = $norm($sku);
            $a = &$agg[$key];
            $a ??= ['sku' => $sku, 'qty' => 0, 'returns' => [], 'refund' => 0.0, 'open' => [], 'last' => null, 'reasons' => [], 'unresolved' => $unresolved];
            $a['qty'] += (int) $l->quantity;
            $a['returns'][$l->return_id] = true;
            $a['refund'] += (float) $l->refund_amount;
            if (! preg_match('/complete|closed|finish|reject|cancel|refunded|success|done|approved|denied|received|voided/i', (string) $l->status)) {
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
            'total_rows' => DB::table('marketplace_returns')->where('channel', $account)->count(),
            'earliest' => DB::table('marketplace_returns')->where('channel', $account)->min('return_date'),
            'last_sync' => DB::table('marketplace_returns')->where('channel', $account)->max('updated_at'),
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
