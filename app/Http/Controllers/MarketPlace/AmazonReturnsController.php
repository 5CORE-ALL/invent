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
 * AMZ Returns: Amazon customer returns (amazon_returns, filled by `amazon:sync-returns`) per SKU.
 * The first 8 columns of the table come from CP Master; the rest is the return data for the chosen period.
 */
class AmazonReturnsController extends Controller
{
    private const PERIODS = ['l30' => 30, 'l90' => 90, 'lifetime' => null];

    public function index()
    {
        return view('market-places.amz_returns');
    }

    public function data(Request $request): JsonResponse
    {
        $period = (string) $request->query('period', 'l30');
        if (! array_key_exists($period, self::PERIODS)) {
            $period = 'l30';
        }

        if (! Schema::hasTable('amazon_returns')) {
            return response()->json([
                'ok' => false,
                'message' => 'The returns table is missing. Run php artisan migrate, then php artisan amazon:sync-returns --lifetime.',
                'rows' => [],
            ]);
        }

        $norm = static fn ($v): string => strtoupper(str_replace("\u{00a0}", ' ', trim((string) $v)));
        $days = self::PERIODS[$period];
        $since = $days === null ? null : now()->subDays($days)->startOfDay();

        $scope = function ($q) use ($since) {
            if ($since !== null) {
                $q->where('return_date', '>=', $since);
            }

            return $q;
        };

        // Totals per SKU for the period.
        $sums = $scope(DB::table('amazon_returns')->whereNotNull('sku')->where('sku', '!=', ''))
            ->selectRaw("UPPER(TRIM(sku)) as k, MIN(sku) as sku, SUM(quantity) as qty, COUNT(DISTINCT order_id) as orders,
                SUM(CASE WHEN source = 'fba' THEN quantity ELSE 0 END) as fba_qty,
                SUM(CASE WHEN source = 'mfn' THEN quantity ELSE 0 END) as mfn_qty,
                MAX(return_date) as last_return, MIN(asin) as asin")
            ->groupBy('k')
            ->get()
            ->keyBy(fn ($r) => $norm($r->k));

        // Most common return reason per SKU.
        $topReason = [];
        $reasons = $scope(DB::table('amazon_returns')->whereNotNull('sku')->where('sku', '!=', '')->whereNotNull('reason')->where('reason', '!=', ''))
            ->selectRaw('UPPER(TRIM(sku)) as k, reason, SUM(quantity) as q')
            ->groupBy('k', 'reason')
            ->get();
        foreach ($reasons as $r) {
            $key = $norm($r->k);
            if (! isset($topReason[$key]) || (int) $r->q > $topReason[$key][1]) {
                $topReason[$key] = [(string) $r->reason, (int) $r->q];
            }
        }

        $productMasters = ProductMaster::orderBy('parent', 'asc')
            ->orderBy('sku', 'asc')
            ->get()
            ->filter(fn ($p) => stripos((string) $p->sku, 'PARENT') === false)
            ->values();
        $shopify = ShopifySku::mapByProductSkus($productMasters->pluck('sku')->filter()->unique()->values()->all());

        $rows = [];
        $matched = [];
        foreach ($productMasters as $pm) {
            $key = $norm($pm->sku);
            $s = $sums->get($key);
            $matched[$key] = true;

            $values = is_array($pm->Values) ? $pm->Values : (is_string($pm->Values) ? (json_decode($pm->Values, true) ?: []) : []);
            $sh = $shopify[$pm->sku] ?? null;
            $inv = $sh ? (int) ($sh->inv ?? 0) : 0;
            $ovL30 = $sh ? (int) ($sh->quantity ?? 0) : 0;
            $image = $sh->image_src ?? ($values['image_path'] ?? ($pm->image_path ?? null));

            $rows[] = $this->row(
                trim((string) $pm->sku),
                trim((string) ($pm->parent ?? '')) ?: null,
                $image ?: null,
                $inv,
                $ovL30,
                trim((string) ($values['status'] ?? '')),
                isset($values['cp']) && $values['cp'] !== '' ? round((float) $values['cp'], 2) : null,
                trim((string) ($values['unit'] ?? '')),
                $s,
                $topReason[$key][0] ?? null,
                true
            );
        }

        // Returned SKUs that are not in CP Master still count in the totals.
        foreach ($sums as $key => $s) {
            if (! isset($matched[$key])) {
                $rows[] = $this->row(trim((string) $s->sku), null, null, 0, 0, '', null, '', $s, $topReason[$key][0] ?? null, false);
            }
        }

        $last = DB::table('amazon_returns')->max('updated_at');

        return response()->json([
            'ok' => true,
            'period' => $period,
            'rows' => $rows,
            'total_rows' => DB::table('amazon_returns')->count(),
            'earliest' => DB::table('amazon_returns')->min('return_date'),
            'last_sync' => $last,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $sku, ?string $parent, ?string $image, int $inv, int $ovL30, string $status, ?float $cp, string $unit, $s, ?string $reason, bool $inCpMaster): array
    {
        $qty = $s ? (int) $s->qty : 0;

        return [
            // CP Master (first 8 columns)
            'image' => $image,
            'parent' => $parent,
            'sku' => $sku,
            'inv' => $inv,
            'ov_l30' => $ovL30,
            'status' => $status,
            'cp' => $cp,
            'unit' => $unit,
            // Returns for the chosen period
            'ret_qty' => $qty,
            'ret_orders' => $s ? (int) $s->orders : 0,
            'ret_fba' => $s ? (int) $s->fba_qty : 0,
            'ret_mfn' => $s ? (int) $s->mfn_qty : 0,
            'top_reason' => $reason,
            'last_return' => $s && $s->last_return ? substr((string) $s->last_return, 0, 10) : null,
            'asin' => $s->asin ?? null,
            'in_cp_master' => $inCpMaster,
        ];
    }
}
