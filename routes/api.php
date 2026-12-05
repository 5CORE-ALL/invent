<?php

use App\Http\Controllers\Crm\CommunicationController;
use App\Http\Controllers\Crm\FollowUpController;
use App\Http\Controllers\Crm\ShopifyController;
use App\Http\Controllers\GoogleSheetsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\ProductMaster\ProductMasterController;
use App\Http\Controllers\PurchaseMaster\SupplierRFQController;
use App\Http\Controllers\Channels\ChannelMasterController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::get('/data', [ApiController::class, 'getData']);

Route::post('/data', [ApiController::class, 'storeData']);

// Test route to get Shein 30-day sales data from shein_daily_data
Route::get('/test-shein-sales', function () {
    $thirtyDaysAgo = \Carbon\Carbon::now()->subDays(30);
    
    $sheinSales = \Illuminate\Support\Facades\DB::table('shein_daily_data')
        ->select('seller_sku as sku', \Illuminate\Support\Facades\DB::raw('COUNT(*) as total_orders'))
        ->where('order_processed_on', '>=', $thirtyDaysAgo)
        ->groupBy('seller_sku')
        ->orderBy('total_orders', 'desc')
        ->get();
    
    return response()->json([
        'success' => true,
        'date_range' => [
            'from' => $thirtyDaysAgo->toDateString(),
            'to' => \Carbon\Carbon::now()->toDateString()
        ],
        'total_skus' => $sheinSales->count(),
        'data' => $sheinSales
    ]);
});

Route::post('/update-amazon-column', [ApiController::class, 'updateAmazonColumn']);
Route::post('/update-amazon-fba-column', [ApiController::class, 'updateAmazonFBAColumn']);
Route::post('/update-ebay-column', [ApiController::class, 'updateEbayColumn']);
Route::post('/update-ebay2-column', [ApiController::class, 'updateEbay2Column']);
Route::post('/update-shopifyB2C-column', [ApiController::class, 'updateShopifyB2CColumn']);
Route::post('/update-macy-column', [ApiController::class, 'updateMacyColumn']);



Route::post('/junglescout', [\App\Http\Controllers\JungleScoutController::class, 'fetchProducts']);

Route::post('/sync-sheets', [GoogleSheetsController::class, 'syncAllSheets']);

Route::get('/sync-inv-l30-to-sheet', [ApiController::class, 'syncInvAndL30ToSheet']);

// Views Pull Data routes
Route::get('/views-pull-data', [ApiController::class, 'getViewsPullData']);
Route::get('/views-pull-data/sync', [ApiController::class, 'fetchAndStoreViewsPullData']);

// Public API - No authentication required
Route::get('/product', [ProductMasterController::class, 'getProductBySku']);

// Supplier open rfq form url
//please dont delete this section 🙏
Route::prefix('rfq-form')->group(function() {
    Route::post('/{slug}/submit', [SupplierRFQController::class, 'submitRfqForm'])->name('rfq-form.submit');
    // Session/cookie middleware so we can read the logged-in app user (if any) without forcing login.
    Route::get('/{slug}', [SupplierRFQController::class, 'showRfqForm'])
        ->middleware([
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Session\Middleware\StartSession::class,
        ])
        ->name('rfq-form.show');
});

// api for task manager
Route::get('/l30-total-sales', [ChannelMasterController::class, 'getViewChannelData1']);

// GMV Max spend per product, pushed by a GitHub Actions job running outside India (shared-secret header).
Route::post('/tiktok-gmv-max/ingest', [App\Http\Controllers\Api\TikTokGmvMaxIngestController::class, 'ingest'])
    ->middleware('throttle:30,1');
Route::post('/tiktok-gmv-max/campaigns', [App\Http\Controllers\Api\TikTokGmvMaxIngestController::class, 'campaigns'])
    ->middleware('throttle:30,1');
// Creative (video) level GMV Max report rows, same GitHub Actions approach.
Route::post('/tiktok-gmv-max/creatives', [App\Http\Controllers\Api\TikTokGmvMaxIngestController::class, 'creatives'])
    ->middleware('throttle:30,1');
// TikTok 2 campaign totals (separate store / ad account), same GitHub Actions approach.
Route::post('/tiktok2-gmv-max/campaigns', [App\Http\Controllers\Api\TikTokGmvMaxIngestController::class, 'campaignsTwo'])
    ->middleware('throttle:30,1');
// Budget changes queued in the app, applied to TikTok by the same GitHub Actions relay.
Route::post('/tiktok-gmv-max/push/pending', [App\Http\Controllers\Api\TikTokGmvMaxIngestController::class, 'pushPending'])
    ->middleware('throttle:60,1');
Route::post('/tiktok-gmv-max/push/result', [App\Http\Controllers\Api\TikTokGmvMaxIngestController::class, 'pushResult'])
    ->middleware('throttle:120,1');

// TikTok Shop Webhook
// Route::post('/webhooks/tiktok/orders', [App\Http\Controllers\Api\TiktokWebhookController::class, 'handleOrderWebhook']);
// Route::get('/webhooks/tiktok/test', [App\Http\Controllers\Api\TiktokWebhookController::class, 'testWebhook']);

// Reverb Webhook (order.placed, order.shipped, listing.updated)
Route::post('/webhooks/reverb', [App\Http\Controllers\ReverbWebhookController::class, 'handle'])->name('webhooks.reverb');

// Shopify Inventory Webhook - sync updated inventory to Reverb when Shopify fires
Route::post('/webhooks/shopify/inventory-update', [App\Http\Controllers\ShopifyWebhookController::class, 'inventoryUpdate'])->name('webhooks.shopify.inventory-update');

Route::middleware('auth:sanctum')->group(function () {
    Route::prefix('follow-ups')->name('api.follow-ups.')->group(function () {
        Route::get('/', [FollowUpController::class, 'index'])->name('index');
        Route::get('/export', [FollowUpController::class, 'exportCsv'])->name('export');
        Route::post('/', [FollowUpController::class, 'store'])->name('store');
        Route::get('/{follow_up}', [FollowUpController::class, 'show'])->name('show');
        Route::put('/{follow_up}', [FollowUpController::class, 'update'])->name('update');
        Route::delete('/{follow_up}', [FollowUpController::class, 'destroy'])->name('destroy');
        Route::post('/{follow_up}/status', [FollowUpController::class, 'changeStatus'])->name('change-status');
    });

    Route::prefix('communications')->name('api.communications.')->group(function () {
        Route::post('/', [CommunicationController::class, 'store'])->name('store');
        Route::get('/customers/{customer}', [CommunicationController::class, 'index'])->name('customer-index');
    });

    Route::prefix('shopify/sync')->name('api.shopify.sync.')->group(function () {
        Route::post('/customers', [ShopifyController::class, 'syncCustomers'])->name('customers');
        Route::post('/orders', [ShopifyController::class, 'syncOrders'])->name('orders');
        Route::post('/products', [ShopifyController::class, 'syncProducts'])->name('products');
    });
});

/*
|--------------------------------------------------------------------------
| WMS REST API (Laravel Sanctum personal access tokens)
|--------------------------------------------------------------------------
| Create a token: $user->createToken('wms')->plainTextToken
*/
Route::middleware(['auth:sanctum', 'wms.api.log'])->group(function () {
    Route::get('/products', [\App\Http\Controllers\Api\Wms\WmsProductApiController::class, 'index']);
    Route::get('/bin/{id}/products', [\App\Http\Controllers\Api\Wms\WmsLocationApiController::class, 'binProducts'])->whereNumber('id');
    Route::get('/product/{barcode}', [\App\Http\Controllers\Api\Wms\WmsProductApiController::class, 'showByBarcode']);
    Route::post('/stock/move', [\App\Http\Controllers\Api\Wms\WmsStockApiController::class, 'move']);
    Route::post('/stock/lock', [\App\Http\Controllers\Api\Wms\WmsStockApiController::class, 'lock']);
    Route::post('/stock/unlock', [\App\Http\Controllers\Api\Wms\WmsStockApiController::class, 'unlock']);
    Route::get('/locations', [\App\Http\Controllers\Api\Wms\WmsLocationApiController::class, 'tree']);
    Route::get('/wms/fast-moving', [\App\Http\Controllers\Api\Wms\WmsLocationApiController::class, 'fastMoving']);
    Route::get('/wms/suggest-bin', [\App\Http\Controllers\Api\Wms\WmsLocationApiController::class, 'suggestNearestBin']);
});
