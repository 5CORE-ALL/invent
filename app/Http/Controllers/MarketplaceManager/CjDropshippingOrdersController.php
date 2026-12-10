<?php

namespace App\Http\Controllers\MarketplaceManager;

use App\Http\Controllers\Controller;
use App\Models\CjOrder;
use App\Services\CjDropshippingApiService;
use App\Services\MarketplaceManager\CjDropshippingOrderSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class CjDropshippingOrdersController extends Controller
{
    public function index(Request $request): View
    {
        $ready = Schema::hasTable('cj_orders');
        $scope = (string) $request->query('scope', 'cj');
        $status = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('q', ''));

        $bySource = collect();
        $statuses = collect();
        $nativeCount = 0;
        $allCount = 0;
        $syncedAt = null;
        $rows = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 50);

        if ($ready) {
            $bySource = CjOrder::query()->selectRaw('source, COUNT(*) as c')->groupBy('source')->orderByDesc('c')->pluck('c', 'source');
            $statuses = CjOrder::query()->whereNotNull('status')->distinct()->orderBy('status')->pluck('status');
            $nativeCount = (int) CjOrder::query()->where('is_cj_native', true)->count();
            $allCount = (int) $bySource->sum();
            $syncedAt = CjOrder::query()->max('synced_at');

            $query = CjOrder::query();
            if ($scope === 'cj') {
                $query->where('is_cj_native', true);
            } elseif ($scope !== 'all' && $bySource->has($scope)) {
                $query->where('source', $scope);
            }
            if ($status !== '') {
                $query->where('status', $status);
            }
            if ($search !== '') {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
                $query->where(function ($q) use ($like) {
                    $q->where('order_num', 'like', $like)
                        ->orWhere('cj_order_id', 'like', $like)
                        ->orWhere('customer_name', 'like', $like)
                        ->orWhere('track_number', 'like', $like)
                        ->orWhere('sku', 'like', $like)
                        ->orWhere('source_ref', 'like', $like);
                });
            }

            $rows = $query->orderByDesc('store_created_at')->orderByDesc('id')->paginate(50)->withQueryString();
        }

        return view('marketplace-manager.cjdropshipping-orders', [
            'title' => 'CJ Dropshipping Orders',
            'ready' => $ready,
            'configured' => app(CjDropshippingApiService::class)->isConfigured(),
            'rows' => $rows,
            'scope' => $scope,
            'status' => $status,
            'search' => $search,
            'bySource' => $bySource,
            'statuses' => $statuses,
            'nativeCount' => $nativeCount,
            'allCount' => $allCount,
            'syncedAt' => $syncedAt,
        ]);
    }

    public function sync(Request $request, CjDropshippingOrderSyncService $sync): RedirectResponse
    {
        $full = $request->boolean('full');
        @set_time_limit(0);
        $result = $sync->sync($full ? null : 5);

        return redirect()
            ->route('marketplace.manager.cjdropshipping.orders')
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }
}
