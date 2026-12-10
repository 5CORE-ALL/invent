<?php

namespace App\Http\Controllers\MarketplaceManager;

use App\Http\Controllers\Controller;
use App\Models\CjOrder;
use App\Models\CjVariant;
use App\Models\MarketplaceSyncSettings;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Services\CjDropshippingApiService;
use App\Services\MarketplaceManager\CjDropshippingProductSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * Marketplace Manager tabs of CJ Dropshipping (Overview, Connect, Products, Inventory, Settings).
 * The Orders tab is CjDropshippingOrdersController. CJ is a supplier: everything here only reads from CJ.
 */
class CjDropshippingController extends Controller
{
    private const SLUG = 'cjdropshipping';

    public function __construct(private readonly CjDropshippingApiService $api)
    {
    }

    public function overview(): View
    {
        $variantsReady = Schema::hasTable('cj_variants');
        $ordersReady = Schema::hasTable('cj_orders');

        return view('marketplace.cjdropshipping.overview', [
            'title' => 'CJ Dropshipping — Marketplace Manager',
            'connected' => $this->api->isConfigured(),
            'settings' => MarketplaceSyncSettings::getFor(self::SLUG),
            'variantCount' => $variantsReady ? CjVariant::query()->count() : 0,
            'mappedCount' => $variantsReady ? CjVariant::query()->whereNotNull('our_sku')->where('our_sku', '!=', '')->count() : 0,
            'orderCount' => $ordersReady ? CjOrder::query()->count() : 0,
            'stockSyncedAt' => $variantsReady ? CjVariant::query()->max('stock_synced_at') : null,
            'ready' => $variantsReady && $ordersReady,
        ]);
    }

    public function connect(): View
    {
        return view('marketplace.cjdropshipping.connect', [
            'title' => 'CJ Dropshipping — Connect',
            'connected' => $this->api->isConfigured(),
        ]);
    }

    public function connectTest(): JsonResponse
    {
        try {
            $account = $this->api->account();
            usleep(400000);
            $balance = $this->api->balance();
            usleep(400000);
            $shops = $this->api->shops();
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 200);
        }

        return response()->json([
            'success' => true,
            'account' => [
                'name' => $account['openName'] ?? null,
                'email' => $account['openEmail'] ?? null,
                'user' => $account['userNum'] ?? null,
                'qps' => $account['setting']['qpsLimit'] ?? null,
            ],
            'balance' => $balance['amount'] ?? null,
            'shops' => array_map(fn ($s) => [
                'name' => $s['name'] ?? ($s['aliasName'] ?? ''),
                'type' => $s['type'] ?? '',
                'sync_inventory' => (bool) ($s['syncInventory'] ?? false),
                'sync_rate' => $s['syncInventoryRate'] ?? null,
            ], $shops),
        ]);
    }

    public function products(Request $request): View
    {
        $ready = Schema::hasTable('cj_variants');
        $search = trim((string) $request->query('q', ''));
        $rows = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 50);

        if ($ready) {
            $query = CjVariant::query();
            if ($search !== '') {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
                $query->where(function ($q) use ($like) {
                    $q->where('product_name', 'like', $like)
                        ->orWhere('variant_sku', 'like', $like)
                        ->orWhere('product_sku', 'like', $like)
                        ->orWhere('our_sku', 'like', $like);
                });
            }
            $rows = $query->orderBy('product_name')->orderBy('variant_sku')->paginate(50)->withQueryString();
        }

        return view('marketplace.cjdropshipping.products', [
            'title' => 'CJ Dropshipping — Products',
            'ready' => $ready,
            'rows' => $rows,
            'search' => $search,
            'connected' => $this->api->isConfigured(),
        ]);
    }

    public function productsSync(CjDropshippingProductSyncService $sync): RedirectResponse
    {
        @set_time_limit(0);
        $result = $sync->syncProducts();
        if ($result['success']) {
            $stock = $sync->syncStock();
            $result['message'] .= ' '.$stock['message'];
            $result['success'] = $stock['success'];
        }

        return redirect()->route('marketplace.manager.cjdropshipping.products')
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function mapSku(Request $request, int $id): JsonResponse
    {
        $variant = CjVariant::query()->findOrFail($id);
        $sku = trim((string) $request->input('our_sku', ''));

        if ($sku !== '' && ! ProductMaster::query()->where('sku', $sku)->exists()) {
            return response()->json(['success' => false, 'message' => "SKU {$sku} is not in Product Master."], 422);
        }

        $variant->our_sku = $sku !== '' ? $sku : null;
        $variant->save();

        return response()->json(['success' => true, 'message' => $sku !== '' ? 'Mapped.' : 'Mapping removed.']);
    }

    public function inventory(): View
    {
        $ready = Schema::hasTable('cj_variants');
        $rows = collect();

        if ($ready) {
            $variants = CjVariant::query()->whereNotNull('our_sku')->where('our_sku', '!=', '')->orderBy('our_sku')->get();
            $shopify = $variants->isEmpty() ? collect() : ShopifySku::mapByProductSkus($variants->pluck('our_sku')->all());
            $rows = $variants->map(function (CjVariant $v) use ($shopify) {
                $s = $shopify->get($v->our_sku);
                $v->our_inv = $s ? max(0, (int) ($s->inv ?? 0)) : null;

                return $v;
            });
        }

        return view('marketplace.cjdropshipping.inventory', [
            'title' => 'CJ Dropshipping — Inventory',
            'ready' => $ready,
            'rows' => $rows,
            'unmapped' => $ready ? CjVariant::query()->where(fn ($q) => $q->whereNull('our_sku')->orWhere('our_sku', ''))->count() : 0,
            'syncedAt' => $ready ? CjVariant::query()->max('stock_synced_at') : null,
            'connected' => $this->api->isConfigured(),
        ]);
    }

    public function stockSync(CjDropshippingProductSyncService $sync): RedirectResponse
    {
        @set_time_limit(0);
        $result = $sync->syncProducts();
        if ($result['success']) {
            $stock = $sync->syncStock();
            $result['message'] .= ' '.$stock['message'];
            $result['success'] = $stock['success'];
        }

        return redirect()->route('marketplace.manager.cjdropshipping.inventory')
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function settings(): View
    {
        return view('marketplace.cjdropshipping.settings', [
            'title' => 'CJ Dropshipping — Settings',
            'settings' => MarketplaceSyncSettings::getFor(self::SLUG),
            'connected' => $this->api->isConfigured(),
        ]);
    }

    public function settingsSave(Request $request): JsonResponse
    {
        $settings = MarketplaceSyncSettings::getFor(self::SLUG);
        $settings['order']['fetch_orders'] = $request->boolean('order.fetch_orders');
        $settings['inventory']['stock_pull'] = $request->boolean('inventory.stock_pull');
        MarketplaceSyncSettings::setFor(self::SLUG, $settings);

        return response()->json(['success' => true, 'message' => 'Settings saved.']);
    }
}
