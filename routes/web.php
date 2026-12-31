<?php

use App\Http\Controllers\AdsMaster\AdsMasterController;
use App\Http\Controllers\Ads\ChannelTitleAdsController;
use App\Http\Controllers\Campaigns\ChannelMissingAdsController;
use App\Http\Controllers\AdvertisementMaster\AdvertisementMasterController;
use App\Http\Controllers\AdvertisementMaster\VariationsAdsController;
use App\Http\Controllers\AmazonAdsController;
use App\Http\Controllers\AmazonAds\AmazonCampaignLinkController;
use App\Http\Controllers\AmazonAds\AmazonNegativeCampaignLinkController;
use App\Http\Controllers\AmazonAds\AmazonAdsPushLogController;
use App\Http\Controllers\ArrivedContainerController;
use App\Http\Controllers\QcContainerController;
use App\Http\Controllers\PricingContainerController;
use App\Http\Controllers\InvVerifyContainerController;
use App\Http\Controllers\Auth\UserController;
use App\Http\Controllers\Auth\UserSettingsController;
use App\Http\Controllers\IndeedController;
use App\Http\Controllers\Kpi\KpiShippingController;
use App\Http\Controllers\Campaigns\AmazonAdRunningController;
use App\Http\Controllers\Campaigns\AmazonCPCZeroController;
use App\Http\Controllers\Campaigns\AmazonFbaAcosController;
use App\Http\Controllers\Campaigns\AmazonPinkDilAdController;
use App\Http\Controllers\Campaigns\AmazonSbBudgetController;
use App\Http\Controllers\Campaigns\AmazonSpBudgetController;
use App\Http\Controllers\Campaigns\AmzCorrectlyUtilizedController;
use App\Http\Controllers\Campaigns\AmzUnderUtilizedBgtController;
use App\Http\Controllers\Campaigns\CampaignImportController;
use App\Http\Controllers\Campaigns\Ebay2MissingAdsController;
use App\Http\Controllers\Campaigns\Ebay3MissingAdsController;
use App\Http\Controllers\Campaigns\Ebay2PMTAdController;
use App\Http\Controllers\Campaigns\Ebay3UtilizedAdsController;
use App\Http\Controllers\Campaigns\EbayMissingAdsController;
use App\Http\Controllers\Campaigns\EbayOverUtilizedBgtController;
use App\Http\Controllers\Campaigns\EbayPMPAdsController;
use App\Http\Controllers\Campaigns\EbayCampaignAdsController;
use App\Http\Controllers\Campaigns\EbayKwPromotedController;
use App\Http\Controllers\Campaigns\Ebay2CampaignAdsController;
use App\Http\Controllers\Campaigns\Temu1MissingAdsController;
use App\Http\Controllers\Campaigns\Temu2MissingAdsController;
use App\Http\Controllers\Campaigns\Temu2AdsController;
use App\Http\Controllers\Campaigns\TemuAdsController;
use App\Http\Controllers\Campaigns\Ebay3CampaignAdsController;
use App\Http\Controllers\Campaigns\GoogleSerpCampaignsController;
use App\Http\Controllers\Campaigns\GoogleYoutubeAdsCampaignsController;
use App\Http\Controllers\Campaigns\GoogleShoppingCampaignsController;
use App\Http\Controllers\Campaigns\GoogleShoppingAdsMissingController;
use App\Http\Controllers\Campaigns\GoogleSerpAdsMissingController;
use App\Http\Controllers\Campaigns\GoogleYoutubeAdsMissingController;
use App\Http\Controllers\Campaigns\TiktokAdsMissingController;
use App\Http\Controllers\Campaigns\GoogleAdsController;
use App\Http\Controllers\Campaigns\TiktokAdsController;
use App\Http\Controllers\Campaigns\PinterestAdsController;
use App\Http\Controllers\Campaigns\ChatGptAdsController;
use App\Http\Controllers\Campaigns\RedditAdsController;
use App\Http\Controllers\Campaigns\Tiktok1MissingAdsController;
use App\Http\Controllers\Campaigns\Tiktok2MissingAdsController;
use App\Http\Controllers\Campaigns\Tiktok2GmvAdsRawDataController;
use App\Http\Controllers\Campaigns\TiktokVideoQualityController;
use App\Http\Controllers\Campaigns\TiktokGmvAdsRawDataController;
use App\Http\Controllers\Campaigns\WalmartMissingAdsController;
use App\Http\Controllers\Campaigns\WalmartRunningAdsController;
use App\Http\Controllers\Campaigns\WalmartUtilisationController;
use App\Http\Controllers\Catalouge\CatalougeManagerController;
use App\Http\Controllers\Channels\AccountHealthMasterController;
use App\Http\Controllers\Channels\EscalatedClaimsController;
use App\Http\Controllers\Channels\ApiVsSheetController;
use App\Http\Controllers\Channels\ShippingHealthOverviewController;
use App\Http\Controllers\Channels\CustomerCareHealthController;
use App\Http\Controllers\Channels\AccountHealthMasterDashboardController;
use App\Http\Controllers\Channels\ApprovalsChannelMasterController;
use App\Http\Controllers\Channels\ChannelMasterController;
use App\Http\Controllers\Channels\OrderFulfillmentController;
use App\Http\Controllers\Channels\SalesCancelledOrderController;
use App\Http\Controllers\Channels\SalesLossOrderController;
use App\Http\Controllers\Channels\ChannelPromotionMasterController;
use App\Http\Controllers\Channels\ChannelwiseController;
use App\Http\Controllers\Channels\ExpensesController;
use App\Http\Controllers\Channels\HealthController;
use App\Http\Controllers\Channels\OpportunityController;
use App\Http\Controllers\Channels\SetupAccountChannelController;
use App\Http\Controllers\Channels\TrafficMasterController;
use App\Http\Controllers\ChannelTabulatorColumnController;
use App\Http\Controllers\AuditMasterController;
use App\Http\Controllers\CustomerCare\CustomerFaqController;
use App\Http\Controllers\CustomerCare\CustomerFollowupController;
use App\Http\Controllers\CustomerCare\DARController;
use App\Http\Controllers\CustomerCare\ShippingController;
use App\Http\Controllers\EbayDataUpdateController;
use App\Http\Controllers\FacebookAdsController;
use App\Http\Controllers\FBAAnalysticsController;
use App\Http\Controllers\FbaDataController;
use App\Http\Controllers\GoogleMapsDataExtractorController;
use App\Http\Controllers\InventoryManagement\AutoStockBalanceController;
use App\Http\Controllers\InventoryManagement\IncomingController;
use App\Http\Controllers\InventoryManagement\IssueController as SparePartsIssueController;
use App\Http\Controllers\InventoryManagement\OutgoingController;
use App\Http\Controllers\InventoryManagement\RefundController;
use App\Http\Controllers\InventoryManagement\RequisitionController as SparePartsRequisitionController;
use App\Http\Controllers\InventoryManagement\SpareController;
use App\Http\Controllers\InventoryManagement\SparePartPurchaseOrderController;
use App\Http\Controllers\InventoryManagement\StockAdjustmentController;
use App\Http\Controllers\InventoryManagement\StockBalanceController;
use App\Http\Controllers\InventoryManagement\StockTransferController;
use App\Http\Controllers\InventoryManagement\VerificationAdjustmentController;
use App\Http\Controllers\InventoryWarehouseController;
use App\Http\Controllers\InventoryHistoryController;
use App\Http\Controllers\ShopifyOrdersController;
use App\Http\Controllers\ListingMaster\AmzListingController;
use App\Http\Controllers\MapIssuesController;
use App\Http\Controllers\MarketingMaster\FacebookAddsManagerController;
use App\Http\Controllers\Sales\FacebookMarketplaceController;
use App\Http\Controllers\MarketingMaster\InstagramAdsManagerController;
use App\Http\Controllers\MarketingMaster\MovementPricingMaster;
use App\Http\Controllers\MarketingMaster\ShoppableVideoController;
use App\Http\Controllers\MarketingMaster\VideoAdsMasterController;
use App\Http\Controllers\MarketingMaster\VideoPostedController;
use App\Http\Controllers\MarketingMaster\YoutubeAdsManagerController;
use App\Http\Controllers\MarketPlace\ACOSControl\AmazonACOSController;
use App\Http\Controllers\MarketPlace\AlibabaAnalyticsController;
use App\Http\Controllers\MarketPlace\OfferUpAnalyticsController;
use App\Http\Controllers\MarketPlace\CjDropshippingAnalyticsController;
use App\Http\Controllers\MarketPlace\DHGateAnalyticsController;
use App\Http\Controllers\MarketPlace\AliexpressController;
use App\Http\Controllers\MarketPlace\AmazonFbaInvController;
use App\Http\Controllers\MarketPlace\Business5coreController;
use App\Http\Controllers\MarketPlace\CvrMasterController;
use App\Http\Controllers\MarketPlace\DobaController;
use App\Http\Controllers\MarketPlace\EbayController;
use App\Http\Controllers\MarketPlace\EbayVolumePricingController;
use App\Http\Controllers\MarketPlace\EbayLowVisibilityController;
use App\Http\Controllers\MarketPlace\EbayThreeController;
use App\Http\Controllers\MarketPlace\EbayTwoController;
use App\Http\Controllers\MarketPlace\EbayViewsController;
use App\Http\Controllers\MarketPlace\EbayZeroController;
use App\Http\Controllers\MarketPlace\FaireController;
use App\Http\Controllers\MarketPlace\FbshopController;
use App\Http\Controllers\MarketPlace\InstagramController;
use App\Http\Controllers\MarketPlace\ListingAuditNeweggb2cController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingAliexpressController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingAmazonController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingAppscenicController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingAutoDSController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingBestbuyUSAController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingDepopController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingSheetCatalogController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingDobaController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingEbayController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingEbayThreeController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingEbayTwoController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingEbayVariationController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingFaireController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingFBMarketplaceController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingFBShopController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingInstagramShopController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingMacysController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingMercariWoShipController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingNeweggB2BController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingNeweggB2CController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingPurchasingPowerController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingTopDawgController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingOfferupController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingPlsController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingPoshmarkController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingReverbController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingSheinController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingShopifyB2CController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingSpocketController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingSWGearExchangeController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingSynceeController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingTemuController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingTemu2Controller;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingTemu3Controller;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingPublishCommonController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingTiktokShopController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingTiktokShopTwoController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingWalmartController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingWayfairController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingYamibuyController;
use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingZendropController;
use App\Http\Controllers\MarketPlace\MacyController;
use App\Http\Controllers\MarketPlace\MacyZeroController;
use App\Http\Controllers\MarketPlace\MercariWoShipController;
use App\Http\Controllers\MarketPlace\MercariWShipController;
use App\Http\Controllers\MarketPlace\FbMarketplaceAnalyticsController;
use App\Http\Controllers\MarketPlace\Neweggb2cController;
use App\Http\Controllers\MarketPlace\Neweggb2cLowVisibilityController;
use App\Http\Controllers\MarketPlace\Neweggb2cZeroController;
use App\Http\Controllers\MarketPlace\AmzListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\AmzVariationVerifyController;
use App\Http\Controllers\MarketPlace\AmzBuyboxController;
use App\Http\Controllers\MarketPlace\AmzReviewsController;
use App\Http\Controllers\MarketPlace\AmzCvrIssuesController;
use App\Http\Controllers\MarketPlace\AmzTitlesController;
use App\Http\Controllers\MarketPlace\AmzZeroViewsDiagnosticController;
use App\Http\Controllers\MarketPlace\EbayListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\Ebay2ListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\Ebay3ListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\TikTokListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\TikTok2ListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\Temu2ListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\Temu2VariationVerifyController;
use App\Http\Controllers\MarketPlace\MacysListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\ShopifyB2cListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\ShopifyB2bListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\BestbuyListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\SheinListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\FaireListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\AliexpressListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\WayfairListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\PurchasingPowerListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\PlsListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\NeweggListingVariationVerifyController;
use App\Http\Controllers\MarketPlace\ChannelPromoPricingController;
use App\Http\Controllers\MarketPlace\MarketplacePercentageController;
use App\Http\Controllers\MarketPlace\MasterDilRuleController;
use App\Http\Controllers\MarketPlace\AmazonBasketPromoController;
use App\Http\Controllers\MarketPlace\AmazonMultiBuyController;
use App\Http\Controllers\MarketPlace\OverallAmazonController;
use App\Http\Controllers\MarketPlace\OverallAmazonFbaController;
use App\Http\Controllers\MarketPlace\PlsController;
use App\Http\Controllers\MarketPlace\ReverbController;
use App\Http\Controllers\MarketPlace\SheinController;
use App\Http\Controllers\MarketPlace\ShopifyAdsMasterController;
use App\Http\Controllers\MarketPlace\Shopifyb2cController;
use App\Http\Controllers\MarketPlace\Shopifyb2cLowVisibilityController;
use App\Http\Controllers\MarketPlace\Shopifyb2cZeroController;
use App\Http\Controllers\MarketPlace\TemuController;
use App\Http\Controllers\MarketPlace\Temu3Controller;
use App\Http\Controllers\MarketPlace\NewTemuoneController;
use App\Http\Controllers\MarketPlace\TemuActionAlertsController;
use App\Http\Controllers\MarketPlace\TemuTrafficBoostController;
use App\Http\Controllers\MarketPlace\Temu1RawDataController;
use App\Http\Controllers\MarketPlace\AmazonSerpApiRawDataController;
use App\Http\Controllers\MarketPlace\NewTemutwoController;
use App\Http\Controllers\MarketPlace\TemuLowVisibilityController;
use App\Http\Controllers\MarketPlace\TemuZeroController;
use App\Http\Controllers\MarketPlace\TiktokShopController;
use App\Http\Controllers\MarketPlace\WalmartControllerMarket;
use App\Http\Controllers\MarketPlace\ViewsMasterController;
use App\Http\Controllers\MarketPlace\WayfairController;
use App\Http\Controllers\MarketPlace\WayfairPriceUploadController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\AppscenicZeroController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\AutoDSZeroController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\BestbuyUSAZeroController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\EbayVariationZeroController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\FBShopZeroController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\InstagramShopZeroController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\NeweggB2BZeroController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\OfferupZeroController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\PoshmarkZeroController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\SpocketZeroController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\SWGearExchangeZeroController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\SynceeZeroController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\WalmartZeroController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\YamibuyZeroController;
use App\Http\Controllers\MarketPlace\ZeroViewMarketPlace\ZendropZeroController;
use App\Http\Controllers\ProductMaster\BulletPointMasterController;
use App\Http\Controllers\ProductMaster\VideosForAdsController;
use App\Http\Controllers\ProductMaster\VideoForDsController;
use App\Http\Controllers\ProductMaster\CostpriceAnalysisController;
use App\Http\Controllers\ProductMaster\AboutBrandController;
use App\Http\Controllers\ProductMaster\APlusContentController;
use App\Http\Controllers\ProductMaster\DescriptionForHtmlController;
use App\Http\Controllers\ProductMaster\DescriptionMasterController;
use App\Http\Controllers\ProductMaster\ImagesAPlusContentController;
use App\Http\Controllers\ProductMaster\TechnicalSpecificationsController;
use App\Http\Controllers\ProductMaster\ForecastAnalysisController;
use App\Http\Controllers\ProductMaster\ImageAuditController;
use App\Http\Controllers\ProductMaster\ImageMasterController;
use App\Http\Controllers\ProductMaster\VariationMasterController;
use App\Http\Controllers\ProductMaster\VariationNameThumbnailController;
use App\Http\Controllers\ProductMaster\RawImagesController;
use App\Http\Controllers\ProductMaster\MastersBarcodeController;
use App\Http\Controllers\ProductMaster\VideoMasterController;
use App\Http\Controllers\ProductMaster\MovementAnalysisController;
use App\Http\Controllers\ProductMaster\PrAnalysisController;
use App\Http\Controllers\ProductMaster\PricingAnalysisController;
use App\Http\Controllers\ProductMaster\ProductMasterController;
use App\Http\Controllers\ProductMaster\ReturnAnalysisController;
use App\Http\Controllers\ProductMaster\ShortFallAnalysisController;
use App\Http\Controllers\ProductMaster\StockAnalysisController;
use App\Http\Controllers\ProductMaster\ToBeDCController;
use App\Http\Controllers\ProductMaster\ToOrderAnalysisController;
use App\Http\Controllers\ProductMaster\ToOrderIssueReportController;
use App\Http\Controllers\PurchaseMaster\CategoryController;
use App\Http\Controllers\PurchaseMaster\ShippingPageIssuesController;
use App\Http\Controllers\PurchaseMaster\ChinaLoadController;
use App\Http\Controllers\PurchaseMaster\ComparisonController;
use App\Http\Controllers\PurchaseMaster\AdsLinkController;
use App\Http\Controllers\PurchaseMaster\SkuLinkLmpController;
use App\Http\Controllers\PurchaseMaster\ClaimReimbursementController;
use App\Http\Controllers\PurchaseMaster\ContainerPlanningController;
use App\Http\Controllers\PurchaseMaster\InstructionsItemPkgController;
use App\Http\Controllers\PurchaseMaster\InstructionsCartonDesignController;
use App\Http\Controllers\PurchaseMaster\FollowUpHistoryController;
use App\Http\Controllers\PurchaseMaster\LedgerMasterController;
use App\Http\Controllers\PurchaseMaster\MFRGInProgressController;
use App\Http\Controllers\PurchaseMaster\MfrgProgressPoController;
use App\Http\Controllers\PurchaseMaster\PurchasePageExecController;
use App\Http\Controllers\PurchaseMaster\PurchasePageInfoController;
use App\Http\Controllers\PurchaseMaster\OnRoadTransitController;
use App\Http\Controllers\PurchaseMaster\OnSeaTransitController;
use App\Http\Controllers\PurchaseMaster\PurchaseController;
use App\Http\Controllers\PurchaseMaster\PurchaseOrderController;
use App\Http\Controllers\PurchaseMaster\QcImprovementReqBeforeItemPkgController;
use App\Http\Controllers\PurchaseMaster\QcMastersController;
use App\Http\Controllers\PurchaseMaster\QualityEnhanceController;
use App\Http\Controllers\PurchaseMaster\ReadyToShipController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\DepartmentFeedbackController;
use App\Http\Controllers\PurchaseMaster\ScopeOfImprovementController;
use App\Http\Controllers\PurchaseMaster\DarController as DarReportController;
use App\Http\Controllers\DailyCloseoutController;
use App\Http\Controllers\PurchaseMaster\SourcingController;
use App\Http\Controllers\PurchaseMaster\SupplierController;
use App\Http\Controllers\PurchaseMaster\TransitContainerDetailsController;
use App\Http\Controllers\ResourcesController;
use App\Http\Controllers\Payroll\PayrollController;
use App\Http\Controllers\Attendance\AttendanceAgentController;
use App\Http\Controllers\Attendance\AttendanceController;
use App\Http\Controllers\Attendance\AttendanceLiveController;
use App\Http\Controllers\Attendance\AttendanceMonitorController;
use App\Http\Controllers\Attendance\AttendancePayrollController;
use App\Http\Controllers\Attendance\AttendanceSummaryController;
use App\Http\Controllers\Attendance\SpeedTestController;
use App\Http\Controllers\ResourcesMasterController;
use App\Http\Controllers\RoutingController;
use App\Http\Controllers\Sales\AmazonSalesController;
use App\Http\Controllers\Sales\AmazonSalesDataTestController;
use App\Http\Controllers\Sales\BestBuySalesController;
use App\Http\Controllers\Sales\CjDropshippingSalesController;
use App\Http\Controllers\Sales\DobaSalesController;
use App\Http\Controllers\Sales\AlibabaSalesController;
use App\Http\Controllers\Sales\EbaySalesController;
use App\Http\Controllers\Sales\NeweggSalesController;
use App\Http\Controllers\Sales\MercariController;
use App\Http\Controllers\Sales\WayfairSalesController;
use App\Http\Controllers\ShopifyController;
use App\Http\Controllers\SkuMatchController;
use App\Http\Controllers\UserRRPortfolioController;
use App\Http\Controllers\Warehouse\WarehouseController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Request;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/.well-known/{file}', function ($file) {
    $allowedFiles = ['assetlinks.json', 'apple-app-site-association', 'com.chrome.devtools.json'];
    if (! in_array($file, $allowedFiles, true)) {
        abort(404);
    }

    $path = public_path('.well-known/'.$file);
    if (! is_file($path)) {
        abort(404);
    }

    $headers = ['Cache-Control' => 'public, max-age=300'];
    if (str_ends_with($file, '.json')) {
        $headers['Content-Type'] = 'application/json';
    }

    return response()->file($path, $headers);
})->name('well-known.file');

// =============================================================================
// STEP 1: AI ROUTES (with auth) – must be before any two-segment wildcard
// =============================================================================
Route::prefix('ai')->middleware(['auth'])->group(function () {
    Route::post('/chat', [\App\Http\Controllers\Api\AiChatController::class, 'chat'])->name('ai.chat');
    Route::post('/feedback', [\App\Http\Controllers\Api\AiChatController::class, 'feedback'])->name('ai.feedback');
    Route::post('/upload-knowledge', [\App\Http\Controllers\Api\AiChatController::class, 'uploadKnowledge'])->name('ai.upload');
    Route::get('/check-notifications', [\App\Http\Controllers\Api\AiChatController::class, 'checkNotifications'])->name('ai.check');
    Route::get('/pending-replies', [\App\Http\Controllers\Api\AiChatController::class, 'getPendingReplies'])->name('ai.pending');
    Route::get('/faqs', [\App\Http\Controllers\Api\AiChatController::class, 'getFaqs'])->name('ai.faqs');
    Route::post('/mark-replies-read', [\App\Http\Controllers\Api\AiChatController::class, 'markRepliesRead'])->name('ai.mark-read');
});

Route::middleware(['auth'])->prefix('social-media')->name('social-media.')->group(function () {
    Route::get('/', [\App\Http\Controllers\SocialMediaController::class, 'dashboard'])->name('dashboard');
    Route::get('/accounts', [\App\Http\Controllers\SocialMediaController::class, 'accounts'])->name('accounts');
    Route::post('/accounts', [\App\Http\Controllers\SocialMediaController::class, 'storeAccount'])->name('accounts.store');
    Route::put('/accounts/{account}', [\App\Http\Controllers\SocialMediaController::class, 'updateAccount'])->name('accounts.update');
    Route::delete('/accounts/{account}', [\App\Http\Controllers\SocialMediaController::class, 'destroyAccount'])->name('accounts.destroy');
    Route::post('/accounts/{account}/sync', [\App\Http\Controllers\SocialMediaController::class, 'syncAccount'])->name('accounts.sync');
    Route::get('/content', [\App\Http\Controllers\SocialMediaController::class, 'content'])->name('content');
    Route::get('/content/{post}', [\App\Http\Controllers\SocialMediaController::class, 'showContent'])->name('content.show');
    Route::get('/analytics', [\App\Http\Controllers\SocialMediaController::class, 'analytics'])->name('analytics');
    Route::get('/executive', [\App\Http\Controllers\SocialMediaController::class, 'executive'])->name('executive');
    Route::get('/targets', [\App\Http\Controllers\SocialMediaController::class, 'targets'])->name('targets');
    Route::post('/targets', [\App\Http\Controllers\SocialMediaController::class, 'storeTarget'])->name('targets.store');
    Route::delete('/targets/{target}', [\App\Http\Controllers\SocialMediaController::class, 'destroyTarget'])->name('targets.destroy');
    Route::get('/reports', [\App\Http\Controllers\SocialMediaController::class, 'reports'])->name('reports');
    Route::get('/reports/export', [\App\Http\Controllers\SocialMediaController::class, 'exportReport'])->name('reports.export');
    Route::get('/health', [\App\Http\Controllers\SocialMediaController::class, 'health'])->name('health');

    // Social Studio: publish, calendar, inbox and one-click connect
    Route::get('/studio', [\App\Http\Controllers\SocialStudioController::class, 'index'])->name('studio');
    Route::get('/studio/accounts', [\App\Http\Controllers\SocialStudioController::class, 'accounts'])->name('studio.accounts');
    Route::post('/studio/accounts/manual', [\App\Http\Controllers\SocialStudioController::class, 'storeManual'])->name('studio.accounts.manual');
    Route::delete('/studio/accounts/{account}', [\App\Http\Controllers\SocialStudioController::class, 'destroyAccount'])->name('studio.accounts.destroy');
    Route::get('/studio/posts', [\App\Http\Controllers\SocialStudioController::class, 'posts'])->name('studio.posts');
    Route::post('/studio/posts', [\App\Http\Controllers\SocialStudioController::class, 'savePost'])->name('studio.posts.save');
    Route::post('/studio/posts/{post}/publish', [\App\Http\Controllers\SocialStudioController::class, 'publishPost'])->name('studio.posts.publish');
    Route::post('/studio/posts/{post}/reschedule', [\App\Http\Controllers\SocialStudioController::class, 'reschedule'])->name('studio.posts.reschedule');
    Route::delete('/studio/posts/{post}', [\App\Http\Controllers\SocialStudioController::class, 'destroyPost'])->name('studio.posts.destroy');
    Route::post('/studio/upload', [\App\Http\Controllers\SocialStudioController::class, 'upload'])->name('studio.upload');
    Route::get('/studio/inbox', [\App\Http\Controllers\SocialStudioController::class, 'inboxList'])->name('studio.inbox');
    Route::post('/studio/inbox/sync', [\App\Http\Controllers\SocialStudioController::class, 'inboxSync'])->name('studio.inbox.sync');
    Route::post('/studio/inbox/{comment}/reply', [\App\Http\Controllers\SocialStudioController::class, 'reply'])->name('studio.inbox.reply');
    Route::post('/studio/inbox/{comment}/{action}', [\App\Http\Controllers\SocialStudioController::class, 'commentAction'])
        ->whereIn('action', ['hide', 'delete', 'like', 'resolve'])->name('studio.inbox.action');
    Route::post('/studio/connect-import/meta', [\App\Http\Controllers\SocialStudioConnectController::class, 'importMeta'])->name('studio.connect.import-meta');
    Route::get('/studio/connect/{provider}', [\App\Http\Controllers\SocialStudioConnectController::class, 'redirect'])->name('studio.connect');
    Route::get('/studio/connect/{provider}/callback', [\App\Http\Controllers\SocialStudioConnectController::class, 'callback'])->name('studio.connect.callback');
});

// Help Desk FAQ management (admin UI)
Route::middleware(['auth'])->group(function () {
    Route::get('/help-desk-faqs', [\App\Http\Controllers\HelpDeskFaqController::class, 'index'])->name('help-desk-faqs.index');
    Route::get('/help-desk-faqs/data', [\App\Http\Controllers\HelpDeskFaqController::class, 'data'])->name('help-desk-faqs.data');
    Route::get('/help-desk-faqs/archived', [\App\Http\Controllers\HelpDeskFaqController::class, 'archived'])->name('help-desk-faqs.archived');
    Route::post('/help-desk-faqs/{id}/restore', [\App\Http\Controllers\HelpDeskFaqController::class, 'restore'])->name('help-desk-faqs.restore');
    Route::delete('/help-desk-faqs/{id}/force-delete', [\App\Http\Controllers\HelpDeskFaqController::class, 'forceDelete'])->name('help-desk-faqs.force-delete');
    Route::post('/help-desk-faqs/gurus', [\App\Http\Controllers\HelpDeskFaqController::class, 'storeGuru'])->name('help-desk-faqs.gurus.store');
    Route::delete('/help-desk-faqs/gurus/{id}', [\App\Http\Controllers\HelpDeskFaqController::class, 'destroyGuru'])->name('help-desk-faqs.gurus.destroy');
    Route::get('/help-desk-faqs/sample-csv', [\App\Http\Controllers\HelpDeskFaqController::class, 'sampleCsv'])->name('help-desk-faqs.sample');
    Route::post('/help-desk-faqs/bulk-import', [\App\Http\Controllers\HelpDeskFaqController::class, 'bulkImport'])->name('help-desk-faqs.bulk');
    Route::post('/help-desk-faqs/bulk-update', [\App\Http\Controllers\HelpDeskFaqController::class, 'bulkUpdate'])->name('help-desk-faqs.bulk-update');
    Route::post('/help-desk-faqs', [\App\Http\Controllers\HelpDeskFaqController::class, 'store'])->name('help-desk-faqs.store');
    Route::put('/help-desk-faqs/{help_desk_faq}', [\App\Http\Controllers\HelpDeskFaqController::class, 'update'])->name('help-desk-faqs.update');
    Route::delete('/help-desk-faqs/{help_desk_faq}', [\App\Http\Controllers\HelpDeskFaqController::class, 'destroy'])->name('help-desk-faqs.destroy');
});

// Google Ads Scripts poll this to pause YouTube VIDEO campaigns (API cannot mutate VIDEO).
Route::controller(GoogleYoutubeAdsCampaignsController::class)->group(function () {
    Route::get('/google/shopping/youtube-ads/pause-script/queue', 'pauseScriptQueue')->name('google.youtube.ads.campaigns.pause.script.queue');
    Route::post('/google/shopping/youtube-ads/pause-script/callback', 'pauseScriptCallback')->name('google.youtube.ads.campaigns.pause.script.callback');
});

// Barcode Image — public read-only catalog (no login; any viewer, including non-5core emails).
Route::get('/barcode-image', [MastersBarcodeController::class, 'publicIndex'])->name('barcode.image');
Route::get('/barcode-image-data', [MastersBarcodeController::class, 'getData'])->name('barcode.image.data');

// 5Core Drive — public "anyone with the link" pages and direct file URLs (usable in listings).
Route::controller(\App\Http\Controllers\DriveController::class)->prefix('drive/s/{token}')->where(['token' => '[A-Za-z0-9]{20,64}'])->name('drive.public.')->group(function () {
    Route::get('/', 'publicShow')->name('show');
    Route::get('/download', 'publicZip')->name('download');
    Route::get('/poster', 'publicPoster')->name('poster');
    Route::get('/raw/{filename?}', 'publicRaw')->where('filename', '[^/]+')->name('raw');
    Route::get('/f/{uuid}/{filename?}', 'publicChild')->where('filename', '[^/]+')->name('child');
});

// Supplier Portal — public (no login). Share /supplier-portal with suppliers.
Route::get('/supplier-portal', [\App\Http\Controllers\SupplierPortalController::class, 'index'])->name('supplier-portal.index');
Route::get('/supplier-portal/file/{asset}', [\App\Http\Controllers\SupplierPortalController::class, 'show'])->name('supplier-portal.show');
Route::get('/supplier-portal/download/{asset}', [\App\Http\Controllers\SupplierPortalController::class, 'download'])->name('supplier-portal.download');
Route::get('/supplier-portal/packing-data', [\App\Http\Controllers\SupplierPortalController::class, 'packingData'])->name('supplier-portal.packing-data');
Route::get('/supplier-portal/dim-wt-data', [\App\Http\Controllers\SupplierPortalController::class, 'dimWtData'])->name('supplier-portal.dim-wt-data');

// Forwarder quote form — public (no login), reached through a personal emailed link.
Route::get('/quote-form/{token}', [\App\Http\Controllers\PurchaseMaster\ContainerQuoteRequestController::class, 'publicForm'])
    ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:60,1')->name('container.quote.form');
Route::post('/quote-form/{token}', [\App\Http\Controllers\PurchaseMaster\ContainerQuoteRequestController::class, 'publicSubmit'])
    ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:20,1')->name('container.quote.form.submit');

// Supplier forms (sent from the Suppliers page Draft emails) — public (no login), one submit per link.
Route::get('/supplier-form/{token}', [\App\Http\Controllers\PurchaseMaster\SupplierFormController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:60,1')->name('supplier.form.public');
Route::post('/supplier-form/{token}', [\App\Http\Controllers\PurchaseMaster\SupplierFormController::class, 'submit'])
    ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:20,1')->name('supplier.form.public.submit');

// Comparison QR form — public (no login), reached through a personal link sent to the supplier.
Route::get('/comparison-quote/{token}', [\App\Http\Controllers\PurchaseMaster\ComparisonQuoteRequestController::class, 'publicForm'])
    ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:60,1')->name('comparison.qr.form');
Route::post('/comparison-quote/{token}', [\App\Http\Controllers\PurchaseMaster\ComparisonQuoteRequestController::class, 'publicSubmit'])
    ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:20,1')->name('comparison.qr.form.submit');

Route::middleware(['auth'])->prefix('supplier-portal/manage')->name('supplier-portal.admin.')->group(function () {
    Route::get('/', [\App\Http\Controllers\SupplierPortalAdminController::class, 'index'])->name('index');
    Route::get('/products/search', [\App\Http\Controllers\SupplierPortalAdminController::class, 'searchProducts'])->name('products.search');
    Route::get('/packing-data', [\App\Http\Controllers\SupplierPortalAdminController::class, 'packingData'])->name('packing-data');
    Route::get('/dim-wt-data', [\App\Http\Controllers\SupplierPortalAdminController::class, 'dimWtData'])->name('dim-wt-data');
    Route::post('/settings', [\App\Http\Controllers\SupplierPortalAdminController::class, 'updateSettings'])->name('settings');
    Route::post('/headers', [\App\Http\Controllers\SupplierPortalAdminController::class, 'storeHeaders'])->name('headers');
    Route::delete('/hero', [\App\Http\Controllers\SupplierPortalAdminController::class, 'destroyHero'])->name('hero.destroy');
    Route::post('/assets', [\App\Http\Controllers\SupplierPortalAdminController::class, 'storeAsset'])->name('assets.store');
    Route::put('/assets/{asset}', [\App\Http\Controllers\SupplierPortalAdminController::class, 'updateAsset'])->name('assets.update');
    Route::delete('/assets/{asset}', [\App\Http\Controllers\SupplierPortalAdminController::class, 'destroyAsset'])->name('assets.destroy');
    Route::post('/sku-files', [\App\Http\Controllers\SupplierPortalAdminController::class, 'storeSkuFile'])->name('sku-files.store');
    Route::delete('/sku-files/{asset}', [\App\Http\Controllers\SupplierPortalAdminController::class, 'destroySkuFile'])->name('sku-files.destroy');
    Route::delete('/sku-files', [\App\Http\Controllers\SupplierPortalAdminController::class, 'destroySkuFiles'])->name('sku-files.destroy-sku');
});

Route::get('/supplier-portal/{category}', [\App\Http\Controllers\SupplierPortalController::class, 'section'])->name('supplier-portal.section');

// STEP 2: PUBLIC AI ROUTES (no auth)
// Route::get('/ai/download-sample-csv', [App\Http\Controllers\Api\AiChatController::class, 'downloadSampleCsv'])->name('ai.download.sample'); // temporarily disabled

// CRITICAL: Escalation reply routes – no auth so senior can open link from email; must be before any wildcard
Route::get('/ai/escalation/{id}/reply', [App\Http\Controllers\Ai\AiEscalationController::class, 'showReplyForm'])->name('ai.escalation.reply');
Route::post('/ai/escalation/{id}/reply', [App\Http\Controllers\Ai\AiEscalationController::class, 'submitReply'])->name('ai.escalation.submit');

// STEP 3: EMERGENCY TEST ROUTE (temporary) – must be before any Route::get('{first}/{second}')
Route::get('/emergency-escalation/{id}', function ($id) {
    try {
        $escalation = App\Models\AiEscalation::find($id);
        if (! $escalation) {
            return 'Escalation not found! ID: '.$id;
        }

        return 'Found escalation: ID='.$escalation->id.', Status='.$escalation->status.', Question='.substr($escalation->original_question, 0, 100);
    } catch (\Exception $e) {
        return 'Error: '.$e->getMessage();
    }
});

Route::prefix('ai-admin')->middleware(['auth', 'isAdmin'])->name('ai.admin.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Ai\AiAdminController::class, 'index'])->name('index');
    Route::get('/escalations', [\App\Http\Controllers\Ai\AiAdminController::class, 'escalations'])->name('escalations');
    Route::get('/training', [\App\Http\Controllers\Ai\AiAdminController::class, 'trainingLogs'])->name('training');
    Route::post('/training/{id}/approve', [\App\Http\Controllers\Ai\AiAdminController::class, 'approveTraining'])->name('training.approve');
    Route::get('/files', [\App\Http\Controllers\Ai\AiAdminController::class, 'knowledgeFiles'])->name('files');
});

Route::prefix('auth')->group(function () {
    require __DIR__.'/auth.php';
});

// Desktop attendance agent — Google sign-in via system browser (web session + Socialite)
Route::get('/attendance/desktop-google', [\App\Http\Controllers\Attendance\AttendanceAgentController::class, 'googleAuthStart'])
    ->name('attendance.desktop-google');
Route::get('/auth/logout-page', function () {
    // Prevent access if user is still logged in
    if (Auth::check()) {
        return redirect('/home');
    }

    return view('auth.logout');
})->name('logout.page');

Route::get('/sku-match', [SkuMatchController::class, 'index']);
Route::post('/sku-match', [SkuMatchController::class, 'match'])->name('sku.match.process');
Route::post('/sku-match/update', [SkuMatchController::class, 'update'])->name('sku-match.update');

// TikTok Shop OAuth — /callback must match TIKTOK_REDIRECT_URI (public; TikTok redirects here)
Route::get('/callback', [\App\Http\Controllers\MarketPlace\TikTokAuthController::class, 'callback'])->name('tiktok.oauth.callback');
Route::get('/tiktok/connect', [\App\Http\Controllers\MarketPlace\TikTokAuthController::class, 'connect'])->name('tiktok.oauth.connect');
Route::get('/tiktok/test-connection', [\App\Http\Controllers\MarketPlace\TikTokAuthController::class, 'testConnection'])->name('tiktok.oauth.test');
Route::match(['get', 'post'], '/tiktok/exchange', [\App\Http\Controllers\MarketPlace\TikTokAuthController::class, 'exchangeForm'])->name('tiktok.oauth.exchange');

// TikTok Ads (Marketing API) OAuth — callback is public (TikTok redirects here) but needs the state set by /tiktok-ads/connect
Route::get('/tiktok/callback', [\App\Http\Controllers\Campaigns\TikTokAdsAuthController::class, 'callback'])->name('tiktok.ads.oauth.callback');
Route::get('/tiktok-ads/connect', [\App\Http\Controllers\Campaigns\TikTokAdsAuthController::class, 'connect'])->middleware('auth')->name('tiktok.ads.oauth.connect');
Route::match(['get', 'post'], '/tiktok-ads/exchange', [\App\Http\Controllers\Campaigns\TikTokAdsAuthController::class, 'exchange'])->middleware('auth')->name('tiktok.ads.oauth.exchange');

// TikTok Shop 2 OAuth — /index must match TIKTOK2_REDIRECT_URI (public; TikTok redirects here)
Route::get('/index', [\App\Http\Controllers\MarketPlace\TikTok2AuthController::class, 'callback'])->name('tiktok2.oauth.callback');

// Alibaba.com Open Platform OAuth — public so the seller redirect is not lost on login
Route::get('/alibaba/callback', [\App\Http\Controllers\MarketPlace\AlibabaSyncController::class, 'oauthCallback'])->name('alibaba.oauth.callback');
Route::get('/tiktok2/connect', [\App\Http\Controllers\MarketPlace\TikTok2AuthController::class, 'connect'])->name('tiktok2.oauth.connect');
Route::get('/tiktok2/test-connection', [\App\Http\Controllers\MarketPlace\TikTok2AuthController::class, 'testConnection'])->name('tiktok2.oauth.test');
Route::match(['get', 'post'], '/tiktok2/exchange', [\App\Http\Controllers\MarketPlace\TikTok2AuthController::class, 'exchangeForm'])->name('tiktok2.oauth.exchange');

Route::group(['prefix' => '/', 'middleware' => 'auth'], function () {
    Route::post('/broadcasting/auth', function (Request $request) {
        $user = $request->user();
        $channel = $request->channel_name;
        $socketId = $request->socket_id;

        Log::info('🔐 Broadcasting auth attempt', [
            'user_id' => $user->id ?? null,
            'channel' => $channel,
            'socket_id' => $socketId,
        ]);

        // Validate socket ID format (Pusher format: digits.digits)
        if (! preg_match('/^\d+\.\d+$/', $socketId)) {
            Log::error('❌ Invalid socket ID format', ['socket_id' => $socketId]);

            return response()->json(['error' => 'Invalid socket ID format'], 403);
        }

        try {
            if (str_starts_with($channel, 'private-user.')) {
                $channelUserId = (int) substr($channel, strlen('private-user.'));

                if ($user && $user->id === $channelUserId) {
                    $pusher = new Pusher\Pusher(
                        config('broadcasting.connections.pusher.key'),
                        config('broadcasting.connections.pusher.secret'),
                        config('broadcasting.connections.pusher.app_id'),
                        ['cluster' => config('broadcasting.connections.pusher.options.cluster')]
                    );

                    $auth = $pusher->authorizeChannel($channel, $socketId);

                    Log::info('✅ Auth success', ['user_id' => $user->id]);

                    return response($auth, 200)->header('Content-Type', 'application/json');
                }
            }

            return response()->json(['error' => 'Unauthorized'], 403);

        } catch (\Exception $e) {
            Log::error('❌ Auth failed', ['error' => $e->getMessage()]);

            return response()->json(['error' => $e->getMessage()], 403);
        }
    });

    Route::prefix('google-maps-data-extractor')->name('google-maps-data-extractor.')->group(function () {
        Route::get('/', [GoogleMapsDataExtractorController::class, 'index'])->name('index');
        Route::post('/search', [GoogleMapsDataExtractorController::class, 'search'])->name('search');
        Route::post('/search/start', [GoogleMapsDataExtractorController::class, 'start'])->name('start');
        Route::post('/search/ensure-worker', [GoogleMapsDataExtractorController::class, 'ensureWorker'])->name('ensure-worker');
        Route::post('/search/process', [GoogleMapsDataExtractorController::class, 'process'])->name('process');
        Route::get('/progress/{token}', [GoogleMapsDataExtractorController::class, 'progress'])->name('progress');
        Route::post('/control/{token}', [GoogleMapsDataExtractorController::class, 'control'])->name('control');
        Route::delete('/{search}', [GoogleMapsDataExtractorController::class, 'destroy'])->name('destroy');
        Route::get('/{search}', [GoogleMapsDataExtractorController::class, 'show'])->name('show');
        Route::post('/{search}/enrich', [GoogleMapsDataExtractorController::class, 'enrich'])->name('enrich');
        Route::post('/{search}/enrich-batch', [GoogleMapsDataExtractorController::class, 'enrichBatch'])->name('enrich-batch');
        Route::get('/{search}/export', [GoogleMapsDataExtractorController::class, 'export'])->name('export');
        Route::post('/{search}/add-to-customers', [GoogleMapsDataExtractorController::class, 'addToCustomers'])->name('add-to-customers');
    });

    Route::get('/amazon-summary-data', [OverallAmazonController::class, 'getAmazonDataSummary']);
    Route::get('/ebay-data-view', [EbayController::class, 'getViewEbayData']);
    Route::get('/ebay2-data-view', [EbayTwoController::class, 'getViewEbayData']);
    Route::get('/shopifyB2C-data-view', [Shopifyb2cController::class, 'getViewShopifyB2CData']);
    Route::get('/macy-data-view', [MacyController::class, 'getViewMacyData']);
    Route::get('/macy-pricing-cvr', [MacyController::class, 'macyPricingCvr']);
    Route::get('/macy-pricing-increase-decrease', [MacyController::class, 'macyPricingIncreaseandDecrease']);

    Route::match(['get', 'post'], '/product-master-data-view', [ProductMasterController::class, 'getViewProductData']);
    Route::get('/neweggB2C-data-view', [Neweggb2cController::class, 'getViewNeweggB2CData']);
    Route::get('/pricing-analysis-data-view', [PricingAnalysisController::class, 'getViewPricingAnalysisData']);
    Route::get('/pRoi-analysis-data-view', [PrAnalysisController::class, 'getViewPRoiAnalysisData']);
    Route::get('/return-analysis-data-view', [ReturnAnalysisController::class, 'getViewReturnAnalysisData']);
    Route::get('/stock-analysis-data-view', [StockAnalysisController::class, 'getViewStockAnalysisData']);
    Route::get('/shortfall-analysis-data-view', [ShortFallAnalysisController::class, 'getViewShortFallAnalysisData']);
    Route::get('/costprice-analysis-data-view', [CostpriceAnalysisController::class, 'getViewCostpriceAnalysisData']);
    Route::get('/movement-analysis-data-view', [MovementAnalysisController::class, 'getViewMovementAnalysisData']);
    Route::get('/movement-analysis-dil-history', [MovementAnalysisController::class, 'movementDilHistory']);
    Route::get('/movement-analysis-sku-dil-history', [MovementAnalysisController::class, 'skuDilHistory']);
    Route::get('/forecast-analysis-data-view', [ForecastAnalysisController::class, 'getViewForecastAnalysisData']);
    Route::get('/forecast-analysis/row-categories', [ForecastAnalysisController::class, 'rowCategories'])->name('forecast.analysis.row.categories');
    Route::post('/updateForcastSheet', [ForecastAnalysisController::class, 'updateForcastSheet']);
    Route::get('/wayfair-data-view', [WayfairController::class, 'getViewWayfairData']);

    // channel master
    Route::post('/update-executive', [ChannelMasterController::class, 'updateExecutive']);
    Route::post('/update-checkbox', [ChannelMasterController::class, 'sendToGoogleSheet']);
    
    // Fast endpoint - reads from pre-calculated table (RECOMMENDED)
    Route::get('/channels-master-data-fast', [ChannelMasterController::class, 'getViewChannelDataFast']);
    
    // Original endpoint - calculates on-the-fly (SLOW - use only as fallback)
    Route::get('/channels-master-data', [ChannelMasterController::class, 'getViewChannelDataFast']); // Using fast by default
    Route::get('/channels-master-data-slow', [ChannelMasterController::class, 'getViewChannelData']); // Fallback
    
    Route::get('/channel-master-history/{channel}', [ChannelMasterController::class, 'getChannelHistory']);
    Route::get('/yesterday-marketplace-metrics', [ChannelMasterController::class, 'getYesterdayMarketplaceMetrics']);
    Route::get('/yesterday-marketplace-master', [ChannelMasterController::class, 'yesterdayMarketplaceMaster'])->name('yesterday.marketplace.master');
    Route::get('/yesterday-marketplace-master-data', [ChannelMasterController::class, 'getYesterdayMarketplaceMasterData']);
    Route::get('/l7-marketplace-master', [ChannelMasterController::class, 'l7MarketplaceMaster'])->name('l7.marketplace.master');
    Route::get('/l7-marketplace-master-data', [ChannelMasterController::class, 'getL7MarketplaceMasterData']);
    Route::get('/channel-clicks-breakdown', [ChannelMasterController::class, 'getClicksBreakdown']);
    Route::get('/ad-breakdown-chart-data', [ChannelMasterController::class, 'getAdBreakdownChartData']);
    Route::get('/channel-metric-chart-data', [ChannelMasterController::class, 'getChannelMetricChartData']);
    Route::get('/channel-metric-dot-trends', [ChannelMasterController::class, 'getChannelMetricDotTrends']);
    Route::post('/channel-archive', [ChannelMasterController::class, 'archiveChannel'])->name('channel.archive');
    Route::get('/active-channel', [ChannelMasterController::class, 'allMarketplaceMaster'])->name('all.marketplace.master');
    Route::get('/all-marketplace-master', function (\Illuminate\Http\Request $request) {
        $query = $request->getQueryString();

        return redirect('/active-channel'.($query ? '?'.$query : ''), 301);
    });
    Route::get('/all-marketplace-master-c2c', [ChannelMasterController::class, 'allMarketplaceMasterC2c'])->name('all.marketplace.master.c2c');
    Route::get('/channels-master-inv-pies', [ChannelMasterController::class, 'getInventoryPies'])->name('all.marketplace.master.inv.pies');

    // API Vs Sheet (Active Channel Master channels + download/upload source)
    Route::controller(ApiVsSheetController::class)->group(function () {
        Route::get('/api-vs-sheet', 'tabulator')->name('api.vs.sheet.tabulator');
        Route::get('/api-vs-sheet-data', 'tabulatorChannelData')->name('api.vs.sheet.tabulator.data');
        Route::post('/api-vs-sheet/save', 'saveSetting')->name('api.vs.sheet.save');
        Route::post('/api-vs-sheet/sheet-link/save', 'saveSheetLink')->name('api.vs.sheet.sheet.link.save');
        Route::post('/api-vs-sheet/price-api-2w/save', 'savePriceApi2w')->name('api.vs.sheet.price.api.2w.save');
    });
    Route::get('/sales-loss-order', [SalesLossOrderController::class, 'index'])->name('sales.loss.order');
    Route::get('/sales-loss-order/data', [SalesLossOrderController::class, 'data'])->name('sales.loss.order.data');
    Route::get('/sales-loss-order/loss-summary', [SalesLossOrderController::class, 'lossSummary'])->name('sales.loss.order.summary');
    Route::match(['get', 'post'], '/sales-loss-order/loss-products', [SalesLossOrderController::class, 'lossProducts'])->name('sales.loss.order.products');
    Route::get('/sales-loss-order/loss-actions', [SalesLossOrderController::class, 'lossActions'])->name('sales.loss.order.actions');
    Route::post('/sales-loss-order/loss-actions', [SalesLossOrderController::class, 'saveLossAction'])->name('sales.loss.order.actions.save');
    Route::get('/sales-loss-order/loss-actions/history', [SalesLossOrderController::class, 'lossActionHistory'])->name('sales.loss.order.actions.history');
    Route::post('/sales-loss-order/loss-reasons', [SalesLossOrderController::class, 'addLossReason'])->name('sales.loss.order.reasons');
    // GOFO Exceptions (tracking number -> order / SKU / image / loss, manual mail response + proof)
    Route::get('/gofo-exceptions', [\App\Http\Controllers\Channels\GofoExceptionController::class, 'gePage'])->name('gofo.exceptions');
    Route::get('/gofo-exceptions/data', [\App\Http\Controllers\Channels\GofoExceptionController::class, 'geData'])->name('gofo.exceptions.data');
    Route::post('/gofo-exceptions', [\App\Http\Controllers\Channels\GofoExceptionController::class, 'geStore'])->name('gofo.exceptions.store');
    Route::get('/gofo-exceptions/export', [\App\Http\Controllers\Channels\GofoExceptionController::class, 'geExport'])->name('gofo.exceptions.export');
    Route::post('/gofo-exceptions/import', [\App\Http\Controllers\Channels\GofoExceptionController::class, 'geImport'])->name('gofo.exceptions.import');
    Route::post('/gofo-exceptions/{id}/update', [\App\Http\Controllers\Channels\GofoExceptionController::class, 'geUpdate'])->whereNumber('id')->name('gofo.exceptions.update');
    Route::post('/gofo-exceptions/{id}/files', [\App\Http\Controllers\Channels\GofoExceptionController::class, 'geUpload'])->whereNumber('id')->name('gofo.exceptions.files.upload');
    Route::post('/gofo-exceptions/{id}/files/delete', [\App\Http\Controllers\Channels\GofoExceptionController::class, 'geDeleteFile'])->whereNumber('id')->name('gofo.exceptions.files.delete');
    Route::post('/gofo-exceptions/{id}/delete', [\App\Http\Controllers\Channels\GofoExceptionController::class, 'geDestroy'])->whereNumber('id')->name('gofo.exceptions.destroy');
    // On Time Delivery Rate: order-level report upload
    Route::get('/on-time-delivery-rate', [\App\Http\Controllers\Channels\OnTimeDeliveryReportController::class, 'index'])->name('otd.report');
    Route::get('/on-time-delivery-rate/data', [\App\Http\Controllers\Channels\OnTimeDeliveryReportController::class, 'data'])->name('otd.report.data');
    Route::post('/on-time-delivery-rate/upload', [\App\Http\Controllers\Channels\OnTimeDeliveryReportController::class, 'upload'])->name('otd.report.upload');
    Route::post('/on-time-delivery-rate/{record}/remark', [\App\Http\Controllers\Channels\OnTimeDeliveryReportController::class, 'saveRemark'])->whereNumber('record')->name('otd.report.remark');
    // Late Shipment Report (eBay 1, 2 and 3): eBay's rate through the API, late transactions from the uploaded Seller Hub report
    foreach ([1, 2, 3] as $ebayLsr) {
        $lsrController = \App\Http\Controllers\Channels\EbayLateShipmentReportController::class;
        Route::get("/late-shipment-report-ebay{$ebayLsr}", [$lsrController, 'index'])->defaults('channel', $ebayLsr)->name("ebay{$ebayLsr}.late.shipment.report");
        Route::get("/late-shipment-report-ebay{$ebayLsr}/data", [$lsrController, 'data'])->defaults('channel', $ebayLsr)->name("ebay{$ebayLsr}.late.shipment.report.data");
        Route::get("/late-shipment-report-ebay{$ebayLsr}/rate", [$lsrController, 'rate'])->defaults('channel', $ebayLsr)->name("ebay{$ebayLsr}.late.shipment.report.rate");
        Route::post("/late-shipment-report-ebay{$ebayLsr}/upload", [$lsrController, 'upload'])->defaults('channel', $ebayLsr)->name("ebay{$ebayLsr}.late.shipment.report.upload");
        Route::post("/late-shipment-report-ebay{$ebayLsr}/{record}/remark", [$lsrController, 'saveRemark'])->defaults('channel', $ebayLsr)->whereNumber('record')->name("ebay{$ebayLsr}.late.shipment.report.remark");
    }
    // Item Not Received (eBay 1, 2 and 3): eBay's seller standards through the API, cases from the uploaded Seller Hub report
    foreach ([1, 2, 3] as $ebayInr) {
        $inrController = \App\Http\Controllers\Channels\EbayItemNotReceivedReportController::class;
        Route::get("/item-not-received-ebay{$ebayInr}", [$inrController, 'index'])->defaults('channel', $ebayInr)->name("ebay{$ebayInr}.inr.report");
        Route::get("/item-not-received-ebay{$ebayInr}/data", [$inrController, 'data'])->defaults('channel', $ebayInr)->name("ebay{$ebayInr}.inr.report.data");
        Route::get("/item-not-received-ebay{$ebayInr}/rate", [$inrController, 'rate'])->defaults('channel', $ebayInr)->name("ebay{$ebayInr}.inr.report.rate");
        Route::post("/item-not-received-ebay{$ebayInr}/upload", [$inrController, 'upload'])->defaults('channel', $ebayInr)->name("ebay{$ebayInr}.inr.report.upload");
        Route::post("/item-not-received-ebay{$ebayInr}/{record}/remark", [$inrController, 'saveRemark'])->defaults('channel', $ebayInr)->whereNumber('record')->name("ebay{$ebayInr}.inr.report.remark");
        Route::post("/item-not-received-ebay{$ebayInr}/{record}/removed", [$inrController, 'saveRemoved'])->defaults('channel', $ebayInr)->whereNumber('record')->name("ebay{$ebayInr}.inr.report.removed");
    }    Route::get('/cancelled-orders', [SalesCancelledOrderController::class, 'index'])->name('sales.cancelled.order');
    Route::get('/cancelled-orders/data', [SalesCancelledOrderController::class, 'data'])->name('sales.cancelled.order.data');
    // Label Studio: price every shipping API side by side (cheapest first) and buy the label
    Route::get('/label-studio', [\App\Http\Controllers\Channels\LabelStudioController::class, 'index'])->name('label.studio');
    Route::get('/label-studio/orders', [\App\Http\Controllers\Channels\LabelStudioController::class, 'orders'])->name('label.studio.orders');
    Route::get('/label-studio/order/{id}', [\App\Http\Controllers\Channels\LabelStudioController::class, 'order'])->whereNumber('id')->name('label.studio.order');
    Route::post('/label-studio/quote', [\App\Http\Controllers\Channels\LabelStudioController::class, 'quote'])->middleware('throttle:1500,1,ls_quote')->name('label.studio.quote');
    Route::post('/label-studio/purchase', [\App\Http\Controllers\Channels\LabelStudioController::class, 'purchase'])->middleware('throttle:300,1,ls_buy')->name('label.studio.purchase');
    Route::post('/label-studio/temu-addresses', [\App\Http\Controllers\Channels\LabelStudioController::class, 'fetchTemuAddresses'])->middleware('throttle:60,1,ls_temu')->name('label.studio.temu-addresses');
    Route::get('/label-studio/fetch-rules', [\App\Http\Controllers\Channels\LabelStudioController::class, 'fetchRules'])->name('label.studio.fetch-rules');
    Route::post('/label-studio/fetch-rules', [\App\Http\Controllers\Channels\LabelStudioController::class, 'saveFetchRules'])->middleware('throttle:30,1,ls_rules')->name('label.studio.fetch-rules.save');
    Route::get('/label-studio/purchases', [\App\Http\Controllers\Channels\LabelStudioController::class, 'purchases'])->name('label.studio.purchases');
    Route::post('/label-studio/purchases/{id}/shopify', [\App\Http\Controllers\Channels\LabelStudioController::class, 'pushShopify'])->whereNumber('id')->middleware('throttle:120,1,ls_shopify')->name('label.studio.purchases.shopify');
    Route::post('/label-studio/purchases/remove-failed', [\App\Http\Controllers\Channels\LabelStudioController::class, 'removeFailed'])->middleware('throttle:60,1,ls_rmfail')->name('label.studio.purchases.remove-failed');
    Route::post('/label-studio/labels/downloaded', [\App\Http\Controllers\Channels\LabelStudioController::class, 'markDownloaded'])->middleware('throttle:60,1,ls_mark')->name('label.studio.labels.mark');
    Route::match(['get', 'post'], '/label-studio/labels/download', [\App\Http\Controllers\Channels\LabelStudioController::class, 'downloadAll'])->middleware('throttle:30,1,ls_zip')->name('label.studio.labels.download');
    Route::get('/label-studio/label/{id}', [\App\Http\Controllers\Channels\LabelStudioController::class, 'label'])->whereNumber('id')->name('label.studio.label');
    Route::get('/veeqo-billing', [\App\Http\Controllers\Channels\VeeqoBillingController::class, 'index'])->name('veeqo.billing');
    Route::get('/veeqo-billing/data', [\App\Http\Controllers\Channels\VeeqoBillingController::class, 'data'])->name('veeqo.billing.data');
    Route::get('/veeqo-billing/summary', [\App\Http\Controllers\Channels\VeeqoBillingController::class, 'summary'])->name('veeqo.billing.summary');
    Route::get('/veeqo-billing/ship-recd-total', [\App\Http\Controllers\Channels\VeeqoBillingController::class, 'shipRecdTotal'])->name('veeqo.billing.ship-recd-total');
    Route::get('/veeqo-billing/shipment/{shipmentId}', [\App\Http\Controllers\Channels\VeeqoBillingController::class, 'show'])->name('veeqo.billing.show')->whereNumber('shipmentId');
    Route::post('/veeqo-billing/sync', [\App\Http\Controllers\Channels\VeeqoBillingController::class, 'syncNow'])->name('veeqo.billing.sync');
    Route::post('/veeqo-billing/auto-sync', [\App\Http\Controllers\Channels\VeeqoBillingController::class, 'autoSync'])->name('veeqo.billing.auto-sync');
    Route::get('/veeqo-chargebacks', [\App\Http\Controllers\Channels\VeeqoChargebackController::class, 'index'])->name('veeqo.chargebacks');
    Route::get('/veeqo-chargebacks/data', [\App\Http\Controllers\Channels\VeeqoChargebackController::class, 'data'])->name('veeqo.chargebacks.data');
    Route::get('/veeqo-chargebacks/summary', [\App\Http\Controllers\Channels\VeeqoChargebackController::class, 'summary'])->name('veeqo.chargebacks.summary');
    Route::get('/veeqo-chargebacks/transaction/{id}', [\App\Http\Controllers\Channels\VeeqoChargebackController::class, 'show'])->name('veeqo.chargebacks.show')->whereNumber('id');
    Route::get('/veeqo-chargebacks/sku-report', [\App\Http\Controllers\Channels\VeeqoChargebackController::class, 'skuReport'])->name('veeqo.chargebacks.sku-report');
    Route::post('/veeqo-chargebacks/find-missing-skus', [\App\Http\Controllers\Channels\VeeqoChargebackController::class, 'findMissingSkus'])->name('veeqo.chargebacks.find-skus');
    Route::post('/veeqo-chargebacks/sync-tiktok', [\App\Http\Controllers\Channels\VeeqoChargebackController::class, 'syncTikTok'])->name('veeqo.chargebacks.sync-tiktok');
    Route::post('/veeqo-chargebacks/fill-osize', [\App\Http\Controllers\Channels\VeeqoChargebackController::class, 'fillOsize'])->name('veeqo.chargebacks.fill-osize');
    Route::post('/veeqo-chargebacks/import', [\App\Http\Controllers\Channels\VeeqoChargebackController::class, 'import'])->name('veeqo.chargebacks.import');
    Route::get('/return-label-pricing-check', [\App\Http\Controllers\Channels\ReturnLabelPricingCheckController::class, 'index'])->name('return.label.pricing.check');
    Route::get('/return-label-pricing-check/data', [\App\Http\Controllers\Channels\ReturnLabelPricingCheckController::class, 'data'])->name('return.label.pricing.check.data');
    Route::post('/return-label-pricing-check/save', [\App\Http\Controllers\Channels\ReturnLabelPricingCheckController::class, 'save'])->name('return.label.pricing.check.save');
    Route::get('/fourseller-orders-upload', [\App\Http\Controllers\Channels\FourSellerOrderUploadController::class, 'index'])->name('fourseller.orders.upload');
    Route::get('/fourseller-orders-upload/data', [\App\Http\Controllers\Channels\FourSellerOrderUploadController::class, 'data'])->name('fourseller.orders.upload.data');
    Route::get('/fourseller-orders-upload/summary', [\App\Http\Controllers\Channels\FourSellerOrderUploadController::class, 'summary'])->name('fourseller.orders.upload.summary');
    Route::get('/fourseller-orders-upload/template', [\App\Http\Controllers\Channels\FourSellerOrderUploadController::class, 'template'])->name('fourseller.orders.upload.template');
    Route::post('/fourseller-orders-upload/prepare', [\App\Http\Controllers\Channels\FourSellerOrderUploadController::class, 'prepare'])->name('fourseller.orders.upload.prepare');
    Route::post('/fourseller-orders-upload/chunk', [\App\Http\Controllers\Channels\FourSellerOrderUploadController::class, 'chunk'])->name('fourseller.orders.upload.chunk');
    Route::get('/order-fulfillment', [OrderFulfillmentController::class, 'index'])->name('order.fulfillment');
    Route::get('/order-fulfillment/delivered', [OrderFulfillmentController::class, 'delivered'])->name('order.fulfillment.delivered');
    Route::get('/order-fulfillment/transit', [OrderFulfillmentController::class, 'transit'])->name('order.fulfillment.transit');
    Route::get('/order-fulfillment/scan-pending', [OrderFulfillmentController::class, 'scanPending'])->name('order.fulfillment.scan-pending');
    Route::get('/order-fulfillment/unpaid', [OrderFulfillmentController::class, 'unpaid'])->name('order.fulfillment.unpaid');
    Route::get('/order-fulfillment/pending', [OrderFulfillmentController::class, 'pending'])->name('order.fulfillment.pending');
    Route::get('/order-fulfillment/create-orders', [OrderFulfillmentController::class, 'createOrders'])->name('order.fulfillment.create-orders');
    Route::post('/order-fulfillment/manual-orders', [OrderFulfillmentController::class, 'storeManualOrder'])->name('order.fulfillment.manual.store');
    Route::put('/order-fulfillment/manual-orders/{id}', [OrderFulfillmentController::class, 'updateManualOrder'])->whereNumber('id')->name('order.fulfillment.manual.update');
    Route::delete('/order-fulfillment/manual-orders/{id}', [OrderFulfillmentController::class, 'deleteManualOrder'])->whereNumber('id')->name('order.fulfillment.manual.delete');
    Route::post('/order-fulfillment/manual-orders/{id}/fulfill', [OrderFulfillmentController::class, 'fulfillManualOrder'])->whereNumber('id')->name('order.fulfillment.manual.fulfill');
    Route::get('/order-fulfillment/sku-suggest', [OrderFulfillmentController::class, 'suggestSkus'])->name('order.fulfillment.sku.suggest');
    Route::get('/order-fulfillment/data', [OrderFulfillmentController::class, 'data'])->name('order.fulfillment.data');
    Route::get('/order-fulfillment/pending-history', [OrderFulfillmentController::class, 'pendingHistory'])->name('order.fulfillment.pending.history');
    Route::get('/page-attendance/{pageKey}/state', [\App\Http\Controllers\PageAttendanceController::class, 'state'])->name('page.attendance.state');
    Route::post('/page-attendance/{pageKey}/check-in', [\App\Http\Controllers\PageAttendanceController::class, 'checkIn'])->name('page.attendance.checkin');
    Route::post('/page-attendance/{pageKey}/assign', [\App\Http\Controllers\PageAttendanceController::class, 'assign'])->name('page.attendance.assign');
    Route::delete('/page-attendance/{pageKey}/assignments/{id}', [\App\Http\Controllers\PageAttendanceController::class, 'remove'])->whereNumber('id')->name('page.attendance.remove');
    Route::post('/order-fulfillment/tracking/lookup', [OrderFulfillmentController::class, 'lookupTracking'])->name('order.fulfillment.tracking.lookup');
    Route::post('/order-fulfillment/tracking', [OrderFulfillmentController::class, 'saveTracking'])->name('order.fulfillment.tracking.save');
    Route::post('/order-fulfillment/tracking-status', [OrderFulfillmentController::class, 'refreshTrackingStatus'])->name('order.fulfillment.tracking.status');
    Route::post('/order-fulfillment/marketplace-status/fetch', [OrderFulfillmentController::class, 'fetchMarketplaceStatus'])->name('order.fulfillment.marketplace-status.fetch');
    Route::get('/order-fulfillment/marketplace-status/state', [OrderFulfillmentController::class, 'marketplaceStatusState'])->name('order.fulfillment.marketplace-status.state');
    Route::post('/order-fulfillment/wayfair-status', [OrderFulfillmentController::class, 'setWayfairStatus'])->name('order.fulfillment.wayfair.status');
    Route::get('/active-channel-npft-nroi', [ChannelMasterController::class, 'getActiveChannelNpftNroi'])->name('active.channel.npft.nroi');

    // Listing Master > Amz Data (Amazon Listings raw from SP-API)
    Route::get('/listing-master/amz-data', [AmzListingController::class, 'index'])->name('listing.master.amz.data');
    Route::get('/listing-master/amz-data/data', [AmzListingController::class, 'data'])->name('listing.master.amz.data.data');
    Route::get('/listing-master/amz-data/images', [AmzListingController::class, 'images'])->name('listing.master.amz.data.images');
    Route::get('/listing-master/amz-data/media', [AmzListingController::class, 'media'])->name('listing.master.amz.data.media');
    Route::post('/listing-master/amz-data/import', [AmzListingController::class, 'import'])->name('listing.master.amz.data.import');
    Route::get('/listing-master/amz-data/import-debug', [AmzListingController::class, 'importDebug'])->name('listing.master.amz.data.import.debug');
    Route::post('/listing-master/amz-data/enrich-single', [AmzListingController::class, 'enrichSingle'])->name('listing.master.amz.data.enrich-single');
    Route::post('/listing-master/amz-data/extract-titles', [AmzListingController::class, 'extractTitlesToTitleMaster'])->name('listing.master.amz.data.extract-titles');
    Route::get('/listing-master/amz-data/analyze', [AmzListingController::class, 'analyzeAmazonData'])->name('listing.master.amz.data.analyze');
    Route::get('/listing-master/amz-data/debug/{sku}', [AmzListingController::class, 'debugSku'])->name('listing.master.amz.data.debug');
    Route::get('/listing-master/amz-data/check-raw/{sku}', [AmzListingController::class, 'checkRawData'])->name('listing.master.amz.data.check-raw');

    // SKU Image push status (marketplace push records)
    Route::prefix('sku-images')->name('sku-images.')->group(function () {
        Route::get('/push-status', [\App\Http\Controllers\SkuImageController::class, 'pushStatus'])->name('push-status');
    });

    // Marketplace Manager (LitCommerce-style hub — AliExpress, Alibaba, more later)
    Route::prefix('marketplace-manager')->name('marketplace.manager.')->group(function () {
        Route::get('/', [\App\Http\Controllers\MarketplaceManager\MarketplaceManagerController::class, 'index'])->name('index');
        Route::post('/refresh-shopify', [\App\Http\Controllers\MarketplaceManager\MarketplaceManagerController::class, 'refreshShopify'])->name('refresh.shopify');
        Route::post('/fetch-tracking-now', [\App\Http\Controllers\MarketplaceManager\MarketplaceManagerController::class, 'fetchTrackingNow'])->name('fetch.tracking.now');
        Route::post('/push-tracking/{slug}', [\App\Http\Controllers\MarketplaceManager\MarketplaceTrackingPushController::class, 'batch'])
            ->where('slug', '[a-z0-9]+')
            ->name('push.tracking.batch');
        Route::get('/fetch-tracking-now/status', [\App\Http\Controllers\MarketplaceManager\MarketplaceManagerController::class, 'fetchTrackingNowStatus'])->name('fetch.tracking.status');
        Route::get('/refresh-shopify/status', [\App\Http\Controllers\MarketplaceManager\MarketplaceManagerController::class, 'refreshShopifyStatus'])->name('refresh.shopify.status');
        Route::get('/shopify/active-skus', [\App\Http\Controllers\MarketplaceManager\MarketplaceManagerController::class, 'activeShopifySkus'])->name('shopify.active');
        Route::get('/cjdropshipping', [\App\Http\Controllers\MarketplaceManager\CjDropshippingController::class, 'overview'])->name('cjdropshipping.index');
        Route::get('/cjdropshipping/connect', [\App\Http\Controllers\MarketplaceManager\CjDropshippingController::class, 'connect'])->name('cjdropshipping.connect');
        Route::post('/cjdropshipping/connect/test', [\App\Http\Controllers\MarketplaceManager\CjDropshippingController::class, 'connectTest'])->name('cjdropshipping.connect.test');
        Route::get('/cjdropshipping/products', [\App\Http\Controllers\MarketplaceManager\CjDropshippingController::class, 'products'])->name('cjdropshipping.products');
        Route::post('/cjdropshipping/products/sync', [\App\Http\Controllers\MarketplaceManager\CjDropshippingController::class, 'productsSync'])->name('cjdropshipping.products.sync');
        Route::post('/cjdropshipping/products/{id}/map', [\App\Http\Controllers\MarketplaceManager\CjDropshippingController::class, 'mapSku'])->whereNumber('id')->name('cjdropshipping.products.map');
        Route::get('/cjdropshipping/inventory', [\App\Http\Controllers\MarketplaceManager\CjDropshippingController::class, 'inventory'])->name('cjdropshipping.inventory');
        Route::post('/cjdropshipping/inventory/sync', [\App\Http\Controllers\MarketplaceManager\CjDropshippingController::class, 'stockSync'])->name('cjdropshipping.inventory.sync');
        Route::get('/cjdropshipping/settings', [\App\Http\Controllers\MarketplaceManager\CjDropshippingController::class, 'settings'])->name('cjdropshipping.settings');
        Route::post('/cjdropshipping/settings', [\App\Http\Controllers\MarketplaceManager\CjDropshippingController::class, 'settingsSave'])->name('cjdropshipping.settings.save');
        Route::get('/cjdropshipping-orders', [\App\Http\Controllers\MarketplaceManager\CjDropshippingOrdersController::class, 'index'])->name('cjdropshipping.orders');
        Route::post('/cjdropshipping-orders/sync', [\App\Http\Controllers\MarketplaceManager\CjDropshippingOrdersController::class, 'sync'])->name('cjdropshipping.orders.sync');
        Route::get('/aliexpress/connect', [\App\Http\Controllers\MarketPlace\AliexpressSyncController::class, 'connect'])->name('aliexpress.connect');
        Route::post('/aliexpress/test-connection', [\App\Http\Controllers\MarketPlace\AliexpressSyncController::class, 'testConnection'])->name('aliexpress.test');
        Route::post('/aliexpress/refresh-products', [\App\Http\Controllers\MarketPlace\AliexpressSyncController::class, 'refreshProducts'])->name('aliexpress.refresh');
        Route::get('/aliexpress/refresh-products/status', [\App\Http\Controllers\MarketPlace\AliexpressSyncController::class, 'refreshProductsStatus'])->name('aliexpress.refresh.status');
        Route::post('/aliexpress/fetch-orders', [\App\Http\Controllers\MarketPlace\AliexpressSyncController::class, 'fetchOrders'])->name('aliexpress.fetch.orders');
        Route::post('/aliexpress/sync-inventory', [\App\Http\Controllers\MarketPlace\AliexpressSyncController::class, 'syncInventoryNow'])->name('aliexpress.sync.inventory');
        Route::post('/aliexpress/sync-tracking', [\App\Http\Controllers\MarketPlace\AliexpressSyncController::class, 'syncTrackingNow'])->name('aliexpress.sync.tracking');
        Route::post('/aliexpress/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\AliexpressSyncController::class, 'syncMismatchInventoryNow'])->name('aliexpress.sync.mismatch.inventory');
        Route::get('/alibaba/connect', [\App\Http\Controllers\MarketPlace\AlibabaSyncController::class, 'connect'])->name('alibaba.connect');
        Route::post('/alibaba/test-connection', [\App\Http\Controllers\MarketPlace\AlibabaSyncController::class, 'testConnection'])->name('alibaba.test');
        Route::post('/alibaba/save-access-token', [\App\Http\Controllers\MarketPlace\AlibabaSyncController::class, 'saveAccessToken'])->name('alibaba.save.token');
        Route::post('/alibaba/revoke-access-token', [\App\Http\Controllers\MarketPlace\AlibabaSyncController::class, 'revokeAccessToken'])->name('alibaba.revoke');
        Route::post('/alibaba/exchange-auth-code', [\App\Http\Controllers\MarketPlace\AlibabaSyncController::class, 'exchangeAuthCode'])->name('alibaba.exchange');
        Route::post('/alibaba/refresh-products', [\App\Http\Controllers\MarketPlace\AlibabaSyncController::class, 'refreshProducts'])->name('alibaba.refresh');
        Route::get('/alibaba/refresh-products/status', [\App\Http\Controllers\MarketPlace\AlibabaSyncController::class, 'refreshProductsStatus'])->name('alibaba.refresh.status');
        Route::post('/alibaba/fetch-orders', [\App\Http\Controllers\MarketPlace\AlibabaSyncController::class, 'fetchOrders'])->name('alibaba.fetch.orders');
        Route::post('/alibaba/sync-inventory', [\App\Http\Controllers\MarketPlace\AlibabaSyncController::class, 'syncInventoryNow'])->name('alibaba.sync.inventory');
        Route::post('/alibaba/sync-tracking', [\App\Http\Controllers\MarketPlace\AlibabaSyncController::class, 'syncTrackingNow'])->name('alibaba.sync.tracking');
        Route::post('/alibaba/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\AlibabaSyncController::class, 'syncMismatchInventoryNow'])->name('alibaba.sync.mismatch.inventory');
        Route::get('/reverb/connect', [\App\Http\Controllers\MarketPlace\ReverbSyncController::class, 'connect'])->name('reverb.connect');
        Route::post('/reverb/test-connection', [\App\Http\Controllers\MarketPlace\ReverbSyncController::class, 'testConnection'])->name('reverb.test');
        Route::post('/reverb/refresh-products', [\App\Http\Controllers\MarketPlace\ReverbSyncController::class, 'refreshProducts'])->name('reverb.refresh');
        Route::get('/reverb/refresh-products/status', [\App\Http\Controllers\MarketPlace\ReverbSyncController::class, 'refreshProductsStatus'])->name('reverb.refresh.status');
        Route::post('/reverb/fetch-orders', [\App\Http\Controllers\MarketPlace\ReverbSyncController::class, 'fetchOrders'])->name('reverb.fetch.orders');
        Route::post('/reverb/sync-inventory', [\App\Http\Controllers\MarketPlace\ReverbSyncController::class, 'syncInventoryNow'])->name('reverb.sync.inventory');
        Route::post('/reverb/sync-tracking', [\App\Http\Controllers\MarketPlace\ReverbSyncController::class, 'syncTrackingNow'])->name('reverb.sync.tracking');
        Route::post('/reverb/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\ReverbSyncController::class, 'syncMismatchInventoryNow'])->name('reverb.sync.mismatch.inventory');
        Route::get('/newegg/connect', [\App\Http\Controllers\MarketPlace\NeweggSyncController::class, 'connect'])->name('newegg.connect');
        Route::post('/newegg/test-connection', [\App\Http\Controllers\MarketPlace\NeweggSyncController::class, 'testConnection'])->name('newegg.test');
        Route::post('/newegg/refresh-products', [\App\Http\Controllers\MarketPlace\NeweggSyncController::class, 'refreshProducts'])->name('newegg.refresh');
        Route::get('/newegg/refresh-products/status', [\App\Http\Controllers\MarketPlace\NeweggSyncController::class, 'refreshProductsStatus'])->name('newegg.refresh.status');
        Route::post('/newegg/fetch-orders', [\App\Http\Controllers\MarketPlace\NeweggSyncController::class, 'fetchOrders'])->name('newegg.fetch.orders');
        Route::post('/newegg/sync-inventory', [\App\Http\Controllers\MarketPlace\NeweggSyncController::class, 'syncInventoryNow'])->name('newegg.sync.inventory');
        Route::post('/newegg/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\NeweggSyncController::class, 'syncMismatchInventoryNow'])->name('newegg.sync.mismatch.inventory');
        Route::post('/newegg/sync-tracking', [\App\Http\Controllers\MarketPlace\NeweggSyncController::class, 'syncTrackingNow'])->name('newegg.sync.tracking');
        Route::get('/shein/connect', [\App\Http\Controllers\MarketPlace\SheinSyncController::class, 'connect'])->name('shein.connect');
        Route::post('/shein/test-connection', [\App\Http\Controllers\MarketPlace\SheinSyncController::class, 'testConnection'])->name('shein.test');
        Route::post('/shein/refresh-products', [\App\Http\Controllers\MarketPlace\SheinSyncController::class, 'refreshProducts'])->name('shein.refresh');
        Route::get('/shein/refresh-products/status', [\App\Http\Controllers\MarketPlace\SheinSyncController::class, 'refreshProductsStatus'])->name('shein.refresh.status');
        Route::post('/shein/fetch-orders', [\App\Http\Controllers\MarketPlace\SheinSyncController::class, 'fetchOrders'])->name('shein.fetch.orders');
        Route::post('/shein/sync-inventory', [\App\Http\Controllers\MarketPlace\SheinSyncController::class, 'syncInventoryNow'])->name('shein.sync.inventory');
        Route::post('/shein/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\SheinSyncController::class, 'syncMismatchInventoryNow'])->name('shein.sync.mismatch.inventory');
        Route::post('/shein/sync-tracking', [\App\Http\Controllers\MarketPlace\SheinSyncController::class, 'syncTrackingNow'])->name('shein.sync.tracking');
        Route::get('/amazon/connect', [\App\Http\Controllers\MarketPlace\AmazonSyncController::class, 'connect'])->name('amazon.connect');
        Route::post('/amazon/test-connection', [\App\Http\Controllers\MarketPlace\AmazonSyncController::class, 'testConnection'])->name('amazon.test');
        Route::post('/amazon/fetch-orders', [\App\Http\Controllers\MarketPlace\AmazonSyncController::class, 'fetchOrders'])->name('amazon.fetch.orders');
        Route::post('/amazon/refresh-products', [\App\Http\Controllers\MarketPlace\AmazonSyncController::class, 'refreshProducts'])->name('amazon.refresh');
        Route::get('/amazon/refresh-products/status', [\App\Http\Controllers\MarketPlace\AmazonSyncController::class, 'refreshProductsStatus'])->name('amazon.refresh.status');
        Route::post('/amazon/sync-inventory', [\App\Http\Controllers\MarketPlace\AmazonSyncController::class, 'syncInventoryNow'])->name('amazon.sync.inventory');
        Route::post('/amazon/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\AmazonSyncController::class, 'syncMismatchInventoryNow'])->name('amazon.sync.mismatch.inventory');
        Route::post('/amazon/sync-tracking', [\App\Http\Controllers\MarketPlace\AmazonSyncController::class, 'syncTrackingNow'])->name('amazon.sync.tracking');
        Route::get('/topdawg/connect', [\App\Http\Controllers\MarketPlace\TopDawgSyncController::class, 'connect'])->name('topdawg.connect');
        Route::post('/topdawg/test-connection', [\App\Http\Controllers\MarketPlace\TopDawgSyncController::class, 'testConnection'])->name('topdawg.test');
        Route::post('/topdawg/refresh-products', [\App\Http\Controllers\MarketPlace\TopDawgSyncController::class, 'refreshProducts'])->name('topdawg.refresh');
        Route::get('/topdawg/refresh-products/status', [\App\Http\Controllers\MarketPlace\TopDawgSyncController::class, 'refreshProductsStatus'])->name('topdawg.refresh.status');
        Route::post('/topdawg/fetch-orders', [\App\Http\Controllers\MarketPlace\TopDawgSyncController::class, 'fetchOrders'])->name('topdawg.fetch.orders');
        Route::post('/topdawg/sync-inventory', [\App\Http\Controllers\MarketPlace\TopDawgSyncController::class, 'syncInventoryNow'])->name('topdawg.sync.inventory');
        Route::post('/topdawg/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\TopDawgSyncController::class, 'syncMismatchInventoryNow'])->name('topdawg.sync.mismatch.inventory');
        Route::post('/topdawg/sync-tracking', [\App\Http\Controllers\MarketPlace\TopDawgSyncController::class, 'syncTrackingNow'])->name('topdawg.sync.tracking');
        Route::get('/temu/connect', [\App\Http\Controllers\MarketPlace\TemuSyncController::class, 'connect'])->name('temu.connect');
        Route::post('/temu/test-connection', [\App\Http\Controllers\MarketPlace\TemuSyncController::class, 'testConnection'])->name('temu.test');
        Route::post('/temu/refresh-products', [\App\Http\Controllers\MarketPlace\TemuSyncController::class, 'refreshProducts'])->name('temu.refresh');
        Route::get('/temu/refresh-products/status', [\App\Http\Controllers\MarketPlace\TemuSyncController::class, 'refreshProductsStatus'])->name('temu.refresh.status');
        Route::post('/temu/fetch-orders', [\App\Http\Controllers\MarketPlace\TemuSyncController::class, 'fetchOrders'])->name('temu.fetch.orders');
        Route::post('/temu/sync-inventory', [\App\Http\Controllers\MarketPlace\TemuSyncController::class, 'syncInventoryNow'])->name('temu.sync.inventory');
        Route::post('/temu/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\TemuSyncController::class, 'syncMismatchInventoryNow'])->name('temu.sync.mismatch.inventory');
        Route::post('/temu/sync-tracking', [\App\Http\Controllers\MarketPlace\TemuSyncController::class, 'syncTrackingNow'])->name('temu.sync.tracking');
        Route::get('/temu2/connect', [\App\Http\Controllers\MarketPlace\Temu2SyncController::class, 'connect'])->name('temu2.connect');
        Route::post('/temu2/test-connection', [\App\Http\Controllers\MarketPlace\Temu2SyncController::class, 'testConnection'])->name('temu2.test');
        Route::post('/temu2/save-access-token', [\App\Http\Controllers\MarketPlace\Temu2SyncController::class, 'saveAccessToken'])->name('temu2.save.token');
        Route::post('/temu2/test-price', [\App\Http\Controllers\MarketPlace\Temu2SyncController::class, 'testPriceAccess'])->name('temu2.test.price');
        Route::post('/temu2/refresh-products', [\App\Http\Controllers\MarketPlace\Temu2SyncController::class, 'refreshProducts'])->name('temu2.refresh');
        Route::get('/temu2/refresh-products/status', [\App\Http\Controllers\MarketPlace\Temu2SyncController::class, 'refreshProductsStatus'])->name('temu2.refresh.status');
        Route::post('/temu2/fetch-orders', [\App\Http\Controllers\MarketPlace\Temu2SyncController::class, 'fetchOrders'])->name('temu2.fetch.orders');
        Route::post('/temu2/sync-inventory', [\App\Http\Controllers\MarketPlace\Temu2SyncController::class, 'syncInventoryNow'])->name('temu2.sync.inventory');
        Route::post('/temu2/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\Temu2SyncController::class, 'syncMismatchInventoryNow'])->name('temu2.sync.mismatch.inventory');
        Route::post('/temu2/sync-tracking', [\App\Http\Controllers\MarketPlace\Temu2SyncController::class, 'syncTrackingNow'])->name('temu2.sync.tracking');
        Route::get('/temu3/connect', [\App\Http\Controllers\MarketPlace\Temu3SyncController::class, 'connect'])->name('temu3.connect');
        Route::post('/temu3/test-connection', [\App\Http\Controllers\MarketPlace\Temu3SyncController::class, 'testConnection'])->name('temu3.test');
        Route::post('/temu3/save-access-token', [\App\Http\Controllers\MarketPlace\Temu3SyncController::class, 'saveAccessToken'])->name('temu3.save.token');
        Route::post('/temu3/test-price', [\App\Http\Controllers\MarketPlace\Temu3SyncController::class, 'testPriceAccess'])->name('temu3.test.price');
        Route::post('/temu3/refresh-products', [\App\Http\Controllers\MarketPlace\Temu3SyncController::class, 'refreshProducts'])->name('temu3.refresh');
        Route::get('/temu3/refresh-products/status', [\App\Http\Controllers\MarketPlace\Temu3SyncController::class, 'refreshProductsStatus'])->name('temu3.refresh.status');
        Route::post('/temu3/fetch-orders', [\App\Http\Controllers\MarketPlace\Temu3SyncController::class, 'fetchOrders'])->name('temu3.fetch.orders');
        Route::post('/temu3/sync-inventory', [\App\Http\Controllers\MarketPlace\Temu3SyncController::class, 'syncInventoryNow'])->name('temu3.sync.inventory');
        Route::post('/temu3/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\Temu3SyncController::class, 'syncMismatchInventoryNow'])->name('temu3.sync.mismatch.inventory');
        Route::post('/temu3/sync-tracking', [\App\Http\Controllers\MarketPlace\Temu3SyncController::class, 'syncTrackingNow'])->name('temu3.sync.tracking');
        Route::get('/purchasingpower/connect', [\App\Http\Controllers\MarketPlace\PurchasingPowerSyncController::class, 'connect'])->name('purchasingpower.connect');
        Route::post('/purchasingpower/test-connection', [\App\Http\Controllers\MarketPlace\PurchasingPowerSyncController::class, 'testConnection'])->name('purchasingpower.test');
        Route::post('/purchasingpower/refresh-products', [\App\Http\Controllers\MarketPlace\PurchasingPowerSyncController::class, 'refreshProducts'])->name('purchasingpower.refresh');
        Route::get('/purchasingpower/refresh-products/status', [\App\Http\Controllers\MarketPlace\PurchasingPowerSyncController::class, 'refreshProductsStatus'])->name('purchasingpower.refresh.status');
        Route::post('/purchasingpower/fetch-orders', [\App\Http\Controllers\MarketPlace\PurchasingPowerSyncController::class, 'fetchOrders'])->name('purchasingpower.fetch.orders');
        Route::post('/purchasingpower/sync-inventory', [\App\Http\Controllers\MarketPlace\PurchasingPowerSyncController::class, 'syncInventoryNow'])->name('purchasingpower.sync.inventory');
        Route::post('/purchasingpower/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\PurchasingPowerSyncController::class, 'syncMismatchInventoryNow'])->name('purchasingpower.sync.mismatch.inventory');
        Route::post('/purchasingpower/sync-tracking', [\App\Http\Controllers\MarketPlace\PurchasingPowerSyncController::class, 'syncTrackingNow'])->name('purchasingpower.sync.tracking');
        Route::get('/wayfair/connect', [\App\Http\Controllers\MarketPlace\WayfairSyncController::class, 'connect'])->name('wayfair.connect');
        Route::post('/wayfair/test-connection', [\App\Http\Controllers\MarketPlace\WayfairSyncController::class, 'testConnection'])->name('wayfair.test');
        Route::post('/wayfair/refresh-products', [\App\Http\Controllers\MarketPlace\WayfairSyncController::class, 'refreshProducts'])->name('wayfair.refresh');
        Route::get('/wayfair/refresh-products/status', [\App\Http\Controllers\MarketPlace\WayfairSyncController::class, 'refreshProductsStatus'])->name('wayfair.refresh.status');
        Route::post('/wayfair/fetch-orders', [\App\Http\Controllers\MarketPlace\WayfairSyncController::class, 'fetchOrders'])->name('wayfair.fetch.orders');
        Route::post('/wayfair/sync-inventory', [\App\Http\Controllers\MarketPlace\WayfairSyncController::class, 'syncInventoryNow'])->name('wayfair.sync.inventory');
        Route::post('/wayfair/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\WayfairSyncController::class, 'syncMismatchInventoryNow'])->name('wayfair.sync.mismatch.inventory');
        Route::post('/wayfair/sync-tracking', [\App\Http\Controllers\MarketPlace\WayfairSyncController::class, 'syncTrackingNow'])->name('wayfair.sync.tracking');
        Route::get('/bestbuy/connect', [\App\Http\Controllers\MarketPlace\BestBuySyncController::class, 'connect'])->name('bestbuy.connect');
        Route::post('/bestbuy/test-connection', [\App\Http\Controllers\MarketPlace\BestBuySyncController::class, 'testConnection'])->name('bestbuy.test');
        Route::post('/bestbuy/refresh-products', [\App\Http\Controllers\MarketPlace\BestBuySyncController::class, 'refreshProducts'])->name('bestbuy.refresh');
        Route::get('/bestbuy/refresh-products/status', [\App\Http\Controllers\MarketPlace\BestBuySyncController::class, 'refreshProductsStatus'])->name('bestbuy.refresh.status');
        Route::post('/bestbuy/fetch-orders', [\App\Http\Controllers\MarketPlace\BestBuySyncController::class, 'fetchOrders'])->name('bestbuy.fetch.orders');
        Route::post('/bestbuy/sync-inventory', [\App\Http\Controllers\MarketPlace\BestBuySyncController::class, 'syncInventoryNow'])->name('bestbuy.sync.inventory');
        Route::post('/bestbuy/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\BestBuySyncController::class, 'syncMismatchInventoryNow'])->name('bestbuy.sync.mismatch.inventory');
        Route::post('/bestbuy/sync-tracking', [\App\Http\Controllers\MarketPlace\BestBuySyncController::class, 'syncTrackingNow'])->name('bestbuy.sync.tracking');
        Route::get('/macy/connect', [\App\Http\Controllers\MarketPlace\MacySyncController::class, 'connect'])->name('macy.connect');
        Route::post('/macy/test-connection', [\App\Http\Controllers\MarketPlace\MacySyncController::class, 'testConnection'])->name('macy.test');
        Route::post('/macy/refresh-products', [\App\Http\Controllers\MarketPlace\MacySyncController::class, 'refreshProducts'])->name('macy.refresh');
        Route::get('/macy/refresh-products/status', [\App\Http\Controllers\MarketPlace\MacySyncController::class, 'refreshProductsStatus'])->name('macy.refresh.status');
        Route::post('/macy/fetch-orders', [\App\Http\Controllers\MarketPlace\MacySyncController::class, 'fetchOrders'])->name('macy.fetch.orders');
        Route::post('/macy/sync-inventory', [\App\Http\Controllers\MarketPlace\MacySyncController::class, 'syncInventoryNow'])->name('macy.sync.inventory');
        Route::post('/macy/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\MacySyncController::class, 'syncMismatchInventoryNow'])->name('macy.sync.mismatch.inventory');
        Route::post('/macy/sync-tracking', [\App\Http\Controllers\MarketPlace\MacySyncController::class, 'syncTrackingNow'])->name('macy.sync.tracking');
        Route::get('/doba/connect', [\App\Http\Controllers\MarketPlace\DobaSyncController::class, 'connect'])->name('doba.connect');
        Route::post('/doba/test-connection', [\App\Http\Controllers\MarketPlace\DobaSyncController::class, 'testConnection'])->name('doba.test');
        Route::post('/doba/refresh-products', [\App\Http\Controllers\MarketPlace\DobaSyncController::class, 'refreshProducts'])->name('doba.refresh');
        Route::get('/doba/refresh-products/status', [\App\Http\Controllers\MarketPlace\DobaSyncController::class, 'refreshProductsStatus'])->name('doba.refresh.status');
        Route::post('/doba/fetch-orders', [\App\Http\Controllers\MarketPlace\DobaSyncController::class, 'fetchOrders'])->name('doba.fetch.orders');
        Route::post('/doba/sync-inventory', [\App\Http\Controllers\MarketPlace\DobaSyncController::class, 'syncInventoryNow'])->name('doba.sync.inventory');
        Route::post('/doba/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\DobaSyncController::class, 'syncMismatchInventoryNow'])->name('doba.sync.mismatch.inventory');
        Route::post('/doba/sync-tracking', [\App\Http\Controllers\MarketPlace\DobaSyncController::class, 'syncTrackingNow'])->name('doba.sync.tracking');
        Route::get('/ebay1/connect', [\App\Http\Controllers\MarketPlace\Ebay1SyncController::class, 'connect'])->name('ebay1.connect');
        Route::post('/ebay1/test-connection', [\App\Http\Controllers\MarketPlace\Ebay1SyncController::class, 'testConnection'])->name('ebay1.test');
        Route::post('/ebay1/refresh-products', [\App\Http\Controllers\MarketPlace\Ebay1SyncController::class, 'refreshProducts'])->name('ebay1.refresh');
        Route::get('/ebay1/refresh-products/status', [\App\Http\Controllers\MarketPlace\Ebay1SyncController::class, 'refreshProductsStatus'])->name('ebay1.refresh.status');
        Route::post('/ebay1/fetch-orders', [\App\Http\Controllers\MarketPlace\Ebay1SyncController::class, 'fetchOrders'])->name('ebay1.fetch.orders');
        Route::post('/ebay1/sync-inventory', [\App\Http\Controllers\MarketPlace\Ebay1SyncController::class, 'syncInventoryNow'])->name('ebay1.sync.inventory');
        Route::post('/ebay1/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\Ebay1SyncController::class, 'syncMismatchInventoryNow'])->name('ebay1.sync.mismatch.inventory');
        Route::post('/ebay1/sync-tracking', [\App\Http\Controllers\MarketPlace\Ebay1SyncController::class, 'syncTrackingNow'])->name('ebay1.sync.tracking');
        Route::get('/ebay2/connect', [\App\Http\Controllers\MarketPlace\Ebay2SyncController::class, 'connect'])->name('ebay2.connect');
        Route::post('/ebay2/test-connection', [\App\Http\Controllers\MarketPlace\Ebay2SyncController::class, 'testConnection'])->name('ebay2.test');
        Route::post('/ebay2/refresh-products', [\App\Http\Controllers\MarketPlace\Ebay2SyncController::class, 'refreshProducts'])->name('ebay2.refresh');
        Route::get('/ebay2/refresh-products/status', [\App\Http\Controllers\MarketPlace\Ebay2SyncController::class, 'refreshProductsStatus'])->name('ebay2.refresh.status');
        Route::post('/ebay2/fetch-orders', [\App\Http\Controllers\MarketPlace\Ebay2SyncController::class, 'fetchOrders'])->name('ebay2.fetch.orders');
        Route::post('/ebay2/sync-inventory', [\App\Http\Controllers\MarketPlace\Ebay2SyncController::class, 'syncInventoryNow'])->name('ebay2.sync.inventory');
        Route::get('/ebay2/sync-inventory/status', [\App\Http\Controllers\MarketPlace\Ebay2SyncController::class, 'syncInventoryStatus'])->name('ebay2.sync.inventory.status');
        Route::post('/ebay2/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\Ebay2SyncController::class, 'syncMismatchInventoryNow'])->name('ebay2.sync.mismatch.inventory');
        Route::post('/ebay2/sync-tracking', [\App\Http\Controllers\MarketPlace\Ebay2SyncController::class, 'syncTrackingNow'])->name('ebay2.sync.tracking');
        Route::get('/ebay3/connect', [\App\Http\Controllers\MarketPlace\Ebay3SyncController::class, 'connect'])->name('ebay3.connect');
        Route::post('/ebay3/test-connection', [\App\Http\Controllers\MarketPlace\Ebay3SyncController::class, 'testConnection'])->name('ebay3.test');
        Route::post('/ebay3/refresh-products', [\App\Http\Controllers\MarketPlace\Ebay3SyncController::class, 'refreshProducts'])->name('ebay3.refresh');
        Route::get('/ebay3/refresh-products/status', [\App\Http\Controllers\MarketPlace\Ebay3SyncController::class, 'refreshProductsStatus'])->name('ebay3.refresh.status');
        Route::post('/ebay3/fetch-orders', [\App\Http\Controllers\MarketPlace\Ebay3SyncController::class, 'fetchOrders'])->name('ebay3.fetch.orders');
        Route::post('/ebay3/sync-inventory', [\App\Http\Controllers\MarketPlace\Ebay3SyncController::class, 'syncInventoryNow'])->name('ebay3.sync.inventory');
        Route::post('/ebay3/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\Ebay3SyncController::class, 'syncMismatchInventoryNow'])->name('ebay3.sync.mismatch.inventory');
        Route::post('/ebay3/sync-tracking', [\App\Http\Controllers\MarketPlace\Ebay3SyncController::class, 'syncTrackingNow'])->name('ebay3.sync.tracking');
        Route::get('/faire/connect', [\App\Http\Controllers\MarketPlace\FaireSyncController::class, 'connect'])->name('faire.connect');
        Route::post('/faire/test-connection', [\App\Http\Controllers\MarketPlace\FaireSyncController::class, 'testConnection'])->name('faire.test');
        Route::post('/faire/save-access-token', [\App\Http\Controllers\MarketPlace\FaireSyncController::class, 'saveAccessToken'])->name('faire.save.token');
        Route::post('/faire/revoke-access-token', [\App\Http\Controllers\MarketPlace\FaireSyncController::class, 'revokeAccessToken'])->name('faire.revoke');
        Route::post('/faire/exchange-auth-code', [\App\Http\Controllers\MarketPlace\FaireSyncController::class, 'exchangeAuthCode'])->name('faire.exchange');
        Route::post('/faire/refresh-products', [\App\Http\Controllers\MarketPlace\FaireSyncController::class, 'refreshProducts'])->name('faire.refresh');
        Route::get('/faire/refresh-products/status', [\App\Http\Controllers\MarketPlace\FaireSyncController::class, 'refreshProductsStatus'])->name('faire.refresh.status');
        Route::post('/faire/fetch-orders', [\App\Http\Controllers\MarketPlace\FaireSyncController::class, 'fetchOrders'])->name('faire.fetch.orders');
        Route::post('/faire/sync-inventory', [\App\Http\Controllers\MarketPlace\FaireSyncController::class, 'syncInventoryNow'])->name('faire.sync.inventory');
        Route::post('/faire/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\FaireSyncController::class, 'syncMismatchInventoryNow'])->name('faire.sync.mismatch.inventory');
        Route::post('/faire/sync-tracking', [\App\Http\Controllers\MarketPlace\FaireSyncController::class, 'syncTrackingNow'])->name('faire.sync.tracking');
        Route::get('/tiktok/connect', [\App\Http\Controllers\MarketPlace\TikTokSyncController::class, 'connect'])->name('tiktok.connect');
        Route::post('/tiktok/test-connection', [\App\Http\Controllers\MarketPlace\TikTokSyncController::class, 'testConnection'])->name('tiktok.test');
        Route::post('/tiktok/refresh-products', [\App\Http\Controllers\MarketPlace\TikTokSyncController::class, 'refreshProducts'])->name('tiktok.refresh');
        Route::get('/tiktok/refresh-products/status', [\App\Http\Controllers\MarketPlace\TikTokSyncController::class, 'refreshProductsStatus'])->name('tiktok.refresh.status');
        Route::post('/tiktok/fetch-orders', [\App\Http\Controllers\MarketPlace\TikTokSyncController::class, 'fetchOrders'])->name('tiktok.fetch.orders');
        Route::post('/tiktok/sync-inventory', [\App\Http\Controllers\MarketPlace\TikTokSyncController::class, 'syncInventoryNow'])->name('tiktok.sync.inventory');
        Route::post('/tiktok/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\TikTokSyncController::class, 'syncMismatchInventoryNow'])->name('tiktok.sync.mismatch.inventory');
        Route::post('/tiktok/sync-tracking', [\App\Http\Controllers\MarketPlace\TikTokSyncController::class, 'syncTrackingNow'])->name('tiktok.sync.tracking');
        Route::post('/tiktok/push-order/{id}', [\App\Http\Controllers\MarketPlace\TikTokSyncController::class, 'pushOrderToShopify'])->name('tiktok.push.order');
        Route::get('/tiktok2/connect', [\App\Http\Controllers\MarketPlace\TikTok2SyncController::class, 'connect'])->name('tiktok2.connect');
        Route::post('/tiktok2/test-connection', [\App\Http\Controllers\MarketPlace\TikTok2SyncController::class, 'testConnection'])->name('tiktok2.test');
        Route::post('/tiktok2/refresh-products', [\App\Http\Controllers\MarketPlace\TikTok2SyncController::class, 'refreshProducts'])->name('tiktok2.refresh');
        Route::get('/tiktok2/refresh-products/status', [\App\Http\Controllers\MarketPlace\TikTok2SyncController::class, 'refreshProductsStatus'])->name('tiktok2.refresh.status');
        Route::post('/tiktok2/fetch-orders', [\App\Http\Controllers\MarketPlace\TikTok2SyncController::class, 'fetchOrders'])->name('tiktok2.fetch.orders');
        Route::post('/tiktok2/sync-inventory', [\App\Http\Controllers\MarketPlace\TikTok2SyncController::class, 'syncInventoryNow'])->name('tiktok2.sync.inventory');
        Route::post('/tiktok2/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\TikTok2SyncController::class, 'syncMismatchInventoryNow'])->name('tiktok2.sync.mismatch.inventory');
        Route::post('/tiktok2/sync-tracking', [\App\Http\Controllers\MarketPlace\TikTok2SyncController::class, 'syncTrackingNow'])->name('tiktok2.sync.tracking');
        Route::post('/tiktok2/push-order/{id}', [\App\Http\Controllers\MarketPlace\TikTok2SyncController::class, 'pushOrderToShopify'])->name('tiktok2.push.order');
        Route::get('/pls/connect', [\App\Http\Controllers\MarketPlace\PlsSyncController::class, 'connect'])->name('pls.connect');
        Route::post('/pls/test-connection', [\App\Http\Controllers\MarketPlace\PlsSyncController::class, 'testConnection'])->name('pls.test');
        Route::post('/pls/refresh-token', [\App\Http\Controllers\MarketPlace\PlsSyncController::class, 'refreshToken'])->name('pls.refresh');
        Route::post('/pls/refresh-products', [\App\Http\Controllers\MarketPlace\PlsSyncController::class, 'refreshProducts'])->name('pls.refresh.products');
        Route::get('/pls/refresh-products/status', [\App\Http\Controllers\MarketPlace\PlsSyncController::class, 'refreshProductsStatus'])->name('pls.refresh.status');
        Route::post('/pls/refresh-pricing', [\App\Http\Controllers\MarketPlace\PlsSyncController::class, 'refreshPricing'])->name('pls.refresh.pricing');
        Route::post('/pls/fetch-orders', [\App\Http\Controllers\MarketPlace\PlsSyncController::class, 'fetchOrders'])->name('pls.fetch.orders');
        Route::post('/pls/sync-inventory', [\App\Http\Controllers\MarketPlace\PlsSyncController::class, 'syncInventoryNow'])->name('pls.sync.inventory');
        Route::post('/pls/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\PlsSyncController::class, 'syncMismatchInventoryNow'])->name('pls.sync.mismatch.inventory');
        Route::post('/pls/sync-tracking', [\App\Http\Controllers\MarketPlace\PlsSyncController::class, 'syncTrackingNow'])->name('pls.sync.tracking');
        Route::get('/b5cb2b/connect', [\App\Http\Controllers\MarketPlace\B5cB2bSyncController::class, 'connect'])->name('b5cb2b.connect');
        Route::post('/b5cb2b/test-connection', [\App\Http\Controllers\MarketPlace\B5cB2bSyncController::class, 'testConnection'])->name('b5cb2b.test');
        Route::post('/b5cb2b/refresh-products', [\App\Http\Controllers\MarketPlace\B5cB2bSyncController::class, 'refreshProducts'])->name('b5cb2b.refresh');
        Route::get('/b5cb2b/refresh-products/status', [\App\Http\Controllers\MarketPlace\B5cB2bSyncController::class, 'refreshProductsStatus'])->name('b5cb2b.refresh.status');
        Route::post('/b5cb2b/fetch-orders', [\App\Http\Controllers\MarketPlace\B5cB2bSyncController::class, 'fetchOrders'])->name('b5cb2b.fetch.orders');
        Route::post('/b5cb2b/push-shopify', [\App\Http\Controllers\MarketPlace\B5cB2bSyncController::class, 'pushUnlinkedToShopify'])->name('b5cb2b.push.shopify');
        Route::post('/b5cb2b/retag-shopify', [\App\Http\Controllers\MarketPlace\B5cB2bSyncController::class, 'renameShopifyTag'])->name('b5cb2b.retag.shopify');
        Route::post('/b5cb2b/sync-inventory', [\App\Http\Controllers\MarketPlace\B5cB2bSyncController::class, 'syncInventoryNow'])->name('b5cb2b.sync.inventory');
        Route::post('/b5cb2b/sync-mismatch-inventory', [\App\Http\Controllers\MarketPlace\B5cB2bSyncController::class, 'syncMismatchInventoryNow'])->name('b5cb2b.sync.mismatch.inventory');
        Route::post('/b5cb2b/sync-tracking', [\App\Http\Controllers\MarketPlace\B5cB2bSyncController::class, 'syncTrackingNow'])->name('b5cb2b.sync.tracking');
        Route::get('/b5cb2b', [\App\Http\Controllers\MarketplaceManager\MarketplaceManagerController::class, 'show'])
            ->defaults('marketplace', 'b5cb2b');
        Route::get('/{marketplace}', [\App\Http\Controllers\MarketplaceManager\MarketplaceManagerController::class, 'show'])
            ->name('show')
            ->where('marketplace', \App\Services\MarketplaceManager\MarketplaceManagerRegistry::routePattern());
    });

    // Faire OAuth redirect (must match FAIRE_REDIRECT_URL)
    Route::get('/faire/callback', [\App\Http\Controllers\MarketPlace\FaireSyncController::class, 'oauthCallback'])->name('faire.oauth.callback');

    // Marketplace Sync: dynamic routes per marketplace (reverb, amazon, ebay, walmart, aliexpress, alibaba, newegg, shein, ebay2, ebay3, faire)
    Route::prefix('marketplace/{marketplace}')->where(['marketplace' => \App\Services\MarketplaceManager\MarketplaceManagerRegistry::routePattern().'|ebay|walmart'])->group(function () {
        Route::get('/products', [\App\Http\Controllers\MarketplaceController::class, 'products'])->name('marketplace.products');
        Route::get('/products/shopify-search', [\App\Http\Controllers\MarketplaceController::class, 'searchShopifySkus'])->name('marketplace.products.shopify.search');
        Route::get('/products/{shopifySku}', [\App\Http\Controllers\MarketplaceController::class, 'showProduct'])->name('marketplace.products.show')->whereNumber('shopifySku');
        Route::post('/products/{shopifySku}/pull', [\App\Http\Controllers\MarketplaceController::class, 'pullProduct'])->name('marketplace.products.pull')->whereNumber('shopifySku');
        Route::post('/products/{shopifySku}/link', [\App\Http\Controllers\MarketplaceController::class, 'linkProduct'])->name('marketplace.products.link')->whereNumber('shopifySku');
        Route::post('/products/{shopifySku}/sync-inventory', [\App\Http\Controllers\MarketplaceController::class, 'syncProductInventory'])->name('marketplace.products.sync.inventory')->whereNumber('shopifySku');
        Route::get('/products/{shopifySku}/listing-editor', [\App\Http\Controllers\MarketPlace\ReverbSyncController::class, 'listingEditor'])
            ->name('marketplace.reverb.listing.editor')
            ->whereNumber('shopifySku')
            ->where('marketplace', 'reverb');
        Route::post('/products/{shopifySku}/listing-editor/pull', [\App\Http\Controllers\MarketPlace\ReverbSyncController::class, 'listingEditorPull'])
            ->name('marketplace.reverb.listing.editor.pull')
            ->whereNumber('shopifySku')
            ->where('marketplace', 'reverb');
        Route::post('/products/{shopifySku}/listing-editor/push', [\App\Http\Controllers\MarketPlace\ReverbSyncController::class, 'listingEditorPush'])
            ->name('marketplace.reverb.listing.editor.push')
            ->whereNumber('shopifySku')
            ->where('marketplace', 'reverb');
        Route::get('/products/{shopifySku}/listing-editor/product-master', [\App\Http\Controllers\MarketPlace\ReverbSyncController::class, 'listingEditorProductMaster'])
            ->name('marketplace.reverb.listing.editor.product-master')
            ->whereNumber('shopifySku')
            ->where('marketplace', 'reverb');
        Route::post('/products/{shopifySku}/listing-editor/autopopulate-missing', [\App\Http\Controllers\MarketPlace\ReverbSyncController::class, 'listingEditorAutopopulateMissing'])
            ->name('marketplace.reverb.listing.editor.autopopulate')
            ->whereNumber('shopifySku')
            ->where('marketplace', 'reverb');
        Route::get('/orders', [\App\Http\Controllers\MarketplaceController::class, 'orders'])->name('marketplace.orders');
        Route::get('/orders/{order}', [\App\Http\Controllers\MarketplaceController::class, 'showOrder'])->name('marketplace.orders.show')->whereNumber('order');
        Route::post('/orders/{order}/pull', [\App\Http\Controllers\MarketplaceController::class, 'pullOrder'])->name('marketplace.orders.pull')->whereNumber('order');
        Route::post('/orders/{order}/accept', [\App\Http\Controllers\MarketplaceController::class, 'acceptOrder'])->name('marketplace.orders.accept')->whereNumber('order');
        Route::post('/orders/{order}/push-tracking', [\App\Http\Controllers\MarketplaceController::class, 'pushTracking'])->name('marketplace.orders.push-tracking')->whereNumber('order');
        Route::post('/orders/fetch-tracking-now', [\App\Http\Controllers\MarketplaceController::class, 'fetchTrackingNow'])->name('marketplace.orders.fetch-tracking-now');
        Route::get('/orders/fetch-tracking-now/status', [\App\Http\Controllers\MarketplaceController::class, 'fetchTrackingNowStatus'])->name('marketplace.orders.fetch-tracking-status');
        Route::post('/orders/{order}/fetch-tracking', [\App\Http\Controllers\MarketplaceController::class, 'fetchTracking'])->name('marketplace.orders.fetch-tracking')->whereNumber('order');
        Route::post('/orders/{order}/fetch-veeqo-tracking', [\App\Http\Controllers\MarketplaceController::class, 'fetchTracking'])->name('marketplace.orders.fetch-veeqo-tracking')->whereNumber('order');
        Route::get('/settings', [\App\Http\Controllers\MarketplaceController::class, 'settings'])->name('marketplace.settings');
        Route::post('/settings', [\App\Http\Controllers\MarketplaceController::class, 'saveSettings'])->name('marketplace.settings.save');
        Route::post('/orders/push', [\App\Http\Controllers\MarketplaceController::class, 'pushOrderToShopify'])->name('marketplace.orders.push');
        Route::post('/orders/bulk-push', [\App\Http\Controllers\MarketplaceController::class, 'bulkPushOrdersToShopify'])->name('marketplace.orders.bulk-push');
        Route::post('/orders/reverse-push', [\App\Http\Controllers\MarketplaceController::class, 'reversePushOrders'])->name('marketplace.orders.reverse-push');
        Route::post('/orders/delete-ready', [\App\Http\Controllers\MarketplaceController::class, 'deleteReadyOrder'])->name('marketplace.orders.delete-ready');
        Route::post('/orders/mark-imported', [\App\Http\Controllers\MarketplaceController::class, 'markOrderAlreadyImported'])->name('marketplace.orders.mark-imported');
        Route::get('/queue-status', [\App\Http\Controllers\MarketplaceController::class, 'queueStatus'])->name('marketplace.queue.status');
    });

    // TopDawg Sales Dashboard (topdawg_order_metrics, margin 0.95, no ship)
    Route::get('/topdawg/sales-dashboard', [\App\Http\Controllers\MarketPlace\TopDawgSyncController::class, 'salesDashboard'])->name('topdawg.sales.dashboard');
    Route::get('/topdawg/sales-data', [\App\Http\Controllers\MarketPlace\TopDawgSyncController::class, 'getSalesData'])->name('topdawg.sales.data');

    // TopDawg Pricing (Tabulator — price/stock from topdawg_products, map/miss like Reverb)
    Route::get('/topdawg-pricing', [\App\Http\Controllers\MarketPlace\TopDawgPricingController::class, 'pricingView'])->name('topdawg.pricing');
    Route::get('/topdawg-data-json', [\App\Http\Controllers\MarketPlace\TopDawgPricingController::class, 'dataJson'])->name('topdawg.data.json');
    Route::post('/topdawg-save-links', [\App\Http\Controllers\MarketPlace\TopDawgPricingController::class, 'saveLinks'])->name('topdawg.save.links');
    Route::post('/topdawg-save-sprice', [\App\Http\Controllers\MarketPlace\TopDawgPricingController::class, 'saveSprice'])->name('topdawg.save.sprice');

    // Route::get('/get-channel-sales-data', [ChannelMasterController::class, 'getChannelSalesData']);
    Route::get('/sales-trend-data', [ChannelMasterController::class, 'getSalesTrendData']);
    Route::get('/dashboard-metrics', [ChannelMasterController::class, 'getDashboardMetrics']);

    // Account Health Master
    // Route::get('/channel/account-health-test', [AccountHealthMasterController::class, 'test'])->name('account.health.master');
    Route::controller(AccountHealthMasterController::class)->group(function () {
        Route::get('/account-health-master/odr-rate', 'odrRateIndex')->name('odr.rate');
        Route::post('/odr-rate-save', 'saveOdrRate')->name('odr.rate.save');
        Route::get('/fetchOdrRates', 'fetchOdrRates');
        Route::post('/odr-rate/update', 'updateOdrRate');
        Route::post('/odr-health-link/update', 'updateOdrHealthLink')->name('odr-health.link.update');

        Route::get('/account-health-master/fullfillment-rate', 'fullfillmentRateIndex')->name('fullfillment.rate');
        Route::post('/fullfillment-rate-save', 'saveFullfillmentRate')->name('fullfillment.rate.save');
        Route::get('/fetchFullfillmentRates', 'fetchFullfillmentRates');
        Route::post('/fullfillment-rate/update', 'updateFullfillmentRate');
        Route::post('/fullfillment-health-link/update', 'updateFullfillmentHealthLink')->name('fullfillment-health.link.update');

        Route::get('/account-health-master/valid-tracking-rate', 'validTrackingRateIndex')->name('valid.tracking.rate');
        Route::post('/validtracking-rate-save', 'saveValidTrackingRate')->name('validtracking.rate.save');
        Route::get('/fetchValidTrackingRates', 'fetchValidTrackingRates');
        Route::post('/validtracking-rate/update', 'updateValidTrackingRate');
        Route::post('/validtracking-health-link/update', 'updateValidTrackingHealthLink')->name('validtracking-health.link.update');

        Route::get('/account-health-master/late-shipment', 'lateShipmentRateIndex')->name('late.shipment.rate');
        Route::post('/lateshipment-rate-save', 'saveLateShipmentRate')->name('lateshipment.rate.save');
        Route::get('/fetchLateShipmentRates', 'fetchLateShipmentRates');
        Route::post('/lateshipment-rate/update', 'updateLateShipmentRate');
        Route::post('/lateshipment-health-link/update', 'updateLateShipmentHealthLink')->name('lateshipment-health.link.update');

        Route::get('/account-health-master/on-time-delivery', 'onTimeDeliveryIndex')->name('on.time.delivery.rate');
        Route::post('/onTimeDelivery-rate-save', 'saveOnTimeDeliveryRate')->name('onTimeDelivery.rate.save');
        Route::get('/fetchOnTimeDeliveryRates', 'fetchOnTimeDeliveryRates');
        Route::post('/onTimeDelivery-rate/update', 'updateOnTimeDeliveryRate');
        Route::post('/onTimeDelivery-health-link/update', 'updateOnTimeDeliveryHealthLink')->name('onTimeDelivery-health.link.update');

        Route::get('/account-health-master/negative-seller', 'negativeSellerIndex')->name('negative.seller.rate');
        Route::post('/negativeSeller-rate-save', 'saveNegativeSellerRate')->name('negativeSeller.rate.save');
        Route::get('/fetchNegativeSellerRates', 'fetchNegativeSellerRates');
        Route::post('/negativeSeller-rate/update', 'updateNegativeSellerRate');
        Route::post('/negativeSeller-health-link/update', 'updateNegativeSellerHealthLink')->name('negativeSeller-health.link.update');

        Route::get('/account-health-master/a-z-claims', 'aTozClaimsIndex')->name('a_z.claims.rate');
        Route::post('/AtoZClaims-rate-save', 'saveAtoZClaimsRate')->name('AtoZClaims.rate.save');
        Route::get('/fetchAtoZClaimsRates', 'fetchAtoZClaimsRates');
        Route::post('/AtoZClaims-rate/update', 'updateAtoZClaimsRate');
        Route::post('/AtoZClaims-health-link/update', 'updateAtoZClaimsHealthLink')->name('AtoZClaims-health.link.update');

        Route::get('/account-health-master/voilation-compliance', 'voilationIndex')->name('voilation.rate');
        Route::post('/voilance-rate-save', 'saveVoilanceRate')->name('voilance.rate.save');
        Route::get('/fetchVoilanceRates', 'fetchVoilanceRates');
        Route::post('/voilance-rate/update', 'updateVoilanceRate');
        Route::post('/voilance-health-link/update', 'updateVoilanceHealthLink')->name('voilance-health.link.update');

        Route::get('/account-health-master/refund-return', 'refundIndex')->name('refund.rate');
        Route::post('/refund-rate-save', 'saveRefundRate')->name('refund.rate.save');
        Route::get('/fetchRefundRates', 'fetchRefundRates');
        Route::post('/refund-rate/update', 'updateRefundRate');
        Route::post('/refund-health-link/update', 'updateRefundHealthLink')->name('refund-health.link.update');

        Route::get('/account-health-master/tabulator', 'tabulatorMaster')->name('account.health.master.tabulator');
        Route::get('/account-health-master/tabulator-data', 'tabulatorChannelData')->name('account.health.master.tabulator.data');
        Route::get('/account-health-master/metric-fields', 'listAccountHealthMetricFields')->name('account.health.master.metric.fields');
        Route::post('/account-health-master/metric-fields', 'storeAccountHealthMetricField')->name('account.health.master.metric.fields.store');
        Route::patch('/account-health-master/metric-fields/{id}', 'updateAccountHealthMetricField')->name('account.health.master.metric.fields.update');
        Route::delete('/account-health-master/metric-fields/{id}', 'deleteAccountHealthMetricField')->name('account.health.master.metric.fields.delete');
        Route::post('/account-health-master/metric-fields/{id}/reorder/{direction}', 'reorderAccountHealthMetricField')->name('account.health.master.metric.fields.reorder')->where('direction', 'up|down');
        Route::post('/account-health-master/channel-metric', 'saveAccountHealthChannelMetric')->name('account.health.master.channel.metric.save');
        Route::post('/account-health-master/channel-metrics-batch', 'saveAccountHealthChannelMetricsBatch')->name('account.health.master.channel.metrics.batch');
        Route::get('/account-health-master/metric-value-history', 'listAccountHealthMetricHistory')->name('account.health.master.metric.value.history');
        Route::post('/account-health-master/cc-health/save', 'saveCcHealthValue')->name('account.health.master.cc.health.save');
        Route::get('/account-health-master/cc-health/history', 'ccHealthHistory')->name('account.health.master.cc.health.history');
        Route::get('/account-health-master/cc-health/daily-average', 'ccHealthDailyAverage')->name('account.health.master.cc.health.daily.average');
        Route::post('/account-health-master/scope-link/save', 'saveScopeLinkInline')->name('account.health.master.scope.link.save');
        Route::post('/account-health-master/cc-audit/save', 'saveCcAudit')->name('account.health.master.cc.audit.save');
        Route::get('/account-health-master/cc-audit/history', 'ccAuditHistory')->name('account.health.master.cc.audit.history');
    });

    // Escalated Claims (Account Health Master)
    Route::controller(EscalatedClaimsController::class)->group(function () {
        Route::get('/account-health-master/escalated-claims', 'tabulator')->name('escalated.claims.tabulator');
        Route::get('/account-health-master/escalated-claims-data', 'tabulatorChannelData')->name('escalated.claims.tabulator.data');
        Route::get('/account-health-master/escalated-claims-summary', 'statusSummary')->name('escalated.claims.summary');
        Route::get('/account-health-master/escalated-claims-history', 'statusHistory')->name('escalated.claims.history');
        Route::post('/account-health-master/escalated-claims/link/save', 'saveLink')->name('escalated.claims.link.save');
    });

    // Shipping Health overview (Escalated Claims–style; separate from Shipping Audit)
    Route::controller(ShippingHealthOverviewController::class)->group(function () {
        Route::get('/account-health-master/shipping-health', 'tabulator')->name('shipping.health.overview.tabulator');
        Route::get('/account-health-master/shipping-health-data', 'tabulatorChannelData')->name('shipping.health.overview.tabulator.data');
        Route::get('/account-health-master/shipping-health-summary', 'statusSummary')->name('shipping.health.overview.summary');
        Route::get('/account-health-master/shipping-health-history', 'statusHistory')->name('shipping.health.overview.history');
        Route::post('/account-health-master/shipping-health/link/save', 'saveLink')->name('shipping.health.overview.link.save');
    });

    // Customer Care Health (Escalated Claims–style; separate from CC Message Health)
    Route::controller(CustomerCareHealthController::class)->group(function () {
        Route::get('/account-health-master/customer-care-health', 'tabulator')->name('customer.care.health.tabulator');
        Route::get('/account-health-master/customer-care-health-data', 'tabulatorChannelData')->name('customer.care.health.tabulator.data');
        Route::get('/account-health-master/customer-care-health-summary', 'statusSummary')->name('customer.care.health.summary');
        Route::get('/account-health-master/customer-care-health-history', 'statusHistory')->name('customer.care.health.history');
        Route::post('/account-health-master/customer-care-health/link/save', 'saveLink')->name('customer.care.health.link.save');
    });

    // KPI
    Route::controller(KpiShippingController::class)->group(function () {
        Route::get('/kpi-shipping/tabulator', 'tabulator')->name('kpi.shipping.tabulator');
        Route::get('/kpi-shipping/tabulator-data', 'tabulatorData')->name('kpi.shipping.tabulator.data');
        Route::post('/kpi-shipping/link/save', 'saveLink')->name('kpi.shipping.link.save');
        Route::post('/kpi-shipping/value/save', 'saveValue')->name('kpi.shipping.value.save');
        Route::get('/kpi-shipping/avg-history', 'avgHistory')->name('kpi.shipping.avg.history');
        Route::get('/kpi-shipping/value-history', 'valueHistory')->name('kpi.shipping.value.history');
        Route::get('/kpi-shipping/incentive', 'incentive')->name('kpi.shipping.incentive');
        Route::post('/kpi-shipping/incentive/save', 'saveIncentive')->name('kpi.shipping.incentive.save');
    });

    // Account Health Master Channel Dashboard
    Route::get('/channel/dashboard', [AccountHealthMasterDashboardController::class, 'dashboard'])->name('account.health.master.channel.dashboard');
    Route::post('/account-health-master/dashboard/clear-cell', [AccountHealthMasterDashboardController::class, 'clearDashboardCell'])->name('account.health.master.dashboard.clear.cell');
    Route::get('/account-health-master/dashboard/series', [AccountHealthMasterDashboardController::class, 'chartSeries'])->name('account.health.master.dashboard.series');
    Route::get('/account-health-master/dashboard/history', [AccountHealthMasterDashboardController::class, 'entryHistory'])->name('account.health.master.dashboard.history');
    Route::get('/account-health-master/dashboard-data', [AccountHealthMasterDashboardController::class, 'getMasterChannelDataHealthDashboard'])->name('account.health.master.dashboard.data');
    Route::get('/account-health-master-data', [AccountHealthMasterDashboardController::class, 'getMasterChannelDataHealthDashboard'])->name('account.health.master.data');
    Route::get('/account-health-master/export', [AccountHealthMasterDashboardController::class, 'export'])->name('account-health-master.export');
    Route::post('/account-health-master/import', [AccountHealthMasterDashboardController::class, 'import'])->name('account-health-master.import');
    Route::get('/account-health-master/sample/{type?}', [AccountHealthMasterDashboardController::class, 'downloadSample'])->name('account-health-master.sample');

    Route::controller(OpportunityController::class)->group(function () {
        Route::get('/channerl-master-active/opportunity', 'index')->name('opportunity.index');
        Route::get('/opportunities/data', 'getOpportunitiesData');
        Route::post('/opportunities/save', 'saveOpportunity');
        Route::post('/import-opportunities', 'importOpportunities')->name('import.opportunities');
        Route::get('/opportunities/export', 'exportOpportunities')->name('opportunities.export');
        Route::post('/opportunities/delete', 'deleteOpportunities')->name('opportunities.delete');
    });
    Route::controller(ApprovalsChannelMasterController::class)->group(function () {
        Route::get('/channerl-master-active/application-and-approvals', 'index')->name('application.approvals.index');
        Route::get('/approvals/data', 'fetchApprovalsData');
        Route::post('/approvals-channel-master/save', 'saveApprovalsData');
        Route::post('/approvals/delete', 'deleteApprovals')->name('approvals.export');
    });
    Route::controller(SetupAccountChannelController::class)->group(function () {
        Route::get('/channerl-master-active/setup-account-and-shop', 'index')->name('setup.account.index');
        Route::get('/setup-account/fetch-data', 'fetchSetupAccountData');
        Route::post('/setup-account-channel-master/save', 'saveSetupAccountData');
    });

    Route::controller(TrafficMasterController::class)->group(function () {
        Route::get('/traffic-master/list', 'index')->name('traffic.master.list');
        Route::get('/fetch-traffic-rate/data', 'fetchTraficReport');
    });

    Route::get('/channel/account-health-master', [AccountHealthMasterController::class, 'index'])->name('account.health.master');
    Route::post('/channel/account-health-master/store', [AccountHealthMasterController::class, 'store'])->name('account.health.store');
    Route::post('/account-health/link/update', [AccountHealthMasterController::class, 'updateLink'])->name('account.health.link.update');
    Route::post('/account-health/update', [AccountHealthMasterController::class, 'update']);

    // verification & Adjustment
    Route::get('/verification-adjustment-data-view', [VerificationAdjustmentController::class, 'getViewVerificationAdjustmentData']);
    Route::post('/verification-adjustment-refresh-shopify', [VerificationAdjustmentController::class, 'refreshShopifyInventoryForSku']);
    Route::get('/verification-adjustment-view', [VerificationAdjustmentController::class, 'index'])->name('verify-adjust');
    Route::get('/lost-gain', [VerificationAdjustmentController::class, 'lostGain'])->name('lost-gain');
    Route::post('/lost-gain-product-data', [VerificationAdjustmentController::class, 'getLostGainProductData']);
    Route::post('/lost-gain-update-ia', [VerificationAdjustmentController::class, 'updateIAStatus']);
    Route::post('/lost-gain-adjust-quantity', [VerificationAdjustmentController::class, 'adjustLostGainQuantities']);
    Route::get('/lost-gain-aq-history', [VerificationAdjustmentController::class, 'getLostGainAqHistory']);
    Route::post('/update-verified-stock', [VerificationAdjustmentController::class, 'updateVerifiedStock']);
    Route::post('/push-verification-shopify-adjustment', [VerificationAdjustmentController::class, 'pushVerificationShopifyAdjustment']);
    Route::post('/retry-verification-shopify-adjustment', [VerificationAdjustmentController::class, 'retryVerificationShopifyAdjustment']);
    Route::post('/save-remark', [VerificationAdjustmentController::class, 'saveRemark']);
    Route::get('/get-verified-stock', [VerificationAdjustmentController::class, 'getVerifiedStock']);
    Route::post('/update-to-adjust', [ShopifyController::class, 'updateToAdjust']);
    Route::post('/update-approved-by-ih', [VerificationAdjustmentController::class, 'updateApprovedByIH']);
    Route::post('/update-ra-status', [VerificationAdjustmentController::class, 'updateRAStatus']);
    Route::post('/update-verified-status', [VerificationAdjustmentController::class, 'updateVerifiedStatus']);
    Route::post('/update-doubtful-status', [VerificationAdjustmentController::class, 'updateDoubtfulStatus']);
    Route::get('/verified-stock-activity-log', [VerificationAdjustmentController::class, 'getVerifiedStockActivityLog']);
    Route::get('/view-inventory-data', [VerificationAdjustmentController::class, 'viewInventory'])->name('view-inventory-data');
    Route::get('/inv-under-30-days', [\App\Http\Controllers\ProductMaster\InvUnder30DaysController::class, 'index'])->name('inv.under.30.days');
    Route::get('/inv-under-30-days/data', [\App\Http\Controllers\ProductMaster\InvUnder30DaysController::class, 'getData'])->name('inv.under.30.days.data');
    Route::get('/inv-days', [\App\Http\Controllers\ProductMaster\InvDaysController::class, 'index'])->name('inv.days');
    Route::get('/inv-days/data', [\App\Http\Controllers\ProductMaster\InvDaysController::class, 'getData'])->name('inv.days.data');
    Route::post('/inv-days/clearance', [\App\Http\Controllers\ProductMaster\InvDaysController::class, 'toggleClearance'])->name('inv.days.clearance');
    Route::post('/inv-days/clearance/bulk', [\App\Http\Controllers\ProductMaster\InvDaysController::class, 'bulkClearance'])->name('inv.days.clearance.bulk');
    Route::post('/inv-days/nrp/bulk', [\App\Http\Controllers\ProductMaster\InvDaysController::class, 'bulkNrp'])->name('inv.days.nrp.bulk');
    Route::get('/inv-days/clearance/history', [\App\Http\Controllers\ProductMaster\InvDaysController::class, 'clearanceHistory'])->name('inv.days.clearance.history');
    Route::get('/inv-days/clearance/yes', [\App\Http\Controllers\ProductMaster\InvDaysController::class, 'clearanceYesSkus'])->name('inv.days.clearance.yes');
    Route::get('/inv-days/clearance/count-history', [\App\Http\Controllers\ProductMaster\InvDaysController::class, 'clearanceCountHistory'])->name('inv.days.clearance.count-history');
    Route::post('/inv-days/clearance/count-history', [\App\Http\Controllers\ProductMaster\InvDaysController::class, 'saveClearanceCountHistory'])->name('inv.days.clearance.count-history.save');
    Route::get('/inv-change-L30', [\App\Http\Controllers\ProductMaster\InvChangeL30Controller::class, 'index'])->name('inv.change.l30');
    Route::get('/inv-change-L30/data', [\App\Http\Controllers\ProductMaster\InvChangeL30Controller::class, 'getData'])->name('inv.change.l30.data');
    Route::get('/inv-management-5core', [\App\Http\Controllers\InventoryManagement\InvManagement5CoreController::class, 'index'])->name('inv.management.5core');
    Route::get('/inv-management-5core/data', [\App\Http\Controllers\InventoryManagement\InvManagement5CoreController::class, 'data'])->name('inv.management.5core.data');
    Route::post('/inv-management-5core/seed', [\App\Http\Controllers\InventoryManagement\InvManagement5CoreController::class, 'seed'])->name('inv.management.5core.seed');
    Route::post('/inv-management-5core/record-sales', [\App\Http\Controllers\InventoryManagement\InvManagement5CoreController::class, 'recordSales'])->name('inv.management.5core.sales');
    Route::post('/inv-management-5core/adjust', [\App\Http\Controllers\InventoryManagement\InvManagement5CoreController::class, 'adjust'])->name('inv.management.5core.adjust');
    Route::get('/inv-management-5core/history', [\App\Http\Controllers\InventoryManagement\InvManagement5CoreController::class, 'history'])->name('inv.management.5core.history');
    Route::redirect('/inv-change-seven-days', '/inv-change-L30');
    Route::get('/sku-adjustment-history', [VerificationAdjustmentController::class, 'getSkuWiseHistory'])->name('sku-adjustment-history');
    Route::get('/shopify-inventory-history-url', [VerificationAdjustmentController::class, 'getShopifyInventoryHistoryUrl']);
    Route::post('/row-hide-toggle', [VerificationAdjustmentController::class, 'toggleHide']);
    Route::get('/get-hidden-rows', [VerificationAdjustmentController::class, 'getHiddenRows']);
    Route::post('/unhide-multiple-rows', [VerificationAdjustmentController::class, 'unhideMultipleRows']);
    // Shopify inventory update management
    Route::post('/shopify-update-retry', [VerificationAdjustmentController::class, 'retryShopifyUpdate']);
    Route::get('/shopify-update-status', [VerificationAdjustmentController::class, 'getShopifyUpdateStatus']);
    Route::get('/shopify-updates-pending', [VerificationAdjustmentController::class, 'getPendingShopifyUpdates']);
    // Google Sheets export
    Route::post('/export-to-google-sheets', [VerificationAdjustmentController::class, 'exportToGoogleSheets']);

    Route::get('/customer-care', function () {
        return view('customer-care.index');
    })->name('customer.care');
    // CC Message — minimal channel list (channel_master) used by
    // the Customer Care team as the landing for message + return follow-ups.
    Route::get('/customer-care/cc-messages-returns', [AuditMasterController::class, 'ccMessagesReturns'])
        ->name('customer.care.cc.messages.returns');
    // Live pending-message pull for the "Messages Pending" column on CC Message.
    Route::post('/customer-care/cc-messages-returns/pending/pull', [AuditMasterController::class, 'pullCcPendingMessages'])
        ->name('customer.care.cc.messages.returns.pending.pull');
    // Hand-entered pending-message count for channels with no message API.
    Route::post('/customer-care/cc-messages-returns/pending/manual', [AuditMasterController::class, 'storeCcPendingMessagesManual'])
        ->name('customer.care.cc.messages.returns.pending.manual');
    // Senior audit of the CC executive's messages per channel (Audit + Audit History columns).
    Route::get('/customer-care/cc-messages-returns/audit/meta', [\App\Http\Controllers\CcMessageAuditController::class, 'meta'])
        ->name('customer.care.cc.messages.returns.audit.meta');
    Route::post('/customer-care/cc-messages-returns/audit', [\App\Http\Controllers\CcMessageAuditController::class, 'store'])
        ->name('customer.care.cc.messages.returns.audit.store');
    Route::post('/customer-care/cc-messages-returns/audit/checkpoint', [\App\Http\Controllers\CcMessageAuditController::class, 'addCheckpoint'])
        ->name('customer.care.cc.messages.returns.audit.checkpoint.add');
    Route::post('/customer-care/cc-messages-returns/audit/checkpoint/{id}/remove', [\App\Http\Controllers\CcMessageAuditController::class, 'removeCheckpoint'])
        ->whereNumber('id')->name('customer.care.cc.messages.returns.audit.checkpoint.remove');
    Route::get('/customer-care/cc-messages-returns/audit/history', [\App\Http\Controllers\CcMessageAuditController::class, 'history'])
        ->name('customer.care.cc.messages.returns.audit.history');
    Route::get('/customer-care/cc-messages-returns/audit/{id}/snapshot/{n}', [\App\Http\Controllers\CcMessageAuditController::class, 'snapshot'])
        ->whereNumber('id')->whereNumber('n')->name('customer.care.cc.messages.returns.audit.snapshot');
    // Customer Care inbox — read + reply to marketplace conversations (eBay, BestBuy, Macy's, Purchasing Power).
    Route::get('/customer-care/inbox', [\App\Http\Controllers\CcInboxController::class, 'index'])
        ->name('customer.care.inbox');
    Route::get('/customer-care/inbox/threads', [\App\Http\Controllers\CcInboxController::class, 'threads'])
        ->name('customer.care.inbox.threads');
    Route::get('/customer-care/inbox/threads/{thread}', [\App\Http\Controllers\CcInboxController::class, 'show'])
        ->whereNumber('thread')->name('customer.care.inbox.show');
    Route::post('/customer-care/inbox/threads/{thread}/reply', [\App\Http\Controllers\CcInboxController::class, 'reply'])
        ->whereNumber('thread')->middleware('throttle:30,1')->name('customer.care.inbox.reply');
    Route::post('/customer-care/inbox/sync', [\App\Http\Controllers\CcInboxController::class, 'sync'])
        ->middleware('throttle:20,1')->name('customer.care.inbox.sync');
    Route::post('/customer-care/cc-messages-returns/checklist', [AuditMasterController::class, 'storeCcChecklist'])
        ->name('customer.care.cc.messages.returns.checklist.store');
    Route::get('/customer-care/cc-messages-returns/checklist/history', [AuditMasterController::class, 'getCcChecklistHistory'])
        ->name('customer.care.cc.messages.returns.checklist.history');
    Route::get('/customer-care/cc-messages-returns/checklist/{id}/screenshot/{n}', [AuditMasterController::class, 'showCcChecklistScreenshot'])
        ->whereNumber('id')->whereNumber('n')->name('customer.care.cc.messages.returns.checklist.screenshot');
    // Returns checklist — second Status + History column pair (after R link)
    // backed by a separate cc_returns_checklists table.
    Route::post('/customer-care/cc-messages-returns/returns-checklist', [AuditMasterController::class, 'storeCcReturnsChecklist'])
        ->name('customer.care.cc.messages.returns.returns.checklist.store');
    Route::get('/customer-care/cc-messages-returns/returns-checklist/history', [AuditMasterController::class, 'getCcReturnsChecklistHistory'])
        ->name('customer.care.cc.messages.returns.returns.checklist.history');
    // "Next" priority value (1..9) per channel — manager-only edit gated by
    // NEXT_EDITOR_EMAILS inside the controller.
    Route::post('/customer-care/cc-messages-returns/next', [AuditMasterController::class, 'storeCcNextValue'])
        ->name('customer.care.cc.messages.returns.next.store');
    // "R Next" priority value (1..9) — same shape as Next but for the
    // Returns workflow (drives R Status freshness). Same permission gate.
    Route::post('/customer-care/cc-messages-returns/r-next', [AuditMasterController::class, 'storeCcReturnsNextValue'])
        ->name('customer.care.cc.messages.returns.r.next.store');
    // R link (Returns link) — same scope-storage model as M / H links but
    // owned by this page so we don't have to extend the AHM endpoint.
    Route::post('/customer-care/cc-messages-returns/r-link', [AuditMasterController::class, 'storeCcRLink'])
        ->name('customer.care.cc.messages.returns.r.link.store');

    // Report — Returns columns only from /customer-care/cc-messages-returns
    // (reuses the same returns checklist / R Next / R link endpoints + tables).
    Route::get('/customer-care/report', [AuditMasterController::class, 'report'])
        ->name('customer.care.report');
    // Live pending-returns pull for the "Pending" column on the Returns report.
    Route::post('/customer-care/report/pending-returns/pull', [AuditMasterController::class, 'pullCcPendingReturns'])
        ->name('customer.care.report.pending.returns.pull');
    // Hand-entered pending-returns count for channels with no returns API.
    Route::post('/customer-care/report/pending-returns/manual', [AuditMasterController::class, 'storeCcPendingReturnsManual'])
        ->name('customer.care.report.pending.returns.manual');

    // CC Shipping — duplicate of /customer-care/cc-messages-returns
    // backed by entirely separate cc_shipping_* tables.
    Route::get('/customer-care/cc-shipping', [AuditMasterController::class, 'ccShipping'])
        ->name('customer.care.cc.shipping');
    Route::post('/customer-care/cc-shipping/checklist', [AuditMasterController::class, 'storeCcShippingChecklist'])
        ->name('customer.care.cc.shipping.checklist.store');
    Route::get('/customer-care/cc-shipping/checklist/history', [AuditMasterController::class, 'getCcShippingChecklistHistory'])
        ->name('customer.care.cc.shipping.checklist.history');
    Route::post('/customer-care/cc-shipping/returns-checklist', [AuditMasterController::class, 'storeCcShippingReturnsChecklist'])
        ->name('customer.care.cc.shipping.returns.checklist.store');
    Route::get('/customer-care/cc-shipping/returns-checklist/history', [AuditMasterController::class, 'getCcShippingReturnsChecklistHistory'])
        ->name('customer.care.cc.shipping.returns.checklist.history');
    Route::post('/customer-care/cc-shipping/next', [AuditMasterController::class, 'storeCcShippingNextValue'])
        ->name('customer.care.cc.shipping.next.store');
    Route::post('/customer-care/cc-shipping/r-next', [AuditMasterController::class, 'storeCcShippingReturnsNextValue'])
        ->name('customer.care.cc.shipping.r.next.store');
    // S link (Shipping link) — per-channel, owned by the Shipping page.
    Route::post('/customer-care/cc-shipping/s-link', [AuditMasterController::class, 'storeCcShippingSLink'])
        ->name('customer.care.cc.shipping.s.link.store');
    Route::get('/customer-care/shipping', [ShippingController::class, 'index'])->name('customer.care.shipping');
    Route::get('/customer-care/shipping/overview', [ShippingController::class, 'overview'])->name('customer.care.shipping.overview');
    Route::get('/customer-care/shipping/report-state', [ShippingController::class, 'reportState'])->name('customer.care.shipping.report.state');
    Route::post('/customer-care/shipping/report-line', [ShippingController::class, 'reportSave'])->name('customer.care.shipping.report.save');
    Route::delete('/customer-care/shipping/report-issues/{shipping_report_issue}', [ShippingController::class, 'reportIssueDestroy'])->name('customer.care.shipping.report.issue.destroy');
    Route::get('/customer-care/shipping/platforms', [ShippingController::class, 'platformsList'])->name('customer.care.shipping.platforms');
    Route::get('/customer-care/shipping/cleared', [ShippingController::class, 'clearedList'])->name('customer.care.shipping.cleared.list');
    Route::post('/customer-care/shipping/cleared/{shipping_followup_archive}/restore', [ShippingController::class, 'clearedRestore'])->name('customer.care.shipping.cleared.restore');
    Route::get('/customer-care/shipping/followups', [ShippingController::class, 'followupsList'])->name('customer.care.shipping.followups.list');
    Route::post('/customer-care/shipping/followups', [ShippingController::class, 'followupsStore'])->name('customer.care.shipping.followups.store');
    Route::post('/customer-care/shipping/followups/{shipping_followup}/resolve', [ShippingController::class, 'followupsResolve'])->name('customer.care.shipping.followups.resolve');
    Route::get('/customer-care/refunds', [RefundController::class, 'index'])->name('customer.care.refunds');
    // FAQ / FFP Customers Page (with escalations)
    Route::get('/customer-care/faq-customers', [CustomerFaqController::class, 'index'])
        ->name('customer.care.faq.customers.index');
    Route::get('/customer-care/faq-customers/data', [CustomerFaqController::class, 'data'])
        ->name('customer.care.faq.customers.data');
    Route::post('/customer-care/faq-customers', [CustomerFaqController::class, 'store'])
        ->name('customer.care.faq.customers.store');
    Route::put('/customer-care/faq-customers/{customer_faq}', [CustomerFaqController::class, 'update'])
        ->name('customer.care.faq.customers.update');
    Route::delete('/customer-care/faq-customers/{customer_faq}', [CustomerFaqController::class, 'destroy'])
        ->name('customer.care.faq.customers.destroy');
    Route::post('/customer-care/faq-customers/{customer_faq}/escalate', [CustomerFaqController::class, 'escalate'])
        ->name('customer.care.faq.customers.escalate');
    Route::post('/customer-care/faq-customers/{customer_faq}/resolve', [CustomerFaqController::class, 'resolve'])
        ->name('customer.care.faq.customers.resolve');
    Route::post('/customer-care/faq-customers/{customer_faq}/status', [CustomerFaqController::class, 'updateStatus'])
        ->name('customer.care.faq.customers.status');
    // The Orders On Hold page also serves the Mapping / Software board (?board=mapping-software):
    // same table and actions, scoped to rows whose department includes that board's department.
    $holdBoardDepartment = static fn (): string => request()->input('board') === 'mapping-software'
        ? 'Mapping / Software'
        : 'Orders on Hold';
    $whereHoldBoardDepartment = static function ($q, string $department): void {
        // json_encode stores "/" as "\/", so also match the escaped form.
        $q->where('department', $department)
            ->orWhere('department', 'like', '%"'.$department.'"%')
            ->orWhere('department', 'like', '%"'.str_replace('/', '\\\\/', $department).'"%');
    };
    $ordersOnHoldPage = static function (?string $board = null) {
        $marketplaces = \Illuminate\Support\Facades\DB::table('marketplace_percentages')
            ->whereNotNull('marketplace')
            ->where('marketplace', '!=', '')
            ->orderBy('marketplace')
            ->pluck('marketplace')
            ->map(fn ($m) => trim((string) $m))
            ->filter()
            ->unique()
            ->values();

        if ($board === 'mapping-software') {
            return view('customer-care.orders_on_hold', [
                'marketplaces' => $marketplaces,
                'holdBoard' => 'mapping-software',
                'holdBoardDepartment' => 'Mapping / Software',
                'pageTitle' => 'Mapping / Software',
                'recordsTitle' => 'Mapping / Software Records',
            ]);
        }

        return view('customer-care.orders_on_hold', compact('marketplaces'));
    };
    Route::get('/customer-care/orders-on-hold', fn () => $ordersOnHoldPage())
        ->name('customer.care.orders.on.hold');
    Route::get('/customer-care/mapping-software', fn () => $ordersOnHoldPage('mapping-software'))
        ->name('customer.care.mapping.software');
    Route::get('/customer-care/orders-on-hold/sku-details', function (\Illuminate\Http\Request $request) {
        $sku = trim((string) $request->query('sku', ''));
        if ($sku === '') {
            return response()->json(['found' => false, 'message' => 'SKU is required.'], 422);
        }

        $row = \Illuminate\Support\Facades\DB::table('product_master as pm')
            ->selectRaw('pm.sku, pm.parent, pm.Values as values_json, pm.main_image, pm.image1')
            ->whereRaw('LOWER(TRIM(pm.sku)) = ?', [strtolower($sku)])
            ->first();

        if (! $row) {
            return response()->json(['found' => false, 'message' => 'SKU not found.']);
        }

        $shopify = \Illuminate\Support\Facades\DB::table('shopify_skus')
            ->selectRaw('COALESCE(inv, 0) as qty, image_src')
            ->whereRaw('LOWER(TRIM(sku)) = ?', [strtolower((string) $row->sku)])
            ->first();

        $normalizeImage = static function ($path) {
            $p = trim((string) ($path ?? ''));
            if ($p === '') {
                return null;
            }
            if (preg_match('/^(https?:)?\/\//i', $p) || str_starts_with($p, 'data:')) {
                return $p;
            }

            return '/'.ltrim($p, '/');
        };

        $values = [];
        if (isset($row->values_json) && is_string($row->values_json) && trim($row->values_json) !== '') {
            $decoded = json_decode($row->values_json, true);
            if (is_array($decoded)) {
                $values = $decoded;
            }
        }

        $imageUrl = $normalizeImage($shopify?->image_src)
            ?? $normalizeImage($values['image_path'] ?? null)
            ?? $normalizeImage($row->main_image ?? null)
            ?? $normalizeImage($row->image1 ?? null);

        return response()->json([
            'found' => true,
            'sku' => $row->sku,
            'parent' => $row->parent,
            'qty' => (float) ($shopify?->qty ?? 0),
            'image_url' => $imageUrl,
        ]);
    })->name('customer.care.orders.on.hold.sku.details');
    Route::get('/customer-care/orders-on-hold/issues', function () use ($holdBoardDepartment, $whereHoldBoardDepartment) {
        $boardDepartment = $holdBoardDepartment();
        $query = \Illuminate\Support\Facades\DB::table('dispatch_issue_issues')
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->where(fn ($q) => $whereHoldBoardDepartment($q, $boardDepartment));
        $rows = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get([
                'id',
                'sku',
                'qty',
                'order_qty',
                'parent',
                'marketplace_1',
                'marketplace_2',
                'what_happened',
                'issue',
                'issue_remark',
                'action_1',
                'cc_action_history',
                'action_1_remark',
                'replacement_tracking',
                'c_action_1',
                'c_action_1_remark',
                'close_note',
                'order_number',
                'department',
                'created_by',
                'created_at',
            ]);

        $tz = config('app.timezone');
        $labelMap = \Illuminate\Support\Facades\DB::table('orders_on_hold_labels')
            ->whereIn('issue_id', $rows->pluck('id')->all())
            ->get()
            ->keyBy('issue_id');
        $optionsMap = \Illuminate\Support\Facades\DB::table('orders_on_hold_options')
            ->whereIn('issue_id', $rows->pluck('id')->all())
            ->get()
            ->keyBy('issue_id');

        $skus = $rows->pluck('sku')->map(fn ($s) => strtolower(trim((string) $s)))->unique()->values()->all();
        if ($skus === []) {
            $shopifyImages = collect();
            $pmImages = collect();
        } else {
            $shopifyImages = \Illuminate\Support\Facades\DB::table('shopify_skus')
                ->selectRaw('LOWER(TRIM(sku)) as sku_key, image_src')
                ->whereRaw('LOWER(TRIM(sku)) IN ('.implode(',', array_fill(0, count($skus), '?')).')', $skus)
                ->get()
                ->keyBy('sku_key');
            $pmImages = \Illuminate\Support\Facades\DB::table('product_master')
                ->selectRaw('LOWER(TRIM(sku)) as sku_key, main_image, image1')
                ->whereRaw('LOWER(TRIM(sku)) IN ('.implode(',', array_fill(0, count($skus), '?')).')', $skus)
                ->get()
                ->keyBy('sku_key');
        }
        $normalizeImage = static function ($path) {
            $p = trim((string) ($path ?? ''));
            if ($p === '') {
                return null;
            }
            if (preg_match('/^(https?:)?\/\//i', $p) || str_starts_with($p, 'data:')) {
                return $p;
            }

            return '/'.ltrim($p, '/');
        };
        $imageMap = [];
        foreach ($skus as $key) {
            $imageMap[$key] = $normalizeImage($shopifyImages[$key]->image_src ?? null)
                ?? $normalizeImage($pmImages[$key]->main_image ?? null)
                ?? $normalizeImage($pmImages[$key]->image1 ?? null);
        }

        // Per-marketplace "M link" (marketplace Customer Care message page) — same source as
        // /customer-care/cc-messages-returns: Account Health metric definition m_link per channel scope.
        $mLinkSlug = static function ($v): string {
            $s = strtolower(trim((string) $v));

            return str_replace([' ', '-', '_', '&', '/', '–', '—'], '', $s);
        };
        $mLinkBySlug = [];
        try {
            $ahmController = app(\App\Http\Controllers\Channels\AccountHealthMasterController::class);
            $scopeToMLink = [];
            foreach (\App\Models\ChannelMaster::where('status', 'Active')->get(['id', 'channel']) as $ch) {
                $name = trim((string) $ch->channel);
                if ($name === '') {
                    continue;
                }
                $scope = $ahmController->definitionScopeForChannel($ch);
                if (! array_key_exists($scope, $scopeToMLink)) {
                    $scopeToMLink[$scope] = \App\Models\AccountHealthMetricFieldDefinition::query()
                        ->where('definition_scope', $scope)
                        ->whereNotNull('m_link')
                        ->where('m_link', '!=', '')
                        ->orderBy('sort_order')
                        ->orderBy('id')
                        ->value('m_link');
                }
                $mLinkBySlug[$mLinkSlug($name)] = $scopeToMLink[$scope] ?: null;
            }
        } catch (\Throwable $e) {
            $mLinkBySlug = [];
        }

        // Order date: look the order # up in the local marketplace order tables (MKT1 first,
        // then MKT2, then every channel for numbers whose marketplace is blank or unknown).
        $orderDates = [];
        $orderIdsToLookup = $rows->pluck('order_number')
            ->map(fn ($n) => ltrim(trim((string) $n), '#'))
            ->filter()
            ->unique()
            ->values();
        if ($orderIdsToLookup->isNotEmpty()) {
            $orderDates = \Illuminate\Support\Facades\Cache::remember(
                'cc.orders_on_hold.order_dates.'.md5($orderIdsToLookup->sort()->implode('|').'|'.$rows->pluck('marketplace_1')->implode('|').'|'.$rows->pluck('marketplace_2')->implode('|')),
                now()->addMinutes(15),
                function () use ($rows) {
                    $channelSlugByKey = [];
                    foreach (\App\Services\MarketplaceManager\MarketplaceManagerRegistry::channels() as $channel) {
                        foreach (array_merge([$channel['slug'], $channel['label'] ?? ''], $channel['mp_channel_keys'] ?? []) as $key) {
                            $norm = strtolower((string) preg_replace('/[^a-z0-9]+/i', '', (string) $key));
                            if ($norm !== '') {
                                $channelSlugByKey[$norm] = $channel['slug'];
                            }
                        }
                    }
                    $slugFor = static function ($marketplace) use ($channelSlugByKey): ?string {
                        $norm = strtolower((string) preg_replace('/[^a-z0-9]+/i', '', (string) $marketplace));

                        return $norm !== '' ? ($channelSlugByKey[$norm] ?? null) : null;
                    };

                    $idsBySlug = [];
                    foreach ($rows as $row) {
                        $id = ltrim(trim((string) $row->order_number), '#');
                        if ($id === '') {
                            continue;
                        }
                        foreach ([$row->marketplace_1, $row->marketplace_2] as $mp) {
                            $slug = $slugFor($mp);
                            if ($slug !== null) {
                                $idsBySlug[$slug][$id] = $id;
                            }
                        }
                    }

                    $fulfillment = app(\App\Services\MarketplaceManager\VeeqoShopifyFulfillmentService::class);
                    $found = [];
                    foreach ($idsBySlug as $slug => $ids) {
                        $found += $fulfillment->orderDatesByChannelIds($slug, array_values($ids));
                    }

                    $leftover = $rows->pluck('order_number')
                        ->map(fn ($n) => ltrim(trim((string) $n), '#'))
                        ->filter(fn ($id) => $id !== '' && ! isset($found[$id]))
                        ->unique()
                        ->values()
                        ->all();
                    if ($leftover !== []) {
                        foreach (\App\Services\MarketplaceManager\MarketplaceManagerRegistry::slugs() as $slug) {
                            $found += $fulfillment->orderDatesByChannelIds($slug, $leftover);
                            $leftover = array_values(array_filter($leftover, fn ($id) => ! isset($found[$id])));
                            if ($leftover === []) {
                                break;
                            }
                        }
                    }

                    return $found;
                }
            );
        }

        $data = $rows->map(function ($row) use ($tz, $labelMap, $optionsMap, $imageMap, $mLinkBySlug, $mLinkSlug, $orderDates) {
            $ccHistory = [];
            if (! empty($row->cc_action_history)) {
                $decoded = json_decode((string) $row->cc_action_history, true);
                if (is_array($decoded)) {
                    $ccHistory = $decoded;
                }
            }
            $lbl = $labelMap[$row->id] ?? null;
            $opt = $optionsMap[$row->id] ?? null;
            $variantSkus = $opt && ! empty($opt->variant_skus) ? (json_decode((string) $opt->variant_skus, true) ?: []) : [];
            $upgradeSkus = $opt && ! empty($opt->upgrade_skus) ? (json_decode((string) $opt->upgrade_skus, true) ?: []) : [];

            return [
                'id' => (int) $row->id,
                'label' => [
                    'alternate_upgrade_done' => (bool) ($lbl->alternate_upgrade_done ?? false),
                    'stock_adjustment_done' => (bool) ($lbl->stock_adjustment_done ?? false),
                    'refunded' => (bool) ($lbl->refunded ?? false),
                    'label_voided' => (bool) ($lbl->label_voided ?? false),
                ],
                'options' => [
                    'variant_skus' => array_values($variantSkus),
                    'upgrade_skus' => array_values($upgradeSkus),
                    'no_options' => (bool) ($opt->no_options ?? false),
                ],
                'image_url' => $imageMap[strtolower(trim((string) $row->sku))] ?? null,
                'm_link' => ($mLinkBySlug[$mLinkSlug($row->marketplace_1)] ?? null)
                    ?: ($mLinkBySlug[$mLinkSlug($row->marketplace_2)] ?? null),
                'sku' => $row->sku,
                'qty' => (float) $row->qty,
                'order_qty' => $row->order_qty !== null ? (float) $row->order_qty : null,
                'parent' => $row->parent,
                'marketplace_1' => $row->marketplace_1,
                'marketplace_2' => $row->marketplace_2,
                'what_happened' => $row->what_happened,
                'issue' => $row->issue,
                'issue_remark' => $row->issue_remark,
                'action_1' => $row->action_1,
                'cc_action_history' => $ccHistory,
                'action_1_remark' => $row->action_1_remark,
                'replacement_tracking' => $row->replacement_tracking,
                'c_action_1' => $row->c_action_1,
                'c_action_1_remark' => $row->c_action_1_remark,
                'close_note' => $row->close_note,
                'order_number' => $row->order_number,
                'order_date' => $orderDates[ltrim(trim((string) $row->order_number), '#')] ?? null,
                'order_date_display' => ($od = $orderDates[ltrim(trim((string) $row->order_number), '#')] ?? null)
                    ? rescue(fn () => \Carbon\Carbon::parse($od)->format('j M Y'), '', false)
                    : '',
                'department' => \App\Support\CustomerCareDepartments::label($row->department ?? null),
                'departments' => \App\Support\CustomerCareDepartments::decode($row->department ?? null),
                'created_by' => $row->created_by,
                'created_at' => $row->created_at,
                'created_at_display' => $row->created_at
                    ? \Carbon\Carbon::parse($row->created_at)->timezone($tz)->format('d-m-Y H:i')
                    : '',
            ];
        })->values();

        return response()->json(['data' => $data]);
    })->name('customer.care.orders.on.hold.issues.index');
    Route::get('/customer-care/orders-on-hold/history', function () use ($holdBoardDepartment, $whereHoldBoardDepartment) {
        $boardDepartment = $holdBoardDepartment();
        $historyQuery = \Illuminate\Support\Facades\DB::table('dispatch_issue_issue_histories')
            ->where(fn ($q) => $whereHoldBoardDepartment($q, $boardDepartment));
        $rows = $historyQuery
            ->orderByDesc('id')
            ->limit(1000)
            ->get([
                'id',
                'orders_on_hold_issue_id',
                'event_type',
                'revision_no',
                'sku',
                'qty',
                'order_qty',
                'parent',
                'marketplace_1',
                'marketplace_2',
                'what_happened',
                'issue',
                'issue_remark',
                'action_1',
                'action_1_remark',
                'replacement_tracking',
                'c_action_1',
                'c_action_1_remark',
                'close_note',
                'department',
                'created_by',
                'logged_at',
            ]);

        $tz = config('app.timezone');
        $data = $rows->map(function ($row) use ($tz) {
            return [
                'id' => (int) $row->id,
                'orders_on_hold_issue_id' => $row->orders_on_hold_issue_id ? (int) $row->orders_on_hold_issue_id : null,
                'event_type' => $row->event_type,
                'revision_no' => $row->revision_no !== null ? (int) $row->revision_no : null,
                'issue_ref' => ($row->orders_on_hold_issue_id
                    ? (
                        ((int) ($row->revision_no ?? 0) > 0)
                            ? ((string) $row->orders_on_hold_issue_id.'.'.(string) ((int) $row->revision_no))
                            : (string) $row->orders_on_hold_issue_id
                    )
                    : null),
                'sku' => $row->sku,
                'qty' => (float) $row->qty,
                'order_qty' => $row->order_qty !== null ? (float) $row->order_qty : null,
                'parent' => $row->parent,
                'marketplace_1' => $row->marketplace_1,
                'marketplace_2' => $row->marketplace_2,
                'what_happened' => $row->what_happened,
                'issue' => $row->issue,
                'issue_remark' => $row->issue_remark,
                'action_1' => $row->action_1,
                'action_1_remark' => $row->action_1_remark,
                'replacement_tracking' => $row->replacement_tracking,
                'c_action_1' => $row->c_action_1,
                'c_action_1_remark' => $row->c_action_1_remark,
                'close_note' => $row->close_note,
                'department' => \App\Support\CustomerCareDepartments::label($row->department ?? null),
                'departments' => \App\Support\CustomerCareDepartments::decode($row->department ?? null),
                'created_by' => $row->created_by,
                'logged_at' => $row->logged_at,
                'logged_at_display' => $row->logged_at
                    ? \Carbon\Carbon::parse($row->logged_at)->timezone($tz)->format('d-m-Y H:i')
                    : '',
            ];
        })->values();

        return response()->json(['data' => $data]);
    })->name('customer.care.orders.on.hold.history.index');
    Route::post('/customer-care/orders-on-hold/issues', function (\Illuminate\Http\Request $request) use ($holdBoardDepartment) {
        $validated = $request->validate([
            'sku' => 'required|string|max:128',
            'qty' => 'required|numeric|min:0',
            'order_qty' => 'nullable|numeric|min:0',
            'parent' => 'nullable|string|max:255',
            'marketplace_1' => 'nullable|string|max:255',
            'marketplace_2' => 'nullable|string|max:255',
            'what_happened' => 'nullable|string|max:100',
            'issue' => 'required|string|max:255',
            'issue_remark' => 'nullable|string|max:255',
            'action_1' => 'nullable|string|max:255',
            'action_1_remark' => 'nullable|string|max:255',
            'replacement_tracking' => 'nullable|string|max:50',
            'c_action_1' => 'nullable|string|max:255',
            'c_action_1_remark' => 'nullable|string|max:255',
            'close_note' => 'nullable|string|max:255',
            'order_number' => 'nullable|string|max:255',
            'department' => 'nullable|array',
            'department.*' => 'string|max:100',
        ]);
        $allowedRootCauses = [
            'Mapping',
            'Replacement Issued But not Entered',
            'FBA stock Issued But not Entered',
            'Alternate Issued But not Entered',
            'Stock Balance not Entered',
            'Reserve Stock Issue',
            'Other',
        ];
        if (! in_array((string) ($validated['issue'] ?? ''), $allowedRootCauses, true)) {
            return response()->json([
                'message' => 'Invalid Root Cause Found selection.',
                'errors' => ['issue' => ['Invalid Root Cause Found selection.']],
            ], 422);
        }
        if (($validated['issue'] ?? null) === 'Other' && trim((string) ($validated['issue_remark'] ?? '')) === '') {
            return response()->json([
                'message' => 'Root Cause Found remark is required when Other is selected.',
                'errors' => ['issue_remark' => ['Root Cause Found remark is required when Other is selected.']],
            ], 422);
        }
        if (($validated['action_1'] ?? null) === 'Other' && trim((string) ($validated['action_1_remark'] ?? '')) === '') {
            return response()->json([
                'message' => 'Action remark is required when Action is Other.',
                'errors' => ['action_1_remark' => ['Action remark is required when Action is Other.']],
            ], 422);
        }
        if (($validated['c_action_1'] ?? null) === 'Other' && trim((string) ($validated['c_action_1_remark'] ?? '')) === '') {
            return response()->json([
                'message' => 'Root Cause Fixed remark is required when Root Cause Fixed is Other.',
                'errors' => ['c_action_1_remark' => ['Root Cause Fixed remark is required when Root Cause Fixed is Other.']],
            ], 422);
        }

        $user = auth()->user();
        $createdBy = trim((string) ($user?->name ?? 'System'));
        if ($createdBy === '') {
            $createdBy = 'System';
        }

        $departments = \App\Support\CustomerCareDepartments::normalizeStringList(array_merge((array) ($validated['department'] ?? []), [$holdBoardDepartment()]));
        $departmentEncoded = \App\Support\CustomerCareDepartments::encode($departments);

        $id = \Illuminate\Support\Facades\DB::transaction(function () use ($validated, $createdBy, $user, $departmentEncoded) {
            $now = now();

            $payload = [
                'sku' => trim($validated['sku']),
                'qty' => (float) $validated['qty'],
                'order_qty' => isset($validated['order_qty']) ? (float) $validated['order_qty'] : null,
                'parent' => isset($validated['parent']) ? trim((string) $validated['parent']) : null,
                'marketplace_1' => isset($validated['marketplace_1']) ? trim((string) $validated['marketplace_1']) : null,
                'marketplace_2' => isset($validated['marketplace_2']) ? trim((string) $validated['marketplace_2']) : null,
                'what_happened' => isset($validated['what_happened']) ? trim((string) $validated['what_happened']) : null,
                'issue' => trim($validated['issue']),
                'issue_remark' => isset($validated['issue_remark']) ? trim((string) $validated['issue_remark']) : null,
                'action_1' => isset($validated['action_1']) ? trim((string) $validated['action_1']) : null,
                'cc_action_history' => json_encode([[
                    'value' => (isset($validated['action_1']) && trim((string) $validated['action_1']) !== '') ? trim((string) $validated['action_1']) : 'Pending',
                    'by' => $createdBy,
                    'at' => $now->timezone(config('app.timezone'))->format('d-m-Y H:i'),
                ]], JSON_UNESCAPED_UNICODE),
                'action_1_remark' => isset($validated['action_1_remark']) ? trim((string) $validated['action_1_remark']) : null,
                'replacement_tracking' => isset($validated['replacement_tracking']) ? trim((string) $validated['replacement_tracking']) : null,
                'c_action_1' => isset($validated['c_action_1']) ? trim((string) $validated['c_action_1']) : null,
                'c_action_1_remark' => isset($validated['c_action_1_remark']) ? trim((string) $validated['c_action_1_remark']) : null,
                'close_note' => isset($validated['close_note']) ? trim((string) $validated['close_note']) : null,
                'order_number' => isset($validated['order_number']) && trim((string) $validated['order_number']) !== '' ? trim((string) $validated['order_number']) : null,
                'department' => $departmentEncoded,
                'created_by' => $createdBy,
                'created_by_user_id' => $user?->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $issueId = \Illuminate\Support\Facades\DB::table('dispatch_issue_issues')->insertGetId($payload);

            \Illuminate\Support\Facades\DB::table('dispatch_issue_issue_histories')->insert([
                'orders_on_hold_issue_id' => $issueId,
                'event_type' => 'created',
                'revision_no' => 0,
                'sku' => $payload['sku'],
                'qty' => $payload['qty'],
                'order_qty' => $payload['order_qty'],
                'parent' => $payload['parent'],
                'marketplace_1' => $payload['marketplace_1'],
                'marketplace_2' => $payload['marketplace_2'],
                'what_happened' => $payload['what_happened'],
                'issue' => $payload['issue'],
                'issue_remark' => $payload['issue_remark'],
                'action_1' => $payload['action_1'],
                'action_1_remark' => $payload['action_1_remark'],
                'replacement_tracking' => $payload['replacement_tracking'],
                'c_action_1' => $payload['c_action_1'],
                'c_action_1_remark' => $payload['c_action_1_remark'],
                'close_note' => $payload['close_note'],
                'order_number' => $payload['order_number'],
                'department' => $payload['department'],
                'created_by' => $createdBy,
                'created_by_user_id' => $user?->id,
                'logged_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $issueId;
        });

        $row = \Illuminate\Support\Facades\DB::table('dispatch_issue_issues')
            ->where('id', $id)
            ->first([
                'id',
                'sku',
                'qty',
                'order_qty',
                'parent',
                'marketplace_1',
                'marketplace_2',
                'what_happened',
                'issue',
                'issue_remark',
                'action_1',
                'cc_action_history',
                'action_1_remark',
                'replacement_tracking',
                'c_action_1',
                'c_action_1_remark',
                'close_note',
                'order_number',
                'department',
                'created_by',
                'created_at',
            ]);

        $tz = config('app.timezone');
        $ccHistory = [];
        if (! empty($row->cc_action_history)) {
            $decoded = json_decode((string) $row->cc_action_history, true);
            if (is_array($decoded)) {
                $ccHistory = $decoded;
            }
        }

        return response()->json([
            'message' => 'Hold issue saved successfully.',
            'row' => [
                'id' => (int) $row->id,
                'sku' => $row->sku,
                'qty' => (float) $row->qty,
                'order_qty' => $row->order_qty !== null ? (float) $row->order_qty : null,
                'parent' => $row->parent,
                'marketplace_1' => $row->marketplace_1,
                'marketplace_2' => $row->marketplace_2,
                'what_happened' => $row->what_happened,
                'issue' => $row->issue,
                'issue_remark' => $row->issue_remark,
                'action_1' => $row->action_1,
                'cc_action_history' => $ccHistory,
                'action_1_remark' => $row->action_1_remark,
                'replacement_tracking' => $row->replacement_tracking,
                'c_action_1' => $row->c_action_1,
                'c_action_1_remark' => $row->c_action_1_remark,
                'close_note' => $row->close_note,
                'order_number' => $row->order_number,
                'department' => \App\Support\CustomerCareDepartments::label($row->department ?? null),
                'departments' => \App\Support\CustomerCareDepartments::decode($row->department ?? null),
                'created_by' => $row->created_by,
                'created_at' => $row->created_at,
                'created_at_display' => $row->created_at
                    ? \Carbon\Carbon::parse($row->created_at)->timezone($tz)->format('d-m-Y H:i')
                    : '',
            ],
        ], 201);
    })->name('customer.care.orders.on.hold.issues.store');
    Route::put('/customer-care/orders-on-hold/issues/{id}', function (\Illuminate\Http\Request $request, int $id) use ($holdBoardDepartment) {
        $validated = $request->validate([
            'sku' => 'required|string|max:128',
            'qty' => 'required|numeric|min:0',
            'order_qty' => 'nullable|numeric|min:0',
            'parent' => 'nullable|string|max:255',
            'marketplace_1' => 'nullable|string|max:255',
            'marketplace_2' => 'nullable|string|max:255',
            'what_happened' => 'nullable|string|max:100',
            'issue' => 'required|string|max:255',
            'issue_remark' => 'nullable|string|max:255',
            'action_1' => 'nullable|string|max:255',
            'action_1_remark' => 'nullable|string|max:255',
            'replacement_tracking' => 'nullable|string|max:50',
            'c_action_1' => 'nullable|string|max:255',
            'c_action_1_remark' => 'nullable|string|max:255',
            'close_note' => 'nullable|string|max:255',
            'order_number' => 'nullable|string|max:255',
            'department' => 'nullable|array',
            'department.*' => 'string|max:100',
        ]);
        $allowedRootCauses = [
            'Mapping',
            'Replacement Issued But not Entered',
            'FBA stock Issued But not Entered',
            'Alternate Issued But not Entered',
            'Stock Balance not Entered',
            'Reserve Stock Issue',
            'Other',
        ];
        if (! in_array((string) ($validated['issue'] ?? ''), $allowedRootCauses, true)) {
            return response()->json([
                'message' => 'Invalid Root Cause Found selection.',
                'errors' => ['issue' => ['Invalid Root Cause Found selection.']],
            ], 422);
        }
        if (($validated['issue'] ?? null) === 'Other' && trim((string) ($validated['issue_remark'] ?? '')) === '') {
            return response()->json([
                'message' => 'Root Cause Found remark is required when Other is selected.',
                'errors' => ['issue_remark' => ['Root Cause Found remark is required when Other is selected.']],
            ], 422);
        }
        if (($validated['action_1'] ?? null) === 'Other' && trim((string) ($validated['action_1_remark'] ?? '')) === '') {
            return response()->json([
                'message' => 'Action remark is required when Action is Other.',
                'errors' => ['action_1_remark' => ['Action remark is required when Action is Other.']],
            ], 422);
        }
        if (($validated['c_action_1'] ?? null) === 'Other' && trim((string) ($validated['c_action_1_remark'] ?? '')) === '') {
            return response()->json([
                'message' => 'Root Cause Fixed remark is required when Root Cause Fixed is Other.',
                'errors' => ['c_action_1_remark' => ['Root Cause Fixed remark is required when Root Cause Fixed is Other.']],
            ], 422);
        }

        $existing = \Illuminate\Support\Facades\DB::table('dispatch_issue_issues')->where('id', $id)->first();
        if (! $existing) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        $user = auth()->user();
        $actorName = trim((string) ($user?->name ?? 'System'));
        if ($actorName === '') {
            $actorName = 'System';
        }

        $departments = \App\Support\CustomerCareDepartments::normalizeStringList(array_merge((array) ($validated['department'] ?? []), [$holdBoardDepartment()]));
        $departmentEncoded = \App\Support\CustomerCareDepartments::encode($departments);

        \Illuminate\Support\Facades\DB::transaction(function () use ($id, $validated, $actorName, $user, $departmentEncoded) {
            $now = now();
            $nextRevision = ((int) (\Illuminate\Support\Facades\DB::table('dispatch_issue_issue_histories')
                ->where('orders_on_hold_issue_id', $id)
                ->max('revision_no'))) + 1;
            $payload = [
                'sku' => trim($validated['sku']),
                'qty' => (float) $validated['qty'],
                'order_qty' => isset($validated['order_qty']) ? (float) $validated['order_qty'] : null,
                'parent' => isset($validated['parent']) ? trim((string) $validated['parent']) : null,
                'marketplace_1' => isset($validated['marketplace_1']) ? trim((string) $validated['marketplace_1']) : null,
                'marketplace_2' => isset($validated['marketplace_2']) ? trim((string) $validated['marketplace_2']) : null,
                'what_happened' => isset($validated['what_happened']) ? trim((string) $validated['what_happened']) : null,
                'issue' => trim($validated['issue']),
                'issue_remark' => isset($validated['issue_remark']) ? trim((string) $validated['issue_remark']) : null,
                'action_1' => isset($validated['action_1']) ? trim((string) $validated['action_1']) : null,
                'action_1_remark' => isset($validated['action_1_remark']) ? trim((string) $validated['action_1_remark']) : null,
                'replacement_tracking' => isset($validated['replacement_tracking']) ? trim((string) $validated['replacement_tracking']) : null,
                'c_action_1' => isset($validated['c_action_1']) ? trim((string) $validated['c_action_1']) : null,
                'c_action_1_remark' => isset($validated['c_action_1_remark']) ? trim((string) $validated['c_action_1_remark']) : null,
                'close_note' => isset($validated['close_note']) ? trim((string) $validated['close_note']) : null,
                'order_number' => isset($validated['order_number']) && trim((string) $validated['order_number']) !== '' ? trim((string) $validated['order_number']) : null,
                'department' => $departmentEncoded,
                'updated_at' => $now,
            ];

            \Illuminate\Support\Facades\DB::table('dispatch_issue_issues')->where('id', $id)->update($payload);

            \Illuminate\Support\Facades\DB::table('dispatch_issue_issue_histories')->insert([
                'orders_on_hold_issue_id' => $id,
                'event_type' => 'updated',
                'revision_no' => $nextRevision,
                'sku' => $payload['sku'],
                'qty' => $payload['qty'],
                'order_qty' => $payload['order_qty'],
                'parent' => $payload['parent'],
                'marketplace_1' => $payload['marketplace_1'],
                'marketplace_2' => $payload['marketplace_2'],
                'what_happened' => $payload['what_happened'],
                'issue' => $payload['issue'],
                'issue_remark' => $payload['issue_remark'],
                'action_1' => $payload['action_1'],
                'action_1_remark' => $payload['action_1_remark'],
                'replacement_tracking' => $payload['replacement_tracking'],
                'c_action_1' => $payload['c_action_1'],
                'c_action_1_remark' => $payload['c_action_1_remark'],
                'close_note' => $payload['close_note'],
                'order_number' => $payload['order_number'],
                'department' => $payload['department'],
                'created_by' => $actorName,
                'created_by_user_id' => $user?->id,
                'logged_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        return response()->json(['message' => 'Hold issue updated successfully.']);
    })->name('customer.care.orders.on.hold.issues.update');
    $archiveOrdersOnHoldIssue = function (int $id) {
        if (strtolower(trim((string) auth()->user()?->email)) !== 'president@5core.com') {
            return response()->json(['message' => 'Only president@5core.com can archive records.'], 403);
        }

        $row = \Illuminate\Support\Facades\DB::table('dispatch_issue_issues')->where('id', $id)->first();
        if (! $row) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        $user = auth()->user();
        $actorName = trim((string) ($user?->name ?? 'System'));
        if ($actorName === '') {
            $actorName = 'System';
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($id, $row, $actorName, $user) {
            $now = now();
            $nextRevision = ((int) (\Illuminate\Support\Facades\DB::table('dispatch_issue_issue_histories')
                ->where('orders_on_hold_issue_id', $id)
                ->max('revision_no'))) + 1;
            \Illuminate\Support\Facades\DB::table('dispatch_issue_issues')
                ->where('id', $id)
                ->update([
                    'is_archived' => true,
                    'archived_at' => $now,
                    'archived_by' => $actorName,
                    'updated_at' => $now,
                ]);

            \Illuminate\Support\Facades\DB::table('dispatch_issue_issue_histories')->insert([
                'orders_on_hold_issue_id' => $id,
                'event_type' => 'archived',
                'revision_no' => $nextRevision,
                'sku' => $row->sku,
                'qty' => (float) $row->qty,
                'order_qty' => $row->order_qty !== null ? (float) $row->order_qty : null,
                'parent' => $row->parent,
                'marketplace_1' => $row->marketplace_1 ?? null,
                'marketplace_2' => $row->marketplace_2 ?? null,
                'what_happened' => $row->what_happened ?? null,
                'issue' => $row->issue,
                'issue_remark' => $row->issue_remark ?? null,
                'action_1' => $row->action_1 ?? null,
                'action_1_remark' => $row->action_1_remark ?? null,
                'replacement_tracking' => $row->replacement_tracking ?? null,
                'c_action_1' => $row->c_action_1 ?? null,
                'c_action_1_remark' => $row->c_action_1_remark ?? null,
                'close_note' => $row->close_note ?? null,
                'department' => $row->department ?? null,
                'created_by' => $actorName,
                'created_by_user_id' => $user?->id,
                'logged_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        return response()->json(['message' => 'Hold issue archived successfully.']);
    };
    Route::post('/customer-care/orders-on-hold/issues/{id}/archive', $archiveOrdersOnHoldIssue)
        ->name('customer.care.orders.on.hold.issues.archive');
    // Delete is a soft archive: the record, label, options and CC history are kept.
    Route::delete('/customer-care/orders-on-hold/issues/{id}', $archiveOrdersOnHoldIssue)
        ->name('customer.care.orders.on.hold.issues.destroy');
    Route::patch('/customer-care/orders-on-hold/issues/{id}/cc-action', function (\Illuminate\Http\Request $request, int $id) {
        $validated = $request->validate(['cc_action' => 'nullable|string|max:50']);
        $allowed = ['V/U Offer', 'Refunded', 'V/U Sent'];
        $val = trim((string) ($validated['cc_action'] ?? ''));
        if ($val === '' || strcasecmp($val, 'Pending') === 0) {
            $val = null; // Pending is the default state (stored as empty)
        } elseif (! in_array($val, $allowed, true)) {
            return response()->json(['message' => 'Invalid status.'], 422);
        }

        $existing = \Illuminate\Support\Facades\DB::table('dispatch_issue_issues')
            ->where('id', $id)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->first(['id', 'cc_action_history']);

        if (! $existing) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        $history = [];
        if (! empty($existing->cc_action_history)) {
            $decoded = json_decode((string) $existing->cc_action_history, true);
            if (is_array($decoded)) {
                $history = $decoded;
            }
        }

        $user = auth()->user();
        $by = trim((string) ($user?->name ?? 'System')) ?: 'System';
        $history[] = [
            'value' => $val ?? 'Pending',
            'by' => $by,
            'at' => now()->timezone(config('app.timezone'))->format('d-m-Y H:i'),
        ];

        \Illuminate\Support\Facades\DB::table('dispatch_issue_issues')
            ->where('id', $id)
            ->update([
                'action_1' => $val,
                'cc_action_history' => json_encode($history, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);

        return response()->json([
            'message' => 'Updated.',
            'cc_action' => $val,
            'cc_action_history' => $history,
        ]);
    })->name('customer.care.orders.on.hold.issues.cc.action');
    Route::post('/customer-care/orders-on-hold/issues/{id}/label', function (\Illuminate\Http\Request $request, int $id) {
        $validated = $request->validate([
            'alternate_upgrade_done' => 'required|boolean',
            'stock_adjustment_done' => 'required|boolean',
            'refunded' => 'required|boolean',
            'label_voided' => 'required|boolean',
        ]);

        $exists = \Illuminate\Support\Facades\DB::table('dispatch_issue_issues')->where('id', $id)->exists();
        if (! $exists) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        $user = auth()->user();
        $by = trim((string) ($user?->name ?? 'System')) ?: 'System';
        $now = now();

        $label = [
            'alternate_upgrade_done' => (bool) $validated['alternate_upgrade_done'],
            'stock_adjustment_done' => (bool) $validated['stock_adjustment_done'],
            'refunded' => (bool) $validated['refunded'],
            'label_voided' => (bool) $validated['label_voided'],
        ];

        \Illuminate\Support\Facades\DB::table('orders_on_hold_labels')->updateOrInsert(
            ['issue_id' => $id],
            array_merge($label, [
                'updated_by' => $by,
                'updated_by_user_id' => $user?->id,
                'updated_at' => $now,
                'created_at' => $now,
            ])
        );

        return response()->json([
            'message' => 'Label updated.',
            'label' => $label,
            'complete' => ($label['alternate_upgrade_done'] && $label['stock_adjustment_done']) || ($label['refunded'] && $label['label_voided']),
        ]);
    })->name('customer.care.orders.on.hold.issues.label');
    Route::get('/customer-care/orders-on-hold/issues/{id}/options', function (int $id) {
        $allowedEmails = ['president@5core.com', 'mgr-operations@5core.com'];
        $canEdit = in_array(strtolower(trim((string) auth()->user()?->email)), $allowedEmails, true);

        $opt = \Illuminate\Support\Facades\DB::table('orders_on_hold_options')->where('issue_id', $id)->first();
        $variantSkus = $opt && ! empty($opt->variant_skus) ? (json_decode((string) $opt->variant_skus, true) ?: []) : [];
        $upgradeSkus = $opt && ! empty($opt->upgrade_skus) ? (json_decode((string) $opt->upgrade_skus, true) ?: []) : [];

        $enrich = function (array $skuList): array {
            $skuList = array_values(array_filter(array_map(fn ($s) => trim((string) $s), $skuList), fn ($s) => $s !== ''));
            if ($skuList === []) {
                return [];
            }
            $keys = array_map(fn ($s) => strtolower($s), $skuList);
            $placeholders = implode(',', array_fill(0, count($keys), '?'));
            $shop = \Illuminate\Support\Facades\DB::table('shopify_skus')
                ->selectRaw('LOWER(TRIM(sku)) as sku_key, COALESCE(inv, 0) as inv, image_src')
                ->whereRaw('LOWER(TRIM(sku)) IN ('.$placeholders.')', $keys)
                ->get()->keyBy('sku_key');
            $pm = \Illuminate\Support\Facades\DB::table('product_master')
                ->selectRaw('LOWER(TRIM(sku)) as sku_key, main_image, image1')
                ->whereRaw('LOWER(TRIM(sku)) IN ('.$placeholders.')', $keys)
                ->get()->keyBy('sku_key');
            $normalize = static function ($path) {
                $p = trim((string) ($path ?? ''));
                if ($p === '') {
                    return null;
                }
                if (preg_match('/^(https?:)?\/\//i', $p) || str_starts_with($p, 'data:')) {
                    return $p;
                }

                return '/'.ltrim($p, '/');
            };
            $out = [];
            foreach ($skuList as $s) {
                $k = strtolower($s);
                $out[] = [
                    'sku' => $s,
                    'inv' => isset($shop[$k]) ? (float) $shop[$k]->inv : null,
                    'image_url' => $normalize($shop[$k]->image_src ?? null)
                        ?? $normalize($pm[$k]->main_image ?? null)
                        ?? $normalize($pm[$k]->image1 ?? null),
                ];
            }

            return $out;
        };

        return response()->json([
            'can_edit' => $canEdit,
            'no_options' => (bool) ($opt->no_options ?? false),
            'variants' => $enrich($variantSkus),
            'upgrades' => $enrich($upgradeSkus),
        ]);
    })->name('customer.care.orders.on.hold.issues.options.show');
    Route::post('/customer-care/orders-on-hold/issues/{id}/options', function (\Illuminate\Http\Request $request, int $id) {
        $allowedEmails = ['president@5core.com', 'mgr-operations@5core.com'];
        $user = auth()->user();
        if (! in_array(strtolower(trim((string) $user?->email)), $allowedEmails, true)) {
            return response()->json(['message' => 'You are not authorised to edit options.'], 403);
        }

        $validated = $request->validate([
            'variant_skus' => 'nullable|array',
            'variant_skus.*' => 'string|max:255',
            'upgrade_skus' => 'nullable|array',
            'upgrade_skus.*' => 'string|max:255',
            'no_options' => 'nullable|boolean',
        ]);

        $exists = \Illuminate\Support\Facades\DB::table('dispatch_issue_issues')->where('id', $id)->exists();
        if (! $exists) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        $clean = function ($arr) {
            $arr = is_array($arr) ? $arr : [];
            $out = [];
            foreach ($arr as $s) {
                $s = trim((string) $s);
                if ($s !== '' && ! in_array($s, $out, true)) {
                    $out[] = $s;
                }
            }

            return array_values($out);
        };
        $noOptions = (bool) ($validated['no_options'] ?? false);
        // "No options" is mutually exclusive with adding variant/upgrade SKUs.
        $variantSkus = $noOptions ? [] : $clean($validated['variant_skus'] ?? []);
        $upgradeSkus = $noOptions ? [] : $clean($validated['upgrade_skus'] ?? []);

        $by = trim((string) ($user?->name ?? 'System')) ?: 'System';
        $now = now();

        \Illuminate\Support\Facades\DB::table('orders_on_hold_options')->updateOrInsert(
            ['issue_id' => $id],
            [
                'variant_skus' => json_encode($variantSkus, JSON_UNESCAPED_UNICODE),
                'upgrade_skus' => json_encode($upgradeSkus, JSON_UNESCAPED_UNICODE),
                'no_options' => $noOptions,
                'updated_by' => $by,
                'updated_by_user_id' => $user?->id,
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );

        return response()->json([
            'message' => 'Options updated.',
            'options' => [
                'variant_skus' => $variantSkus,
                'upgrade_skus' => $upgradeSkus,
                'no_options' => $noOptions,
            ],
        ]);
    })->name('customer.care.orders.on.hold.issues.options');

    Route::post('/customer-care/orders-on-hold/import-csv', function (\Illuminate\Http\Request $request) use ($holdBoardDepartment) {
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:2048']);
        $file = $request->file('file');
        $handle = fopen($file->getRealPath(), 'r');
        $headers = null;
        $inserted = 0;
        $skipped = 0;
        $errors = [];
        $user = auth()->user();
        $createdBy = trim((string) ($user?->name ?? 'System')) ?: 'System';
        $boardDepartment = $holdBoardDepartment();
        $map = ['sku' => ['sku'], 'qty' => ['qty', 'quantity'], 'order_qty' => ['order_qty', 'order qty'], 'parent' => ['parent'], 'marketplace_1' => ['marketplace_1', 'mkt1'], 'marketplace_2' => ['marketplace_2', 'mkt2'], 'what_happened' => ['what_happened', 'what?', 'what happened'], 'action_1' => ['action_1', 'action', 'action 1'], 'action_1_remark' => ['action_1_remark', 'action remark'], 'replacement_tracking' => ['replacement_tracking', 'replacement tracking'], 'issue' => ['issue', 'root_cause_found', 'root cause found'], 'issue_remark' => ['issue_remark', 'root cause remark'], 'c_action_1' => ['c_action_1', 'root_cause_fixed', 'root cause fixed'], 'c_action_1_remark' => ['c_action_1_remark', 'root cause fixed remark']];
        while (($row = fgetcsv($handle)) !== false) {
            if ($headers === null) {
                $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $row);

                continue;
            }
            if (! array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }
            $data = array_combine($headers, array_pad($row, count($headers), ''));
            $get = function ($f) use ($data, $map) {
                foreach ($map[$f] ?? [$f] as $a) {
                    if (array_key_exists($a, $data) && trim((string) $data[$a]) !== '') {
                        return trim((string) $data[$a]);
                    }
                }

                return null;
            };
            $sku = $get('sku');
            if (! $sku) {
                $skipped++;
                $errors[] = 'Row skipped: SKU empty.';

                continue;
            }
            $qty = $get('qty');
            if ($qty === null || ! is_numeric($qty)) {
                $skipped++;
                $errors[] = "Row skipped (SKU=$sku): invalid QTY.";

                continue;
            }
            $issue = $get('issue');
            if (! $issue) {
                $skipped++;
                $errors[] = "Row skipped (SKU=$sku): Root Cause Found required.";

                continue;
            }
            try {
                $now = now();
                $payload = ['sku' => $sku, 'qty' => (float) $qty, 'order_qty' => $get('order_qty') !== null ? (float) $get('order_qty') : null, 'parent' => $get('parent'), 'marketplace_1' => $get('marketplace_1'), 'marketplace_2' => $get('marketplace_2'), 'what_happened' => $get('what_happened'), 'issue' => $issue, 'issue_remark' => $get('issue_remark'), 'action_1' => $get('action_1'), 'action_1_remark' => $get('action_1_remark'), 'replacement_tracking' => $get('replacement_tracking'), 'c_action_1' => $get('c_action_1'), 'c_action_1_remark' => $get('c_action_1_remark'), 'department' => \App\Support\CustomerCareDepartments::encode([$boardDepartment]), 'created_by' => $createdBy, 'created_by_user_id' => $user?->id, 'created_at' => $now, 'updated_at' => $now];
                \Illuminate\Support\Facades\DB::transaction(function () use ($payload, $now) {
                    $id = \Illuminate\Support\Facades\DB::table('dispatch_issue_issues')->insertGetId($payload);
                    \Illuminate\Support\Facades\DB::table('dispatch_issue_issue_histories')->insert(array_merge($payload, ['orders_on_hold_issue_id' => $id, 'event_type' => 'created', 'revision_no' => 0, 'logged_at' => $now]));
                });
                $inserted++;
            } catch (\Throwable $e) {
                $skipped++;
                $errors[] = "Row failed (SKU=$sku): ".$e->getMessage();
            }
        }
        fclose($handle);

        return response()->json(['message' => "{$inserted} record(s) imported, {$skipped} skipped.", 'inserted' => $inserted, 'skipped' => $skipped, 'errors' => array_slice($errors, 0, 20)]);
    })->name('customer.care.orders.on.hold.issues.import');
    Route::get('/customer-care/label-issues', [\App\Http\Controllers\CustomerCare\LabelIssuesController::class, 'index'])
        ->name('customer.care.label.issues');
    Route::get('/customer-care/label-issues/sku-details', [\App\Http\Controllers\CustomerCare\LabelIssuesController::class, 'skuDetails'])
        ->name('customer.care.label.issues.sku.details');
    Route::get('/customer-care/label-issues/issues', [\App\Http\Controllers\CustomerCare\LabelIssuesController::class, 'issuesIndex'])
        ->name('customer.care.label.issues.list.index');
    Route::get('/customer-care/label-issues/history', [\App\Http\Controllers\CustomerCare\LabelIssuesController::class, 'historyIndex'])
        ->name('customer.care.label.issues.history.index');
    Route::post('/customer-care/label-issues/issues', [\App\Http\Controllers\CustomerCare\LabelIssuesController::class, 'store'])
        ->name('customer.care.label.issues.list.store');
    Route::put('/customer-care/label-issues/issues/{id}', [\App\Http\Controllers\CustomerCare\LabelIssuesController::class, 'update'])
        ->name('customer.care.label.issues.list.update');
    Route::post('/customer-care/label-issues/issues/{id}/archive', [\App\Http\Controllers\CustomerCare\LabelIssuesController::class, 'archive'])
        ->name('customer.care.label.issues.list.archive');
    Route::patch('/customer-care/label-issues/issues/{id}/total-loss', [\App\Http\Controllers\CustomerCare\LabelIssuesController::class, 'updateTotalLoss'])
        ->name('customer.care.label.issues.list.patch.total.loss');
    Route::get('/customer-care/label-issues/dropdown-options', [\App\Http\Controllers\CustomerCare\LabelIssuesController::class, 'dropdownOptionsIndex'])
        ->name('customer.care.label.issues.dropdown.options.index');
    Route::post('/customer-care/label-issues/dropdown-options', [\App\Http\Controllers\CustomerCare\LabelIssuesController::class, 'dropdownOptionsStore'])
        ->name('customer.care.label.issues.dropdown.options.store');
    Route::post('/customer-care/label-issues/dropdown-options/delete', [\App\Http\Controllers\CustomerCare\LabelIssuesController::class, 'dropdownOptionsDelete'])
        ->name('customer.care.label.issues.dropdown.options.delete');

    Route::get('/customer-care/all-issues', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'index'])
        ->name('customer.care.dispatch.issues');
    Route::get('/customer-care/dispatch', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'dispatchIssueBoard'])
        ->name('customer.care.dispatch.board');
    Route::get('/customer-care/dispatch-issues-only', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'dispatchOnlyBoard'])
        ->name('customer.care.dispatch.issues.only');
    Route::get('/customer-care/carrier-and-claim', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'carrierAndClaimBoard'])
        ->name('customer.care.dispatch.carrier.and.claim');
    Route::get('/customer-care/carrier-issue', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'carrierIssueBoard'])
        ->name('customer.care.dispatch.carrier.issue');
    Route::get('/customer-care/chargeback-issues', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'chargebackBoard'])
        ->name('customer.care.dispatch.chargeback.issues');
    Route::get('/customer-care/shipping-issues-label', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'shippingIssuesLabelBoard'])
        ->name('customer.care.shipping.issues.label');
    Route::get('/customer-care/listing-errors-issues', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'listingErrorsBoard'])
        ->name('customer.care.listing.errors.issues');
    Route::get('/customer-care/pricing-issues', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'pricingIssuesBoard'])
        ->name('customer.care.pricing.issues');
    Route::permanentRedirect('/customer-care/dispatch-issue', '/customer-care/all-issues');
    Route::get('/customer-care/all-issues/sku-details', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'skuDetails'])
        ->name('customer.care.dispatch.issues.sku.details');
    Route::get('/customer-care/all-issues/replacement-sku-details', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'replacementSkuDetails'])
        ->name('customer.care.dispatch.issues.replacement.sku.details');
    Route::get('/customer-care/all-issues/issues', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'issuesIndex'])
        ->name('customer.care.dispatch.issues.list.index');
    Route::get('/customer-care/all-issues/l30-loss', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'l30Loss'])
        ->name('customer.care.dispatch.issues.l30.loss');
    Route::get('/customer-care/all-issues/l30-issues', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'l30Issues'])
        ->name('customer.care.dispatch.issues.l30.issues');
    Route::get('/customer-care/all-issues/history', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'historyIndex'])
        ->name('customer.care.dispatch.issues.history.index');
    // Per-row history endpoint backing the row-wise "History" button on the
    // All Issues table. Returns every history event for this issue plus its
    // dept-split siblings (rows sharing the same group_id + SKU).
    Route::get('/customer-care/all-issues/issues/{id}/history', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'rowHistoryIndex'])
        ->whereNumber('id')
        ->name('customer.care.dispatch.issues.row.history');
    Route::get('/customer-care/all-issues/activity', [\App\Http\Controllers\CustomerCare\IssueActivityController::class, 'history'])
        ->name('customer.care.dispatch.issues.activity');
    Route::get('/customer-care/all-issues/archive-log', [\App\Http\Controllers\CustomerCare\IssueActivityController::class, 'archive'])
        ->name('customer.care.dispatch.issues.archive.log');
    Route::post('/customer-care/all-issues/issues', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'store'])
        ->middleware(\App\Http\Middleware\LogIssueActivity::class)->name('customer.care.dispatch.issues.list.store');
    Route::put('/customer-care/all-issues/issues/{id}', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'update'])
        ->middleware(\App\Http\Middleware\LogIssueActivity::class)->name('customer.care.dispatch.issues.list.update');
    Route::patch('/customer-care/all-issues/issues/{id}/claim-filed', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'updateClaimFiled'])
        ->middleware(\App\Http\Middleware\LogIssueActivity::class)->name('customer.care.dispatch.issues.list.patch.claim.filed');
    Route::patch('/customer-care/all-issues/issues/{id}/claimable', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'updateClaimable'])
        ->middleware(\App\Http\Middleware\LogIssueActivity::class)->name('customer.care.dispatch.issues.list.patch.claimable');
    Route::patch('/customer-care/all-issues/issues/{id}/claimable-remark', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'updateClaimableRemark'])
        ->middleware(\App\Http\Middleware\LogIssueActivity::class)->name('customer.care.dispatch.issues.list.patch.claimable.remark');
    Route::patch('/customer-care/all-issues/issues/{id}/nfe', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'updateNfe'])
        ->middleware(\App\Http\Middleware\LogIssueActivity::class)->name('customer.care.dispatch.issues.list.patch.nfe');
    Route::patch('/customer-care/all-issues/issues/{id}/resolved', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'updateResolved'])
        ->middleware(\App\Http\Middleware\LogIssueActivity::class)->name('customer.care.dispatch.issues.list.patch.resolved');
    Route::patch('/customer-care/all-issues/issues/{id}/amp-usd', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'updateAmpUsd'])
        ->middleware(\App\Http\Middleware\LogIssueActivity::class)->name('customer.care.dispatch.issues.list.patch.amp.usd');
    Route::patch('/customer-care/all-issues/issues/{id}/amt-rec', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'updateAmtRec'])
        ->middleware(\App\Http\Middleware\LogIssueActivity::class)->name('customer.care.dispatch.issues.list.patch.amt.rec');
    Route::patch('/customer-care/all-issues/issues/{id}/total-loss', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'updateTotalLoss'])
        ->middleware(\App\Http\Middleware\LogIssueActivity::class)->name('customer.care.dispatch.issues.list.patch.total.loss');
    Route::patch('/customer-care/all-issues/issues/{id}/claim-received', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'updateClaimReceived'])
        ->middleware(\App\Http\Middleware\LogIssueActivity::class)->name('customer.care.dispatch.issues.list.patch.claim.received');
    Route::patch('/customer-care/all-issues/issues/{id}/issue-carrier', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'updateIssueCarrier'])
        ->middleware(\App\Http\Middleware\LogIssueActivity::class)->name('customer.care.dispatch.issues.list.patch.issue.carrier');
    Route::get('/customer-care/all-issues/claims-stats', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'claimsStats'])
        ->name('customer.care.dispatch.issues.claims.stats');
    Route::get('/customer-care/all-issues/claims-ledger', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'claimsLedger'])
        ->name('customer.care.dispatch.issues.claims.ledger');
    Route::get('/customer-care/all-issues/incentive-history', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'incentiveHistory'])
        ->name('customer.care.dispatch.issues.incentive.history');
    Route::post('/customer-care/all-issues/issues/{id}/archive', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'archive'])
        ->middleware(\App\Http\Middleware\LogIssueActivity::class)->name('customer.care.dispatch.issues.list.archive');
    // Permanent delete (row + history). Server-side restricted to the
    // operations manager account ("Hritiksha" / mgr-operations@5core.com).
    Route::delete('/customer-care/all-issues/issues/{id}', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'destroy'])
        ->whereNumber('id')
        ->middleware(\App\Http\Middleware\LogIssueActivity::class)->name('customer.care.dispatch.issues.list.destroy');
    Route::get('/customer-care/all-issues/dropdown-options', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'dropdownOptionsIndex'])
        ->name('customer.care.dispatch.issues.dropdown.options.index');
    Route::post('/customer-care/all-issues/dropdown-options', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'dropdownOptionsStore'])
        ->name('customer.care.dispatch.issues.dropdown.options.store');
    Route::post('/customer-care/all-issues/dropdown-options/delete', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'dropdownOptionsDelete'])
        ->name('customer.care.dispatch.issues.dropdown.options.delete');
    /* Legacy /customer-care/dispatch-issues/* URLs → /customer-care/all-issues/* (308 preserves POST method) */
    Route::any('/customer-care/dispatch-issues/{path?}', function (?string $path = null) {
        $target = '/customer-care/all-issues';
        if ($path !== null && $path !== '') {
            $target .= '/'.$path;
        }

        return redirect($target, 308);
    })->where('path', '.*');
    Route::get('/customer-care/listing-issue', [\App\Http\Controllers\CustomerCare\ListingIssueController::class, 'index'])
        ->name('customer.care.listing.issue');
    Route::get('/customer-care/listing-issue/sku-details', [\App\Http\Controllers\CustomerCare\ListingIssueController::class, 'skuDetails'])
        ->name('customer.care.listing.issue.sku.details');
    Route::get('/customer-care/listing-issue/issues', [\App\Http\Controllers\CustomerCare\ListingIssueController::class, 'issuesIndex'])
        ->name('customer.care.listing.issue.issues.index');
    Route::get('/customer-care/listing-issue/history', [\App\Http\Controllers\CustomerCare\ListingIssueController::class, 'historyIndex'])
        ->name('customer.care.listing.issue.history.index');
    Route::post('/customer-care/listing-issue/issues', [\App\Http\Controllers\CustomerCare\ListingIssueController::class, 'store'])
        ->name('customer.care.listing.issue.issues.store');
    Route::put('/customer-care/listing-issue/issues/{id}', [\App\Http\Controllers\CustomerCare\ListingIssueController::class, 'update'])
        ->name('customer.care.listing.issue.issues.update');
    Route::post('/customer-care/listing-issue/issues/{id}/archive', [\App\Http\Controllers\CustomerCare\ListingIssueController::class, 'archive'])
        ->name('customer.care.listing.issue.issues.archive');
    Route::patch('/customer-care/listing-issue/issues/{id}/total-loss', [\App\Http\Controllers\CustomerCare\ListingIssueController::class, 'updateTotalLoss'])
        ->name('customer.care.listing.issue.issues.patch.total.loss');
    Route::get('/customer-care/listing-issue/dropdown-options', [\App\Http\Controllers\CustomerCare\ListingIssueController::class, 'dropdownOptionsIndex'])
        ->name('customer.care.listing.issue.dropdown.options.index');
    Route::post('/customer-care/listing-issue/dropdown-options', [\App\Http\Controllers\CustomerCare\ListingIssueController::class, 'dropdownOptionsStore'])
        ->name('customer.care.listing.issue.dropdown.options.store');
    Route::post('/customer-care/listing-issue/dropdown-options/delete', [\App\Http\Controllers\CustomerCare\ListingIssueController::class, 'dropdownOptionsDelete'])
        ->name('customer.care.listing.issue.dropdown.options.delete');

    Route::get('/customer-care/c-care-issues', [\App\Http\Controllers\CustomerCare\CCareIssuesController::class, 'index'])
        ->name('customer.care.c.care.issues');
    Route::get('/customer-care/c-care-issues/sku-details', [\App\Http\Controllers\CustomerCare\CCareIssuesController::class, 'skuDetails'])
        ->name('customer.care.c.care.issues.sku.details');
    Route::get('/customer-care/c-care-issues/issues', [\App\Http\Controllers\CustomerCare\CCareIssuesController::class, 'issuesIndex'])
        ->name('customer.care.c.care.issues.list.index');
    Route::get('/customer-care/c-care-issues/history', [\App\Http\Controllers\CustomerCare\CCareIssuesController::class, 'historyIndex'])
        ->name('customer.care.c.care.issues.history.index');
    Route::post('/customer-care/c-care-issues/issues', [\App\Http\Controllers\CustomerCare\CCareIssuesController::class, 'store'])
        ->name('customer.care.c.care.issues.list.store');
    Route::put('/customer-care/c-care-issues/issues/{id}', [\App\Http\Controllers\CustomerCare\CCareIssuesController::class, 'update'])
        ->name('customer.care.c.care.issues.list.update');
    Route::post('/customer-care/c-care-issues/issues/{id}/archive', [\App\Http\Controllers\CustomerCare\CCareIssuesController::class, 'archive'])
        ->name('customer.care.c.care.issues.list.archive');
    Route::patch('/customer-care/c-care-issues/issues/{id}/total-loss', [\App\Http\Controllers\CustomerCare\CCareIssuesController::class, 'updateTotalLoss'])
        ->name('customer.care.c.care.issues.list.patch.total.loss');
    Route::get('/customer-care/c-care-issues/dropdown-options', [\App\Http\Controllers\CustomerCare\CCareIssuesController::class, 'dropdownOptionsIndex'])
        ->name('customer.care.c.care.issues.dropdown.options.index');
    Route::post('/customer-care/c-care-issues/dropdown-options', [\App\Http\Controllers\CustomerCare\CCareIssuesController::class, 'dropdownOptionsStore'])
        ->name('customer.care.c.care.issues.dropdown.options.store');
    Route::post('/customer-care/c-care-issues/dropdown-options/delete', [\App\Http\Controllers\CustomerCare\CCareIssuesController::class, 'dropdownOptionsDelete'])
        ->name('customer.care.c.care.issues.dropdown.options.delete');

    Route::get('/customer-care/other-issues', [\App\Http\Controllers\CustomerCare\OtherIssuesController::class, 'index'])
        ->name('customer.care.other.issues');
    Route::get('/customer-care/other-issues/sku-details', [\App\Http\Controllers\CustomerCare\OtherIssuesController::class, 'skuDetails'])
        ->name('customer.care.other.issues.sku.details');
    Route::get('/customer-care/other-issues/issues', [\App\Http\Controllers\CustomerCare\OtherIssuesController::class, 'issuesIndex'])
        ->name('customer.care.other.issues.list.index');
    Route::get('/customer-care/other-issues/history', [\App\Http\Controllers\CustomerCare\OtherIssuesController::class, 'historyIndex'])
        ->name('customer.care.other.issues.history.index');
    Route::post('/customer-care/other-issues/issues', [\App\Http\Controllers\CustomerCare\OtherIssuesController::class, 'store'])
        ->name('customer.care.other.issues.list.store');
    Route::put('/customer-care/other-issues/issues/{id}', [\App\Http\Controllers\CustomerCare\OtherIssuesController::class, 'update'])
        ->name('customer.care.other.issues.list.update');
    Route::post('/customer-care/other-issues/issues/{id}/archive', [\App\Http\Controllers\CustomerCare\OtherIssuesController::class, 'archive'])
        ->name('customer.care.other.issues.list.archive');
    Route::patch('/customer-care/other-issues/issues/{id}/total-loss', [\App\Http\Controllers\CustomerCare\OtherIssuesController::class, 'updateTotalLoss'])
        ->name('customer.care.other.issues.list.patch.total.loss');
    Route::get('/customer-care/other-issues/dropdown-options', [\App\Http\Controllers\CustomerCare\OtherIssuesController::class, 'dropdownOptionsIndex'])
        ->name('customer.care.other.issues.dropdown.options.index');
    Route::post('/customer-care/other-issues/dropdown-options', [\App\Http\Controllers\CustomerCare\OtherIssuesController::class, 'dropdownOptionsStore'])
        ->name('customer.care.other.issues.dropdown.options.store');
    Route::post('/customer-care/other-issues/dropdown-options/delete', [\App\Http\Controllers\CustomerCare\OtherIssuesController::class, 'dropdownOptionsDelete'])
        ->name('customer.care.other.issues.dropdown.options.delete');

    Route::redirect('/customer-care/qc-and-packing', '/customer-care/qc-packing')->name('customer.care.qc.and.packing');
    Route::get('/customer-care/qc-packing', function () {
        $marketplaces = \Illuminate\Support\Facades\DB::table('marketplace_percentages')
            ->whereNotNull('marketplace')
            ->where('marketplace', '!=', '')
            ->orderBy('marketplace')
            ->pluck('marketplace')
            ->map(fn ($m) => trim((string) $m))
            ->filter()
            ->unique()
            ->values();

        return view('customer-care.qc_packing_tabulator', compact('marketplaces'));
    })->name('customer.care.qc.packing');
    Route::get('/customer-care/qc-issues-supplier-wise', [\App\Http\Controllers\CustomerCare\QcIssuesSupplierWiseController::class, 'index'])
        ->name('customer.care.qc.issues.supplier.wise');
    Route::get('/customer-care/qc-issues-supplier-wise/data', [\App\Http\Controllers\CustomerCare\QcIssuesSupplierWiseController::class, 'data'])
        ->name('customer.care.qc.issues.supplier.wise.data');
    Route::post('/customer-care/qc-issues-supplier-wise/active', [\App\Http\Controllers\CustomerCare\QcIssuesSupplierWiseController::class, 'setActive'])
        ->name('customer.care.qc.issues.supplier.wise.active');
    Route::get('/customer-care/qc-issues-supplier-wise/summary/{mode}', [\App\Http\Controllers\CustomerCare\QcIssuesSummaryController::class, 'page'])
        ->where('mode', 'sku|parent')->name('customer.care.qc.issues.summary');
    Route::get('/customer-care/qc-issues-supplier-wise/summary/{mode}/data', [\App\Http\Controllers\CustomerCare\QcIssuesSummaryController::class, 'data'])
        ->where('mode', 'sku|parent')->name('customer.care.qc.issues.summary.data');
    Route::post('/customer-care/qc-issues-supplier-wise/summary/{mode}/common-issue', [\App\Http\Controllers\CustomerCare\QcIssuesSummaryController::class, 'addCommonIssue'])
        ->where('mode', 'sku|parent')->name('customer.care.qc.issues.summary.common.add');
    Route::delete('/customer-care/qc-issues-supplier-wise/summary/{mode}/common-issue/{id}', [\App\Http\Controllers\CustomerCare\QcIssuesSummaryController::class, 'removeCommonIssue'])
        ->where('mode', 'sku|parent')->name('customer.care.qc.issues.summary.common.remove');
    Route::get('/customer-care/qc-issues-supplier-wise/archived', [\App\Http\Controllers\CustomerCare\QcIssuesSupplierWiseController::class, 'archived'])
        ->name('customer.care.qc.issues.supplier.wise.archived');
    Route::post('/customer-care/qc-issues-supplier-wise/issues/{id}/ignore', [\App\Http\Controllers\CustomerCare\QcIssuesSupplierWiseController::class, 'ignoreIssue'])
        ->name('customer.care.qc.issues.supplier.wise.issue.ignore');
    Route::post('/customer-care/qc-issues-supplier-wise/issues/ignore-bulk', [\App\Http\Controllers\CustomerCare\QcIssuesSupplierWiseController::class, 'ignoreBulk'])
        ->name('customer.care.qc.issues.supplier.wise.issues.ignore.bulk');
    Route::post('/customer-care/qc-issues-supplier-wise/issues/archive-bulk', [\App\Http\Controllers\CustomerCare\QcIssuesSupplierWiseController::class, 'archiveBulk'])
        ->name('customer.care.qc.issues.supplier.wise.issues.archive.bulk');
    Route::put('/customer-care/qc-issues-supplier-wise/issues/{id}', [\App\Http\Controllers\CustomerCare\QcIssuesSupplierWiseController::class, 'updateIssue'])
        ->name('customer.care.qc.issues.supplier.wise.issue.update');
    Route::post('/customer-care/qc-issues-supplier-wise/issues/{id}/archive', [\App\Http\Controllers\CustomerCare\QcIssuesSupplierWiseController::class, 'archiveIssue'])
        ->name('customer.care.qc.issues.supplier.wise.issue.archive');
    Route::get('/customer-care/qc-issues-supplier-wise/complaint/draft', [\App\Http\Controllers\CustomerCare\QcIssuesComplaintController::class, 'draft'])
        ->name('customer.care.qc.issues.complaint.draft');
    Route::post('/customer-care/qc-issues-supplier-wise/complaint/refresh', [\App\Http\Controllers\CustomerCare\QcIssuesComplaintController::class, 'refresh'])
        ->name('customer.care.qc.issues.complaint.refresh');
    Route::post('/customer-care/qc-issues-supplier-wise/complaint/send', [\App\Http\Controllers\CustomerCare\QcIssuesComplaintController::class, 'send'])
        ->name('customer.care.qc.issues.complaint.send');
    Route::get('/customer-care/qc-and-packing/sku-details', function (\Illuminate\Http\Request $request) {
        $sku = trim((string) $request->query('sku', ''));
        if ($sku === '') {
            return response()->json(['found' => false, 'message' => 'SKU is required.'], 422);
        }

        $row = \Illuminate\Support\Facades\DB::table('product_master as pm')
            ->selectRaw('pm.id, pm.sku, pm.parent, pm.Values as values_json, pm.main_image, pm.image1')
            ->whereRaw('LOWER(TRIM(pm.sku)) = ?', [strtolower($sku)])
            ->first();

        if (! $row) {
            return response()->json(['found' => false, 'message' => 'SKU not found.']);
        }

        $shopify = \Illuminate\Support\Facades\DB::table('shopify_skus')
            ->selectRaw('COALESCE(inv, 0) as qty, image_src')
            ->whereRaw('LOWER(TRIM(sku)) = ?', [strtolower((string) $row->sku)])
            ->first();

        $normalizeImage = static function ($path) {
            $p = trim((string) ($path ?? ''));
            if ($p === '') {
                return null;
            }
            if (preg_match('/^(https?:)?\/\//i', $p) || str_starts_with($p, 'data:')) {
                return $p;
            }

            return '/'.ltrim($p, '/');
        };

        $values = [];
        if (isset($row->values_json) && is_string($row->values_json) && trim($row->values_json) !== '') {
            $decoded = json_decode($row->values_json, true);
            if (is_array($decoded)) {
                $values = $decoded;
            }
        }

        $imageUrl = $normalizeImage($shopify?->image_src)
            ?? $normalizeImage($values['image_path'] ?? null)
            ?? $normalizeImage($row->main_image ?? null)
            ?? $normalizeImage($row->image1 ?? null);

        $productMasterId = (int) ($row->id ?? 0) ?: null;
        $instructionsItemPkg = '';
        if ($productMasterId && \Illuminate\Support\Facades\Schema::hasTable('instructions_item_pkg')) {
            $pkg = \Illuminate\Support\Facades\DB::table('instructions_item_pkg')
                ->where('product_master_id', $productMasterId)
                ->value('instructions');
            if ($pkg !== null) {
                $instructionsItemPkg = mb_substr((string) $pkg, 0, 2000);
            }
        }

        $qcEnhance = ['issue' => '', 'action_req' => '', 'status_remark' => ''];
        if (\Illuminate\Support\Facades\Schema::hasTable('quality_enhance')) {
            $qe = \Illuminate\Support\Facades\DB::table('quality_enhance')
                ->whereRaw('LOWER(TRIM(sku)) = ?', [strtolower((string) $row->sku)])
                ->value('values');
            if (is_string($qe) && trim($qe) !== '') {
                $decodedQe = json_decode($qe, true);
                if (is_array($decodedQe)) {
                    $qcEnhance = [
                        'issue' => (string) ($decodedQe['issue'] ?? ''),
                        'action_req' => (string) ($decodedQe['action_req'] ?? ''),
                        'status_remark' => (string) ($decodedQe['status_remark'] ?? ''),
                    ];
                }
            }
        }

        return response()->json([
            'found' => true,
            'sku' => $row->sku,
            'parent' => $row->parent,
            'qty' => (float) ($shopify?->qty ?? 0),
            'image_url' => $imageUrl,
            'product_master_id' => $productMasterId,
            'ctn_instructions' => isset($values['ctn_instructions'])
                ? mb_substr((string) $values['ctn_instructions'], 0, 100)
                : '',
            'instructions_item_pkg' => $instructionsItemPkg,
            'qc_enhance_issue' => $qcEnhance['issue'],
            'qc_enhance_action_req' => $qcEnhance['action_req'],
            'qc_enhance_status_remark' => $qcEnhance['status_remark'],
        ]);
    })->name('customer.care.qc.and.packing.sku.details');
    Route::get('/customer-care/qc-and-packing/issues', function () {
        \App\Support\CustomerCareIssueFanout::ensureForDepartments(['QC', 'Packaging']);
        $qcIssueCols = [
            'id',
            'sku',
            'qty',
            'order_qty',
            'parent',
            'marketplace_1',
            'marketplace_2',
            'what_happened',
            'issue',
            'issue_remark',
            'action_1',
            'action_1_remark',
            'replacement_tracking',
            'c_action_1',
            'c_action_1_remark',
            'close_note',
            'department',
            'created_by',
            'created_at',
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('qc_and_packing_issues', 'total_loss')) {
            $qcIssueCols[] = 'total_loss';
        }
        $rows = \Illuminate\Support\Facades\DB::table('qc_and_packing_issues')
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get($qcIssueCols);

        $skus = $rows->map(fn ($r) => strtoupper(trim((string) ($r->sku ?? ''))))->filter()->unique()->values()->all();
        $productMap = [];
        if ($skus !== []) {
            $placeholders = implode(',', array_fill(0, count($skus), '?'));
            $pRows = \Illuminate\Support\Facades\DB::table('product_master')
                ->select('id', 'sku', 'Values')
                ->whereRaw("UPPER(TRIM(sku)) IN ({$placeholders})", $skus)
                ->get();
            foreach ($pRows as $p) {
                $productMap[strtoupper(trim((string) $p->sku))] = $p;
            }
        }

        $instrPkgByProductId = [];
        if ($productMap !== [] && \Illuminate\Support\Facades\Schema::hasTable('instructions_item_pkg')) {
            $productIds = collect($productMap)->pluck('id')->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
            if ($productIds !== []) {
                $pkgRows = \Illuminate\Support\Facades\DB::table('instructions_item_pkg')
                    ->whereIn('product_master_id', $productIds)
                    ->get(['product_master_id', 'instructions']);
                foreach ($pkgRows as $pkgRow) {
                    $instrPkgByProductId[(int) $pkgRow->product_master_id] = mb_substr((string) ($pkgRow->instructions ?? ''), 0, 2000);
                }
            }
        }

        $qcEnhanceBySku = [];
        if ($skus !== [] && \Illuminate\Support\Facades\Schema::hasTable('quality_enhance')) {
            $placeholders = implode(',', array_fill(0, count($skus), '?'));
            $qeRows = \Illuminate\Support\Facades\DB::table('quality_enhance')
                ->select('sku', 'values')
                ->whereRaw("UPPER(TRIM(sku)) IN ({$placeholders})", $skus)
                ->get();
            foreach ($qeRows as $qeRow) {
                $decodedQe = json_decode($qeRow->values ?? '', true);
                if (! is_array($decodedQe)) {
                    $decodedQe = [];
                }
                $qcEnhanceBySku[strtoupper(trim((string) $qeRow->sku))] = [
                    'issue' => (string) ($decodedQe['issue'] ?? ''),
                    'action_req' => (string) ($decodedQe['action_req'] ?? ''),
                    'status_remark' => (string) ($decodedQe['status_remark'] ?? ''),
                ];
            }
        }

        $tz = config('app.timezone');
        $data = $rows->map(function ($row) use ($tz, $productMap, $instrPkgByProductId, $qcEnhanceBySku) {
            $k = strtoupper(trim((string) ($row->sku ?? '')));
            $productMasterId = null;
            $ctnInstructions = '';
            $instructionsItemPkg = '';
            if (isset($productMap[$k])) {
                $p = $productMap[$k];
                $productMasterId = (int) $p->id;
                $vals = json_decode($p->Values ?? '', true);
                if (is_array($vals) && isset($vals['ctn_instructions'])) {
                    $ctnInstructions = mb_substr((string) $vals['ctn_instructions'], 0, 100);
                }
                $instructionsItemPkg = $instrPkgByProductId[$productMasterId] ?? '';
            }
            $qe = $qcEnhanceBySku[$k] ?? ['issue' => '', 'action_req' => '', 'status_remark' => ''];

            return [
                'id' => (int) $row->id,
                'sku' => $row->sku,
                'qty' => (float) $row->qty,
                'order_qty' => $row->order_qty !== null ? (float) $row->order_qty : null,
                'parent' => $row->parent,
                'marketplace_1' => $row->marketplace_1,
                'marketplace_2' => $row->marketplace_2,
                'what_happened' => $row->what_happened,
                'issue' => $row->issue,
                'issue_remark' => $row->issue_remark,
                'action_1' => $row->action_1,
                'action_1_remark' => $row->action_1_remark,
                'replacement_tracking' => $row->replacement_tracking,
                'c_action_1' => $row->c_action_1,
                'c_action_1_remark' => $row->c_action_1_remark,
                'close_note' => $row->close_note,
                'total_loss' => isset($row->total_loss) && $row->total_loss !== null ? (float) $row->total_loss : null,
                'department' => $row->department ?? null,
                'created_by' => $row->created_by,
                'created_at' => $row->created_at,
                'created_at_display' => $row->created_at
                    ? \Carbon\Carbon::parse($row->created_at)->timezone($tz)->format('d-m-Y H:i')
                    : '',
                'product_master_id' => $productMasterId,
                'ctn_instructions' => $ctnInstructions,
                'instructions_item_pkg' => $instructionsItemPkg,
                'qc_enhance_issue' => $qe['issue'],
                'qc_enhance_action_req' => $qe['action_req'],
                'qc_enhance_status_remark' => $qe['status_remark'],
            ];
        })->values()->all();

        $data = app(\App\Http\Controllers\CustomerCare\QcAndPackingController::class)->attachImages($data);

        return response()->json(['data' => $data]);
    })->name('customer.care.qc.and.packing.issues.index');
    Route::get('/customer-care/qc-and-packing/what-happened-by-sku', [\App\Http\Controllers\CustomerCare\QcAndPackingController::class, 'whatHappenedBySku'])->name('customer.care.qc.and.packing.what.happened');
    Route::get('/customer-care/qc-and-packing/sales-12m', [\App\Http\Controllers\CustomerCare\QcAndPackingController::class, 'sales12Months'])->name('customer.care.qc.and.packing.sales.12m');
    Route::get('/customer-care/qc-and-packing/history', function () {
        $rows = \Illuminate\Support\Facades\DB::table('qc_and_packing_issue_histories')
            ->orderByDesc('id')
            ->limit(1000)
            ->get([
                'id',
                'orders_on_hold_issue_id',
                'event_type',
                'revision_no',
                'sku',
                'qty',
                'order_qty',
                'parent',
                'marketplace_1',
                'marketplace_2',
                'what_happened',
                'issue',
                'issue_remark',
                'action_1',
                'action_1_remark',
                'replacement_tracking',
                'c_action_1',
                'c_action_1_remark',
                'close_note',
                'department',
                'created_by',
                'logged_at',
            ]);

        $histSkus = $rows->map(fn ($r) => strtoupper(trim((string) ($r->sku ?? ''))))->filter()->unique()->values()->all();
        $histProductMap = [];
        if ($histSkus !== []) {
            $placeholders = implode(',', array_fill(0, count($histSkus), '?'));
            $pRows = \Illuminate\Support\Facades\DB::table('product_master')
                ->select('id', 'sku', 'Values')
                ->whereRaw("UPPER(TRIM(sku)) IN ({$placeholders})", $histSkus)
                ->get();
            foreach ($pRows as $p) {
                $histProductMap[strtoupper(trim((string) $p->sku))] = $p;
            }
        }

        $histInstrPkgByProductId = [];
        if ($histProductMap !== [] && \Illuminate\Support\Facades\Schema::hasTable('instructions_item_pkg')) {
            $productIds = collect($histProductMap)->pluck('id')->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
            if ($productIds !== []) {
                $pkgRows = \Illuminate\Support\Facades\DB::table('instructions_item_pkg')
                    ->whereIn('product_master_id', $productIds)
                    ->get(['product_master_id', 'instructions']);
                foreach ($pkgRows as $pkgRow) {
                    $histInstrPkgByProductId[(int) $pkgRow->product_master_id] = mb_substr((string) ($pkgRow->instructions ?? ''), 0, 2000);
                }
            }
        }

        $histQcEnhanceBySku = [];
        if ($histSkus !== [] && \Illuminate\Support\Facades\Schema::hasTable('quality_enhance')) {
            $placeholders = implode(',', array_fill(0, count($histSkus), '?'));
            $qeRows = \Illuminate\Support\Facades\DB::table('quality_enhance')
                ->select('sku', 'values')
                ->whereRaw("UPPER(TRIM(sku)) IN ({$placeholders})", $histSkus)
                ->get();
            foreach ($qeRows as $qeRow) {
                $decodedQe = json_decode($qeRow->values ?? '', true);
                if (! is_array($decodedQe)) {
                    $decodedQe = [];
                }
                $histQcEnhanceBySku[strtoupper(trim((string) $qeRow->sku))] = [
                    'issue' => (string) ($decodedQe['issue'] ?? ''),
                    'action_req' => (string) ($decodedQe['action_req'] ?? ''),
                    'status_remark' => (string) ($decodedQe['status_remark'] ?? ''),
                ];
            }
        }

        $tz = config('app.timezone');
        $data = $rows->map(function ($row) use ($tz, $histProductMap, $histInstrPkgByProductId, $histQcEnhanceBySku) {
            $k = strtoupper(trim((string) ($row->sku ?? '')));
            $productMasterId = null;
            $ctnInstructions = '';
            $instructionsItemPkg = '';
            if (isset($histProductMap[$k])) {
                $p = $histProductMap[$k];
                $productMasterId = (int) $p->id;
                $vals = json_decode($p->Values ?? '', true);
                if (is_array($vals) && isset($vals['ctn_instructions'])) {
                    $ctnInstructions = mb_substr((string) $vals['ctn_instructions'], 0, 100);
                }
                $instructionsItemPkg = $histInstrPkgByProductId[$productMasterId] ?? '';
            }
            $qe = $histQcEnhanceBySku[$k] ?? ['issue' => '', 'action_req' => '', 'status_remark' => ''];

            return [
                'id' => (int) $row->id,
                'orders_on_hold_issue_id' => $row->orders_on_hold_issue_id ? (int) $row->orders_on_hold_issue_id : null,
                'event_type' => $row->event_type,
                'revision_no' => $row->revision_no !== null ? (int) $row->revision_no : null,
                'issue_ref' => ($row->orders_on_hold_issue_id
                    ? (
                        ((int) ($row->revision_no ?? 0) > 0)
                            ? ((string) $row->orders_on_hold_issue_id.'.'.(string) ((int) $row->revision_no))
                            : (string) $row->orders_on_hold_issue_id
                    )
                    : null),
                'sku' => $row->sku,
                'qty' => (float) $row->qty,
                'order_qty' => $row->order_qty !== null ? (float) $row->order_qty : null,
                'parent' => $row->parent,
                'marketplace_1' => $row->marketplace_1,
                'marketplace_2' => $row->marketplace_2,
                'what_happened' => $row->what_happened,
                'issue' => $row->issue,
                'issue_remark' => $row->issue_remark,
                'action_1' => $row->action_1,
                'action_1_remark' => $row->action_1_remark,
                'replacement_tracking' => $row->replacement_tracking,
                'c_action_1' => $row->c_action_1,
                'c_action_1_remark' => $row->c_action_1_remark,
                'close_note' => $row->close_note,
                'department' => $row->department ?? null,
                'created_by' => $row->created_by,
                'logged_at' => $row->logged_at,
                'logged_at_display' => $row->logged_at
                    ? \Carbon\Carbon::parse($row->logged_at)->timezone($tz)->format('d-m-Y H:i')
                    : '',
                'product_master_id' => $productMasterId,
                'ctn_instructions' => $ctnInstructions,
                'instructions_item_pkg' => $instructionsItemPkg,
                'qc_enhance_issue' => $qe['issue'],
                'qc_enhance_action_req' => $qe['action_req'],
                'qc_enhance_status_remark' => $qe['status_remark'],
            ];
        })->values()->all();

        $data = app(\App\Http\Controllers\CustomerCare\QcAndPackingController::class)->attachImages($data);

        return response()->json(['data' => $data]);
    })->name('customer.care.qc.and.packing.history.index');
    Route::post('/customer-care/qc-and-packing/issues', function (\Illuminate\Http\Request $request) {
        $validated = $request->validate([
            'sku' => 'required|string|max:128',
            'qty' => 'required|numeric|min:0',
            'order_qty' => 'nullable|numeric|min:0',
            'parent' => 'nullable|string|max:255',
            'marketplace_1' => 'nullable|string|max:255',
            'marketplace_2' => 'nullable|string|max:255',
            'what_happened' => 'nullable|string|max:100',
            'issue' => 'required|string|max:255',
            'issue_remark' => 'nullable|string|max:255',
            'action_1' => 'nullable|string|in:Offer Customer Alterntive / Updgrade,Upgraded + Stock Alternate,Alternate Sent + Stock Alternate,Sent Wrong Item + Stock Outgoing,Cancelled,Refund,RTS,NA,Other|max:255',
            'action_1_remark' => 'nullable|string|max:255',
            'replacement_tracking' => 'nullable|string|max:50',
            'c_action_1' => 'nullable|string|max:255',
            'c_action_1_remark' => 'nullable|string|max:255',
            'close_note' => 'nullable|string|max:255',
            'department' => 'nullable|string|max:100',
        ]);
        if (($validated['action_1'] ?? null) === 'Other' && trim((string) ($validated['action_1_remark'] ?? '')) === '') {
            return response()->json([
                'message' => 'Action remark is required when Action is Other.',
                'errors' => ['action_1_remark' => ['Action remark is required when Action is Other.']],
            ], 422);
        }
        if (($validated['c_action_1'] ?? null) === 'Other' && trim((string) ($validated['c_action_1_remark'] ?? '')) === '') {
            return response()->json([
                'message' => 'Root Cause Fixed remark is required when Root Cause Fixed is Other.',
                'errors' => ['c_action_1_remark' => ['Root Cause Fixed remark is required when Root Cause Fixed is Other.']],
            ], 422);
        }

        $user = auth()->user();
        $createdBy = trim((string) ($user?->name ?? 'System'));
        if ($createdBy === '') {
            $createdBy = 'System';
        }

        $id = \Illuminate\Support\Facades\DB::transaction(function () use ($validated, $createdBy, $user) {
            $now = now();
            $department = isset($validated['department']) && trim((string) $validated['department']) !== ''
                ? trim((string) $validated['department'])
                : null;

            $payload = [
                'sku' => trim($validated['sku']),
                'qty' => (float) $validated['qty'],
                'order_qty' => isset($validated['order_qty']) ? (float) $validated['order_qty'] : null,
                'parent' => isset($validated['parent']) ? trim((string) $validated['parent']) : null,
                'marketplace_1' => isset($validated['marketplace_1']) ? trim((string) $validated['marketplace_1']) : null,
                'marketplace_2' => isset($validated['marketplace_2']) ? trim((string) $validated['marketplace_2']) : null,
                'what_happened' => isset($validated['what_happened']) ? trim((string) $validated['what_happened']) : null,
                'issue' => trim($validated['issue']),
                'issue_remark' => isset($validated['issue_remark']) ? trim((string) $validated['issue_remark']) : null,
                'action_1' => isset($validated['action_1']) ? trim((string) $validated['action_1']) : null,
                'action_1_remark' => isset($validated['action_1_remark']) ? trim((string) $validated['action_1_remark']) : null,
                'replacement_tracking' => isset($validated['replacement_tracking']) ? trim((string) $validated['replacement_tracking']) : null,
                'c_action_1' => isset($validated['c_action_1']) ? trim((string) $validated['c_action_1']) : null,
                'c_action_1_remark' => isset($validated['c_action_1_remark']) ? trim((string) $validated['c_action_1_remark']) : null,
                'close_note' => isset($validated['close_note']) ? trim((string) $validated['close_note']) : null,
                'department' => $department,
                'created_by' => $createdBy,
                'created_by_user_id' => $user?->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $issueId = \Illuminate\Support\Facades\DB::table('qc_and_packing_issues')->insertGetId($payload);

            \Illuminate\Support\Facades\DB::table('qc_and_packing_issue_histories')->insert([
                'orders_on_hold_issue_id' => $issueId,
                'event_type' => 'created',
                'revision_no' => 0,
                'sku' => $payload['sku'],
                'qty' => $payload['qty'],
                'order_qty' => $payload['order_qty'],
                'parent' => $payload['parent'],
                'marketplace_1' => $payload['marketplace_1'],
                'marketplace_2' => $payload['marketplace_2'],
                'what_happened' => $payload['what_happened'],
                'issue' => $payload['issue'],
                'issue_remark' => $payload['issue_remark'],
                'action_1' => $payload['action_1'],
                'action_1_remark' => $payload['action_1_remark'],
                'replacement_tracking' => $payload['replacement_tracking'],
                'c_action_1' => $payload['c_action_1'],
                'c_action_1_remark' => $payload['c_action_1_remark'],
                'close_note' => $payload['close_note'],
                'department' => $department,
                'created_by' => $createdBy,
                'created_by_user_id' => $user?->id,
                'logged_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $issueId;
        });

        $row = \Illuminate\Support\Facades\DB::table('qc_and_packing_issues')
            ->where('id', $id)
            ->first([
                'id',
                'sku',
                'qty',
                'order_qty',
                'parent',
                'marketplace_1',
                'marketplace_2',
                'what_happened',
                'issue',
                'issue_remark',
                'action_1',
                'action_1_remark',
                'replacement_tracking',
                'c_action_1',
                'c_action_1_remark',
                'close_note',
                'department',
                'created_by',
                'created_at',
            ]);

        $tz = config('app.timezone');

        return response()->json([
            'message' => 'Hold issue saved successfully.',
            'row' => [
                'id' => (int) $row->id,
                'sku' => $row->sku,
                'qty' => (float) $row->qty,
                'order_qty' => $row->order_qty !== null ? (float) $row->order_qty : null,
                'parent' => $row->parent,
                'marketplace_1' => $row->marketplace_1,
                'marketplace_2' => $row->marketplace_2,
                'what_happened' => $row->what_happened,
                'issue' => $row->issue,
                'issue_remark' => $row->issue_remark,
                'action_1' => $row->action_1,
                'action_1_remark' => $row->action_1_remark,
                'replacement_tracking' => $row->replacement_tracking,
                'c_action_1' => $row->c_action_1,
                'c_action_1_remark' => $row->c_action_1_remark,
                'close_note' => $row->close_note,
                'department' => $row->department ?? null,
                'created_by' => $row->created_by,
                'created_at' => $row->created_at,
                'created_at_display' => $row->created_at
                    ? \Carbon\Carbon::parse($row->created_at)->timezone($tz)->format('d-m-Y H:i')
                    : '',
            ],
        ], 201);
    })->name('customer.care.qc.and.packing.issues.store');
    Route::put('/customer-care/qc-and-packing/issues/{id}', function (\Illuminate\Http\Request $request, int $id) {
        $validated = $request->validate([
            'sku' => 'required|string|max:128',
            'qty' => 'required|numeric|min:0',
            'order_qty' => 'nullable|numeric|min:0',
            'parent' => 'nullable|string|max:255',
            'marketplace_1' => 'nullable|string|max:255',
            'marketplace_2' => 'nullable|string|max:255',
            'what_happened' => 'nullable|string|max:100',
            'issue' => 'required|string|max:255',
            'issue_remark' => 'nullable|string|max:255',
            'action_1' => 'nullable|string|in:Offer Customer Alterntive / Updgrade,Upgraded + Stock Alternate,Alternate Sent + Stock Alternate,Sent Wrong Item + Stock Outgoing,Cancelled,Refund,RTS,NA,Other|max:255',
            'action_1_remark' => 'nullable|string|max:255',
            'replacement_tracking' => 'nullable|string|max:50',
            'c_action_1' => 'nullable|string|max:255',
            'c_action_1_remark' => 'nullable|string|max:255',
            'close_note' => 'nullable|string|max:255',
            'department' => 'nullable|string|max:100',
        ]);
        if (($validated['action_1'] ?? null) === 'Other' && trim((string) ($validated['action_1_remark'] ?? '')) === '') {
            return response()->json([
                'message' => 'Action remark is required when Action is Other.',
                'errors' => ['action_1_remark' => ['Action remark is required when Action is Other.']],
            ], 422);
        }
        if (($validated['c_action_1'] ?? null) === 'Other' && trim((string) ($validated['c_action_1_remark'] ?? '')) === '') {
            return response()->json([
                'message' => 'Root Cause Fixed remark is required when Root Cause Fixed is Other.',
                'errors' => ['c_action_1_remark' => ['Root Cause Fixed remark is required when Root Cause Fixed is Other.']],
            ], 422);
        }

        $existing = \Illuminate\Support\Facades\DB::table('qc_and_packing_issues')->where('id', $id)->first();
        if (! $existing) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        $user = auth()->user();
        $actorName = trim((string) ($user?->name ?? 'System'));
        if ($actorName === '') {
            $actorName = 'System';
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($id, $validated, $actorName, $user) {
            $now = now();
            $nextRevision = ((int) (\Illuminate\Support\Facades\DB::table('qc_and_packing_issue_histories')
                ->where('orders_on_hold_issue_id', $id)
                ->max('revision_no'))) + 1;
            $department = isset($validated['department']) && trim((string) $validated['department']) !== ''
                ? trim((string) $validated['department'])
                : null;
            $payload = [
                'sku' => trim($validated['sku']),
                'qty' => (float) $validated['qty'],
                'order_qty' => isset($validated['order_qty']) ? (float) $validated['order_qty'] : null,
                'parent' => isset($validated['parent']) ? trim((string) $validated['parent']) : null,
                'marketplace_1' => isset($validated['marketplace_1']) ? trim((string) $validated['marketplace_1']) : null,
                'marketplace_2' => isset($validated['marketplace_2']) ? trim((string) $validated['marketplace_2']) : null,
                'what_happened' => isset($validated['what_happened']) ? trim((string) $validated['what_happened']) : null,
                'issue' => trim($validated['issue']),
                'issue_remark' => isset($validated['issue_remark']) ? trim((string) $validated['issue_remark']) : null,
                'action_1' => isset($validated['action_1']) ? trim((string) $validated['action_1']) : null,
                'action_1_remark' => isset($validated['action_1_remark']) ? trim((string) $validated['action_1_remark']) : null,
                'replacement_tracking' => isset($validated['replacement_tracking']) ? trim((string) $validated['replacement_tracking']) : null,
                'c_action_1' => isset($validated['c_action_1']) ? trim((string) $validated['c_action_1']) : null,
                'c_action_1_remark' => isset($validated['c_action_1_remark']) ? trim((string) $validated['c_action_1_remark']) : null,
                'close_note' => isset($validated['close_note']) ? trim((string) $validated['close_note']) : null,
                'department' => $department,
                'updated_at' => $now,
            ];

            \Illuminate\Support\Facades\DB::table('qc_and_packing_issues')->where('id', $id)->update($payload);

            \Illuminate\Support\Facades\DB::table('qc_and_packing_issue_histories')->insert([
                'orders_on_hold_issue_id' => $id,
                'event_type' => 'updated',
                'revision_no' => $nextRevision,
                'sku' => $payload['sku'],
                'qty' => $payload['qty'],
                'order_qty' => $payload['order_qty'],
                'parent' => $payload['parent'],
                'marketplace_1' => $payload['marketplace_1'],
                'marketplace_2' => $payload['marketplace_2'],
                'what_happened' => $payload['what_happened'],
                'issue' => $payload['issue'],
                'issue_remark' => $payload['issue_remark'],
                'action_1' => $payload['action_1'],
                'action_1_remark' => $payload['action_1_remark'],
                'replacement_tracking' => $payload['replacement_tracking'],
                'c_action_1' => $payload['c_action_1'],
                'c_action_1_remark' => $payload['c_action_1_remark'],
                'close_note' => $payload['close_note'],
                'department' => $department,
                'created_by' => $actorName,
                'created_by_user_id' => $user?->id,
                'logged_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        return response()->json(['message' => 'Hold issue updated successfully.']);
    })->name('customer.care.qc.and.packing.issues.update');
    Route::patch('/customer-care/qc-and-packing/issues/{id}/total-loss', function (\Illuminate\Http\Request $request, int $id) {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('qc_and_packing_issues', 'total_loss')) {
            return response()->json(['message' => 'Not available.'], 503);
        }
        $validated = $request->validate(['total_loss' => 'nullable|numeric']);
        $raw = $request->input('total_loss');
        $value = ($raw === null || $raw === '') ? null : (float) $validated['total_loss'];

        $updated = \Illuminate\Support\Facades\DB::table('qc_and_packing_issues')
            ->where('id', $id)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->update(['total_loss' => $value, 'updated_at' => now()]);

        if ($updated === 0) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        return response()->json(['message' => 'Updated.', 'total_loss' => $value]);
    })->name('customer.care.qc.and.packing.issues.patch.total.loss');
    Route::post('/customer-care/qc-and-packing/issues/{id}/archive', function (int $id) {
        $row = \Illuminate\Support\Facades\DB::table('qc_and_packing_issues')->where('id', $id)->first();
        if (! $row) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        $user = auth()->user();
        $actorName = trim((string) ($user?->name ?? 'System'));
        if ($actorName === '') {
            $actorName = 'System';
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($id, $row, $actorName, $user) {
            $now = now();
            $nextRevision = ((int) (\Illuminate\Support\Facades\DB::table('qc_and_packing_issue_histories')
                ->where('orders_on_hold_issue_id', $id)
                ->max('revision_no'))) + 1;
            \Illuminate\Support\Facades\DB::table('qc_and_packing_issues')
                ->where('id', $id)
                ->update([
                    'is_archived' => true,
                    'archived_at' => $now,
                    'archived_by' => $actorName,
                    'updated_at' => $now,
                ]);

            \Illuminate\Support\Facades\DB::table('qc_and_packing_issue_histories')->insert([
                'orders_on_hold_issue_id' => $id,
                'event_type' => 'archived',
                'revision_no' => $nextRevision,
                'sku' => $row->sku,
                'qty' => (float) $row->qty,
                'order_qty' => $row->order_qty !== null ? (float) $row->order_qty : null,
                'parent' => $row->parent,
                'marketplace_1' => $row->marketplace_1 ?? null,
                'marketplace_2' => $row->marketplace_2 ?? null,
                'what_happened' => $row->what_happened ?? null,
                'issue' => $row->issue,
                'issue_remark' => $row->issue_remark ?? null,
                'action_1' => $row->action_1 ?? null,
                'action_1_remark' => $row->action_1_remark ?? null,
                'replacement_tracking' => $row->replacement_tracking ?? null,
                'c_action_1' => $row->c_action_1 ?? null,
                'c_action_1_remark' => $row->c_action_1_remark ?? null,
                'close_note' => $row->close_note ?? null,
                'department' => $row->department ?? null,
                'created_by' => $actorName,
                'created_by_user_id' => $user?->id,
                'logged_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        return response()->json(['message' => 'Hold issue archived successfully.']);
    })->name('customer.care.qc.and.packing.issues.archive');
    Route::get('/customer-care/qc-and-packing/dropdown-options', function (\Illuminate\Http\Request $request) {
        $fieldType = trim((string) $request->query('field_type', ''));
        if (! in_array($fieldType, ['root_cause_found', 'root_cause_fixed'], true)) {
            return response()->json(['message' => 'Invalid field type.'], 422);
        }

        $options = \Illuminate\Support\Facades\DB::table('customer_care_issue_dropdown_options')
            ->where('module_key', 'qc_and_packing')
            ->where('field_type', $fieldType)
            ->orderBy('option_value')
            ->pluck('option_value')
            ->values();

        return response()->json(['data' => $options]);
    })->name('customer.care.qc.and.packing.dropdown.options.index');
    Route::post('/customer-care/qc-and-packing/dropdown-options', function (\Illuminate\Http\Request $request) {
        $validated = $request->validate([
            'field_type' => 'required|string',
            'option_value' => 'required|string|max:255',
        ]);

        $fieldType = trim((string) $validated['field_type']);
        if (! in_array($fieldType, ['root_cause_found', 'root_cause_fixed'], true)) {
            return response()->json(['message' => 'Invalid field type.'], 422);
        }
        $optionValue = trim((string) $validated['option_value']);
        if ($optionValue === '') {
            return response()->json(['message' => 'Option value is required.'], 422);
        }

        $exists = \Illuminate\Support\Facades\DB::table('customer_care_issue_dropdown_options')
            ->where('module_key', 'qc_and_packing')
            ->where('field_type', $fieldType)
            ->whereRaw('LOWER(option_value) = ?', [strtolower($optionValue)])
            ->exists();

        if ($exists) {
            return response()->json(['message' => 'Option already exists.'], 409);
        }

        \Illuminate\Support\Facades\DB::table('customer_care_issue_dropdown_options')->insert([
            'module_key' => 'qc_and_packing',
            'field_type' => $fieldType,
            'option_value' => $optionValue,
            'created_by_user_id' => auth()->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['message' => 'Option added successfully.']);
    })->name('customer.care.qc.and.packing.dropdown.options.store');
    Route::post('/customer-care/qc-and-packing/dropdown-options/delete', function (\Illuminate\Http\Request $request) {
        $validated = $request->validate([
            'field_type' => 'required|string',
            'option_value' => 'required|string|max:255',
        ]);

        $fieldType = trim((string) $validated['field_type']);
        if (! in_array($fieldType, ['root_cause_found', 'root_cause_fixed'], true)) {
            return response()->json(['message' => 'Invalid field type.'], 422);
        }
        $optionValue = trim((string) $validated['option_value']);

        \Illuminate\Support\Facades\DB::table('customer_care_issue_dropdown_options')
            ->where('module_key', 'qc_and_packing')
            ->where('field_type', $fieldType)
            ->whereRaw('LOWER(option_value) = ?', [strtolower($optionValue)])
            ->delete();

        return response()->json(['message' => 'Option deleted successfully.']);
    })->name('customer.care.qc.and.packing.dropdown.options.delete');

    Route::post('/customer-care/qc-and-packing/import-csv', function (\Illuminate\Http\Request $request) {
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:2048']);
        $file = $request->file('file');
        $handle = fopen($file->getRealPath(), 'r');
        $headers = null;
        $inserted = 0;
        $skipped = 0;
        $errors = [];
        $user = auth()->user();
        $createdBy = trim((string) ($user?->name ?? 'System')) ?: 'System';
        $map = ['sku' => ['sku'], 'qty' => ['qty', 'quantity'], 'order_qty' => ['order_qty', 'order qty'], 'parent' => ['parent'], 'marketplace_1' => ['marketplace_1', 'mkt1'], 'marketplace_2' => ['marketplace_2', 'mkt2'], 'what_happened' => ['what_happened', 'what?', 'what happened'], 'action_1' => ['action_1', 'action', 'action 1'], 'action_1_remark' => ['action_1_remark', 'action remark'], 'replacement_tracking' => ['replacement_tracking', 'replacement tracking'], 'issue' => ['issue', 'root_cause_found', 'root cause found'], 'issue_remark' => ['issue_remark', 'root cause remark'], 'c_action_1' => ['c_action_1', 'root_cause_fixed', 'root cause fixed'], 'c_action_1_remark' => ['c_action_1_remark', 'root cause fixed remark'], 'department' => ['department', 'dept']];
        while (($row = fgetcsv($handle)) !== false) {
            if ($headers === null) {
                $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $row);

                continue;
            }
            if (! array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }
            $data = array_combine($headers, array_pad($row, count($headers), ''));
            $get = function ($f) use ($data, $map) {
                foreach ($map[$f] ?? [$f] as $a) {
                    if (array_key_exists($a, $data) && trim((string) $data[$a]) !== '') {
                        return trim((string) $data[$a]);
                    }
                }

                return null;
            };
            $sku = $get('sku');
            if (! $sku) {
                $skipped++;
                $errors[] = 'Row skipped: SKU empty.';

                continue;
            }
            $qty = $get('qty');
            if ($qty === null || ! is_numeric($qty)) {
                $skipped++;
                $errors[] = "Row skipped (SKU=$sku): invalid QTY.";

                continue;
            }
            $issue = $get('issue');
            if (! $issue) {
                $skipped++;
                $errors[] = "Row skipped (SKU=$sku): Root Cause Found required.";

                continue;
            }
            try {
                $now = now();
                $payload = ['sku' => $sku, 'qty' => (float) $qty, 'order_qty' => $get('order_qty') !== null ? (float) $get('order_qty') : null, 'parent' => $get('parent'), 'marketplace_1' => $get('marketplace_1'), 'marketplace_2' => $get('marketplace_2'), 'what_happened' => $get('what_happened'), 'issue' => $issue, 'issue_remark' => $get('issue_remark'), 'action_1' => $get('action_1'), 'action_1_remark' => $get('action_1_remark'), 'replacement_tracking' => $get('replacement_tracking'), 'c_action_1' => $get('c_action_1'), 'c_action_1_remark' => $get('c_action_1_remark'), 'department' => $get('department'), 'created_by' => $createdBy, 'created_by_user_id' => $user?->id, 'created_at' => $now, 'updated_at' => $now];
                \Illuminate\Support\Facades\DB::transaction(function () use ($payload, $now) {
                    $id = \Illuminate\Support\Facades\DB::table('qc_and_packing_issues')->insertGetId($payload);
                    \Illuminate\Support\Facades\DB::table('qc_and_packing_issue_histories')->insert(array_merge($payload, ['orders_on_hold_issue_id' => $id, 'event_type' => 'created', 'revision_no' => 0, 'logged_at' => $now]));
                });
                $inserted++;
            } catch (\Throwable $e) {
                $skipped++;
                $errors[] = "Row failed (SKU=$sku): ".$e->getMessage();
            }
        }
        fclose($handle);

        return response()->json(['message' => "{$inserted} record(s) imported, {$skipped} skipped.", 'inserted' => $inserted, 'skipped' => $skipped, 'errors' => array_slice($errors, 0, 20)]);
    })->name('customer.care.qc.and.packing.issues.import');

    Route::post('/customer-care/label-issues/import-csv', [\App\Http\Controllers\CustomerCare\LabelIssuesController::class, 'importCsv'])
        ->name('customer.care.label.issues.import');
    Route::post('/customer-care/all-issues/import-csv', [\App\Http\Controllers\CustomerCare\DispatchIssuesController::class, 'importCsv'])
        ->name('customer.care.dispatch.issues.import');
    Route::post('/customer-care/listing-issue/import-csv', [\App\Http\Controllers\CustomerCare\ListingIssueController::class, 'importCsv'])
        ->name('customer.care.listing.issue.import');
    Route::post('/customer-care/c-care-issues/import-csv', [\App\Http\Controllers\CustomerCare\CCareIssuesController::class, 'importCsv'])
        ->name('customer.care.c.care.issues.import');
    Route::post('/customer-care/other-issues/import-csv', [\App\Http\Controllers\CustomerCare\OtherIssuesController::class, 'importCsv'])
        ->name('customer.care.other.issues.import');

    Route::get('/followup', [\App\Http\Controllers\FollowupController::class, 'index'])->name('followup.index');
    Route::get('/followup/data', [\App\Http\Controllers\FollowupController::class, 'data'])->name('followup.data');
    Route::post('/followup/remarks', [\App\Http\Controllers\FollowupController::class, 'saveRemarks'])->name('followup.remarks');
    Route::post('/followup/minimize', [\App\Http\Controllers\FollowupController::class, 'minimize'])->name('followup.minimize');
    Route::post('/followup/restore', [\App\Http\Controllers\FollowupController::class, 'restore'])->name('followup.restore');
    Route::get('/customer-care/followups', [CustomerFollowupController::class, 'index'])->name('customer.care.followups');
    Route::get('/customer-care/followups/data', [CustomerFollowupController::class, 'data'])->name('customer.care.followups.data');
    Route::get('/customer-care/followups/skus', [CustomerFollowupController::class, 'searchProductSkus'])->name('customer.care.followups.skus');
    Route::post('/customer-care/followups', [CustomerFollowupController::class, 'store'])->name('customer.care.followups.store');
    Route::get('/customer-care/followups/{customer_followup}', [CustomerFollowupController::class, 'show'])->name('customer.care.followups.show');
    Route::put('/customer-care/followups/{customer_followup}', [CustomerFollowupController::class, 'update'])->name('customer.care.followups.update');
    Route::patch('/customer-care/followups/{customer_followup}/inline-dates', [CustomerFollowupController::class, 'patchInlineDates'])->name('customer.care.followups.patch.inline.dates');
    Route::patch('/customer-care/followups/{customer_followup}/inline-status', [CustomerFollowupController::class, 'patchInlineStatus'])->name('customer.care.followups.patch.inline.status');
    Route::delete('/customer-care/followups/{customer_followup}', [CustomerFollowupController::class, 'destroy'])->name('customer.care.followups.destroy');

    require __DIR__.'/crm-web.php';

    Route::get('/dar', [DARController::class, 'index'])->name('customer-care.dar.index');
    Route::post('/dar', [DARController::class, 'store'])->name('customer-care.dar.store');
    Route::get('/dar/window-status', [DARController::class, 'windowStatus'])->name('customer-care.dar.window');

    // incoming
    Route::get('/incoming-view', [IncomingController::class, 'index'])->name('incoming.view');
    Route::get('/incoming-sku-lookup', [IncomingController::class, 'lookupSku'])->name('incoming.sku.lookup');
    Route::post('/incoming-data-store', [IncomingController::class, 'store'])->name('incoming.store');
    Route::get('/incoming-data-list', [IncomingController::class, 'list']);
    Route::get('/incoming-return-merged-list', [IncomingController::class, 'listIncomingReturnViewMerged'])->name('incoming.return.merged.list');
    Route::get('/incoming-return-view', [IncomingController::class, 'incomingReturnIndex'])->name('incoming.return.view');
    Route::post('/incoming-return-store', [IncomingController::class, 'storeReturn'])->name('incoming.return.store');
    Route::patch('/incoming-return-row/{inventory}/recovery', [IncomingController::class, 'updateIncomingReturnRowRecovery'])->name('incoming.return.row.recovery');

    // Audit checklist (spot-check that claimed incentives are sufficient and legit) + history
    Route::prefix('incoming-return-audit')->name('incoming.return.audit.')->group(function () {
        $c = \App\Http\Controllers\InventoryManagement\IncomingReturnAuditController::class;
        Route::get('/points', [$c, 'points'])->name('points');
        Route::post('/points', [$c, 'storePoint'])->name('points.store');
        Route::put('/points/{point}', [$c, 'updatePoint'])->name('points.update');
        Route::delete('/points/{point}', [$c, 'destroyPoint'])->name('points.destroy');
        Route::get('/history', [$c, 'history'])->name('history');
        Route::post('/', [$c, 'store'])->name('store');
    });
    Route::get('/incoming-return-history-list', [IncomingController::class, 'listReturnHistory']);
    Route::get('/incoming-return-sku-suggest', [IncomingController::class, 'suggestSkusForReturn'])->name('incoming.return.sku.suggest');
    Route::get('/incoming-return-grid-inventory', [IncomingController::class, 'getIncomingReturnGridInventory']);
    Route::get('/view-inventory-incoming-return-trash', [IncomingController::class, 'viewInventoryIncomingReturnTrash'])->name('view-inventory-incoming-return-trash');
    Route::get('/view-inventory-incoming-return-open-box', [IncomingController::class, 'viewInventoryIncomingReturnOpenBox'])->name('view-inventory-incoming-return-open-box');

    // incoming orders
    Route::get('/incoming-orders-view', [IncomingController::class, 'incomingOrderIndex'])->name('incoming.orders.view');
    Route::post('/incoming-orders-store', [IncomingController::class, 'incomingOrderStore'])->name('incoming.orders.store');
    Route::get('/incoming-orders-list', [IncomingController::class, 'incomingOrderList']);
    Route::get('/incoming-reasons', [IncomingController::class, 'getIncomingReasons']);
    Route::post('/incoming-reasons', [IncomingController::class, 'storeIncomingReason']);

    // outgoing
    Route::get('/outgoing-view', [OutgoingController::class, 'index'])->name('outgoing.view');
    Route::post('/outgoing-data-store', [OutgoingController::class, 'store'])->name('outgoing.store');
    Route::get('/outgoing-data-list', [OutgoingController::class, 'list']);
    Route::get('/outgoing-reasons', [OutgoingController::class, 'getReasons']);
    Route::post('/outgoing-reasons', [OutgoingController::class, 'storeReason']);
    Route::put('/outgoing-update-reason-comment', [OutgoingController::class, 'updateReasonAndComment']);
    Route::get('/outgoing-history/{id}', [OutgoingController::class, 'getHistory']);

    Route::get('/inventory/spare-parts/api/requisitions', [SparePartsRequisitionController::class, 'index'])->name('inventory.spare-parts.api.requisitions.index');
    Route::post('/inventory/spare-parts/api/requisitions', [SparePartsRequisitionController::class, 'store'])->name('inventory.spare-parts.api.requisitions.store');
    Route::post('/inventory/spare-parts/api/requisitions/{requisition}/submit', [SparePartsRequisitionController::class, 'submit'])->name('inventory.spare-parts.api.requisitions.submit');
    Route::post('/inventory/spare-parts/api/requisitions/{requisition}/approve', [SparePartsRequisitionController::class, 'approve'])->name('inventory.spare-parts.api.requisitions.approve');
    Route::post('/inventory/spare-parts/api/requisitions/{requisition}/close', [SparePartsRequisitionController::class, 'close'])->name('inventory.spare-parts.api.requisitions.close');

    Route::get('/inventory/spare-parts/api/issues/pending', [SparePartsIssueController::class, 'pending'])->name('inventory.spare-parts.api.issues.pending');
    Route::post('/inventory/spare-parts/api/issues', [SparePartsIssueController::class, 'store'])->name('inventory.spare-parts.api.issues.store');

    Route::get('/inventory/spare-parts/api/purchase-orders', [SparePartPurchaseOrderController::class, 'index'])->name('inventory.spare-parts.api.purchase-orders.index');
    Route::post('/inventory/spare-parts/api/purchase-orders', [SparePartPurchaseOrderController::class, 'store'])->name('inventory.spare-parts.api.purchase-orders.store');
    Route::post('/inventory/spare-parts/api/purchase-orders/{sparePartPurchaseOrder}/send', [SparePartPurchaseOrderController::class, 'send'])->name('inventory.spare-parts.api.purchase-orders.send');
    Route::post('/inventory/spare-parts/api/purchase-orders/{sparePartPurchaseOrder}/receive', [SparePartPurchaseOrderController::class, 'receive'])->name('inventory.spare-parts.api.purchase-orders.receive');

    Route::post('/inventory/spares/purchase-orders/create', [SpareController::class, 'createPO'])->name('inventory.spares.purchase-orders.create');
    Route::get('/inventory/spare-part-packaging', [\App\Http\Controllers\InventoryManagement\SparePartPackagingController::class, 'index'])->name('spare.part.packaging');
    Route::get('/inventory/spare-part-packaging/data', [\App\Http\Controllers\InventoryManagement\SparePartPackagingController::class, 'data'])->name('spare.part.packaging.data');
    Route::get('/inventory/spare-part-packaging/options', [\App\Http\Controllers\InventoryManagement\SparePartPackagingController::class, 'options'])->name('spare.part.packaging.options');
    Route::post('/inventory/spare-part-packaging', [\App\Http\Controllers\InventoryManagement\SparePartPackagingController::class, 'store'])->name('spare.part.packaging.store');
    Route::post('/inventory/spare-part-packaging/{id}/update', [\App\Http\Controllers\InventoryManagement\SparePartPackagingController::class, 'update'])->whereNumber('id')->name('spare.part.packaging.update');
    Route::post('/inventory/spare-part-packaging/{id}/add-qty', [\App\Http\Controllers\InventoryManagement\SparePartPackagingController::class, 'addQty'])->whereNumber('id')->name('spare.part.packaging.add.qty');
    Route::get('/inventory/spare-part-packaging/{id}/cr-draft', [\App\Http\Controllers\InventoryManagement\SparePartPackagingController::class, 'crDraft'])->whereNumber('id')->name('spare.part.packaging.cr.draft');
    Route::post('/inventory/spare-part-packaging/{id}/cr-send', [\App\Http\Controllers\InventoryManagement\SparePartPackagingController::class, 'crSend'])->whereNumber('id')->name('spare.part.packaging.cr.send');
    Route::delete('/inventory/spare-part-packaging/{id}', [\App\Http\Controllers\InventoryManagement\SparePartPackagingController::class, 'destroy'])->whereNumber('id')->name('spare.part.packaging.destroy');
    Route::post('/outgoing-archive', [OutgoingController::class, 'archive']);

    Route::get('/refunds-view', [RefundController::class, 'index'])->name('refunds.view');
    Route::post('/refunds-data-store', [RefundController::class, 'store'])->name('refunds.store');
    Route::get('/refunds-data-list', [RefundController::class, 'list']);
    Route::get('/refunds-supplier-for-sku', [RefundController::class, 'supplierForSku'])->name('refunds.supplier-for-sku');
    Route::get('/refunds-stats-30d', [RefundController::class, 'refundStatsLast30Days'])->name('refunds.stats-30d');
    Route::get('/refunds-reasons', [RefundController::class, 'getReasons']);
    Route::post('/refunds-reasons', [RefundController::class, 'storeReason']);
    Route::put('/refunds-update-reason-comment', [RefundController::class, 'updateReasonAndComment']);
    Route::post('/refunds-delete', [RefundController::class, 'destroy']);
    Route::put('/refunds-reasons/{id}', [RefundController::class, 'updateReason']);
    Route::delete('/refunds-reasons/{id}', [RefundController::class, 'destroyReason']);
    Route::get('/refunds-history/{id}', [RefundController::class, 'getHistory']);
    Route::post('/refunds-archive', [RefundController::class, 'archive']);
    Route::post('/refunds-import-csv', [RefundController::class, 'importCsv'])->name('refunds.import.csv');

    // show updated qty

    // Stock Adjustment
    Route::get('/stock-adjustment-view', [StockAdjustmentController::class, 'index'])->name('stock.adjustment.view');
    Route::post('/stock-adjustment-store', [StockAdjustmentController::class, 'store'])->name('stock.adjustment.store');
    Route::post('/stock-adjustment-bulk-csv', [StockAdjustmentController::class, 'processBulkCSV']);
    Route::get('/stock-adjustment-data-list', [StockAdjustmentController::class, 'list']);
    Route::get('/stock-adjustment-current-inventory', [StockAdjustmentController::class, 'currentInventory'])->name('stock.adjustment.current.inventory');

    // Stock Transfer
    Route::get('/stock-transfer-view', [StockTransferController::class, 'index'])->name('stock.transfer.view');
    Route::post('/stock-transfer-store', [StockTransferController::class, 'store'])->name('stock.transfer.store');
    Route::get('/stock-transfer-data-list', [StockTransferController::class, 'list']);

    // Missing Mapping (master + per-channel SKU pages)
    Route::get('/map-issues', [\App\Http\Controllers\MarketPlace\MissingMappingController::class, 'index'])->name('map.issues');
    Route::get('/map-issues/channels-data', [\App\Http\Controllers\MarketPlace\MissingMappingController::class, 'masterData'])->name('map.issues.channels');
    Route::get('/map-issues/channel/{channel}', [\App\Http\Controllers\MarketPlace\MissingMappingController::class, 'channel'])->name('map.issues.channel');
    Route::get('/map-issues/channel/{channel}/data', [\App\Http\Controllers\MarketPlace\MissingMappingController::class, 'channelData'])->name('map.issues.channel.data');
    Route::post('/map-issues/push-all', [\App\Http\Controllers\MarketPlace\MapIssuesPushController::class, 'start'])->name('map.issues.push.start');
    Route::get('/map-issues/push-all/status', [\App\Http\Controllers\MarketPlace\MapIssuesPushController::class, 'status'])->name('map.issues.push.status');
    Route::post('/map-issues/push-all/cancel', [\App\Http\Controllers\MarketPlace\MapIssuesPushController::class, 'cancel'])->name('map.issues.push.cancel');
    Route::get('/map-issues-data', [MapIssuesController::class, 'data'])->name('map.issues.data');
    Route::post('/map-issues-update-nr', [MapIssuesController::class, 'updateNrReq'])->name('map.issues.update.nr');

    // Inactive Listings (master + per-channel SKU pages)
    Route::redirect('/inactive_listings', '/inactive-listings');
    Route::redirect('/inactive-listing', '/inactive-listings');
    Route::get('/inactive-listings', [\App\Http\Controllers\MarketPlace\InactiveListingsController::class, 'index'])->name('inactive.listings');
    Route::get('/inactive-listings/channels-data', [\App\Http\Controllers\MarketPlace\InactiveListingsController::class, 'masterData'])->name('inactive.listings.channels');
    Route::post('/page-doc-links', [\App\Http\Controllers\PageDocLinkController::class, 'save'])->name('page.doc.links.save');
    Route::get('/inactive-listings/history', [\App\Http\Controllers\MarketPlace\InactiveListingsController::class, 'history'])->name('inactive.listings.history');
    Route::post('/inactive-listings/sync', [\App\Http\Controllers\MarketPlace\InactiveListingsController::class, 'sync'])->name('inactive.listings.sync');
    Route::get('/inactive-listings/sync/status', [\App\Http\Controllers\MarketPlace\InactiveListingsController::class, 'syncStatus'])->name('inactive.listings.sync.status');
    Route::get('/inactive-listings/channel/{channel}', [\App\Http\Controllers\MarketPlace\InactiveListingsController::class, 'channel'])->name('inactive.listings.channel');
    Route::get('/inactive-listings/channel/{channel}/data', [\App\Http\Controllers\MarketPlace\InactiveListingsController::class, 'channelData'])->name('inactive.listings.channel.data');

    // Linked mismatch SKU (master + per-channel SKU pages)
    Route::get('/linked-mismatch-sku', [\App\Http\Controllers\MarketPlace\LinkedMismatchSkuController::class, 'index'])->name('linked.mismatch.sku');
    Route::get('/linked-mismatch-sku/channels-data', [\App\Http\Controllers\MarketPlace\LinkedMismatchSkuController::class, 'masterData'])->name('linked.mismatch.sku.channels');
    Route::get('/linked-mismatch-sku/channel/{channel}', [\App\Http\Controllers\MarketPlace\LinkedMismatchSkuController::class, 'channel'])->name('linked.mismatch.sku.channel');
    Route::get('/linked-mismatch-sku/channel/{channel}/data', [\App\Http\Controllers\MarketPlace\LinkedMismatchSkuController::class, 'channelData'])->name('linked.mismatch.sku.channel.data');

    // Stock Balance
    Route::get('/stock-balance-view', [StockBalanceController::class, 'index'])->name('stock.balance.view');
    Route::get('/stock-balance-tabulator', [StockBalanceController::class, 'tabulatorView'])->name('stock.balance.tabulator');
    Route::get('/stock-balance-alternate', [StockBalanceController::class, 'alternateView'])->name('stock.balance.alternate');
    Route::post('/stock-balance-store', [StockBalanceController::class, 'store'])->name('stock.balance.store');
    Route::get('/stock-balance-data-list', [StockBalanceController::class, 'list']);
    Route::get('/stock-balance-inventory-data', [StockBalanceController::class, 'getInventoryData']);
    Route::post('/stock-balance-refresh-shopify', [StockBalanceController::class, 'refreshShopifyInventoryForSku']);
    Route::post('/stock-balance-refresh-shopify-bulk', [StockBalanceController::class, 'refreshShopifyInventoryBulk']);
    Route::post('/stock-balance-update-action', [StockBalanceController::class, 'updateAction']);
    Route::get('/stock-balance-get-relationships', [StockBalanceController::class, 'getRelationships']);
    Route::post('/stock-balance-add-relationships', [StockBalanceController::class, 'addRelationships']);
    Route::post('/stock-balance-delete-relationship', [StockBalanceController::class, 'deleteRelationship']);
    Route::get('/stock-balance-get-skus-autocomplete', [StockBalanceController::class, 'getSkusForAutocomplete']);
    Route::get('/stock-balance-get-recent-history', [StockBalanceController::class, 'getRecentHistory']);
    Route::get('/stock-balance-search-history', [StockBalanceController::class, 'searchHistory']);
    Route::get('/stock-balance-transfer-preferences', [StockBalanceController::class, 'getTransferPreferences']);
    Route::post('/stock-balance-transfer-preferences', [StockBalanceController::class, 'saveTransferPreference']);
    Route::get('/stock-balance-rules', [StockBalanceController::class, 'getRules']);
    Route::post('/stock-balance-rules', [StockBalanceController::class, 'saveRule']);
    Route::get('/combo-trf', [StockBalanceController::class, 'comboTrfView'])->name('combo.trf');
    Route::post('/combo-trf-store', [StockBalanceController::class, 'storeComboTrf'])->name('combo.trf.store');
    Route::get('/combo-trf-inventory-data', [StockBalanceController::class, 'getComboTrfInventoryData']);
    Route::post('/combo-trf-update-action', [StockBalanceController::class, 'updateComboTrfAction']);

    // Multi-SKU Stock Balance
    Route::get('/stock-balance-multi-sku', [StockBalanceController::class, 'multiSkuView'])->name('stock.balance.multi.sku');
    Route::post('/stock-balance-multi-sku-data', [StockBalanceController::class, 'getMultiSkuInventoryData']);

    // Warehouse
    Route::get('/list_all_warehouses', [WarehouseController::class, 'index'])->name('list_all_warehouses');
    Route::post('/warehouses/store', [WarehouseController::class, 'store'])->name('warehouses.store');
    Route::get('/warehouses/list', [WarehouseController::class, 'list']);
    Route::get('/warehouses/{id}/edit', [WarehouseController::class, 'edit']);
    Route::post('/warehouses/update/{id}', [WarehouseController::class, 'update'])->name('warehouses.update');
    Route::delete('/warehouses/{id}', [WarehouseController::class, 'destroy']);

    Route::get('/main-godown', [WarehouseController::class, 'mainGodown'])->name('main.godown');
    Route::get('/return-godown', [WarehouseController::class, 'returnGodown'])->name('returns.godown');
    Route::get('/openbox-godown', [WarehouseController::class, 'openBoxGodown'])->name('openbox.godown');
    Route::post('/openbox-godown/store', [WarehouseController::class, 'storeOpenBoxInventory'])->name('openbox.godown.store');
    Route::post('/openbox-godown/store-many', [WarehouseController::class, 'storeManyOpenBoxInventory'])->name('openbox.godown.store.many');
    Route::get('/openbox-godown/history', [WarehouseController::class, 'openBoxHistory'])->name('openbox.godown.history');
    Route::get('/openbox-godown/sales-records', [WarehouseController::class, 'openBoxSalesPage'])->name('openbox.godown.sales.page');
    Route::get('/openbox-godown/sales', [WarehouseController::class, 'listOpenBoxSales'])->name('openbox.godown.sales.list');
    Route::post('/openbox-godown/sales', [WarehouseController::class, 'storeOpenBoxSale'])->name('openbox.godown.sales.store');
    Route::get('/openbox-godown/audits', [WarehouseController::class, 'listOpenBoxAudits'])->name('openbox.godown.audits.list');
    Route::post('/openbox-godown/audits', [WarehouseController::class, 'storeOpenBoxAudit'])->name('openbox.godown.audits.store');
    Route::post('/openbox-godown/channel', [WarehouseController::class, 'saveOpenBoxChannel'])->name('openbox.godown.channel');
    Route::post('/openbox-godown/sprice', [WarehouseController::class, 'saveOpenBoxSprice'])->name('openbox.godown.sprice');
    Route::post('/openbox-godown/bulk-update', [WarehouseController::class, 'bulkUpdateOpenBoxRows'])->name('openbox.godown.bulk');
    Route::post('/openbox-godown/delete', [WarehouseController::class, 'deleteOpenBoxRows'])->name('openbox.godown.delete');
    Route::put('/openbox-godown/{source}/{id}', [WarehouseController::class, 'updateOpenBoxRow'])
        ->whereIn('source', ['openbox', 'inventory', 'incoming'])
        ->whereNumber('id')
        ->name('openbox.godown.update');
    Route::get('/showroom-godown', [WarehouseController::class, 'showroomGodown'])->name('showroom.godown');
    Route::get('/useditem-godown', [WarehouseController::class, 'usedItemGodown'])->name('useditem.godown');
    Route::get('/trash-godown', [WarehouseController::class, 'trashGodown'])->name('trash.godown');

    // Purchase Order
    Route::controller(PurchaseOrderController::class)->group(function () {
        Route::get('/list-all-purchase-orders', 'index')->name('list-all-purchase-orders');
        Route::post('/store-purchase-orders', 'store')->name('purchase-orders.store');
        Route::get('/purchase-orders/list', 'getPurchaseOrdersData')->name('purchase-orders.data');
        Route::get('/purchase-orders/convert', 'convert')->name('purchase-orders.convert');
        Route::get('/purchase-orders/tech-from-comparison', 'techFromComparison')->name('purchase-orders.tech-from-comparison');
        Route::get('/purchase-order/by-po/{poNumber}/generate-pdf', 'generatePdfByPoNumber')->name('generate-pdf-by-po');
        Route::get('/purchase-order/{id}/generate-pdf', 'generatePdf')->name('generate-pdf');
        Route::post('/purchase-order/{id}/update-item-supplier-sku', 'updateItemSupplierSku')->name('purchase-order.update-item-supplier-sku');
        Route::post('/purchase-order/{id}/add-item', 'addItem')->name('purchase-order.add-item');
        Route::post('/purchase-order/{id}/add-from-to-order', 'addItemsFromToOrder')->name('purchase-order.add-from-to-order');
        Route::post('/purchase-order/{id}/delete-item', 'deleteItem')->name('purchase-order.delete-item');
        Route::get('/purchase-order/short-name-by-sku', 'shortNameBySku')->name('purchase-order.short-name-by-sku');
        Route::get('/purchase-order/qc-issues', 'qcIssuesForSkuWithSiblings')->name('purchase-order.qc-issues');
        Route::post('/purchase-order/{id}/toggle-approval', 'toggleApproval')->name('purchase-order.toggle-approval');
        Route::post('/purchase-order/{id}/advance', 'updateAdvance')->name('purchase-order.update-advance');
        Route::post('/purchase-order/item-pkg-cover', 'saveItemPkgCover')->name('purchase-order.item-pkg-cover');
        Route::post('/purchase-order/design-file', 'saveDesignFile')->name('purchase-order.design-file');
        Route::post('/purchase-order/ctn-print-file', 'saveCtnPrintFile')->name('purchase-order.ctn-print-file');
        Route::post('/purchase-order/pkg-ignore', 'savePkgFieldIgnore')->name('purchase-order.pkg-ignore');
        Route::post('/purchase-order/pkg-apply-siblings', 'applyPkgToSiblings')->name('purchase-order.pkg-apply-siblings');
        Route::post('/purchase-order/pallet-fields', 'savePalletFields')->name('purchase-order.pallet-fields');
        Route::post('/purchase-order/payment-term-option', 'savePaymentTermOption')->name('purchase-order.payment-term-option');
        Route::post('/purchase-order/custom-term-option', 'saveCustomTermOption')->name('purchase-order.custom-term-option');
        Route::post('/purchase-orders/delete', 'deletePurchaseOrders');
        Route::post('/purchase-orders/{id}/archive', 'archivePurchaseOrder');
        Route::post('/purchase-orders/{id}/restore', 'restorePurchaseOrder');
        Route::post('/purchase-orders/{id}/stage', 'updatePoStage')->name('purchase-orders.stage');
        Route::post('/purchase-orders/{id}/currency', 'updatePoCurrency')->name('purchase-orders.currency');
        Route::get('/purchase-orders/{id}', 'showPurchaseOrders');
        Route::post('/purchase-orders/{id}', 'updatePurchaseOrder');
    });

    // Purchase
    Route::controller(PurchaseController::class)->group(function () {
        Route::get('/purchase/list', 'index')->name('purchase.index');
        Route::get('/purchase-orders/items-by-supplier/{supplier_id}', 'getItemsBySupplier');
        Route::get('/product-master/get-parent/{sku}', 'getParentBySku');
        Route::get('/purchase/search-sku', 'searchSku');
        Route::post('/purchase/save', 'store')->name('purchase.store');
        Route::get('/purchase-data/list', 'getPurchaseSummary');
        Route::post('/purchase/delete', 'deletePurchase');
    });

    Route::controller(\App\Http\Controllers\ChatController::class)->middleware('auth')->group(function () {
        Route::get('/chat', 'index')->name('chat.index');
        Route::get('/chat/inbox', 'inbox')->name('chat.inbox');
        Route::get('/chat/archived', 'archived')->name('chat.archived');
        Route::get('/chat/archived-messages', 'archivedMessages')->name('chat.archived-messages');
        Route::get('/chat/sync', 'sync')->name('chat.sync');
        Route::post('/chat/presence', 'presence')->name('chat.presence');
        Route::get('/chat/unread', 'unread')->name('chat.unread');
        Route::get('/chat/bot/{user}', 'botTranscript')->whereNumber('user')->name('chat.bot-transcript');
        Route::get('/chat/files/{message}', 'file')->whereNumber('message')->name('chat.file');
        Route::get('/chat/channels/{channel}/messages', 'messages')->whereNumber('channel')->name('chat.messages');
        Route::post('/chat/channels/{channel}/messages', 'storeMessage')->whereNumber('channel')->name('chat.messages.store');
        Route::post('/chat/channels', 'storeChannel')->name('chat.channels.store');
        Route::delete('/chat/channels/{channel}', 'destroyChannel')->whereNumber('channel')->name('chat.channels.destroy');
        Route::post('/chat/channels/{channel}/delete', 'destroyChannel')->whereNumber('channel')->name('chat.channels.delete');
        Route::post('/chat/channels/{channel}/update', 'updateChannel')->whereNumber('channel')->name('chat.channels.update');
        Route::post('/chat/groups', 'storeGroup')->name('chat.groups.store');
        Route::post('/chat/dms', 'storeDm')->name('chat.dms.store');
        Route::post('/chat/messages/{message}/forward', 'forward')->whereNumber('message')->name('chat.messages.forward');
        Route::patch('/chat/messages/{message}', 'updateMessage')->whereNumber('message')->name('chat.messages.update');
        Route::delete('/chat/messages/{message}', 'destroyMessage')->whereNumber('message')->name('chat.messages.destroy');
        Route::post('/chat/messages/{message}/react', 'react')->whereNumber('message')->name('chat.messages.react');
        Route::post('/chat/messages/{message}/pin', 'pin')->whereNumber('message')->name('chat.messages.pin');
        Route::post('/chat/messages/{message}/bookmark', 'bookmark')->whereNumber('message')->name('chat.messages.bookmark');
        Route::post('/chat/messages/{message}/archive', 'archiveMessage')->whereNumber('message')->name('chat.messages.archive');
        Route::post('/chat/messages/{message}/unarchive', 'unarchiveMessage')->whereNumber('message')->name('chat.messages.unarchive');
        Route::post('/chat/messages/{message}/task', 'createTask')->whereNumber('message')->name('chat.messages.task');
        Route::post('/chat/channels/{channel}/close-task', 'closeTask')->whereNumber('channel')->name('chat.channels.close-task');
        Route::post('/chat/channels/{channel}/read', 'markRead')->whereNumber('channel')->name('chat.channels.read');
        Route::post('/chat/channels/{channel}/pin', 'pinChannel')->whereNumber('channel')->name('chat.channels.pin');
        Route::post('/chat/channels/{channel}/members', 'members')->whereNumber('channel')->name('chat.channels.members');
        Route::post('/chat/channels/{channel}/admins', 'setAdmin')->whereNumber('channel')->name('chat.channels.admins');
        Route::post('/chat/read-all', 'markAllRead')->name('chat.read-all');
        Route::get('/chat/search', 'search')->name('chat.search');
        Route::match(['get', 'post'], '/chat/prefs', 'prefs')->name('chat.prefs');
        Route::post('/chat/health-event', 'healthEvent')->name('chat.health-event');
    });

    Route::controller(\App\Http\Controllers\DriveController::class)->middleware('auth')->prefix('drive')->name('drive.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/api/list', 'list')->name('list');
        Route::get('/api/stats', 'stats')->name('stats');
        Route::get('/api/folders', 'folders')->name('folders');
        Route::get('/api/users', 'users')->name('users');
        Route::post('/api/folders', 'createFolder')->name('folders.store');
        Route::post('/api/text-files', 'createTextFile')->name('text.store');
        Route::post('/api/upload', 'upload')->name('upload');
        Route::post('/api/items/move', 'move')->name('move');
        Route::post('/api/items/copy', 'copy')->name('copy');
        Route::post('/api/items/star', 'star')->name('star');
        Route::post('/api/items/trash', 'trash')->name('trash');
        Route::post('/api/items/restore', 'restore')->name('restore');
        Route::post('/api/items/delete', 'destroy')->name('destroy');
        Route::post('/api/items/links', 'bulkLinks')->name('links');
        Route::post('/api/trash/empty', 'emptyTrash')->name('trash.empty');
        Route::get('/api/items/{uuid}', 'show')->name('show');
        Route::post('/api/items/{uuid}/rename', 'rename')->name('rename');
        Route::post('/api/items/{uuid}/meta', 'updateMeta')->name('meta');
        Route::get('/api/items/{uuid}/content', 'content')->name('content');
        Route::post('/api/items/{uuid}/content', 'saveContent')->name('content.save');
        Route::post('/api/items/{uuid}/share', 'share')->name('share');
        Route::post('/api/items/{uuid}/share/{share}/role', 'updateShare')->whereNumber('share')->name('share.role');
        Route::post('/api/items/{uuid}/share/{share}/remove', 'removeShare')->whereNumber('share')->name('share.remove');
        Route::post('/api/items/{uuid}/link', 'linkAccess')->name('link');
        Route::post('/api/items/{uuid}/versions/{version}/restore', 'restoreVersion')->whereNumber('version')->name('version.restore');
        Route::get('/file/{uuid}', 'file')->name('file');
        Route::get('/file/{uuid}/versions/{version}', 'versionFile')->whereNumber('version')->name('version.file');
        Route::get('/zip', 'zip')->name('zip');
    });

    Route::controller(\App\Http\Controllers\ChatHealthController::class)->middleware('auth')->group(function () {
        Route::get('/chat/health', 'index')->name('chat.health');
        Route::get('/chat/health/data', 'data')->name('chat.health.data');
        Route::post('/chat/health/retry', 'retry')->name('chat.health.retry');
    });

    // Announcements (directors and HR post; everyone can read)
    Route::controller(AnnouncementController::class)->group(function () {
        Route::get('/announcements', 'index')->name('announcements.index');
        Route::get('/announcements/data', 'data')->name('announcements.data');
        Route::get('/announcements/board', 'board')->name('announcements.board');
        Route::get('/announcements/file/{filename}', 'file')
            ->where('filename', '[A-Za-z0-9._-]+')
            ->name('announcements.file');
        Route::post('/announcements/read-all', 'markAllRead')->name('announcements.read-all');
        Route::post('/announcements/read/{id}', 'markRead')->name('announcements.read');
        Route::get('/announcements/{id}/viewers', 'viewers')->name('announcements.viewers');
        Route::get('/announcements/{id}/comments', 'comments')->name('announcements.comments');
        Route::post('/announcements/{id}/comments', 'comment')->name('announcements.comment');
        Route::post('/announcements/{id}/react', 'react')->whereNumber('id')->name('announcements.react');
        Route::post('/announcements/comments/{comment}/react', 'reactComment')->whereNumber('comment')->name('announcements.comments.react');
        Route::post('/announcements/comments/{comment}/update', 'updateComment')->whereNumber('comment')->name('announcements.comments.update');
        Route::post('/announcements/store', 'store')->name('announcements.store');
        Route::post('/announcements/post/{id}', 'post')->name('announcements.post');
        Route::post('/announcements/ai', 'ai')->name('announcements.ai');
        Route::post('/announcements/update/{id}', 'update')->name('announcements.update');
        Route::post('/announcements/delete/{id}', 'destroy')->name('announcements.delete');
    });

    // Dynamic messages: pre-saved messages sent to pre-saved users from page data / events.
    // Rules are editable by president@5core.com only (enforced in the controller).
    Route::controller(\App\Http\Controllers\DynamicMessageController::class)
        ->prefix('dynamic-messages')->name('dynamic-messages.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/mine', 'mine')->name('mine');
            Route::get('/pending', 'pending')->name('pending');
            Route::post('/{id}/acknowledge', 'acknowledge')->whereNumber('id')->name('acknowledge');

            Route::get('/rules', 'rules')->name('rules');
            Route::post('/rules', 'storeRule')->name('rules.store');
            Route::put('/rules/{id}', 'updateRule')->whereNumber('id')->name('rules.update');
            Route::post('/rules/{id}/toggle', 'toggleRule')->whereNumber('id')->name('rules.toggle');
            Route::post('/rules/{id}/preview', 'previewRule')->whereNumber('id')->name('rules.preview');
            Route::post('/rules/{id}/run', 'runRule')->whereNumber('id')->name('rules.run');
            Route::delete('/rules/{id}', 'destroyRule')->whereNumber('id')->name('rules.destroy');
            Route::get('/log', 'log')->name('log');

            Route::get('/replies', 'replies')->name('replies');
            Route::post('/replies/{id}/seen', 'markReplySeen')->whereNumber('id')->name('replies.seen');
        });

    // Dynamic tasks: pre-saved tasks created for pre-saved users from page data / events.
    // Assignor is always Amarjit; rules are editable by president@5core.com only.
    Route::controller(\App\Http\Controllers\DynamicTaskController::class)
        ->prefix('dynamic-tasks')->name('dynamic-tasks.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/rules', 'rules')->name('rules');
            Route::post('/rules', 'store')->name('rules.store');
            Route::put('/rules/{id}', 'update')->whereNumber('id')->name('rules.update');
            Route::post('/rules/{id}/toggle', 'toggle')->whereNumber('id')->name('rules.toggle');
            Route::post('/rules/{id}/preview', 'preview')->whereNumber('id')->name('rules.preview');
            Route::post('/rules/{id}/run', 'run')->whereNumber('id')->name('rules.run');
            Route::delete('/rules/{id}', 'destroy')->whereNumber('id')->name('rules.destroy');
            Route::get('/log', 'log')->name('log');
        });

    // Task Summary quick actions: preset messages / tasks for one member (president only).
    Route::controller(\App\Http\Controllers\DynamicQuickActionController::class)
        ->prefix('dynamic-quick')->name('dynamic-quick.')->group(function () {
            Route::get('/presets', 'presets')->name('presets');
            Route::post('/message', 'sendMessage')->name('message');
            Route::post('/task', 'createTask')->name('task');
        });

    Route::controller(DepartmentFeedbackController::class)->group(function () {
        Route::get('/feedback', 'index')->name('feedback.index');
        Route::post('/feedback', 'store')->name('feedback.store');
        Route::post('/feedback/skip', 'skip')->name('feedback.skip');
        Route::get('/feedback/user/{user}/reviews', 'userReviews')->whereNumber('user')->name('feedback.user-reviews');
        Route::get('/feedback/department/{department}/reviews', 'departmentReviews')->name('feedback.department-reviews');
    });

    // AG-MSG: rules + generate messages (from president@5core.com) from the Feedback team table.
    Route::controller(\App\Http\Controllers\FeedbackAgMsgController::class)->prefix('feedback/ag-msg')->name('feedback.ag-msg.')->group(function () {
        Route::get('/rules', 'rules')->name('rules');
        Route::post('/rules', 'save')->name('rules.save');
        Route::delete('/rules/{id}', 'destroy')->whereNumber('id')->name('rules.destroy');
        Route::post('/send', 'send')->name('send');
    });

    // Scope of Improvement
    Route::controller(ScopeOfImprovementController::class)->group(function () {
        Route::get('/scope-of-improvement', 'index')->name('scope-of-improvement.index');
        Route::get('/scope-of-improvement/data', 'data')->name('scope-of-improvement.data');
        Route::get('/scope-of-improvement/user-issues/{userId}', 'userIssues')->name('scope-of-improvement.user-issues');
        Route::post('/scope-of-improvement/store', 'store')->name('scope-of-improvement.store');
        Route::post('/scope-of-improvement/update/{id}', 'update')->name('scope-of-improvement.update');
        Route::post('/scope-of-improvement/delete/{id}', 'destroy')->name('scope-of-improvement.delete');
    });

    // DAR (Daily Activity Report)
    Route::controller(DarReportController::class)->group(function () {
        Route::get('/dar', 'index')->name('dar.index');
        Route::get('/dar/data', 'data')->name('dar.data');
        Route::get('/dar/summary', 'summary')->name('dar.summary');
        Route::get('/dar/user-detail', 'userDetail')->name('dar.user-detail');
        Route::get('/dar/overdue-count', 'overdueCount')->name('dar.overdue-count');
        Route::post('/dar/store', 'store')->name('dar.store');
        Route::post('/dar/update/{id}', 'update')->name('dar.update');
        Route::post('/dar/delete/{id}', 'destroy')->name('dar.delete');
    });

    Route::controller(DailyCloseoutController::class)->middleware('auth')->group(function () {
        Route::get('/daily-closeout', 'index')->name('daily-closeout.index');
        Route::get('/daily-closeout/data', 'data')->name('daily-closeout.data');
        Route::get('/daily-closeout/nudge', 'nudge')->name('daily-closeout.nudge');
        Route::post('/daily-closeout/tasks', 'answerTasks')->name('daily-closeout.tasks');
        Route::post('/daily-closeout/dar-nudge', 'markDarNudge')->name('daily-closeout.dar-nudge');
    });

    // Sourcingƒvies
    Route::controller(SourcingController::class)->group(function () {
        Route::get('/sourcing-data/list', 'getSourcingData')->name('sourcing.list');
        Route::post('/sourcing/save', 'storeSourcing')->name('sourcing.save');
        Route::post('/sourcing/update/{id}', 'updateSourcing')->name('sourcing.update');
        Route::post('/sourcing/delete', 'deleteSourcing')->name('sourcing.delete');
        Route::get('/get-parent-by-sku/{sku}', 'getParentBySku')->name('getParentBySku');
    });

    // Sourcing Products section: kept out of CP Masters and every other page; only Purchase Forecast Analysis and Purchase Order show them.
    Route::controller(\App\Http\Controllers\PurchaseMaster\SourcingProductController::class)->prefix('sourcing-products')->group(function () {
        Route::get('/', 'index')->name('sourcing.products.index');
        Route::get('/data', 'data')->name('sourcing.products.data');
        Route::post('/store', 'store')->name('sourcing.products.store');
        Route::post('/update/{id}', 'update')->whereNumber('id')->name('sourcing.products.update');
        Route::post('/delete', 'destroy')->name('sourcing.products.delete');
        Route::post('/promote/{id}', 'promote')->whereNumber('id')->name('sourcing.products.promote');
    });

    // LedgerMaster
    Route::controller(LedgerMasterController::class)->group(function () {
        Route::get('/ledger-master/advance-and-payments/', 'advanceAndPayments')->name('ledger.advance.payments');
        Route::get('/ledger-master/supplier-ledger/', 'supplierLedger')->name('supplier.ledger');
        Route::post('/ledger-master/supplier-ledger-save', 'supplierStore')->name('supplier.ledger.save');
        Route::post('/supplier-ledger/update', 'updateSupplierLedger')->name('supplier.ledger.update');
        Route::get('/supplier-ledger/get-balance', 'getSupplierBalance')->name('supplier.ledger.get-balance');
        Route::get('/supplier-ledger/list', 'fetchSupplierLedgerData');
        Route::post('/advance-payments/save', 'saveAdvancePayments')->name('advance.payments.save');
        Route::put('/advance-payments/update', 'updateAdvancePayments')->name('advance.payments.update');
        Route::get('/advance-and-payments/data', 'getAdvancePaymentsData');
        Route::post('/advance-payments/delete', 'deleteAdvancePayments');
        Route::post('/advance-payments/archive', 'archiveAdvancePayment')->name('advance.payments.archive');
        Route::post('/advance-payments/restore', 'restoreAdvancePayment')->name('advance.payments.restore');
        Route::post('/supplier-ledger/delete', 'deleteSupplierLedger');
    });

    // Doba Routes
    Route::get('/listing-doba', [ListingDobaController::class, 'listingDoba'])->name('listing.doba');
    Route::get('/listing_doba/view-data', [ListingDobaController::class, 'getViewListingDobaData']);
    Route::post('/listing_doba/save-status', [ListingDobaController::class, 'saveStatus']);
    Route::post('/listing_doba/import', [ListingDobaController::class, 'import'])->name('listing_doba.import');
    Route::get('/listing_doba/export', [ListingDobaController::class, 'export'])->name('listing_doba.export');

    Route::get('/doba-data-view', [DobaController::class, 'getViewDobaData']);
    Route::get('/doba', [DobaController::class, 'dobaView'])->name('doba');
    Route::post('/doba/save-nr', [DobaController::class, 'saveNrToDatabase']);
    Route::post('/doba/update-listed-live', [DobaController::class, 'updateListedLive']);
    Route::post('/doba/saveLowProfit', [DobaController::class, 'saveLowProfit']);
    Route::post('/update-doba-pricing', [DobaController::class, 'updatePrice']);
    Route::get('/doba-pricing-cvr', [DobaController::class, 'dobaPricingCVR']);
    Route::get('/doba-tabulator', [DobaController::class, 'dobaTabulatorView']);
    Route::post('/doba/save-links', [DobaController::class, 'saveLinks'])->name('doba.save.links');
    Route::get('/doba-data-view-withoutship', [DobaController::class, 'getViewDobaDataWithoutShip']);
    Route::get('/doba-tabulator-withoutship', [DobaController::class, 'dobaTabulatorViewWithoutShip'])->name('doba.withoutship.tabulator');
    Route::get('/doba_withoutship', [DobaController::class, 'dobaTabulatorViewWithoutShip'])->name('doba.withoutship');
    Route::get('/doba/summary-metrics', [DobaController::class, 'getDobaSummaryMetrics']);
    Route::get('/doba/summary-metrics-withoutship', [DobaController::class, 'getDobaSummaryMetricsWithoutShip']);
    Route::post('/doba/save-sprice', [DobaController::class, 'saveSpriceToDatabase'])->name('doba.save-sprice');
    Route::post('/doba/save-promo', [DobaController::class, 'savePromoToDatabase'])->name('doba.save-promo');
    Route::post('/doba/save-sprice-withoutship', [DobaController::class, 'saveSpriceWithoutShipToDatabase'])->name('doba.save-sprice.withoutship');
    Route::post('/doba/push-price', [DobaController::class, 'pushPriceToDoba'])->name('doba.push-price');
    Route::post('/update-all-doba-skus', [DobaController::class, 'updateAllDobaSkus']);
    Route::post('/doba-analytics/import', [DobaController::class, 'importDobaAnalytics'])->name('doba.analytics.import');
    Route::get('/doba-analytics/export', [DobaController::class, 'exportDobaAnalytics'])->name('doba.analytics.export');
    Route::get('/doba-analytics/sample', [DobaController::class, 'downloadSample'])->name('doba.analytics.sample');

    // update sku inv and l30
    Route::post('/update-all-amazon-skus', [OverallAmazonController::class, 'updateAllAmazonSkus']);
    Route::post('/update-all-amazon-fba-skus', [OverallAmazonFbaController::class, 'updateAllAmazonfbaSkus']);
    Route::post('/update-all-ebay1-skus', [EbayController::class, 'updateAllEbaySkus']);
    Route::post('/update-all-ebay-skus', [EbayTwoController::class, 'updateAllEbay2Skus']);

    Route::post('/update-all-shopifyB2C-skus', [Shopifyb2cController::class, 'updateAllShopifyB2CSkus']);
    Route::post('/update-all-macy-skus', [MacyController::class, 'updateAllMacySkus']);
    Route::post('/update-all-neweggb2c-skus', [Neweggb2cController::class, 'updateAllNeweggB2CSkus']);
    Route::post('/update-all-reverb-skus', [ReverbController::class, 'updateAllAReverbSkus']);
    Route::post('/update-all-wayfair-skus', [WayfairController::class, 'updateAllWayfairSkus']);
    Route::post('/update-all-reverb-skus', [ReverbController::class, 'updateAllReverbSkus']);
    Route::post('/update-all-temu-skus', [TemuController::class, 'updateAllTemuSkus']);
    Route::post('/update-amazon-price', action: [OverallAmazonController::class, 'updatePrice'])->name('amazon.priceChange');

    Route::get('/amazon-ads/all', [AmazonAdsController::class, 'index'])->name('amazon.ads.all');
    Route::get('/amazon-ads/parent-vs-ads', [AmzVariationVerifyController::class, 'parentAdsSummary'])->name('amazon.ads.parent-vs-ads');
    Route::get('/amazon-ads/campaign-skus', [AmazonAdsController::class, 'campaignSkus'])->name('amazon.ads.campaign-skus');
    Route::post('/amazon-ads/campaign-audit/run', [\App\Http\Controllers\AmazonAds\AmazonAdsCampaignAuditController::class, 'run'])->name('amazon.ads.campaign-audit.run');
    Route::post('/amazon-ads/campaign-audit/statuses', [\App\Http\Controllers\AmazonAds\AmazonAdsCampaignAuditController::class, 'statuses'])->name('amazon.ads.campaign-audit.statuses');
    Route::post('/amazon-ads/campaign-audit/reports', [\App\Http\Controllers\AmazonAds\AmazonAdsCampaignAuditController::class, 'reports'])->name('amazon.ads.campaign-audit.reports');
    Route::get('/amazon-ads/campaign-audit/report', [\App\Http\Controllers\AmazonAds\AmazonAdsCampaignAuditController::class, 'report'])->name('amazon.ads.campaign-audit.report');
    Route::post('/amazon-ads/sb-ads/products', [AmazonAdsController::class, 'addSbAdProducts'])->name('amazon.ads.sb-ads.products.add');
    Route::post('/amazon-ads/sb-ads/products/remove', [AmazonAdsController::class, 'removeSbAdProducts'])->name('amazon.ads.sb-ads.products.remove');
    Route::get('/amazon-ads/cpc-avg-history', [AmazonAdsController::class, 'cpcAvgHistory'])->name('amazon.ads.cpc-avg-history');
    Route::get('/amazon-ads/l-range-history', [AmazonAdsController::class, 'lRangeHistory'])->name('amazon.ads.l-range-history');
    Route::get('/amazon-ads/y-spend-history', [AmazonAdsController::class, 'ySpendHistory'])->name('amazon.ads.y-spend-history');
    Route::get('/amazon-ads/y-sales-history', [AmazonAdsController::class, 'ySalesHistory'])->name('amazon.ads.y-sales-history');
    Route::get('/amazon-ads/yesterday-badge-history', [AmazonAdsController::class, 'yesterdayBadgeHistory'])->name('amazon.ads.yesterday-badge-history');
    Route::get('/amazon-ads/kpi-badge-history', [AmazonAdsController::class, 'kpiBadgeHistory'])->name('amazon.ads.kpi-badge-history');
    Route::get('/amazon-ads/lt-cvr-history', [AmazonAdsController::class, 'ltCvrHistory'])->name('amazon.ads.lt-cvr-history');
    Route::get('/amazon-ads/lt-acos-history', [AmazonAdsController::class, 'ltAcosHistory'])->name('amazon.ads.lt-acos-history');
    Route::get('/amazon-ads/sbid-history', [AmazonAdsController::class, 'sbidHistory'])->name('amazon.ads.sbid-history');
    Route::get('/amazon-ads/sbgt-history', [AmazonAdsController::class, 'sbgtHistory'])->name('amazon.ads.sbgt-history');
    Route::get('/amazon-ads/lbid-history', [AmazonAdsController::class, 'lbidHistory'])->name('amazon.ads.lbid-history');
    Route::get('/amazon-ads/fbm-targeting', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'index'])->name('amazon.ads.fbm-targeting');
    Route::get('/amazon-ads/fbm-targeting/data', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'data'])->name('amazon.ads.fbm-targeting.data');
    Route::get('/amazon-ads/fbm-targeting/missing-titles', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'missingTitlesList'])->name('amazon.ads.fbm-targeting.missing-titles');
    Route::post('/amazon-ads/fbm-targeting/pull-keywords', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'pullKeywords'])->name('amazon.ads.fbm-targeting.pull-keywords');
    Route::get('/amazon-ads/fbm-targeting/pull-status', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'pullStatus'])->name('amazon.ads.fbm-targeting.pull-status');
    Route::post('/amazon-ads/fbm-targeting/pull-negatives', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'pullNegatives'])->name('amazon.ads.fbm-targeting.pull-negatives');
    Route::post('/amazon-ads/fbm-targeting/activate-ready', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'activateReady'])->name('amazon.ads.fbm-targeting.activate-ready');
    Route::post('/amazon-ads/fbm-targeting/push-keywords', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'pushKeywords'])->name('amazon.ads.fbm-targeting.push-keywords');
    Route::post('/amazon-ads/fbm-targeting/lifetime/sync', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'syncLifetime'])->name('amazon.ads.fbm-targeting.lifetime.sync');
    Route::post('/amazon-ads/fbm-targeting/sync-start', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'startSync'])->name('amazon.ads.fbm-targeting.sync-start');
    Route::get('/amazon-ads/fbm-targeting/sync-status', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'syncStatus'])->name('amazon.ads.fbm-targeting.sync-status');
    Route::get('/amazon-ads/fbm-targeting/push-runs', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'pushRuns'])->name('amazon.ads.fbm-targeting.push-runs');
    Route::post('/amazon-ads/fbm-targeting/push-undo', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'startUndo'])->name('amazon.ads.fbm-targeting.push-undo');
    Route::get('/amazon-ads/fbm-targeting/push-check', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'checkStatus'])->name('amazon.ads.fbm-targeting.push-check');
    Route::get('/amazon-ads/fbm-targeting/push-status', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'pushStatus'])->name('amazon.ads.fbm-targeting.push-status');
    Route::get('/amazon-ads/fbm-targeting/targets/metrics', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'targetMetrics'])->name('amazon.ads.fbm-targeting.targets.metrics');
    Route::post('/amazon-ads/fbm-targeting/targets/bulk', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'bulkTargets'])->name('amazon.ads.fbm-targeting.targets.bulk');
    Route::post('/amazon-ads/fbm-targeting/specific/add', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'specificAdd'])->name('amazon.ads.fbm-targeting.specific.add');
    Route::post('/amazon-ads/fbm-targeting/specific/remove', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'specificRemove'])->name('amazon.ads.fbm-targeting.specific.remove');
    Route::get('/amazon-ads/fbm-targeting/cousins/campaigns', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'cousinCampaigns'])->name('amazon.ads.fbm-targeting.cousins.campaigns');
    Route::post('/amazon-ads/fbm-targeting/cousins/add', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'addCousins'])->name('amazon.ads.fbm-targeting.cousins.add');
    Route::post('/amazon-ads/fbm-targeting/cousins/remove', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'removeCousin'])->name('amazon.ads.fbm-targeting.cousins.remove');
    Route::post('/amazon-ads/fbm-targeting/cousins/name', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'nameCousins'])->name('amazon.ads.fbm-targeting.cousins.name');
    Route::post('/amazon-ads/fbm-targeting/cousins/sync', [\App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::class, 'syncCousins'])->name('amazon.ads.fbm-targeting.cousins.sync');
    Route::match(['get', 'post'], '/amazon-ads/raw-data/{source}', [AmazonAdsController::class, 'rawData'])->name('amazon.ads.raw-data');
    Route::post('/amazon-ads/u7-distribution/{source}', [AmazonAdsController::class, 'u7Distribution'])->name('amazon.ads.u7-distribution');
    Route::post('/amazon-ads/u7-distribution-history/{source}', [AmazonAdsController::class, 'u7DistributionHistory'])->name('amazon.ads.u7-distribution-history');
    Route::post('/amazon-ads/push-sp-sbids', [AmazonAdsController::class, 'pushSpSbids'])->name('amazon.ads.push-sp-sbids');
    Route::post('/amazon-ads/push-sb-sbids', [AmazonAdsController::class, 'pushSbSbids'])->name('amazon.ads.push-sb-sbids');
    Route::post('/amazon-ads/push-sp-sbgts', [AmazonAdsController::class, 'pushSpSbgts'])->name('amazon.ads.push-sp-sbgts');
    Route::post('/amazon-ads/push-sb-sbgts', [AmazonAdsController::class, 'pushSbSbgts'])->name('amazon.ads.push-sb-sbgts');
    Route::post('/amazon-ads/sync-live-bid-bgt', [AmazonAdsController::class, 'syncLiveBidBgt'])->name('amazon.ads.sync-live-bid-bgt');
    Route::post('/amazon-ads/nar', [AmazonAdsController::class, 'setNar'])->name('amazon.ads.nar');
    // BGT rule + count endpoints: ?scope=hl works on the SBGT HL rule set instead of BGT Rules.
    Route::middleware([\App\Http\Middleware\SetAmazonAdsRuleScope::class])->group(function () {
        Route::get('/amazon-ads/bgt-rule', [AmazonAdsController::class, 'getBgtRule'])->name('amazon.ads.bgt-rule');
        Route::post('/amazon-ads/bgt-rule', [AmazonAdsController::class, 'saveBgtRule'])->name('amazon.ads.bgt-rule.save');
        Route::get('/amazon-ads/bgt-views-rule', [AmazonAdsController::class, 'getBgtViewsRule'])->name('amazon.ads.bgt-views-rule');
        Route::post('/amazon-ads/bgt-views-rule', [AmazonAdsController::class, 'saveBgtViewsRule'])->name('amazon.ads.bgt-views-rule.save');
        Route::get('/amazon-ads/bgt-cvr-rule', [AmazonAdsController::class, 'getBgtCvrRule'])->name('amazon.ads.bgt-cvr-rule');
        Route::post('/amazon-ads/bgt-cvr-rule', [AmazonAdsController::class, 'saveBgtCvrRule'])->name('amazon.ads.bgt-cvr-rule.save');
        Route::get('/amazon-ads/bgt-prc-rule', [AmazonAdsController::class, 'getBgtPrcRule'])->name('amazon.ads.bgt-prc-rule');
        Route::post('/amazon-ads/bgt-prc-rule', [AmazonAdsController::class, 'saveBgtPrcRule'])->name('amazon.ads.bgt-prc-rule.save');
        Route::get('/amazon-ads/bgt-reviews-rule', [AmazonAdsController::class, 'getBgtReviewsRule'])->name('amazon.ads.bgt-reviews-rule');
        Route::post('/amazon-ads/bgt-reviews-rule', [AmazonAdsController::class, 'saveBgtReviewsRule'])->name('amazon.ads.bgt-reviews-rule.save');
        Route::get('/amazon-ads/bgt-dil-rule', [AmazonAdsController::class, 'getBgtDilRule'])->name('amazon.ads.bgt-dil-rule');
        Route::post('/amazon-ads/bgt-dil-rule', [AmazonAdsController::class, 'saveBgtDilRule'])->name('amazon.ads.bgt-dil-rule.save');
        Route::get('/amazon-ads/bgt-gpft-rule', [AmazonAdsController::class, 'getBgtGpftRule'])->name('amazon.ads.bgt-gpft-rule');
        Route::post('/amazon-ads/bgt-gpft-rule', [AmazonAdsController::class, 'saveBgtGpftRule'])->name('amazon.ads.bgt-gpft-rule.save');
        Route::get('/amazon-ads/bgt-flag-rule', [AmazonAdsController::class, 'getBgtFlagRule'])->name('amazon.ads.bgt-flag-rule');
        Route::post('/amazon-ads/bgt-flag-rule', [AmazonAdsController::class, 'saveBgtFlagRule'])->name('amazon.ads.bgt-flag-rule.save');
        Route::post('/amazon-ads/bgt-counts', [AmazonAdsController::class, 'saveBgtCounts'])->name('amazon.ads.bgt-counts.save');
        Route::get('/amazon-ads/bgt-counts', [AmazonAdsController::class, 'getBgtCounts'])->name('amazon.ads.bgt-counts');
        Route::post('/amazon-ads/bgt-counts/refresh', [AmazonAdsController::class, 'refreshBgtCounts'])->name('amazon.ads.bgt-counts.refresh');
        Route::get('/amazon-ads/count-history', [AmazonAdsController::class, 'getCountHistory'])->name('amazon.ads.count-history');
        Route::post('/amazon-ads/count-history', [AmazonAdsController::class, 'saveCountHistory'])->name('amazon.ads.count-history.save');
    });
    Route::get('/amazon-ads/sbid-rule', [AmazonAdsController::class, 'getSbidRule'])->name('amazon.ads.sbid-rule');
    Route::post('/amazon-ads/sbid-rule', [AmazonAdsController::class, 'saveSbidRule'])->name('amazon.ads.sbid-rule.save');
    Route::get('/amazon-ads/pause-rule', [AmazonAdsController::class, 'getPauseRule'])->name('amazon.ads.pause-rule');
    Route::post('/amazon-ads/pr-rule', [AmazonAdsController::class, 'savePrRule'])->name('amazon.ads.pr-rule.save');
    Route::get('/amazon-ads/bgt-cap-rule', [AmazonAdsController::class, 'getBgtCapRule'])->name('amazon.ads.bgt-cap-rule');
    Route::post('/amazon-ads/bgt-cap-rule', [AmazonAdsController::class, 'saveBgtCapRule'])->name('amazon.ads.bgt-cap-rule.save');

    // Amazon SP campaign linking (like /purchase-master/sku-link-lmp) — link campaigns into groups.
    Route::controller(AmazonCampaignLinkController::class)->prefix('amazon-ads/campaign-link')->group(function () {
        Route::get('/', 'index')->name('amazon.ads.campaign-link.index');
        Route::get('/data', 'getData')->name('amazon.ads.campaign-link.data');
        Route::get('/campaigns', 'getCampaigns')->name('amazon.ads.campaign-link.campaigns');
        Route::get('/keywords', 'getKeywords')->name('amazon.ads.campaign-link.keywords');
        Route::post('/link', 'bulkLink')->name('amazon.ads.campaign-link.link');
        Route::post('/remove', 'removeLink')->name('amazon.ads.campaign-link.remove');
        Route::post('/push', 'pushLinked')->name('amazon.ads.campaign-link.push');
        Route::post('/push-all', 'pushAll')->name('amazon.ads.campaign-link.push-all');
        Route::post('/merge', 'mergeCampaigns')->name('amazon.ads.campaign-link.merge');
        Route::get('/compare', 'compare')->name('amazon.ads.campaign-link.compare');
    });

    // Amazon SP campaign linking for NEGATIVE keywords.
    Route::controller(AmazonNegativeCampaignLinkController::class)->prefix('amazon-ads/negative-link')->group(function () {
        Route::get('/', 'index')->name('amazon.ads.negative-link.index');
        Route::get('/data', 'getData')->name('amazon.ads.negative-link.data');
        Route::get('/campaigns', 'getCampaigns')->name('amazon.ads.negative-link.campaigns');
        Route::get('/keywords', 'getKeywords')->name('amazon.ads.negative-link.keywords');
        Route::post('/link', 'bulkLink')->name('amazon.ads.negative-link.link');
        Route::post('/remove', 'removeLink')->name('amazon.ads.negative-link.remove');
        Route::post('/push', 'pushLinked')->name('amazon.ads.negative-link.push');
        Route::post('/push-all', 'pushAll')->name('amazon.ads.negative-link.push-all');
        Route::get('/compare', 'compare')->name('amazon.ads.negative-link.compare');
    });

    // Amazon Ads Audit page (campaign audit log with red/green dot + history)
    Route::get('/amazon-ads/audit', [\App\Http\Controllers\AmazonAdsAuditController::class, 'index'])->name('amazon.ads.audit');
    Route::get('/amazon-ads/audit/data', [\App\Http\Controllers\AmazonAdsAuditController::class, 'data'])->name('amazon.ads.audit.data');
    Route::post('/amazon-ads/audit/save', [\App\Http\Controllers\AmazonAdsAuditController::class, 'save'])->name('amazon.ads.audit.save');

    // Amazon Ads Missing page (product_master parent/sku tabulator)
    Route::get('/amazon-ads/missing', [\App\Http\Controllers\AmazonAdsMissingController::class, 'index'])->name('amazon.ads.missing');
    Route::get('/amazon-ads/missing/data', [\App\Http\Controllers\AmazonAdsMissingController::class, 'data'])->name('amazon.ads.missing.data');
    Route::get('/amazon-ads/missing/campaigns', [\App\Http\Controllers\AmazonAdsMissingController::class, 'campaigns'])->name('amazon.ads.missing.campaigns');
    Route::post('/amazon-ads/missing/link', [\App\Http\Controllers\AmazonAdsMissingController::class, 'link'])->name('amazon.ads.missing.link');
    Route::post('/amazon-ads/missing/unlink', [\App\Http\Controllers\AmazonAdsMissingController::class, 'unlink'])->name('amazon.ads.missing.unlink');
    Route::post('/amazon-ads/missing/create', [\App\Http\Controllers\AmazonAdsMissingController::class, 'create'])->name('amazon.ads.missing.create');
    Route::post('/amazon-ads/missing/keyword-suggestions', [\App\Http\Controllers\AmazonAdsMissingController::class, 'keywordSuggestions'])->name('amazon.ads.missing.keyword-suggestions');
    Route::post('/amazon-ads/missing/product-suggestions', [\App\Http\Controllers\AmazonAdsMissingController::class, 'productSuggestions'])->name('amazon.ads.missing.product-suggestions');
    Route::post('/amazon-ads/missing/keyword-ideas', [\App\Http\Controllers\AmazonAdsMissingController::class, 'keywordIdeas'])->name('amazon.ads.missing.keyword-ideas');
    Route::post('/amazon-ads/missing/update-campaign', [\App\Http\Controllers\AmazonAdsMissingController::class, 'updateCampaign'])->name('amazon.ads.missing.update-campaign');
    Route::post('/amazon-ads/missing/keyword-counts', [\App\Http\Controllers\AmazonAdsMissingController::class, 'keywordCounts'])->name('amazon.ads.missing.keyword-counts');
    Route::post('/amazon-ads/missing/keyword-list', [\App\Http\Controllers\AmazonAdsMissingController::class, 'keywordList'])->name('amazon.ads.missing.keyword-list');
    Route::post('/amazon-ads/missing/delete', [\App\Http\Controllers\AmazonAdsMissingController::class, 'delete'])->name('amazon.ads.missing.delete');
    Route::post('/amazon-ads/missing/hl-create', [\App\Http\Controllers\AmazonAdsMissingController::class, 'hlCreate'])->name('amazon.ads.missing.hl-create');
    Route::post('/amazon-ads/missing/hl-import', [\App\Http\Controllers\AmazonAdsMissingController::class, 'hlImport'])->name('amazon.ads.missing.hl-import');
    Route::get('/amazon-ads/missing/hl-unmatched', [\App\Http\Controllers\AmazonAdsMissingController::class, 'hlUnmatched'])->name('amazon.ads.missing.hl-unmatched');
    Route::post('/amazon-ads/missing/hl-update', [\App\Http\Controllers\AmazonAdsMissingController::class, 'hlUpdate'])->name('amazon.ads.missing.hl-update');
    Route::get('/amazon-ads/missing/hl-parent-vs-ads', [\App\Http\Controllers\AmazonAdsMissingController::class, 'hlParentVsAds'])->name('amazon.ads.missing.hl-parent-vs-ads');
    Route::post('/amazon-ads/missing/ai-negatives', [\App\Http\Controllers\AmazonAdsMissingController::class, 'aiNegativeKeywords'])->name('amazon.ads.missing.ai-negatives');
    Route::post('/amazon-ads/missing/push-negatives', [\App\Http\Controllers\AmazonAdsMissingController::class, 'pushNegativeKeywords'])->name('amazon.ads.missing.push-negatives');
    Route::post('/amazon-ads/missing/ai-positives', [\App\Http\Controllers\AmazonAdsMissingController::class, 'aiPositiveKeywords'])->name('amazon.ads.missing.ai-positives');
    Route::post('/amazon-ads/missing/push-positives', [\App\Http\Controllers\AmazonAdsMissingController::class, 'pushPositiveKeywords'])->name('amazon.ads.missing.push-positives');

    // Ads Categories page (tabulator scaffold)
    Route::get('/amazon-ads/categories', [\App\Http\Controllers\AdsCategoriesController::class, 'index'])->name('amazon.ads.categories');
    Route::get('/amazon-ads/categories/data', [\App\Http\Controllers\AdsCategoriesController::class, 'data'])->name('amazon.ads.categories.data');
    Route::post('/amazon-ads/categories/store', [\App\Http\Controllers\AdsCategoriesController::class, 'store'])->name('amazon.ads.categories.store');
    Route::get('/amazon-ads/categories/template', [\App\Http\Controllers\AdsCategoriesController::class, 'template'])->name('amazon.ads.categories.template');
    Route::post('/amazon-ads/categories/bulk', [\App\Http\Controllers\AdsCategoriesController::class, 'bulkUpload'])->name('amazon.ads.categories.bulk');
    Route::post('/amazon-ads/categories/{id}/update', [\App\Http\Controllers\AdsCategoriesController::class, 'update'])->name('amazon.ads.categories.update');
    Route::post('/amazon-ads/categories/{id}/delete', [\App\Http\Controllers\AdsCategoriesController::class, 'destroy'])->name('amazon.ads.categories.destroy');

    // Amazon Ads Push Logs - Failed Campaigns Tracker
    Route::prefix('amazon-ads/push-logs')->name('amazon-ads.push-logs.')->group(function () {
        Route::get('/', [AmazonAdsPushLogController::class, 'index'])->name('index');
        Route::get('/data', [AmazonAdsPushLogController::class, 'getData'])->name('data');
        Route::get('/stats', [AmazonAdsPushLogController::class, 'getStats'])->name('stats');
        Route::get('/export', [AmazonAdsPushLogController::class, 'export'])->name('export');
        Route::post('/cleanup', [AmazonAdsPushLogController::class, 'cleanup'])->name('cleanup');
    });

    // ajax routes
    Route::get('/amazon/all-data', [OverallAmazonController::class, 'getAllData'])->name('amazon.allData');
    Route::get('/channel/all-data', [ChannelMasterController::class, 'getAllData'])->name('channel.allData');
    Route::get('/amazon/view-data', [OverallAmazonController::class, 'getViewAmazonData'])->name('amazon.viewData');
    Route::post('/update-fba-status', [OverallAmazonController::class, 'updateFbaStatus'])
        ->name('update.fba.status');
    Route::get('/listing_ebay/view-data', [ListingEbayController::class, 'getViewListingEbayData']);
    Route::get('/listing_ebay/field-counts', [ListingEbayController::class, 'getFieldCounts']);
    Route::post('/update-ebay-price', [EbayZeroController::class, 'updateEbayPrice'])->name('update.ebay.price');

    Route::get('/ebay/zero/view-data', [EbayZeroController::class, 'getVieweBayZeroData'])->name('ebay.zero.viewData');
    Route::get('/ebay/low-visibility/view-data', [EbayLowVisibilityController::class, 'getVieweBayLowVisibilityData']);
    Route::get('/reverb/view-data', [ReverbController::class, 'getViewReverbData']);
    Route::get('/shopifyB2C/view-data', [Shopifyb2cZeroController::class, 'getViewShopifyB2CZeroData']);
    Route::get('/shopifyB2C/low-visibility/view-data', [Shopifyb2cLowVisibilityController::class, 'getViewShopifyB2CLowVisibilityData']);
    Route::get('/Macy/view-data', [MacyZeroController::class, 'getViewMacyZeroData']);
    Route::get('/Neweggb2c/view-data', [Neweggb2cZeroController::class, 'getViewNeweggB2CZeroData']);
    Route::get('/Neweggb2c/low-visiblity/view-data', [Neweggb2cLowVisibilityController::class, 'getViewNeweggB2CLowVisibilityData']);
    Route::get('/Temu/view-data', [TemuZeroController::class, 'getViewTemuZeroData']);
    Route::get('/Temu/low-visibility/view-data', [TemuLowVisibilityController::class, 'getViewTemuLowVisibilityData']);
    Route::get('/temu/view-data', [TemuController::class, 'getViewTemuData']);
    Route::get('/temu/download-daily-data-sample', [TemuController::class, 'downloadDailyDataSample'])->name('temu.daily.sample');
    Route::get('/temu/daily-data', [TemuController::class, 'getDailyData'])->name('temu.daily.data');
    Route::get('/temu/daily-data-l7', [TemuController::class, 'getDailyDataL7'])->name('temu.daily.data.l7');
    Route::get('/temu/daily-data-l60', [TemuController::class, 'getDailyDataL60'])->name('temu.daily.data.l60');
    // Shared history (trend dot + chart) for the Yesterday badges on sales / marketplace pages.
    Route::get('/y-badge/chart-data', [\App\Http\Controllers\YesterdayBadgeHistoryController::class, 'chart'])->name('y-badge.chart');
    Route::get('/y-badge/prev-day', [\App\Http\Controllers\YesterdayBadgeHistoryController::class, 'prevDay'])->name('y-badge.prev');
    Route::post('/y-badge/snapshot', [\App\Http\Controllers\YesterdayBadgeHistoryController::class, 'snapshot'])->name('y-badge.snapshot');
    Route::get('/ebay/daily-sales-data', [EbaySalesController::class, 'getData'])->name('ebay.daily.sales.data');
    Route::get('/ebay/daily-sales', [EbaySalesController::class, 'index'])->name('ebay.daily.sales');
    Route::get('/ebay-daily-sales-column-visibility', [EbaySalesController::class, 'getColumnVisibility']);
    Route::post('/ebay-daily-sales-column-visibility', [EbaySalesController::class, 'saveColumnVisibility']);
    Route::get('/ebay/sku-sales-data', [EbaySalesController::class, 'getSkuSalesData'])->name('ebay.sku.sales.data');

    Route::get('/alibaba/daily-sales-data', [AlibabaSalesController::class, 'getData'])->name('alibaba.daily.sales.data');
    Route::get('/alibaba/daily-sales', [AlibabaSalesController::class, 'index'])->name('alibaba.daily.sales');
    Route::get('/alibaba-daily-sales-column-visibility', [AlibabaSalesController::class, 'getColumnVisibility']);
    Route::post('/alibaba-daily-sales-column-visibility', [AlibabaSalesController::class, 'saveColumnVisibility']);

    // Newegg Sales Routes
    Route::get('/newegg/daily-sales-data', [NeweggSalesController::class, 'getData'])->name('newegg.daily.sales.data');
    Route::get('/newegg/daily-sales', [NeweggSalesController::class, 'index'])->name('newegg.daily.sales');
    Route::get('/newegg-daily-sales-column-visibility', [NeweggSalesController::class, 'getColumnVisibility']);
    Route::post('/newegg-daily-sales-column-visibility', [NeweggSalesController::class, 'saveColumnVisibility']);

    // Newegg Listing Variation Verify — listings from newegg_pricing (/newegg-pricing-view)
    Route::get('/newegg-listing-variation-verify', [NeweggListingVariationVerifyController::class, 'index'])->name('newegg.listing.variation.verify');
    Route::get('/newegg-listing-variation-verify/data', [NeweggListingVariationVerifyController::class, 'data'])->name('newegg.listing.variation.verify.data');
    Route::post('/newegg-listing-variation-verify/pull-listings', [NeweggListingVariationVerifyController::class, 'pullListings'])->name('newegg.listing.variation.verify.pull');

    // Newegg Pricing & Inventory Routes
    Route::get('/newegg-pricing-view', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'index'])->name('newegg.pricing.view');
    Route::get('/newegg-pricing-data', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'getData'])->name('newegg.pricing.data');
    Route::get('/newegg-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'getColumnVisibility']);
    Route::post('/newegg-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'saveColumnVisibility']);
    Route::post('/newegg-pricing-save-sprice', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'saveSprice'])->name('newegg.pricing.save.sprice');
    Route::post('/newegg-pricing-save-sprice-bulk', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'saveSpriceBulk'])->name('newegg.pricing.save.sprice.bulk');
    Route::post('/newegg-pricing-push', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'pushPriceToNewegg'])->name('newegg.pricing.push');
    Route::post('/newegg-pricing-save-nr', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'saveNr'])->name('newegg.pricing.save.nr');
    Route::post('/newegg-pricing-save-links', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'saveLinks'])->name('newegg.pricing.save.links');
    Route::post('/newegg-pricing-upload-views', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'uploadViews'])->name('newegg.pricing.upload.views');
    Route::get('/newegg-pricing-views-sample', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'downloadViewsSample'])->name('newegg.pricing.views.sample');
    // LMP modal endpoints for /newegg-pricing-view — talks to newegg_sku_competitors
    Route::get('/newegg/competitors', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'getCompetitors'])->name('newegg.competitors.get');
    Route::post('/newegg/competitors', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'addCompetitor'])->name('newegg.competitors.add');
    Route::post('/newegg/competitors/update', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'updateCompetitor'])->name('newegg.competitors.update');
    Route::post('/newegg/competitors/delete', [\App\Http\Controllers\MarketPlace\NeweggPricingController::class, 'deleteCompetitor'])->name('newegg.competitors.delete');

    // Newegg B2B — same catalog as /newegg-pricing-view, basic columns only
    Route::get('/newegg-b2b-pricing', [\App\Http\Controllers\MarketPlace\NeweggB2bPricingController::class, 'index'])->name('newegg.b2b.pricing');
    Route::get('/newegg-b2b-pricing-data', [\App\Http\Controllers\MarketPlace\NeweggB2bPricingController::class, 'getData'])->name('newegg.b2b.pricing.data');

    // Wayfair Sales Routes
    Route::get('/wayfair/daily-sales-data', [WayfairSalesController::class, 'getData'])->name('wayfair.daily.sales.data');
    Route::get('/wayfair/daily-sales', [WayfairSalesController::class, 'index'])->name('wayfair.daily.sales');
    Route::get('/wayfair-daily-sales-column-visibility', [WayfairSalesController::class, 'getColumnVisibility']);
    Route::post('/wayfair-daily-sales-column-visibility', [WayfairSalesController::class, 'saveColumnVisibility']);
    Route::get('/wayfair/sku-sales-data', [WayfairSalesController::class, 'getSkuSalesData'])->name('wayfair.sku.sales.data');
    Route::get('/wayfair/test-calculation', [WayfairSalesController::class, 'testCalculation'])->name('wayfair.test.calculation');

    // Wayfair Variation Verify — Tabulator like /amz-listing-variation-verify
    Route::get('/wayfair-variation-verify', [WayfairListingVariationVerifyController::class, 'index'])->name('wayfair.variation.verify');
    Route::get('/wayfair-variation-verify/data', [WayfairListingVariationVerifyController::class, 'data'])->name('wayfair.variation.verify.data');
    Route::post('/wayfair-variation-verify/pull-listings', [WayfairListingVariationVerifyController::class, 'pullListings'])->name('wayfair.variation.verify.pull');
    Route::get('/wayfair-listing-variation-verify', [WayfairListingVariationVerifyController::class, 'index'])->name('wayfair.listing.variation.verify');
    Route::get('/wayfair-listing-variation-verify/data', [WayfairListingVariationVerifyController::class, 'data'])->name('wayfair.listing.variation.verify.data');
    Route::post('/wayfair-listing-variation-verify/pull-listings', [WayfairListingVariationVerifyController::class, 'pullListings'])->name('wayfair.listing.variation.verify.pull');

    Route::get('/wayfair-pricing', [WayfairController::class, 'wayfairPricingView'])->name('wayfair.pricing.view');
    Route::get('/wayfair/pricing-data', [WayfairController::class, 'getWayfairPricingData'])->name('wayfair.pricing.data');
    Route::get('/wayfair/pricing-price-sample', [WayfairController::class, 'downloadWayfairPricingPriceSample'])->name('wayfair.pricing.price.sample');
    Route::post('/wayfair/pricing-upload-price', [WayfairController::class, 'uploadWayfairPricingPriceSheet'])->name('wayfair.pricing.upload.price');
    Route::post('/wayfair/pricing-save-sprice', [WayfairController::class, 'saveWayfairSpriceUpdates'])->name('wayfair.pricing.save.sprice');
    Route::post('/wayfair/pricing-save-links', [WayfairController::class, 'saveWayfairLinks'])->name('wayfair.pricing.save.links');
    Route::get('/wayfair/badge-chart-data', [WayfairController::class, 'wayfairBadgeChartData'])->name('wayfair.pricing.badge.chart');
    Route::get('/wayfair/badge-prev-day', [WayfairController::class, 'wayfairBadgePrevDay'])->name('wayfair.pricing.badge.prev.day');
    Route::post('/wayfair/badge-snapshot', [WayfairController::class, 'wayfairBadgeSnapshot'])->name('wayfair.pricing.badge.snapshot');
    Route::get('/wayfair/pricing-column-visibility', [WayfairController::class, 'getWayfairPricingColumnVisibility'])->name('wayfair.pricing.column.get');
    Route::post('/wayfair/pricing-column-visibility', [WayfairController::class, 'setWayfairPricingColumnVisibility'])->name('wayfair.pricing.column.set');
    Route::get('/wayfair/price-upload/status', [WayfairPriceUploadController::class, 'status'])->name('wayfair.price-upload.status');
    Route::get('/wayfair/price-upload/history', [WayfairPriceUploadController::class, 'history'])->name('wayfair.price-upload.history');
    Route::post('/wayfair/price-upload/generate', [WayfairPriceUploadController::class, 'generate'])->name('wayfair.price-upload.generate');
    Route::post('/wayfair/price-upload/upload-now', [WayfairPriceUploadController::class, 'uploadNow'])->name('wayfair.price-upload.upload-now');
    Route::post('/wayfair/price-upload/retry', [WayfairPriceUploadController::class, 'retry'])->name('wayfair.price-upload.retry');
    Route::post('/wayfair/price-upload/enabled', [WayfairPriceUploadController::class, 'setEnabled'])->name('wayfair.price-upload.enabled');
    Route::get('/wayfair/price-upload/{upload}/download', [WayfairPriceUploadController::class, 'download'])->whereNumber('upload')->name('wayfair.price-upload.download');
    Route::get('/wayfair/price-upload/{upload}', [WayfairPriceUploadController::class, 'show'])->whereNumber('upload')->name('wayfair.price-upload.show');

    // Best Buy Sales Routes
    Route::get('/bestbuy/daily-sales-data', [BestBuySalesController::class, 'getData'])->name('bestbuy.daily.sales.data');
    Route::get('/bestbuy/daily-sales', [BestBuySalesController::class, 'index'])->name('bestbuy.daily.sales');
    Route::get('/bestbuy-daily-sales-column-visibility', [BestBuySalesController::class, 'getColumnVisibility']);
    Route::post('/bestbuy-daily-sales-column-visibility', [BestBuySalesController::class, 'saveColumnVisibility']);

    // Macy's Sales Routes
    Route::get('/macys/daily-sales-data', [\App\Http\Controllers\Sales\MacysSalesController::class, 'getData'])->name('macys.daily.sales.data');
    Route::get('/macys/daily-sales', [\App\Http\Controllers\Sales\MacysSalesController::class, 'index'])->name('macys.daily.sales');
    Route::get('/macys-daily-sales-column-visibility', [\App\Http\Controllers\Sales\MacysSalesController::class, 'getColumnVisibility']);
    Route::post('/macys-daily-sales-column-visibility', [\App\Http\Controllers\Sales\MacysSalesController::class, 'saveColumnVisibility']);

    // Best Buy Pricing Routes
    // Bestbuy Listing Variation Verify — listings from bestbuy_usa_products + bestbuy_price_data (/bestbuy-pricing)
    Route::get('/bestbuy-listing-variation-verify', [BestbuyListingVariationVerifyController::class, 'index'])->name('bestbuy.listing.variation.verify');
    Route::get('/bestbuy-listing-variation-verify/data', [BestbuyListingVariationVerifyController::class, 'data'])->name('bestbuy.listing.variation.verify.data');
    Route::post('/bestbuy-listing-variation-verify/pull-listings', [BestbuyListingVariationVerifyController::class, 'pullListings'])->name('bestbuy.listing.variation.verify.pull');

    Route::get('/bestbuy-pricing', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'bestbuyPricingView'])->name('bestbuy.pricing');
    Route::get('/bestbuy-data-json', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'bestbuyDataJson'])->name('bestbuy.data.json');
    Route::get('/bestbuy-promotion-setting', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'getPromoSetting'])->name('bestbuy.promotion.setting.get');
    Route::post('/bestbuy-promotion-setting', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'savePromoSetting'])->name('bestbuy.promotion.setting.save');
    Route::post('/bestbuy-save-nr', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'saveNrToDatabase'])->name('bestbuy.save.nr');
    Route::post('/bestbuy-save-links', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'saveLinks'])->name('bestbuy.save.links');
    // Single route handles both batch {updates:[...]} and single {sku,sprice} payloads
    Route::post('/bestbuy-save-sprice', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'saveSpriceUpdates'])->name('bestbuy.save.sprice');
    Route::post('/bestbuy-update-listed-live', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'updateListedLive'])->name('bestbuy.update.listed.live');
    Route::get('/bestbuy-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'getColumnVisibility'])->name('bestbuy.pricing.column.get');
    Route::post('/bestbuy-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'setColumnVisibility'])->name('bestbuy.pricing.column.set');
    Route::post('/bestbuy-upload-price', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'uploadPriceData'])->name('bestbuy-upload-price');
    Route::get('/bestbuy-lmp-data', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'getBestbuyLmpData'])->name('bestbuy.lmp.data');
    Route::post('/bestbuy-lmp-add', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'addBestbuyLmp'])->name('bestbuy.lmp.add');
    Route::post('/bestbuy-lmp-update', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'updateBestbuyLmp'])->name('bestbuy.lmp.update');
    Route::post('/bestbuy-lmp-delete', [\App\Http\Controllers\MarketPlace\BestBuyPricingController::class, 'deleteBestbuyLmp'])->name('bestbuy.lmp.delete');

    // Macy's Pricing Routes (Tabulator)
    // Macys Listing Variation Verify (Parent / Required / Parent Vs Listed SKU) — listings from macy_products + macys_price_data (/macys-pricing)
    Route::get('/macys-listing-variation-verify', [MacysListingVariationVerifyController::class, 'index'])->name('macys.listing.variation.verify');
    Route::get('/macys-listing-variation-verify/data', [MacysListingVariationVerifyController::class, 'data'])->name('macys.listing.variation.verify.data');
    Route::post('/macys-listing-variation-verify/pull-listings', [MacysListingVariationVerifyController::class, 'pullListings'])->name('macys.listing.variation.verify.pull');

    Route::get('/macys-pricing', [\App\Http\Controllers\MarketPlace\MacyController::class, 'macysTabulatorView'])->name('macys.pricing');
    Route::get('/macys-data-json', [\App\Http\Controllers\MarketPlace\MacyController::class, 'macysDataJson'])->name('macys.data.json');
    Route::post('/macys-update-nr-req', [\App\Http\Controllers\MarketPlace\MacyController::class, 'updateNrReq'])->name('macys.update.nr.req');
    Route::post('/macys-save-sprice-tabulator', [\App\Http\Controllers\MarketPlace\MacyController::class, 'saveSpriceTabulator'])->name('macys.save.sprice.tabulator');
    Route::post('/macys-save-sprice-batch', [\App\Http\Controllers\MarketPlace\MacyController::class, 'saveSpriceUpdates'])->name('macys.save.sprice.batch');
    Route::post('/macys-push-price', [\App\Http\Controllers\MarketPlace\MacyController::class, 'pushPriceTabulator'])->name('macys.push.price');
    Route::get('/macys-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\MacyController::class, 'getTabulatorColumnVisibility'])->name('macys.pricing.column.get');
    Route::post('/macys-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\MacyController::class, 'setTabulatorColumnVisibility'])->name('macys.pricing.column.set');
    Route::get('/macy-lmp-data', [\App\Http\Controllers\MarketPlace\MacyController::class, 'getMacyLmpData'])->name('macy.lmp.data');
    Route::post('/macy-lmp-add', [\App\Http\Controllers\MarketPlace\MacyController::class, 'addMacyLmp'])->name('macy.lmp.add');
    Route::post('/macy-lmp-update', [\App\Http\Controllers\MarketPlace\MacyController::class, 'updateMacyLmp'])->name('macy.lmp.update');
    Route::post('/macy-lmp-delete', [\App\Http\Controllers\MarketPlace\MacyController::class, 'deleteMacyLmp'])->name('macy.lmp.delete');

    // Purchasing Power Listing Variation Verify — purchasing_power_products + Mirakl offers (/purchasing-power-pricing)
    Route::get('/purchasing-power-listing-variation-verify', [PurchasingPowerListingVariationVerifyController::class, 'index'])->name('purchasing.power.listing.variation.verify');
    Route::get('/purchasing-power-listing-variation-verify/data', [PurchasingPowerListingVariationVerifyController::class, 'data'])->name('purchasing.power.listing.variation.verify.data');
    Route::post('/purchasing-power-listing-variation-verify/pull-listings', [PurchasingPowerListingVariationVerifyController::class, 'pullListings'])->name('purchasing.power.listing.variation.verify.pull');

    // Purchasing Power Pricing Routes (Tabulator)
    Route::get('/purchasing-power-pricing', [\App\Http\Controllers\MarketPlace\PurchasingPowerController::class, 'pricingView'])->name('purchasing.power.pricing');
    Route::get('/pp-data-json', [\App\Http\Controllers\MarketPlace\PurchasingPowerController::class, 'dataJson'])->name('pp.data.json');
    Route::post('/pp-update-nr-req', [\App\Http\Controllers\MarketPlace\PurchasingPowerController::class, 'updateNrReq'])->name('pp.update.nr.req');
    Route::post('/pp-update-links', [\App\Http\Controllers\MarketPlace\PurchasingPowerController::class, 'updateLinks'])->name('pp.update.links');
    Route::post('/pp-save-sprice-tabulator', [\App\Http\Controllers\MarketPlace\PurchasingPowerController::class, 'saveSpriceTabulator'])->name('pp.save.sprice.tabulator');
    Route::post('/pp-save-sprice-batch', [\App\Http\Controllers\MarketPlace\PurchasingPowerController::class, 'saveSpriceUpdates'])->name('pp.save.sprice.batch');
    Route::get('/pp-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\PurchasingPowerController::class, 'getColumnVisibility'])->name('pp.pricing.column.get');
    Route::post('/pp-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\PurchasingPowerController::class, 'setColumnVisibility'])->name('pp.pricing.column.set');

    // Purchasing Power Sales Routes — Shopify orders from shopify_raw_orders (/shopify)
    Route::get('/purchasing-power-sales', [\App\Http\Controllers\MarketPlace\PurchasingPowerController::class, 'salesView'])->name('purchasing.power.sales');
    Route::get('/pp-sales-data-json', [\App\Http\Controllers\MarketPlace\PurchasingPowerController::class, 'salesDataJson'])->name('pp.sales.data.json');
    Route::get('/pp-sales-stats', [\App\Http\Controllers\MarketPlace\PurchasingPowerController::class, 'salesStats'])->name('pp.sales.stats');

    // Reverb Pricing Routes (Tabulator)
    Route::get('/reverb-pricing', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'reverbTabulatorView'])->name('reverb.pricing');
    Route::get('/reverb-data-json', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'reverbDataJson'])->name('reverb.data.json');
    Route::get('/reverb-daily-data-totals-json', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'reverbDailyDataTotalsJson'])->name('reverb.daily.data.totals.json');
    Route::get('/reverb-metrics-history', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'getMetricsHistory'])->name('reverb.metrics.history');
    Route::post('/reverb-update-listed-live', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'updateReverbListedLive'])->name('reverb.update.listed.live');
    Route::post('/reverb-save-sprice', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'saveSpriceUpdates'])->name('reverb.save.sprice');
    Route::post('/reverb-clear-sprice', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'clearReverbSprice'])->name('reverb.clear.sprice');
    Route::post('/reverb-update-sprice-status', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'updateReverbSpriceStatus'])->name('reverb.update.sprice.status');
    Route::post('/reverb-push-bump', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'queuePushBump'])->name('reverb.push-bump.queue');
    Route::get('/reverb-push-bump/status', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'pushBumpJobStatus'])->name('reverb.push-bump.status');
    Route::post('/reverb-push-bump/cancel', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'cancelPushBump'])->name('reverb.push-bump.cancel');
    // Reverb Bump — raw API data (Tabulator) + push / pull
    Route::get('/reverb-bump', [\App\Http\Controllers\MarketPlace\ReverbBumpController::class, 'index'])->name('reverb.bump.raw');
    Route::get('/reverb-bump/data', [\App\Http\Controllers\MarketPlace\ReverbBumpController::class, 'data'])->name('reverb.bump.raw.data');
    Route::post('/reverb-bump/pull', [\App\Http\Controllers\MarketPlace\ReverbBumpController::class, 'pull'])->name('reverb.bump.raw.pull');
    Route::post('/reverb-bump/push', [\App\Http\Controllers\MarketPlace\ReverbBumpController::class, 'push'])->name('reverb.bump.raw.push');
    Route::get('/reverb-bump/rule-config', [\App\Http\Controllers\MarketPlace\ReverbBumpController::class, 'ruleConfig'])->name('reverb.bump.rule.config');
    Route::post('/reverb-bump/rule-apply', [\App\Http\Controllers\MarketPlace\ReverbBumpController::class, 'ruleApply'])->name('reverb.bump.rule.apply');
    Route::get('/reverb-bump-log', [\App\Http\Controllers\MarketPlace\ReverbBumpController::class, 'logIndex'])->name('reverb.bump.log');
    Route::get('/reverb-bump-log/data', [\App\Http\Controllers\MarketPlace\ReverbBumpController::class, 'logData'])->name('reverb.bump.log.data');
    Route::post('/reverb-save-links', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'saveLinks'])->name('reverb.save.links');
    Route::post('/reverb-save-recommended-bid', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'saveRecommendedBid'])->name('reverb.save.recommended.bid');
    Route::post('/reverb-save-recommended-bids', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'saveRecommendedBids'])->name('reverb.save.recommended.bids');
    Route::post('/reverb-save-bump-req', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'saveBumpReq'])->name('reverb.save.bump.req');
    Route::get('/reverb-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'getColumnVisibility'])->name('reverb.pricing.column.get');
    Route::post('/reverb-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'setColumnVisibility'])->name('reverb.pricing.column.set');
    Route::get('/reverb-lmp-data', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'getReverbLmpData'])->name('reverb.lmp.data');
    Route::post('/reverb-lmp-add', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'addReverbLmp'])->name('reverb.lmp.add');
    Route::post('/reverb-lmp-update', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'updateReverbLmp'])->name('reverb.lmp.update');
    Route::post('/reverb-lmp-delete', [\App\Http\Controllers\MarketPlace\ReverbController::class, 'deleteReverbLmp'])->name('reverb.lmp.delete');
    Route::get('/reverb/fallback-stats', [\App\Http\Controllers\MarketPlace\ReverbSyncController::class, 'fallbackStats'])->name('reverb.fallback.stats');

    // Reverb Sales Routes (Tabulator - Daily Sales Data)
    Route::get('/reverb-sales', [\App\Http\Controllers\MarketPlace\ReverbSalesController::class, 'reverbSalesTabulatorView'])->name('reverb.sales');
    Route::get('/reverb/sales/daily-data', [\App\Http\Controllers\MarketPlace\ReverbSalesController::class, 'getDailyData'])->name('reverb.sales.daily.data');
    Route::get('/reverb/sales/l60-sales', [\App\Http\Controllers\MarketPlace\ReverbSalesController::class, 'getL60Sales'])->name('reverb.sales.l60');
    Route::get('/reverb/sales/column-visibility', [\App\Http\Controllers\MarketPlace\ReverbSalesController::class, 'getColumnVisibility'])->name('reverb.sales.column.get');
    Route::post('/reverb/sales/column-visibility', [\App\Http\Controllers\MarketPlace\ReverbSalesController::class, 'saveColumnVisibility'])->name('reverb.sales.column.set');
    Route::get('/admin/shopify-store/{store}', function ($store) {
        $allowed = ['prolightsounds', 'main', '5core', 'business'];
        if (in_array($store, $allowed)) {
            session(['shopify_active_store' => $store]);

            return "Switched to {$store} store. Current store: ".session('shopify_active_store');
        }

        return 'Invalid store. Allowed: '.implode(', ', $allowed);
    })->middleware('auth')->name('admin.shopify-store.switch');

    // CVR Master Routes (Tabulator)
    Route::get('/cvr-master', [CvrMasterController::class, 'index'])->name('cvr.master');
    Route::get('/cvr-master-data-json', [CvrMasterController::class, 'getCvrDataJson'])->name('cvr.master.data.json');
    Route::get('/cvr-master-breakdown', [CvrMasterController::class, 'getBreakdownData'])->name('cvr.master.breakdown');
    Route::get('/cvr-master-temu-lmp', [CvrMasterController::class, 'getTemuLmpData'])->name('cvr.master.temu.lmp');
    Route::post('/cvr-master-lmp-ignore', [CvrMasterController::class, 'toggleLmpIgnored'])->name('cvr.master.lmp.ignore');
    Route::get('/cvr-master-column-visibility', [CvrMasterController::class, 'getColumnVisibility'])->name('cvr.master.column.get');
    Route::post('/cvr-master-column-visibility', [CvrMasterController::class, 'saveColumnVisibility'])->name('cvr.master.column.set');
    Route::post('/cvr-master-remark', [CvrMasterController::class, 'saveRemark'])->name('cvr.master.remark.save');
    Route::get('/cvr-master-remark-history/{sku}', [CvrMasterController::class, 'getRemarkHistory'])->name('cvr.master.remark.history');
    Route::get('/cvr-master-remark-latest/{sku}', [CvrMasterController::class, 'getLatestRemark'])->name('cvr.master.remark.latest');
    Route::post('/cvr-master-remark-toggle/{id}', [CvrMasterController::class, 'toggleRemarkSolved'])->name('cvr.master.remark.toggle');
    Route::get('/cvr-master-amazon-sprice-table', [CvrMasterController::class, 'getAmazonSpriceTableData'])->name('cvr.master.amazon.sprice.table');
    Route::get('/cvr-master-chart-data', [CvrMasterController::class, 'getPricingMasterChartData'])->name('cvr.master.chart.data');
    Route::get('/cvr-master-channel-price-chart', [CvrMasterController::class, 'getChannelPriceChartData'])->name('cvr.master.channel.price.chart');
    Route::get('/cvr-master-channel-l30-chart', [CvrMasterController::class, 'getChannelL30ChartData'])->name('cvr.master.channel.l30.chart');
    Route::post('/cvr-master-save-suggested-data', [CvrMasterController::class, 'saveSuggestedData'])->name('cvr.master.save.suggested');
    Route::post('/cvr-master-push-price', [CvrMasterController::class, 'pushPriceToAmazon'])->name('cvr.master.push.price');
    // "SPRICE $" box of the SKU modal: its own saved value per SKU (independent of Amazon / any channel SPRICE)
    Route::get('/price-increase-box-sprice', [\App\Http\Controllers\MarketPlace\PriceIncreaseBoxSpriceController::class, 'show'])->name('price.increase.box.sprice.show');
    Route::post('/price-increase-box-sprice', [\App\Http\Controllers\MarketPlace\PriceIncreaseBoxSpriceController::class, 'save'])->name('price.increase.box.sprice.save');
    // "Sugg Std Prc" column of /price-increase: editable suggested Std Price per SKU (amazon_data_view.SUGGESTED_STD_PRICE)
    Route::post('/price-increase-suggested-std', [\App\Http\Controllers\MarketPlace\StdPricingController::class, 'saveSuggested'])->name('price.increase.suggested.std.save');
    // Same push, but remembers the result: failed pushes are retried hourly, e-mailed and shown as a red alert on /price-increase
    Route::post('/price-push-tracked', [\App\Http\Controllers\MarketPlace\PricePushPendingController::class, 'push'])->name('price.push.tracked');
    // Several channels pushed on the server in the background (keeps going after a page refresh) + its progress
    Route::post('/price-push-background', [\App\Http\Controllers\MarketPlace\PricePushPendingController::class, 'pushBackground'])->name('price.push.background');
    Route::get('/price-push-status', [\App\Http\Controllers\MarketPlace\PricePushPendingController::class, 'status'])->name('price.push.status');
    Route::get('/price-push-pending', [\App\Http\Controllers\MarketPlace\PricePushPendingController::class, 'index'])->name('price.push.pending');
    Route::post('/price-push-pending/retry', [\App\Http\Controllers\MarketPlace\PricePushPendingController::class, 'retry'])->name('price.push.pending.retry');
    Route::get('/cvr-master-siblings', [CvrMasterController::class, 'getSiblingSkus'])->name('cvr.master.siblings');
    Route::get('/cvr-master-push-history', [CvrMasterController::class, 'getSkuPushHistory'])->name('cvr.master.push.history');
    Route::post('/cvr-master-bulk-change-price', [CvrMasterController::class, 'bulkChangePrice'])->name('cvr.master.bulk.change.price');
    Route::post('/cvr-master-prc-cpr', [CvrMasterController::class, 'getPrcCprReport'])->name('cvr.master.prc.cpr');

    // Pricing Master CVR Route (uses CVR Master controller)
    Route::get('/pricing-master-cvr', [CvrMasterController::class, 'pricingMasterCvrView'])->name('pricing.master.cvr');

    // Price Increase Route (same logic / datatable as pricing-master-cvr)
    Route::get('/price-increase', [CvrMasterController::class, 'priceIncreaseView'])->name('price.increase');

    // Pricing Errors Fix — PEF UI; live data from same CvrMasterController / price-increase calculation
    Route::get('/pricing-errors-fix', [CvrMasterController::class, 'pricingErrorsFixView'])->name('pricing.errors.fix');
    Route::get('/pricing-errors-fix-data-json', [CvrMasterController::class, 'pricingErrorsFixDataJson'])->name('pricing.errors.fix.data');
    Route::get('/pricing-errors-fix-channels', [CvrMasterController::class, 'pricingErrorsFixChannelsJson'])->name('pricing.errors.fix.channels');
    Route::get('/pricing-errors-fix-dil-prmt', [CvrMasterController::class, 'pricingErrorsFixDilPrmtRules'])->name('pricing.errors.fix.dil-prmt');
    Route::post('/pricing-errors-fix-dil-prmt', [CvrMasterController::class, 'pricingErrorsFixSaveDilPrmtRules'])->name('pricing.errors.fix.dil-prmt.save');
    Route::get('/pricing-errors-fix-cvr-cpn', [CvrMasterController::class, 'pricingErrorsFixCvrCpnRules'])->name('pricing.errors.fix.cvr-cpn');
    Route::post('/pricing-errors-fix-cvr-cpn', [CvrMasterController::class, 'pricingErrorsFixSaveCvrCpnRules'])->name('pricing.errors.fix.cvr-cpn.save');
    Route::post('/pricing-errors-fix-ebay1-coupon', [CvrMasterController::class, 'pricingErrorsFixEbay1Coupon'])->name('pricing.errors.fix.ebay1-coupon');
    Route::post('/pricing-errors-fix-ebay1-promotion', [CvrMasterController::class, 'pricingErrorsFixEbay1Promotion'])->name('pricing.errors.fix.ebay1-promotion');
    Route::post('/pricing-errors-fix-ebay-pull-prices', [CvrMasterController::class, 'pricingErrorsFixEbayPullPrices'])->name('pricing.errors.fix.ebay-pull-prices');
    Route::post('/pricing-errors-fix-push', [CvrMasterController::class, 'pricingErrorsFixQueuePush'])->name('pricing.errors.fix.push');
    Route::get('/pricing-errors-fix-push-status', [CvrMasterController::class, 'pricingErrorsFixPushJobStatus'])->name('pricing.errors.fix.push.status');
    Route::post('/pricing-errors-fix-push-cancel', [CvrMasterController::class, 'pricingErrorsFixCancelPush'])->name('pricing.errors.fix.push.cancel');
    Route::post('/pricing-errors-fix-badge-snapshot', [CvrMasterController::class, 'pricingErrorsFixBadgeSnapshot'])->name('pricing.errors.fix.badge.snapshot');

    // Views Master — same SKU × channel rows as /pricing-errors-fix, only sites that store views
    Route::get('/views-master', [ViewsMasterController::class, 'index'])->name('views.master');
    Route::get('/views-master-data-json', [ViewsMasterController::class, 'dataJson'])->name('views.master.data');

    // WMPNM Dil (copy of price-increase; same datatable /cvr-master-data-json)
    Route::get('/wmpnm-dil', [CvrMasterController::class, 'wmpnmDilView'])->name('wmpnm.dil');

    // Sold Master Route (uses CVR Master controller)
    Route::get('/sold-master', [CvrMasterController::class, 'soldMasterView'])->name('sold.master');

    // TikTok 1 Listing Variation Verify (Parent / Required / Parent Vs Listed SKU)
    Route::get('/tiktok-listing-variation-verify', [TikTokListingVariationVerifyController::class, 'index'])->name('tiktok.listing.variation.verify');
    Route::get('/tiktok-listing-variation-verify/data', [TikTokListingVariationVerifyController::class, 'data'])->name('tiktok.listing.variation.verify.data');
    Route::post('/tiktok-listing-variation-verify/pull-listings', [TikTokListingVariationVerifyController::class, 'pullListings'])->name('tiktok.listing.variation.verify.pull');

    // TikTok 2 Listing Variation Verify (Parent / Required / Parent Vs Listed SKU) — listings from tiktok_products_two (/tiktok-2-pricing)
    Route::get('/tiktok-2-listing-variation-verify', [TikTok2ListingVariationVerifyController::class, 'index'])->name('tiktok2.listing.variation.verify');
    Route::get('/tiktok-2-listing-variation-verify/data', [TikTok2ListingVariationVerifyController::class, 'data'])->name('tiktok2.listing.variation.verify.data');
    Route::post('/tiktok-2-listing-variation-verify/pull-listings', [TikTok2ListingVariationVerifyController::class, 'pullListings'])->name('tiktok2.listing.variation.verify.pull');
    // Alias (no hyphen after tiktok) → canonical URL
    Route::redirect('/tiktok2-listing-variation-verify', '/tiktok-2-listing-variation-verify');
    Route::redirect('/tiktok2-listing-variation-verify/data', '/tiktok-2-listing-variation-verify/data');

    // TikTok Pricing Routes (Tabulator)
    Route::get('/tiktok-pricing', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'tiktokTabulatorView'])->name('tiktok.pricing');
    Route::get('/tiktok-2-pricing', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'tiktok2TabulatorView'])->name('tiktok2.pricing');
    // 0 Sold Automation (TikTok 1 / TikTok 2): switch + status + the SKUs in the "Zero sold" activity (pricing page column).
    Route::get('/tiktok-zero-sold-automation', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'zeroSoldAutomationStatus'])->name('tiktok.zero-sold-automation.show');
    Route::post('/tiktok-zero-sold-automation', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'saveZeroSoldAutomation'])->name('tiktok.zero-sold-automation.save');
    Route::get('/tiktok2-zero-sold-automation', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'zeroSoldAutomationStatus'])->defaults('channel', 'tiktok2')->name('tiktok2.zero-sold-automation.show');
    Route::post('/tiktok2-zero-sold-automation', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'saveZeroSoldAutomation'])->defaults('channel', 'tiktok2')->name('tiktok2.zero-sold-automation.save');
    Route::get('/tiktok-data-json', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'tiktokDataJson'])->name('tiktok.data.json');
    Route::get('/tiktok-2-data-json', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'tiktok2DataJson'])->name('tiktok2.data.json');
    Route::get('/tiktok-distinct-campaign-count', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'tiktokDistinctCampaignCount'])->name('tiktok.distinct.campaign.count');
    Route::get('/tiktok-badge-chart-data', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'tiktokBadgeChartData'])->name('tiktok.badge.chart.data');
    Route::get('/tiktok-2-badge-chart-data', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'tiktok2BadgeChartData'])->name('tiktok2.badge.chart.data');
    // Per-SKU Price chart history (same role as /ebay-metrics-history)
    Route::get('/tiktok-metrics-history', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'tiktokMetricsHistory'])->name('tiktok.metrics.history');
    Route::get('/tiktok-2-metrics-history', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'tiktok2MetricsHistory'])->name('tiktok2.metrics.history');
    // TikTok 1 & 2 products come from Shop API (sync:tiktok-api-data) — no CSV/sheet upload.
    Route::post('/tiktok-2-sync-from-api', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'syncTikTok2FromApi'])->name('tiktok2.sync.from.api');
    Route::post('/tiktok-save-sprice', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'saveSpriceUpdates'])->name('tiktok.save.sprice');
    Route::post('/tiktok-2-save-sprice', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'saveSpriceTiktokTwoUpdates'])->name('tiktok2.save.sprice');
    Route::post('/tiktok-update-sprice-status', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'updateSpriceStatus'])->name('tiktok.update.sprice.status');
    Route::post('/tiktok-2-update-sprice-status', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'updateSpriceTiktokTwoStatus'])->name('tiktok2.update.sprice.status');
    Route::post('/tiktok-save-nrp', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'saveTiktokShopNrp'])->name('tiktok.save.nrp');
    Route::post('/tiktok-save-links', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'saveLinks'])->name('tiktok.save.links');
    // LMP modal endpoints for /tiktok-pricing — talks to tiktok_sku_competitors
    Route::get('/tiktok/competitors', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'getTiktokCompetitors'])->name('tiktok.competitors.get');
    Route::post('/tiktok/competitors', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'addTiktokCompetitor'])->name('tiktok.competitors.add');
    Route::post('/tiktok/competitors/update', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'updateTiktokCompetitor'])->name('tiktok.competitors.update');
    Route::post('/tiktok/competitors/delete', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'deleteTiktokCompetitor'])->name('tiktok.competitors.delete');
    Route::post('/tiktok-2-save-links', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'saveTiktokTwoLinks'])->name('tiktok2.save.links');
    Route::post('/tiktok-2-save-nrp', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'saveTiktokTwoNrp'])->name('tiktok2.save.nrp');
    Route::get('/tiktok-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'getColumnVisibility'])->name('tiktok.pricing.column.get');
    Route::post('/tiktok-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\TikTokPricingController::class, 'setColumnVisibility'])->name('tiktok.pricing.column.set');

    // Shopify B2C Tabulator Routes
    // Shopify B2C Listing Variation Verify — listings from shopify_skus (/shopify-b2c-pricing)
    Route::get('/shopify-b2c-listing-variation-verify', [ShopifyB2cListingVariationVerifyController::class, 'index'])->name('shopify.b2c.listing.variation.verify');
    Route::get('/shopify-b2c-listing-variation-verify/data', [ShopifyB2cListingVariationVerifyController::class, 'data'])->name('shopify.b2c.listing.variation.verify.data');
    Route::post('/shopify-b2c-listing-variation-verify/pull-listings', [ShopifyB2cListingVariationVerifyController::class, 'pullListings'])->name('shopify.b2c.listing.variation.verify.pull');

    Route::get('/shopify-b2c-pricing', [\App\Http\Controllers\MarketPlace\Shopifyb2cController::class, 'shopifyB2cTabulatorView'])->name('shopify.b2c.pricing');
    // Shopify Open Box Analytics — separate page + calc from the eBay 2 Open Box page
    Route::get('/shopify-openbox-analytics', [\App\Http\Controllers\MarketPlace\ShopifyOpenBoxAnalyticsController::class, 'view'])->name('shopify.openbox.analytics');
    Route::get('/shopify-openbox-analytics/data', [\App\Http\Controllers\MarketPlace\ShopifyOpenBoxAnalyticsController::class, 'data'])->name('shopify.openbox.analytics.data');
    Route::get('/shopify-b2c-data-json', [\App\Http\Controllers\MarketPlace\Shopifyb2cController::class, 'shopifyB2cDataJson'])->name('shopify.b2c.data.json');
    Route::get('/shopify-b2c-badge-chart-data', [\App\Http\Controllers\MarketPlace\Shopifyb2cController::class, 'getShopifyB2cBadgeChartData'])->name('shopify.b2c.badge.chart.data');
    Route::get('/shopify-b2c-badge-prev-day', [\App\Http\Controllers\MarketPlace\Shopifyb2cController::class, 'getShopifyB2cBadgePrevDay'])->name('shopify.b2c.badge.prev.day');
    Route::post('/shopify-b2c-badge-stats-save', [\App\Http\Controllers\MarketPlace\Shopifyb2cController::class, 'saveShopifyB2cBadgeStats'])->name('shopify.b2c.badge.stats.save');
    Route::post('/shopify-b2c-update-listed-live', [\App\Http\Controllers\MarketPlace\Shopifyb2cController::class, 'updateShopifyB2cListedLive'])->name('shopify.b2c.update.listed.live');
    Route::get('/shopify-b2c-cvr-price-rule', [\App\Http\Controllers\MarketPlace\Shopifyb2cController::class, 'shopifyB2cCvrPriceRuleGet'])->name('shopify.b2c.cvr-price-rule');
    Route::post('/shopify-b2c-cvr-price-rule', [\App\Http\Controllers\MarketPlace\Shopifyb2cController::class, 'shopifyB2cCvrPriceRuleSave'])->name('shopify.b2c.cvr-price-rule.save');
    Route::get('/shopify-b2c-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\Shopifyb2cController::class, 'getColumnVisibility'])->name('shopify.b2c.pricing.column.get');
    Route::post('/shopify-b2c-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\Shopifyb2cController::class, 'setColumnVisibility'])->name('shopify.b2c.pricing.column.set');

    // Shopify B2B Listing Variation Verify — listings from shopify_skus (/shopify-b2b-pricing)
    Route::get('/shopify-b2b-listing-variation-verify', [ShopifyB2bListingVariationVerifyController::class, 'index'])->name('shopify.b2b.listing.variation.verify');
    Route::get('/shopify-b2b-listing-variation-verify/data', [ShopifyB2bListingVariationVerifyController::class, 'data'])->name('shopify.b2b.listing.variation.verify.data');
    Route::post('/shopify-b2b-listing-variation-verify/pull-listings', [ShopifyB2bListingVariationVerifyController::class, 'pullListings'])->name('shopify.b2b.listing.variation.verify.pull');

    // Shopify B2B Tabulator Routes (sales from /shopify-b2b/daily-sales; price/SPRICE via pricing-master-cvr sb2b)
    Route::get('/shopify-b2b-pricing', [\App\Http\Controllers\MarketPlace\Shopifyb2bController::class, 'shopifyB2bTabulatorView'])->name('shopify.b2b.pricing');
    Route::get('/shopify-b2b-data-json', [\App\Http\Controllers\MarketPlace\Shopifyb2bController::class, 'shopifyB2bDataJson'])->name('shopify.b2b.data.json');
    Route::post('/shopify-b2b-update-listed-live', [\App\Http\Controllers\MarketPlace\Shopifyb2bController::class, 'updateShopifyB2bListedLive'])->name('shopify.b2b.update.listed.live');
    Route::get('/shopify-b2b-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\Shopifyb2bController::class, 'getColumnVisibility'])->name('shopify.b2b.pricing.column.get');
    Route::post('/shopify-b2b-pricing-column-visibility', [\App\Http\Controllers\MarketPlace\Shopifyb2bController::class, 'setColumnVisibility'])->name('shopify.b2b.pricing.column.set');
    Route::post('/shopify-b2b/save-sprice', [\App\Http\Controllers\MarketPlace\Shopifyb2bController::class, 'saveSpriceToDatabase'])->name('shopify.b2b.save.sprice');
    Route::post('/shopify-b2b/push-website-sprice', [\App\Http\Controllers\MarketPlace\Shopifyb2bController::class, 'pushSpriceToWebsite'])->name('shopify.b2b.push.website.sprice');
    Route::post('/shopify-b2b/pull-website-prices', [\App\Http\Controllers\MarketPlace\Shopifyb2bController::class, 'pullWebsitePrices'])->name('shopify.b2b.pull.website.prices');
    Route::get('/business-5core-volume-pricing', [\App\Http\Controllers\MarketPlace\Business5CoreVolumePricingController::class, 'index'])->name('business5core.volume-pricing');
    Route::get('/business-5core-volume-pricing/data', [\App\Http\Controllers\MarketPlace\Business5CoreVolumePricingController::class, 'data'])->name('business5core.volume-pricing.data');
    Route::get('/business-5core-volume-pricing/rule', [\App\Http\Controllers\MarketPlace\Business5CoreVolumePricingController::class, 'rule'])->name('business5core.volume-pricing.rule');
    Route::post('/business-5core-volume-pricing/rule', [\App\Http\Controllers\MarketPlace\Business5CoreVolumePricingController::class, 'save'])->name('business5core.volume-pricing.rule.save');
    Route::post('/business-5core-volume-pricing/copy-ebay', [\App\Http\Controllers\MarketPlace\Business5CoreVolumePricingController::class, 'copyEbay'])->name('business5core.volume-pricing.copy-ebay');
    Route::get('/business-5core-zero-sold-coupon', [\App\Http\Controllers\MarketPlace\Business5CoreZeroSoldCouponController::class, 'show']);
    Route::post('/business-5core-zero-sold-coupon', [\App\Http\Controllers\MarketPlace\Business5CoreZeroSoldCouponController::class, 'save']);
    Route::post('/business-5core-zero-sold-coupon/copy-ebay', [\App\Http\Controllers\MarketPlace\Business5CoreZeroSoldCouponController::class, 'copyEbay']);
    Route::get('/business-5core-zero-sold-coupon/running', [\App\Http\Controllers\MarketPlace\Business5CoreZeroSoldCouponController::class, 'running']);
    Route::get('/business-5core-volume-pricing/store', [\App\Http\Controllers\MarketPlace\Business5CoreVolumePricingController::class, 'storePrices'])->name('business5core.volume-pricing.store');
    Route::post('/business-5core-volume-pricing/sku', [\App\Http\Controllers\MarketPlace\Business5CoreVolumePricingController::class, 'saveSku'])->name('business5core.volume-pricing.sku');
    Route::get('/business-5core-volume-pricing/bundles', [\App\Http\Controllers\MarketPlace\Business5CoreVolumePricingController::class, 'bundles'])->name('business5core.volume-pricing.bundles');
    Route::post('/business-5core-volume-pricing/bundles', [\App\Http\Controllers\MarketPlace\Business5CoreVolumePricingController::class, 'saveBundle'])->name('business5core.volume-pricing.bundles.save');
    Route::get('/business-5core-coupons', [\App\Http\Controllers\MarketPlace\Business5CoreCouponController::class, 'index'])->name('business5core.coupons');
    Route::get('/business-5core-coupons/data', [\App\Http\Controllers\MarketPlace\Business5CoreCouponController::class, 'data'])->name('business5core.coupons.data');
    Route::post('/business-5core-coupons', [\App\Http\Controllers\MarketPlace\Business5CoreCouponController::class, 'save'])->name('business5core.coupons.save');
    Route::delete('/business-5core-coupons/{id}', [\App\Http\Controllers\MarketPlace\Business5CoreCouponController::class, 'destroy'])->where('id', '[0-9]+')->name('business5core.coupons.destroy');

    // eBay 2 Sales Routes
    Route::get('/ebay2/daily-sales-data', [\App\Http\Controllers\Sales\Ebay2SalesController::class, 'getData'])->name('ebay2.daily.sales.data');
    Route::get('/ebay2/daily-sales', [\App\Http\Controllers\Sales\Ebay2SalesController::class, 'index'])->name('ebay2.daily.sales');
    Route::get('/ebay2-daily-sales-column-visibility', [\App\Http\Controllers\Sales\Ebay2SalesController::class, 'getColumnVisibility']);
    Route::post('/ebay2-daily-sales-column-visibility', [\App\Http\Controllers\Sales\Ebay2SalesController::class, 'saveColumnVisibility']);

    // eBay 3 Sales Routes
    Route::get('/ebay3/daily-sales-data', [\App\Http\Controllers\Sales\Ebay3SalesController::class, 'getData'])->name('ebay3.daily.sales.data');
    Route::get('/ebay3/daily-sales', [\App\Http\Controllers\Sales\Ebay3SalesController::class, 'index'])->name('ebay3.daily.sales');
    Route::get('/ebay3/l60-sales', [\App\Http\Controllers\Sales\Ebay3SalesController::class, 'getL60Sales'])->name('ebay3.l60.sales');
    Route::get('/ebay3-daily-sales-column-visibility', [\App\Http\Controllers\Sales\Ebay3SalesController::class, 'getColumnVisibility']);
    Route::post('/ebay3-daily-sales-column-visibility', [\App\Http\Controllers\Sales\Ebay3SalesController::class, 'saveColumnVisibility']);

    // Amazon Sales Routes
    Route::get('/amazon/daily-sales-data', [AmazonSalesController::class, 'getData'])->name('amazon.daily.sales.data');
    Route::get('/amazon/daily-sales-date-coverage', [AmazonSalesController::class, 'getDateCoverage'])->name('amazon.daily.sales.date.coverage');
    Route::get('/amazon/compare-datsheets-orders', [AmazonSalesController::class, 'compareDatsheetsWithOrders'])->name('amazon.compare.datsheets.orders');
    Route::get('/amazon/daily-sales', [AmazonSalesController::class, 'index'])->name('amazon.daily.sales');
    Route::get('/amazon-column-visibility', [AmazonSalesController::class, 'getColumnVisibility']);
    Route::post('/amazon-column-visibility', [AmazonSalesController::class, 'saveColumnVisibility']);
    Route::get('/amazon/debug-data', [AmazonSalesController::class, 'debugData'])->name('amazon.debug.data');
    Route::get('/amazon/test-data', [AmazonSalesDataTestController::class, 'testData'])->name('amazon.test.data');
    Route::get('/amazon/test-data/{date}', [AmazonSalesDataTestController::class, 'getDateDetails'])->name('amazon.test.data.date');

    // TikTok Sales Routes
    Route::get('/tiktok/daily-sales', [\App\Http\Controllers\Sales\TikTokSalesController::class, 'index'])->name('tiktok.daily.sales');
    Route::get('/tiktok/daily-sales-data', [\App\Http\Controllers\Sales\TikTokSalesController::class, 'getData'])->name('tiktok.daily.sales.data');
    Route::get('/tiktok-column-visibility', [\App\Http\Controllers\Sales\TikTokSalesController::class, 'getColumnVisibility']);
    Route::post('/tiktok-column-visibility', [\App\Http\Controllers\Sales\TikTokSalesController::class, 'saveColumnVisibility']);

    // TikTok 2 Sales Routes (upload-based, margin 0.80)
    Route::get('/tiktok-two/daily-sales', [\App\Http\Controllers\Sales\TikTokSalesController::class, 'indexTwo'])->name('tiktok.two.daily.sales');
    Route::get('/tiktok-two/daily-sales-data', [\App\Http\Controllers\Sales\TikTokSalesController::class, 'getDataTwo'])->name('tiktok.two.daily.sales.data');
    Route::post('/tiktok-two/upload', [\App\Http\Controllers\Sales\TikTokSalesController::class, 'uploadTwo'])->name('tiktok.two.upload');
    Route::get('/tiktok-two-column-visibility', [\App\Http\Controllers\Sales\TikTokSalesController::class, 'getColumnVisibilityTwo']);
    Route::post('/tiktok-two-column-visibility', [\App\Http\Controllers\Sales\TikTokSalesController::class, 'saveColumnVisibilityTwo']);

    // Depop Sheet Routes (margin 0.87)
    Route::get('/depop/sheet', [\App\Http\Controllers\Sales\DepopSalesController::class, 'index'])->name('depop.sheet');
    Route::get('/depop/sheet-data', [\App\Http\Controllers\Sales\DepopSalesController::class, 'getData'])->name('depop.sheet.data');
    Route::get('/fluf/sync-status', \App\Http\Controllers\Sales\FlufSyncStatusController::class)->name('fluf.sync.status');

    // Vinted Sheet Routes (margin 0.87)
    Route::get('/vinted/sheet', [\App\Http\Controllers\Sales\VintedSalesController::class, 'index'])->name('vinted.sheet');
    Route::get('/vinted/sheet-data', [\App\Http\Controllers\Sales\VintedSalesController::class, 'getData'])->name('vinted.sheet.data');
    Route::post('/vinted/sheet/save-sku', [\App\Http\Controllers\Sales\VintedSalesController::class, 'saveSku'])->name('vinted.sheet.save.sku');
    Route::post('/vinted/sheet/save-confirmation', [\App\Http\Controllers\Sales\VintedSalesController::class, 'saveConfirmation'])->name('vinted.sheet.save.confirmation');

    // Depop Pricing — editable Price / L30 per SKU, with CSV export/import round-trip
    Route::get('/depop/pricing',         [\App\Http\Controllers\MarketPlace\DepopController::class, 'pricingView'])->name('depop.pricing');
    Route::get('/depop/pricing/data',    [\App\Http\Controllers\MarketPlace\DepopController::class, 'getPricingData'])->name('depop.pricing.data');
    Route::get('/depop/pricing/export',  [\App\Http\Controllers\MarketPlace\DepopController::class, 'exportCsv'])->name('depop.pricing.export');
    Route::post('/depop/pricing/import', [\App\Http\Controllers\MarketPlace\DepopController::class, 'importCsv'])->name('depop.pricing.import');
    Route::post('/depop/pricing/save-sprice', [\App\Http\Controllers\MarketPlace\DepopController::class, 'saveSprice'])->name('depop.pricing.save.sprice');
    Route::get('/depop/pricing/column-visibility', [\App\Http\Controllers\MarketPlace\DepopController::class, 'getColumnVisibility'])->name('depop.pricing.column.get');
    Route::post('/depop/pricing/column-visibility', [\App\Http\Controllers\MarketPlace\DepopController::class, 'setColumnVisibility'])->name('depop.pricing.column.set');
    Route::post('/depop/pricing/sop-sheet', [\App\Http\Controllers\MarketPlace\DepopController::class, 'saveSopSheet'])->name('depop.pricing.sop-sheet');


    // Vinted Analytics — Depop-style Tabulator + CSV template (parent, sku, price, l30)
    Route::get('/vinted/analytics', [\App\Http\Controllers\MarketPlace\VintedAnalyticsController::class, 'pricingView'])->name('vinted.analytics');
    Route::get('/vinted/analytics/data', [\App\Http\Controllers\MarketPlace\VintedAnalyticsController::class, 'getPricingData'])->name('vinted.analytics.data');
    Route::get('/vinted/analytics/export', [\App\Http\Controllers\MarketPlace\VintedAnalyticsController::class, 'exportCsv'])->name('vinted.analytics.export');
    Route::get('/vinted/analytics/sample', [\App\Http\Controllers\MarketPlace\VintedAnalyticsController::class, 'downloadSample'])->name('vinted.analytics.sample');
    Route::post('/vinted/analytics/import', [\App\Http\Controllers\MarketPlace\VintedAnalyticsController::class, 'importCsv'])->name('vinted.analytics.import');
    Route::post('/vinted/analytics/save-sprice', [\App\Http\Controllers\MarketPlace\VintedAnalyticsController::class, 'saveSprice'])->name('vinted.analytics.save.sprice');
    Route::post('/vinted/analytics/save-op-sprice', [\App\Http\Controllers\MarketPlace\VintedAnalyticsController::class, 'saveOpSprice'])->name('vinted.analytics.save.op');
    Route::get('/vinted/analytics/lmp-data', [\App\Http\Controllers\MarketPlace\VintedAnalyticsController::class, 'getLmpData'])->name('vinted.analytics.lmp.data');
    Route::post('/vinted/analytics/lmp-add', [\App\Http\Controllers\MarketPlace\VintedAnalyticsController::class, 'addLmp'])->name('vinted.analytics.lmp.add');
    Route::post('/vinted/analytics/lmp-delete', [\App\Http\Controllers\MarketPlace\VintedAnalyticsController::class, 'deleteLmp'])->name('vinted.analytics.lmp.delete');
    Route::post('/vinted/analytics/sop-sheet', [\App\Http\Controllers\MarketPlace\VintedAnalyticsController::class, 'saveSopSheet'])->name('vinted.analytics.sop-sheet');
    Route::get('/vinted/analytics/column-visibility', [\App\Http\Controllers\MarketPlace\VintedAnalyticsController::class, 'getColumnVisibility'])->name('vinted.analytics.column.get');
    Route::post('/vinted/analytics/column-visibility', [\App\Http\Controllers\MarketPlace\VintedAnalyticsController::class, 'setColumnVisibility'])->name('vinted.analytics.column.set');

    // Vinted Main Image: the main product image of every SKU for Vinted (upload / bulk upload / download / ZIP).
    Route::get('/vinted/main-images', [\App\Http\Controllers\MarketPlace\VintedMainImageController::class, 'index'])->name('vinted.main.images');
    Route::get('/vinted/main-images/data', [\App\Http\Controllers\MarketPlace\VintedMainImageController::class, 'data'])->name('vinted.main.images.data');
    Route::post('/vinted/main-images/import-skus', [\App\Http\Controllers\MarketPlace\VintedMainImageController::class, 'importSkus'])->name('vinted.main.images.import');
    Route::post('/vinted/main-images/upload', [\App\Http\Controllers\MarketPlace\VintedMainImageController::class, 'upload'])->name('vinted.main.images.upload');
    Route::post('/vinted/main-images/bulk-upload', [\App\Http\Controllers\MarketPlace\VintedMainImageController::class, 'bulkUpload'])->name('vinted.main.images.bulk');
    Route::post('/vinted/main-images/delete', [\App\Http\Controllers\MarketPlace\VintedMainImageController::class, 'destroy'])->name('vinted.main.images.delete');
    Route::get('/vinted/main-images/download-zip', [\App\Http\Controllers\MarketPlace\VintedMainImageController::class, 'downloadZip'])->name('vinted.main.images.zip');
    Route::get('/vinted/main-images/download/{id}', [\App\Http\Controllers\MarketPlace\VintedMainImageController::class, 'download'])->whereNumber('id')->name('vinted.main.images.download');

    // Marketplace Export: fill a marketplace's own upload template (no API / API not working) from our masters.
    Route::get('/marketplace-export', [\App\Http\Controllers\MarketPlace\MarketplaceExportController::class, 'index'])->name('marketplace.export');
    Route::get('/marketplace-export/data', [\App\Http\Controllers\MarketPlace\MarketplaceExportController::class, 'data'])->name('marketplace.export.data');
    Route::post('/marketplace-export/template', [\App\Http\Controllers\MarketPlace\MarketplaceExportController::class, 'uploadTemplate'])->name('marketplace.export.template');
    Route::get('/marketplace-export/mapping', [\App\Http\Controllers\MarketPlace\MarketplaceExportController::class, 'mapping'])->name('marketplace.export.mapping');
    Route::post('/marketplace-export/mapping', [\App\Http\Controllers\MarketPlace\MarketplaceExportController::class, 'saveMapping'])->name('marketplace.export.mapping.save');
    Route::post('/marketplace-export/category', [\App\Http\Controllers\MarketPlace\MarketplaceExportController::class, 'setCategory'])->name('marketplace.export.category');
    Route::post('/marketplace-export/suggest', [\App\Http\Controllers\MarketPlace\MarketplaceExportController::class, 'suggest'])->name('marketplace.export.suggest');
    Route::post('/marketplace-export/confirm', [\App\Http\Controllers\MarketPlace\MarketplaceExportController::class, 'confirm'])->name('marketplace.export.confirm');
    Route::get('/marketplace-export/sku', [\App\Http\Controllers\MarketPlace\MarketplaceExportController::class, 'skuDetail'])->name('marketplace.export.sku');
    Route::post('/marketplace-export/values', [\App\Http\Controllers\MarketPlace\MarketplaceExportController::class, 'saveValues'])->name('marketplace.export.values');
    Route::post('/marketplace-export/check', [\App\Http\Controllers\MarketPlace\MarketplaceExportController::class, 'check'])->name('marketplace.export.check');
    Route::post('/marketplace-export/download', [\App\Http\Controllers\MarketPlace\MarketplaceExportController::class, 'download'])->name('marketplace.export.download');
    Route::get('/marketplace-export/sheet', [\App\Http\Controllers\MarketPlace\MarketplaceExportController::class, 'sheet'])->name('marketplace.export.sheet');
    Route::post('/marketplace-export/rows', [\App\Http\Controllers\MarketPlace\MarketplaceExportController::class, 'rows'])->name('marketplace.export.rows');

    // Instagram Shop Analytics — Depop-style Tabulator + CSV template (parent, sku, price, l30)
    Route::get('/instagram/analytics', [\App\Http\Controllers\MarketPlace\InstagramAnalyticsController::class, 'pricingView'])->name('instagram.analytics');
    Route::get('/instagram/analytics/data', [\App\Http\Controllers\MarketPlace\InstagramAnalyticsController::class, 'getPricingData'])->name('instagram.analytics.data');
    Route::get('/instagram/analytics/export', [\App\Http\Controllers\MarketPlace\InstagramAnalyticsController::class, 'exportCsv'])->name('instagram.analytics.export');
    Route::get('/instagram/analytics/sample', [\App\Http\Controllers\MarketPlace\InstagramAnalyticsController::class, 'downloadSample'])->name('instagram.analytics.sample');
    Route::post('/instagram/analytics/import', [\App\Http\Controllers\MarketPlace\InstagramAnalyticsController::class, 'importCsv'])->name('instagram.analytics.import');
    Route::post('/instagram/analytics/save-sprice', [\App\Http\Controllers\MarketPlace\InstagramAnalyticsController::class, 'saveSprice'])->name('instagram.analytics.save.sprice');

    Route::get('/instagram-shop/sold', [\App\Http\Controllers\MarketPlace\InstagramShopSoldController::class, 'index'])->name('instagram.shop.sold');
    Route::get('/instagram-shop/sold/data', [\App\Http\Controllers\MarketPlace\InstagramShopSoldController::class, 'data'])->name('instagram.shop.sold.data');

    // Missing Listing — channel_master rows (image + channel) plus DAR submissions
    Route::get('/missing-listing',              [\App\Http\Controllers\MarketPlace\MissingListingController::class, 'index'])->name('missing.listing');
    Route::get('/missing-listing/data',         [\App\Http\Controllers\MarketPlace\MissingListingController::class, 'getData'])->name('missing.listing.data');
    Route::get('/missing-listing-c2c',          [\App\Http\Controllers\MarketPlace\MissingListingController::class, 'indexC2c'])->name('missing.listing.c2c');
    Route::get('/missing-listing-c2c/data',     [\App\Http\Controllers\MarketPlace\MissingListingController::class, 'getC2cData'])->name('missing.listing.c2c.data');
    Route::get('/missing-listing/chart-data',  [\App\Http\Controllers\MarketPlace\MissingListingController::class, 'chartData'])->name('missing.listing.chart.data');
    Route::post('/missing-listing/recount-channel', [\App\Http\Controllers\MarketPlace\MissingListingController::class, 'recountChannel'])->name('missing.listing.recount');
    Route::get('/listing-catalogue/chart-data', [\App\Http\Controllers\MarketPlace\ListingCatalogueController::class, 'chartData'])->name('listing.catalogue.chart.data');
    Route::post('/missing-listing/dar/submit',         [\App\Http\Controllers\MarketPlace\MissingListingController::class, 'submitDar'])->name('missing.listing.dar.submit');
    Route::get('/missing-listing/dar/history',         [\App\Http\Controllers\MarketPlace\MissingListingController::class, 'darHistory'])->name('missing.listing.dar.history');
    Route::post('/missing-listing/seller-portal/save', [\App\Http\Controllers\MarketPlace\MissingListingController::class, 'updateSellerPortal'])->name('missing.listing.seller.portal.save');
    Route::post('/missing-listing/listing-mode/save', [\App\Http\Controllers\MarketPlace\MissingListingController::class, 'updateListingMode'])->name('missing.listing.listing.mode.save');
    Route::post('/missing-listing/csv-import/{channel}', [\App\Http\Controllers\MarketPlace\MissingListingController::class, 'importSheetCsv'])
        ->where('channel', \App\Support\Marketplace\SheetListingCatalog::routePattern())
        ->name('missing.listing.csv.import');

    // Master listing form for marketplaces with no API (details come from our masters, exported as CSV)
    Route::get('/master-listing/{channel}/skus', [\App\Http\Controllers\MarketPlace\MasterListingController::class, 'skus'])
        ->where('channel', \App\Support\Marketplace\MasterListingDetails::routePattern())
        ->name('master.listing.skus');
    Route::post('/master-listing/{channel}/details', [\App\Http\Controllers\MarketPlace\MasterListingController::class, 'details'])
        ->where('channel', \App\Support\Marketplace\MasterListingDetails::routePattern())
        ->name('master.listing.details');

    // LMP Overall — parent/SKU inventory with Amz, eBay, Temu, and Google LMP
    Route::get('/lmp-overall', [\App\Http\Controllers\MarketPlace\LmpOverallController::class, 'index'])->name('lmp.overall');
    Route::get('/lmp-overall/data', [\App\Http\Controllers\MarketPlace\LmpOverallController::class, 'data'])->name('lmp.overall.data');
    Route::get('/lmp-overall/sku-metrics', [\App\Http\Controllers\MarketPlace\LmpOverallController::class, 'skuMetrics'])->name('lmp.overall.sku-metrics');
    Route::post('/lmp-overall/save', [\App\Http\Controllers\MarketPlace\LmpOverallController::class, 'save'])->name('lmp.overall.save');
    Route::get('/lmp-overall/sprice-map', [\App\Http\Controllers\MarketPlace\LmpOverallController::class, 'spriceMap'])->name('lmp.overall.sprice-map');
    Route::post('/lmp-overall/sprice', [\App\Http\Controllers\MarketPlace\LmpOverallController::class, 'saveSprice'])->name('lmp.overall.sprice');

    // Amz Competitor Analysis — Active /product-master rows with the Amazon LMP column
    Route::get('/amz-competitor-analysis', [\App\Http\Controllers\MarketPlace\AmzCompetitorAnalysisController::class, 'index'])->name('amz.competitor.analysis');
    Route::get('/amz-competitor-analysis/data', [\App\Http\Controllers\MarketPlace\AmzCompetitorAnalysisController::class, 'data'])->name('amz.competitor.analysis.data');
    Route::post('/amz-competitor-analysis/default', [\App\Http\Controllers\MarketPlace\AmzCompetitorAnalysisController::class, 'saveDefault'])->name('amz.competitor.analysis.default');
Route::post('/amz-competitor-analysis/lmp-status', [\App\Http\Controllers\MarketPlace\AmzCompetitorAnalysisController::class, 'saveLmpStatus'])->name('amz.competitor.analysis.lmp-status');

    // Std pricing — parent/SKU inventory, ovl30, dil, and Amazon Std Price
    Route::get('/std-pricing', [\App\Http\Controllers\MarketPlace\StdPricingController::class, 'index'])->name('std.pricing');
    Route::get('/std-pricing/data', [\App\Http\Controllers\MarketPlace\StdPricingController::class, 'data'])->name('std.pricing.data');
    Route::post('/std-pricing/save', [\App\Http\Controllers\MarketPlace\StdPricingController::class, 'save'])->name('std.pricing.save');
    Route::get('/std-pricing/sprc-dil', [\App\Http\Controllers\MarketPlace\StdPricingController::class, 'sprcDilRules'])->name('std.pricing.sprc-dil');
    Route::post('/std-pricing/sprc-dil', [\App\Http\Controllers\MarketPlace\StdPricingController::class, 'saveSprcDilRules'])->name('std.pricing.sprc-dil.save');

    // LMP Missing data — analytics channels + LMP M. counts
    Route::get('/lmp-missing-data', [\App\Http\Controllers\MarketPlace\LmpMissingController::class, 'index'])->name('lmp.missing');
    Route::get('/lmp-missing-data/data', [\App\Http\Controllers\MarketPlace\LmpMissingController::class, 'getData'])->name('lmp.missing.data');
    Route::get('/lmp-missing-data/chart-data', [\App\Http\Controllers\MarketPlace\LmpMissingController::class, 'chartData'])->name('lmp.missing.chart.data');
    Route::post('/lmp-missing-data/report', [\App\Http\Controllers\MarketPlace\LmpMissingController::class, 'report'])->name('lmp.missing.report');
    Route::post('/lmp-missing-data/nr', [\App\Http\Controllers\MarketPlace\LmpMissingController::class, 'updateNr'])->name('lmp.missing.nr');

    // price >lmp — analytics channels + red-triangle (Price > LMP) counts
    Route::get('/price-gt-lmp', [\App\Http\Controllers\MarketPlace\PriceGtLmpController::class, 'index'])->name('price.gt.lmp');
    Route::get('/price-gt-lmp/data', [\App\Http\Controllers\MarketPlace\PriceGtLmpController::class, 'getData'])->name('price.gt.lmp.data');
    Route::get('/price-gt-lmp/chart-data', [\App\Http\Controllers\MarketPlace\PriceGtLmpController::class, 'chartData'])->name('price.gt.lmp.chart.data');
    Route::post('/price-gt-lmp/report', [\App\Http\Controllers\MarketPlace\PriceGtLmpController::class, 'report'])->name('price.gt.lmp.report');

    // price < 80% of LMP — analytics channels + purple-triangle counts
    Route::get('/price-lt-80-lmp', [\App\Http\Controllers\MarketPlace\PriceLt80LmpController::class, 'index'])->name('price.lt80.lmp');
    Route::get('/price-lt-80-lmp/data', [\App\Http\Controllers\MarketPlace\PriceLt80LmpController::class, 'getData'])->name('price.lt80.lmp.data');
    Route::post('/price-lt-80-lmp/report', [\App\Http\Controllers\MarketPlace\PriceLt80LmpController::class, 'report'])->name('price.lt80.lmp.report');

    // Listing Manager — Amazon catalog + multi-channel drafts
    Route::get('/listing-manager/media/{file}', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'media'])->name('listing.manager.media')->where('file', '[A-Za-z0-9._-]+')
        ->withoutMiddleware([\App\Http\Middleware\Authenticate::class]);
    Route::get('/listing-manager', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'index'])->name('listing.manager');
    Route::get('/listing-manager/data', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'data'])->name('listing.manager.data');
    Route::get('/listing-manager/product', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'showProduct'])->name('listing.manager.product');
    Route::post('/listing-manager/product/save', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'saveProduct'])->name('listing.manager.product.save');
    Route::post('/listing-manager/product/push', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'pushProductToMarketplaces'])->name('listing.manager.product.push');
    Route::get('/listing-manager/product/push/status/{token}', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'pushJobStatus'])->name('listing.manager.product.push.status');
    Route::get('/listing-manager/product/from-master', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'loadProductFromMaster'])->name('listing.manager.product.from-master');
    Route::post('/listing-manager/product/master-field', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'saveMasterField'])->name('listing.manager.product.master-field');
    Route::post('/listing-manager/product/metafield', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'saveMetafield'])->name('listing.manager.product.metafield');
    Route::get('/listing-manager/product/sync-prefs', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'syncFamilyPrefs'])->name('listing.manager.product.sync-prefs');
    Route::post('/listing-manager/product/sync-prefs', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'saveSyncFamilyPrefs'])->name('listing.manager.product.sync-prefs.save');
    Route::post('/listing-manager/import-amazon', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'importFromAmazon'])->name('listing.manager.import');
    Route::post('/listing-manager/import-shopify', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'importFromShopify'])->name('listing.manager.import.shopify');
    Route::get('/listing-manager/channels', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'channels'])->name('listing.manager.channels');
    Route::post('/listing-manager/channels/save', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'saveEnabledChannels'])->name('listing.manager.channels.save');
    Route::post('/listing-manager/drafts/add', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'addToChannelDrafts'])->name('listing.manager.drafts.add');
    Route::get('/listing-manager/drafts', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'drafts'])->name('listing.manager.drafts');
    Route::get('/listing-manager/drafts/{id}', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'showDraft'])->name('listing.manager.drafts.show');
    Route::put('/listing-manager/drafts/{id}', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'updateDraft'])->name('listing.manager.drafts.update');
    Route::get('/listing-manager/drafts/{id}/amazon-attributes', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'amazonRequiredAttributes'])->name('listing.manager.drafts.amazon-attributes')->whereNumber('id');
    Route::post('/listing-manager/drafts/{id}/publish', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'publishDraft'])->name('listing.manager.drafts.publish');
    Route::post('/listing-manager/drafts/{id}/copy-siblings', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'copyToSiblings'])->name('listing.manager.drafts.copy-siblings');
    Route::post('/listing-manager/drafts/{id}/reload-store', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'reloadDraftFromStore'])->name('listing.manager.drafts.reload');
    Route::match(['get', 'post'], '/listing-manager/drafts/{id}/fetch-shopify', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'fetchDraftFromShopify'])->name('listing.manager.drafts.fetch-shopify')->whereNumber('id');
    Route::post('/listing-manager/drafts/{id}/load-description', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'loadDescriptionFromStore'])->name('listing.manager.drafts.load-description');
    Route::post('/listing-manager/drafts/{id}/images', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'uploadDraftImage'])->name('listing.manager.drafts.images');
    Route::post('/listing-manager/drafts/{id}/load-images', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'loadDraftImages'])->name('listing.manager.drafts.load-images');
    Route::post('/listing-manager/drafts/{id}/load-master', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'loadDraftFromMaster'])->name('listing.manager.drafts.load-master');
    Route::post('/listing-manager/drafts/{id}/optimize-description', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'optimizeDescription'])->name('listing.manager.drafts.optimize');
    Route::match(['get', 'post'], '/listing-manager/ebay/categories', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'searchCategories'])->name('listing.manager.ebay.categories');
    Route::get('/listing-manager/wayfair/questions', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'wayfairQuestions'])->name('listing.manager.wayfair.questions');
    Route::get('/listing-manager/wayfair/resolve-class', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'wayfairResolveClass'])->name('listing.manager.wayfair.resolve-class');
    Route::get('/listing-manager/ebay/policies', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'businessPolicies'])->name('listing.manager.ebay.policies');
    Route::post('/listing-manager/drafts/refresh-status', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'refreshDraftStatuses'])->name('listing.manager.drafts.refresh');
    Route::delete('/listing-manager/drafts/{id}', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'deleteDraft'])->name('listing.manager.drafts.delete');
    Route::get('/listing-manager/product-types', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'productTypes'])->name('listing.manager.product.types');
    Route::get('/listing-manager/parent-groups', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'parentGroups'])->name('listing.manager.parent.groups');
    Route::get('/listing-manager/family', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'familyByParent'])->name('listing.manager.family');
    Route::get('/listing-manager/variation-content', [\App\Http\Controllers\MarketPlace\ListingManagerController::class, 'variationContent'])->name('listing.manager.variation.content');

    // Variations Verify Masters — active channel_master rows (Channel Image + Channels)
    Route::get('/variations-verify-masters', [\App\Http\Controllers\MarketPlace\VariationsVerifyMasterController::class, 'index'])->name('variations.verify.masters');
    Route::get('/variations-verify-masters/data', [\App\Http\Controllers\MarketPlace\VariationsVerifyMasterController::class, 'data'])->name('variations.verify.masters.data');
    Route::get('/variations-verify-masters/stats', [\App\Http\Controllers\MarketPlace\VariationsVerifyMasterController::class, 'stats'])->name('variations.verify.masters.stats');
    Route::post('/variations-verify-masters/update-nr-req', [\App\Http\Controllers\MarketPlace\VariationsVerifyMasterController::class, 'updateNrReq'])->name('variations.verify.masters.update.nr.req');

    // Promotions — active channel_master rows (Img + Channels + Status)
    Route::get('/promotions', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'index'])->name('promotions');
    Route::get('/promotions/data', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'data'])->name('promotions.data');
    Route::post('/promotions/promo-switch', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'savePromoSwitch'])->name('promotions.promo.switch');
    Route::post('/promotions/prmt-apply', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'prmtApply'])->name('promotions.prmt.apply');
    Route::get('/promotions/prmt-dils', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'prmtDils'])->name('promotions.prmt.dils');
    Route::get('/promotions/temu-slab-sheet', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'temuSlabSheet'])->name('promotions.temu.slab.sheet');
    Route::get('/promotions/prmt-summary', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'prmtSummary'])->name('promotions.prmt.summary');
    Route::post('/promotions/columns', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'storeColumn'])->name('promotions.columns.store');
    Route::get('/promotions/amazon-coupon', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'amazonCouponShow'])->name('promotions.amazon.coupon.show');
    Route::post('/promotions/amazon-coupon', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'amazonCouponSave'])->name('promotions.amazon.coupon.save');
    Route::get('/promotions/amazon-coupon/push/preview', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'amazonCouponPushPreview'])->name('promotions.amazon.coupon.push.preview');
    Route::post('/promotions/amazon-coupon/push', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'amazonCouponPushStart'])->name('promotions.amazon.coupon.push.start');
    Route::get('/promotions/amazon-coupon/push/status', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'amazonCouponPushStatus'])->name('promotions.amazon.coupon.push.status');
    Route::post('/promotions/amazon-coupon/push/cancel', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'amazonCouponPushCancel'])->name('promotions.amazon.coupon.push.cancel');
    Route::post('/promotions/save-row', [\App\Http\Controllers\MarketPlace\PromotionsController::class, 'saveRow'])->name('promotions.save.row');
    // Temu 1/2/3: join Temu's promotion activities (Lightning Deal etc.) through bg.promotion.activity.*
    Route::get('/promotions/temu/activities', [\App\Http\Controllers\MarketPlace\TemuPromotionsController::class, 'activities'])->name('promotions.temu.activities');
    Route::get('/promotions/temu/preview', [\App\Http\Controllers\MarketPlace\TemuPromotionsController::class, 'preview'])->name('promotions.temu.preview');
    Route::post('/promotions/temu/enroll', [\App\Http\Controllers\MarketPlace\TemuPromotionsController::class, 'enroll'])->name('promotions.temu.enroll');
    Route::get('/promotions/tiktok/activities', [\App\Http\Controllers\MarketPlace\TikTokPromotionsController::class, 'activities'])->name('promotions.tiktok.activities');
    Route::post('/promotions/tiktok/preview', [\App\Http\Controllers\MarketPlace\TikTokPromotionsController::class, 'preview'])->name('promotions.tiktok.preview');
    Route::post('/promotions/tiktok/apply', [\App\Http\Controllers\MarketPlace\TikTokPromotionsController::class, 'apply'])->name('promotions.tiktok.apply');
    Route::post('/promotions/tiktok/update', [\App\Http\Controllers\MarketPlace\TikTokPromotionsController::class, 'update'])->name('promotions.tiktok.update');
    Route::get('/promotions/b2c/discounts', [\App\Http\Controllers\MarketPlace\ShopifyB2cPromotionsController::class, 'activities'])->name('promotions.b2c.discounts');
    Route::get('/promotions/b2c/price-active', [\App\Http\Controllers\MarketPlace\ShopifyB2cPromotionsController::class, 'priceActive'])->name('promotions.b2c.price.active');
    Route::post('/promotions/b2c/price-remove', [\App\Http\Controllers\MarketPlace\ShopifyB2cPromotionsController::class, 'priceRemove'])->name('promotions.b2c.price.remove');
    Route::post('/promotions/b2c/preview', [\App\Http\Controllers\MarketPlace\ShopifyB2cPromotionsController::class, 'preview'])->name('promotions.b2c.preview');
    Route::post('/promotions/b2c/apply', [\App\Http\Controllers\MarketPlace\ShopifyB2cPromotionsController::class, 'apply'])->name('promotions.b2c.apply');
    Route::post('/promotions/b2c/update', [\App\Http\Controllers\MarketPlace\ShopifyB2cPromotionsController::class, 'update'])->name('promotions.b2c.update');
    Route::post('/promotions/b2c/deactivate', [\App\Http\Controllers\MarketPlace\ShopifyB2cPromotionsController::class, 'deactivate'])->name('promotions.b2c.deactivate');
    Route::get('/promotions/b2b/active', [\App\Http\Controllers\MarketPlace\ShopifyB2bPromotionsController::class, 'active'])->name('promotions.b2b.active');
    Route::post('/promotions/b2b/preview', [\App\Http\Controllers\MarketPlace\ShopifyB2bPromotionsController::class, 'preview'])->name('promotions.b2b.preview');
    Route::post('/promotions/b2b/apply', [\App\Http\Controllers\MarketPlace\ShopifyB2bPromotionsController::class, 'apply'])->name('promotions.b2b.apply');
    Route::post('/promotions/b2b/remove', [\App\Http\Controllers\MarketPlace\ShopifyB2bPromotionsController::class, 'remove'])->name('promotions.b2b.remove');
    Route::get('/promotions/shein/active', [\App\Http\Controllers\MarketPlace\SheinPromotionsController::class, 'active'])->name('promotions.shein.active');
    Route::post('/promotions/shein/preview', [\App\Http\Controllers\MarketPlace\SheinPromotionsController::class, 'preview'])->name('promotions.shein.preview');
    Route::post('/promotions/shein/apply', [\App\Http\Controllers\MarketPlace\SheinPromotionsController::class, 'apply'])->name('promotions.shein.apply');
    Route::post('/promotions/shein/remove', [\App\Http\Controllers\MarketPlace\SheinPromotionsController::class, 'remove'])->name('promotions.shein.remove');
    Route::post('/promotions/tiktok/deactivate', [\App\Http\Controllers\MarketPlace\TikTokPromotionsController::class, 'deactivate'])->name('promotions.tiktok.deactivate');

    // REAL Shopify discount codes (B2C / PLS / B5C). Account-specific; writes are dry runs unless shopify_coupons.live_writes is on.
    Route::get('/shopify-coupons', [\App\Http\Controllers\MarketPlace\ShopifyCouponsController::class, 'page'])->name('shopify.coupons');
    Route::prefix('/shopify-coupons/{account}')->where(['account' => 'shopify_b2c|pls|b5c', 'id' => '[0-9]+'])->group(function () {
        Route::get('/scopes', [\App\Http\Controllers\MarketPlace\ShopifyCouponsController::class, 'scopes'])->name('shopify.coupons.scopes');
        Route::get('/', [\App\Http\Controllers\MarketPlace\ShopifyCouponsController::class, 'index'])->name('shopify.coupons.index');
        Route::post('/', [\App\Http\Controllers\MarketPlace\ShopifyCouponsController::class, 'store'])->name('shopify.coupons.store');
        Route::post('/{id}/update', [\App\Http\Controllers\MarketPlace\ShopifyCouponsController::class, 'update'])->name('shopify.coupons.update');
        Route::post('/{id}/add-items', [\App\Http\Controllers\MarketPlace\ShopifyCouponsController::class, 'addItems'])->name('shopify.coupons.add');
        Route::post('/{id}/remove-items', [\App\Http\Controllers\MarketPlace\ShopifyCouponsController::class, 'removeItems'])->name('shopify.coupons.remove');
        Route::post('/{id}/activate', [\App\Http\Controllers\MarketPlace\ShopifyCouponsController::class, 'activate'])->name('shopify.coupons.activate');
        Route::post('/{id}/deactivate', [\App\Http\Controllers\MarketPlace\ShopifyCouponsController::class, 'deactivate'])->name('shopify.coupons.deactivate');
        Route::post('/{id}/refresh', [\App\Http\Controllers\MarketPlace\ShopifyCouponsController::class, 'refresh'])->name('shopify.coupons.refresh');
        Route::get('/{id}/eligibility', [\App\Http\Controllers\MarketPlace\ShopifyCouponsController::class, 'eligibility'])->name('shopify.coupons.eligibility');
        Route::post('/{id}/sync-eligibility', [\App\Http\Controllers\MarketPlace\ShopifyCouponsController::class, 'syncEligibility'])->name('shopify.coupons.sync_eligibility');
        // Per-account automation panel (status is read-only and local) and its ON/OFF switch.
        Route::get('/automation', [\App\Http\Controllers\MarketPlace\ShopifyCouponsController::class, 'automation'])->name('shopify.coupons.automation');
        Route::post('/automation', [\App\Http\Controllers\MarketPlace\ShopifyCouponsController::class, 'setAutomation'])->name('shopify.coupons.automation.set');
    });

    // Payments Verification — active channels with PMT RECD, bank account and link
    Route::get('/payments-verification', [\App\Http\Controllers\MarketPlace\PaymentsVerificationController::class, 'index'])->name('payments.verification');
    Route::get('/payments-verification/data', [\App\Http\Controllers\MarketPlace\PaymentsVerificationController::class, 'data'])->name('payments.verification.data');
    Route::get('/payments-verification/history', [\App\Http\Controllers\MarketPlace\PaymentsVerificationController::class, 'history'])->name('payments.verification.history');
    Route::post('/payments-verification/amount', [\App\Http\Controllers\MarketPlace\PaymentsVerificationController::class, 'saveAmount'])->name('payments.verification.amount');
    Route::post('/payments-verification/details', [\App\Http\Controllers\MarketPlace\PaymentsVerificationController::class, 'saveDetails'])->name('payments.verification.details');

    // Doba Sales Routes
    Route::get('/doba/daily-sales-data', [DobaSalesController::class, 'getData'])->name('doba.daily.sales.data');
    Route::get('/doba/daily-sales', [DobaSalesController::class, 'index'])->name('doba.daily.sales');
    Route::get('/doba-column-visibility', [DobaSalesController::class, 'getColumnVisibility']);
    Route::post('/doba-column-visibility', [DobaSalesController::class, 'saveColumnVisibility']);

    // CJ Dropshipping Sales Data
    Route::get('/cjdropshipping/daily-sales-data', [CjDropshippingSalesController::class, 'getData'])->name('cjdropshipping.daily.sales.data');
    Route::get('/cjdropshipping/daily-sales', [CjDropshippingSalesController::class, 'index'])->name('cjdropshipping.daily.sales');
    Route::post('/cjdropshipping/daily-sales/sync', [CjDropshippingSalesController::class, 'sync'])->name('cjdropshipping.daily.sales.sync');
    Route::get('/cjdropshipping-column-visibility', [CjDropshippingSalesController::class, 'getColumnVisibility']);
    Route::post('/cjdropshipping-column-visibility', [CjDropshippingSalesController::class, 'saveColumnVisibility']);

    // Mercari Sales Routes (With Ship - buyer_shipping_fee = 0 or null)
    Route::post('/mercari/upload-daily-data', [MercariController::class, 'uploadDailyDataChunk'])->name('mercari.upload.daily.data');
    Route::get('/mercari/daily-data', [MercariController::class, 'getDailyData'])->name('mercari.get.daily.data');
    Route::get('/mercari/daily-data-with-ship', [MercariController::class, 'getDailyDataWithShip'])->name('mercari.get.daily.data.with.ship');
    Route::get('/mercari-with-ship', [MercariController::class, 'mercariTabulatorView'])->name('mercari.with.ship.view');
    Route::post('/mercari-column-visibility', [MercariController::class, 'saveMercariColumnVisibility'])->name('mercari.save.column.visibility');
    Route::get('/mercari-column-visibility', [MercariController::class, 'getMercariColumnVisibility'])->name('mercari.get.column.visibility');

    // Mercari Without Ship Sales Routes (buyer_shipping_fee > 0)
    Route::get('/mercari-without-ship', [MercariController::class, 'mercariWithoutShipView'])->name('mercari.without.ship.view');
    Route::get('/mercari/daily-data-without-ship', [MercariController::class, 'getDailyDataWithoutShip'])->name('mercari.get.daily.data.without.ship');
    Route::post('/mercari-without-ship-column-visibility', [MercariController::class, 'saveMercariWithoutShipColumnVisibility'])->name('mercari.save.without.ship.column.visibility');
    Route::get('/mercari-without-ship-column-visibility', [MercariController::class, 'getMercariWithoutShipColumnVisibility'])->name('mercari.get.without.ship.column.visibility');

    // Shopify B2C Sales Routes
    Route::get('/shopify-b2c/daily-sales-data', [\App\Http\Controllers\Sales\ShopifyB2CSalesController::class, 'getData'])->name('shopify-b2c.daily.sales.data');
    Route::get('/shopify-b2c/daily-sales', [\App\Http\Controllers\Sales\ShopifyB2CSalesController::class, 'index'])->name('shopify-b2c.daily.sales');
    Route::get('/shopify-b2c-column-visibility', [\App\Http\Controllers\Sales\ShopifyB2CSalesController::class, 'getColumnVisibility']);
    Route::post('/shopify-b2c-column-visibility', [\App\Http\Controllers\Sales\ShopifyB2CSalesController::class, 'saveColumnVisibility']);

    // Shopify B2B Sales Routes
    Route::get('/shopify-b2b/daily-sales-data', [\App\Http\Controllers\Sales\ShopifyB2BSalesController::class, 'getData'])->name('shopify-b2b.daily.sales.data');
    Route::post('/shopify-b2b/daily-sales/fetch', [\App\Http\Controllers\Sales\ShopifyB2BSalesController::class, 'fetchFromStore'])->name('shopify-b2b.daily.sales.fetch');
    Route::get('/shopify-b2b/daily-sales', [\App\Http\Controllers\Sales\ShopifyB2BSalesController::class, 'index'])->name('shopify-b2b.daily.sales');
    Route::get('/shopify-b2b-column-visibility', [\App\Http\Controllers\Sales\ShopifyB2BSalesController::class, 'getColumnVisibility']);
    Route::post('/shopify-b2b-column-visibility', [\App\Http\Controllers\Sales\ShopifyB2BSalesController::class, 'saveColumnVisibility']);

    // Shopify Raw Data Routes
    Route::get('/shopify-raw-data', [\App\Http\Controllers\ShopifyRawDataController::class, 'index'])->name('shopify-raw-data.index');
    Route::get('/shopify-raw-data/get-data', [\App\Http\Controllers\ShopifyRawDataController::class, 'getData'])->name('shopify-raw-data.get-data');
    Route::get('/shopify-raw-data/get-stats', [\App\Http\Controllers\ShopifyRawDataController::class, 'getStats'])->name('shopify-raw-data.get-stats');
    Route::get('/shopify-raw-data/ebay1-sales', [\App\Http\Controllers\ShopifyRawDataController::class, 'ebay1Sales'])->name('shopify-raw-data.ebay1-sales');

    // Shopify Page
    Route::get('/shopify', [\App\Http\Controllers\ShopifyRawDataController::class, 'shopifyIndex'])->name('shopify.index');

    // Shopify Wholesales Sales Routes
    Route::get('/shopify-wholesales/sales-data', [\App\Http\Controllers\Sales\ShopifyWholesalesController::class, 'getData'])->name('shopify-wholesales.sales.data');
    Route::get('/shopify-wholesales/sales', [\App\Http\Controllers\Sales\ShopifyWholesalesController::class, 'index'])->name('shopify-wholesales.sales');
    Route::get('/shopify-wholesales-column-visibility', [\App\Http\Controllers\Sales\ShopifyWholesalesController::class, 'getColumnVisibility']);
    Route::post('/shopify-wholesales-column-visibility', [\App\Http\Controllers\Sales\ShopifyWholesalesController::class, 'saveColumnVisibility']);

    // Walmart Sales Routes
    Route::get('/walmart/daily-sales', [\App\Http\Controllers\Sales\WalmartSalesController::class, 'index'])->name('walmart.daily.sales');
    Route::get('/walmart/daily-sales-data', [\App\Http\Controllers\Sales\WalmartSalesController::class, 'getData'])->name('walmart.daily.sales.data');
    Route::get('/walmart-column-visibility', [\App\Http\Controllers\Sales\WalmartSalesController::class, 'getColumnVisibility']);
    Route::post('/walmart-column-visibility', [\App\Http\Controllers\Sales\WalmartSalesController::class, 'saveColumnVisibility']);

    Route::get('/amazonfba/view-data', [OverallAmazonFbaController::class, 'getViewAmazonFbaData'])->name('amazonfba.viewData');
    Route::get('/fbainv/view-data', [AmazonFbaInvController::class, 'getViewAmazonfbaInvData'])->name('fbainv.viewData');
    Route::get('/product-master-data', [ProductMasterController::class, 'product_master_data']);

    Route::get('/reverb-pricing-cvr', [ReverbController::class, 'reverbPricingCvr'])->name('reverb.pricing.cvr');
    Route::get('/reverb-pricing-increase-cvr', [ReverbController::class, 'reverbPricingIncreaseCvr'])->name('reverb.pricing.increase.cvr');
    Route::get('/reverb-pricing-decrease-cvr', [ReverbController::class, 'reverbPricingDecreaseCvr'])->name('reverb.pricing.decrease.cvr');

    Route::post('/reverb/save-sprice', [ReverbController::class, 'saveSpriceToDatabase'])->name('reverb.save-sprice');

    // routes/web.php or routes/api.php
    Route::get('/channel-counts', [ChannelMasterController::class, 'getChannelCounts']);

    Route::get('/home', [\App\Http\Controllers\TaskController::class, 'homeDashboard'])->name('home');
    Route::get('/dashboard-preferences', [\App\Http\Controllers\DashboardPreferenceController::class, 'show'])->name('dashboard.preferences.show');
    Route::post('/dashboard-preferences', [\App\Http\Controllers\DashboardPreferenceController::class, 'store'])->name('dashboard.preferences.store');
    Route::get('/dashboard-kpi-history', [\App\Http\Controllers\DashboardKpiHistoryController::class, 'show'])->name('dashboard.kpi.history');
    Route::post('/dashboard-kpi-tones', [\App\Http\Controllers\DashboardKpiHistoryController::class, 'tones'])->name('dashboard.kpi.tones');
    Route::get('/product-master', [ProductMasterController::class, 'product_master_index'])
        ->name('product.master');
    Route::get('/title-master', fn () => view('title-master'))->name('title.master');
    Route::get('/msrp-master', [\App\Http\Controllers\ProductMaster\MsrpMasterController::class, 'index'])->name('msrp.master');
    Route::get('/msrp-master/export', [\App\Http\Controllers\ProductMaster\MsrpMasterController::class, 'export'])->name('msrp.master.export');
    Route::get('/category-masters', [\App\Http\Controllers\ProductMaster\CategoryMastersController::class, 'index'])->name('category.masters');
    Route::get('/category-masters/data', [\App\Http\Controllers\ProductMaster\CategoryMastersController::class, 'getData'])->name('category.masters.data');
    Route::post('/category-masters/save-bulk', [\App\Http\Controllers\ProductMaster\CategoryMastersController::class, 'saveBulk'])->name('category.masters.save.bulk');
    Route::post('/category-masters/shopify-fill', [\App\Http\Controllers\ProductMaster\CategoryMastersController::class, 'shopifyFill'])->name('category.masters.shopify.fill');
    Route::post('/category-masters/pull', [\App\Http\Controllers\ProductMaster\CategoryMastersController::class, 'pull'])->name('category.masters.pull');
    Route::post('/category-masters/push', [\App\Http\Controllers\ProductMaster\CategoryMastersController::class, 'push'])->name('category.masters.push');
    Route::get('/masters-barcode', [MastersBarcodeController::class, 'index'])->name('masters.barcode');
    Route::get('/masters-barcode-data', [MastersBarcodeController::class, 'getData'])->name('masters.barcode.data');
    Route::post('/masters-barcode/save', [MastersBarcodeController::class, 'save'])->name('masters.barcode.save');
    Route::post('/masters-barcode/autogenerate', [MastersBarcodeController::class, 'autogenerate'])->name('masters.barcode.autogenerate');

    Route::get('/variation-name-thumbnail', [VariationNameThumbnailController::class, 'index'])->name('variation.name.thumbnail');
    Route::get('/variation-name-thumbnail/data', [VariationNameThumbnailController::class, 'getData'])->name('variation.name.thumbnail.data');
    Route::post('/variation-name-thumbnail/save', [VariationNameThumbnailController::class, 'save'])->name('variation.name.thumbnail.save');
    Route::post('/variation-name-thumbnail/save-bulk', [VariationNameThumbnailController::class, 'saveBulk'])->name('variation.name.thumbnail.save.bulk');
    Route::get('/variation-name-thumbnail/push-channels', [VariationNameThumbnailController::class, 'pushChannels'])->name('variation.name.thumbnail.push.channels');
    Route::post('/variation-name-thumbnail/push-channels', [VariationNameThumbnailController::class, 'savePushChannels'])->name('variation.name.thumbnail.push.channels.save');
    Route::post('/variation-name-thumbnail/push', [VariationNameThumbnailController::class, 'pushVariationNames'])->name('variation.name.thumbnail.push');
    Route::get('/variation-name-thumbnail/template', [VariationNameThumbnailController::class, 'downloadTemplate'])->name('variation.name.thumbnail.template');
    Route::post('/variation-name-thumbnail/import', [VariationNameThumbnailController::class, 'import'])->name('variation.name.thumbnail.import');

    Route::get('/variation-master', [VariationMasterController::class, 'index'])->name('variation.master');
    Route::get('/variation-master/data', [VariationMasterController::class, 'getData'])->name('variation.master.data');
    Route::get('/variation-master/sku-aplus', [VariationMasterController::class, 'skuAplus'])->name('variation.master.sku.aplus');
    Route::post('/variation-master/save', [VariationMasterController::class, 'save'])->name('variation.master.save');
    Route::post('/variation-master/push-aplus', [VariationMasterController::class, 'pushAplus'])->name('variation.master.push.aplus');
    Route::post('/variation-master/bulk-update', [VariationMasterController::class, 'bulkUpdate'])->name('variation.master.bulk.update');
    Route::post('/variation-master/parent-images', [VariationMasterController::class, 'uploadParentImages'])->name('variation.master.parent.images.upload');
    Route::get('/variation-master/parent-images/download', [VariationMasterController::class, 'downloadParentImages'])->name('variation.master.parent.images.download');
    Route::post('/variation-master/parent-images/delete', [VariationMasterController::class, 'deleteParentImage'])->name('variation.master.parent.images.delete');
    Route::post('/variation-master/update-from-sku', [VariationMasterController::class, 'updateFromSku'])->name('variation.master.update.from.sku');
    Route::get('/variation-master/download', [VariationMasterController::class, 'download'])->name('variation.master.download');
    Route::post('/variation-master/import', [VariationMasterController::class, 'import'])->name('variation.master.import');

    Route::get('/image-audit', [ImageAuditController::class, 'index'])->name('image.audit');
    Route::get('/image-audit/data', [ImageAuditController::class, 'data'])->name('image.audit.data');
    Route::post('/image-audit/save', [ImageAuditController::class, 'save'])->name('image.audit.save');

    Route::get('/image-master', [ImageMasterController::class, 'index'])->name('image.master');
    Route::get('/image-master-data', [ImageMasterController::class, 'getData'])->name('image.master.data');
    Route::get('/image-master/badge-chart-data', [ImageMasterController::class, 'badgeChartData'])->name('image.master.badge.chart');
    Route::get('/image-master/badge-prev-day', [ImageMasterController::class, 'badgePrevDay'])->name('image.master.badge.prev.day');
    Route::post('/image-master/badge-snapshot', [ImageMasterController::class, 'badgeSnapshot'])->name('image.master.badge.snapshot');
    Route::post('/image-master/push', [ImageMasterController::class, 'pushToMarketplace'])->name('image.master.push');
    Route::get('/image-master/push/status', [ImageMasterController::class, 'pushJobStatus'])->name('image.master.push.status');
    Route::post('/image-master/push/cancel', [ImageMasterController::class, 'cancelQueuedPush'])->name('image.master.push.cancel');
    Route::get('/image-master/auto-push', [ImageMasterController::class, 'autoPushState'])->name('image.master.auto.push.state');
    Route::post('/image-master/auto-push', [ImageMasterController::class, 'setAutoPush'])->name('image.master.auto.push.set');
    Route::post('/image-master/audit', [ImageMasterController::class, 'auditCreate'])->name('image.master.audit');
    Route::get('/image-master/active-channels', [ImageMasterController::class, 'activeChannels'])->name('image.master.active.channels');
    Route::get('/image-master/marketplace-health', [ImageMasterController::class, 'marketplaceHealth'])->name('image.master.marketplace.health');
    Route::get('/image-master/failed-skus', [ImageMasterController::class, 'failedSkus'])->name('image.master.failed.skus');
    Route::post('/image-master/failed-skus/clear', [ImageMasterController::class, 'failedSkusClear'])->name('image.master.failed.skus.clear');
    Route::get('/image-master/sku-text', [ImageMasterController::class, 'skuText'])->name('image.master.sku.text');
    Route::get('/image-master/slot-prompts', [ImageMasterController::class, 'slotPrompts'])->name('image.master.slot.prompts');
    Route::post('/image-master/slot-names', [ImageMasterController::class, 'saveSlotName'])->name('image.master.slot.names.save');
    Route::get('/image-master/flags', [ImageMasterController::class, 'flagsGet'])->name('image.master.flags');
    Route::post('/image-master/flag', [ImageMasterController::class, 'flagSave'])->name('image.master.flag.save');
    Route::post('/image-master/flag-types', [ImageMasterController::class, 'flagTypeAdd'])->name('image.master.flag.types.add');
    Route::post('/image-master/slot-prompts', [ImageMasterController::class, 'saveSlotPrompt'])->name('image.master.slot.prompts.save');
    Route::post('/image-master/ai-edit/generate', [ImageMasterController::class, 'aiEditGenerate'])->name('image.master.ai.edit.generate');
    Route::post('/image-master/ai-edit/apply', [ImageMasterController::class, 'aiEditApply'])->name('image.master.ai.edit.apply');
    Route::post('/image-master/save-pm', [ImageMasterController::class, 'saveProductMasterImages'])->name('image.master.save.pm');
    Route::post('/image-master/upload', [ImageMasterController::class, 'uploadImages'])->name('image.master.upload');
    Route::get('/image-master/amazon-images', [ImageMasterController::class, 'getAmazonImages'])->name('image.master.amazon.images');
    Route::get('/image-master/ebay-images', [ImageMasterController::class, 'getEbayImages'])->name('image.master.ebay.images');
    Route::get('/image-master/download', [ImageMasterController::class, 'downloadImage'])->name('image.master.download');
    Route::post('/image-master/download-zip', [ImageMasterController::class, 'downloadImagesZip'])->name('image.master.download.zip');
    Route::get('/image-master/sku-images', [ImageMasterController::class, 'getSkuImages'])->name('image.master.sku.images');
    Route::delete('/image-master/sku-image/{id}', [ImageMasterController::class, 'deleteSkuImage'])->name('image.master.sku.image.delete');
    Route::post('/image-master/shopify-pull-one', [ImageMasterController::class, 'pullShopifyImagesToMaster'])->name('image.master.shopify.pull.one');
    Route::post('/image-master/shopify-pull/start', [ImageMasterController::class, 'startShopifyPullJob'])->name('image.master.shopify.pull.start');
    Route::get('/image-master/shopify-pull/status', [ImageMasterController::class, 'shopifyPullJobStatus'])->name('image.master.shopify.pull.status');
    Route::post('/image-master/shopify-pull/pause', [ImageMasterController::class, 'pauseShopifyPullJob'])->name('image.master.shopify.pull.pause');
    Route::post('/image-master/shopify-pull/resume', [ImageMasterController::class, 'resumeShopifyPullJob'])->name('image.master.shopify.pull.resume');
    Route::post('/image-master/shopify-pull/stop', [ImageMasterController::class, 'stopShopifyPullJob'])->name('image.master.shopify.pull.stop');

    Route::get('/raw-images', [RawImagesController::class, 'index'])->name('raw.images');
    Route::get('/raw-images-data', [RawImagesController::class, 'getData'])->name('raw.images.data');
    Route::post('/raw-images/upload', [RawImagesController::class, 'upload'])->name('raw.images.upload');
    Route::post('/raw-images/bulk-import', [RawImagesController::class, 'bulkImport'])->name('raw.images.bulk.import');
    Route::post('/raw-images/download', [RawImagesController::class, 'downloadSelected'])->name('raw.images.download');
    Route::get('/raw-images/template', [RawImagesController::class, 'downloadTemplate'])->name('raw.images.template');
    Route::get('/raw-images/cached-image', [RawImagesController::class, 'cachedImage'])->name('raw.images.cached.image');
    Route::post('/raw-images/ebay-hero/save', [RawImagesController::class, 'saveEbayHeroImages'])->name('raw.images.ebay.hero.save');
    Route::post('/raw-images/ai-prompt', [RawImagesController::class, 'aiPrompt'])->name('raw.images.ai.prompt');
    Route::post('/raw-images/ai-prompt/save', [RawImagesController::class, 'saveAiPrompt'])->name('raw.images.ai.prompt.save');
    Route::delete('/raw-images/{id}', [RawImagesController::class, 'destroy'])->name('raw.images.destroy');

    Route::get('/raw-images-batch-coo', [RawImagesController::class, 'index'])->name('raw.images.batch.coo');
    Route::get('/raw-images-batch-coo-data', [RawImagesController::class, 'getData'])->name('raw.images.batch.coo.data');
    Route::post('/raw-images-batch-coo/upload', [RawImagesController::class, 'upload'])->name('raw.images.batch.coo.upload');
    Route::post('/raw-images-batch-coo/bulk-import', [RawImagesController::class, 'bulkImport'])->name('raw.images.batch.coo.bulk.import');
    Route::post('/raw-images-batch-coo/download', [RawImagesController::class, 'downloadSelected'])->name('raw.images.batch.coo.download');
    Route::get('/raw-images-batch-coo/template', [RawImagesController::class, 'downloadTemplate'])->name('raw.images.batch.coo.template');
    Route::post('/raw-images-batch-coo/ai-prompt', [RawImagesController::class, 'aiPrompt'])->name('raw.images.batch.coo.ai.prompt');
    Route::post('/raw-images-batch-coo/ai-prompt/save', [RawImagesController::class, 'saveAiPrompt'])->name('raw.images.batch.coo.ai.prompt.save');
    Route::post('/raw-images-batch-coo/stamp-coo', [RawImagesController::class, 'stampCoo'])->name('raw.images.batch.coo.stamp');
    Route::post('/raw-images-batch-coo/push-channels', [RawImagesController::class, 'pushToChannels'])->name('raw.images.batch.coo.push');
    Route::delete('/raw-images-batch-coo/{id}', [RawImagesController::class, 'destroy'])->name('raw.images.batch.coo.destroy');

    Route::get('/raw-images-hero-2', [RawImagesController::class, 'index'])->name('raw.images.hero.2');
    Route::get('/raw-images-hero-2-data', [RawImagesController::class, 'getData'])->name('raw.images.hero.2.data');
    Route::post('/raw-images-hero-2/upload', [RawImagesController::class, 'upload'])->name('raw.images.hero.2.upload');
    Route::post('/raw-images-hero-2/push-ebay', [RawImagesController::class, 'pushHero2ToEbay'])->name('raw.images.hero.2.push.ebay');
    Route::post('/raw-images-hero-2/push-ebay-bulk', [RawImagesController::class, 'pushHero2ToEbayBulk'])->name('raw.images.hero.2.push.ebay.bulk');
    Route::post('/raw-images-hero-2/save-to-image-master', [RawImagesController::class, 'saveHero2ToImageMaster'])->name('raw.images.hero.2.save.image.master');
    Route::post('/raw-images-hero-2/bulk-import', [RawImagesController::class, 'bulkImport'])->name('raw.images.hero.2.bulk.import');
    Route::post('/raw-images-hero-2/download', [RawImagesController::class, 'downloadSelected'])->name('raw.images.hero.2.download');
    Route::get('/raw-images-hero-2/template', [RawImagesController::class, 'downloadTemplate'])->name('raw.images.hero.2.template');
    Route::post('/raw-images-hero-2/ai-prompt', [RawImagesController::class, 'aiPrompt'])->name('raw.images.hero.2.ai.prompt');
    Route::post('/raw-images-hero-2/ai-prompt/save', [RawImagesController::class, 'saveAiPrompt'])->name('raw.images.hero.2.ai.prompt.save');
    Route::delete('/raw-images-hero-2/{id}', [RawImagesController::class, 'destroy'])->name('raw.images.hero.2.destroy');

    // Hero Image Without Watermark (same page + AI flow as Hero Image 2)
    Route::get('/hero-image-without-watermark', [RawImagesController::class, 'index'])->name('raw.images.hero.nowm');
    Route::get('/hero-image-without-watermark-data', [RawImagesController::class, 'getData'])->name('raw.images.hero.nowm.data');
    Route::post('/hero-image-without-watermark/upload', [RawImagesController::class, 'upload'])->name('raw.images.hero.nowm.upload');
    Route::post('/hero-image-without-watermark/bulk-import', [RawImagesController::class, 'bulkImport'])->name('raw.images.hero.nowm.bulk.import');
    Route::post('/hero-image-without-watermark/download', [RawImagesController::class, 'downloadSelected'])->name('raw.images.hero.nowm.download');
    Route::get('/hero-image-without-watermark/template', [RawImagesController::class, 'downloadTemplate'])->name('raw.images.hero.nowm.template');
    Route::post('/hero-image-without-watermark/ai-prompt', [RawImagesController::class, 'aiPrompt'])->name('raw.images.hero.nowm.ai.prompt');
    Route::post('/hero-image-without-watermark/ai-prompt/save', [RawImagesController::class, 'saveAiPrompt'])->name('raw.images.hero.nowm.ai.prompt.save');
    Route::post('/hero-image-without-watermark/ratio-ai', [RawImagesController::class, 'ratioAi'])->name('raw.images.hero.nowm.ratio.ai');
    Route::post('/hero-image-without-watermark/ratio-save', [RawImagesController::class, 'ratioSave'])->name('raw.images.hero.nowm.ratio.save');
    Route::post('/hero-image-without-watermark/ratio-download', [RawImagesController::class, 'ratioDownload'])->name('raw.images.hero.nowm.ratio.download');
    Route::post('/hero-image-without-watermark/ratio-prompt', [RawImagesController::class, 'saveRatioPrompt'])->name('raw.images.hero.nowm.ratio.prompt');
    Route::delete('/hero-image-without-watermark/{id}', [RawImagesController::class, 'destroy'])->name('raw.images.hero.nowm.destroy');

    Route::get('/video-master', [VideoMasterController::class, 'index'])->name('video.master');
    Route::get('/video-master-data', [VideoMasterController::class, 'getData'])->name('video.master.data');
    Route::post('/video-master/push', [VideoMasterController::class, 'pushToMarketplace'])->name('video.master.push');
    Route::get('/video-master/push/status', [VideoMasterController::class, 'pushJobStatus'])->name('video.master.push.status');
    Route::post('/video-master/save-pm', [VideoMasterController::class, 'saveProductMasterVideos'])->name('video.master.save.pm');
    Route::post('/video-master/upload', [VideoMasterController::class, 'uploadVideos'])->name('video.master.upload');
    Route::get('/video-master/amazon-videos', [VideoMasterController::class, 'getAmazonVideos'])->name('video.master.amazon.videos');
    Route::get('/video-master/ebay-videos', [VideoMasterController::class, 'getEbayVideos'])->name('video.master.ebay.videos');
    Route::get('/video-master/sku-videos', [VideoMasterController::class, 'getSkuVideos'])->name('video.master.sku.videos');
    Route::delete('/video-master/sku-video/{id}', [VideoMasterController::class, 'deleteSkuVideo'])->name('video.master.sku.video.delete');
    Route::post('/video-master/shopify-pull-one', [VideoMasterController::class, 'pullShopifyVideosToMaster'])->name('video.master.shopify.pull.one');
    Route::post('/video-master/shopify-pull/start', [VideoMasterController::class, 'startShopifyPullJob'])->name('video.master.shopify.pull.start');
    Route::get('/video-master/shopify-pull/status', [VideoMasterController::class, 'shopifyPullJobStatus'])->name('video.master.shopify.pull.status');
    Route::post('/video-master/shopify-pull/pause', [VideoMasterController::class, 'pauseShopifyPullJob'])->name('video.master.shopify.pull.pause');
    Route::post('/video-master/shopify-pull/resume', [VideoMasterController::class, 'resumeShopifyPullJob'])->name('video.master.shopify.pull.resume');
    Route::post('/video-master/shopify-pull/stop', [VideoMasterController::class, 'stopShopifyPullJob'])->name('video.master.shopify.pull.stop');

    Route::get('/bullet-point-master', [BulletPointMasterController::class, 'index'])->name('bullet.point.master');
    Route::get('/bullet-point-master-data', [BulletPointMasterController::class, 'getData'])->name('bullet.point.master.data');
    Route::get('/bullet-point-master-combined-data', [BulletPointMasterController::class, 'getCombinedData'])->name('bullet.point.master.combined.data');
    Route::post('/bullet-point-master/update', [BulletPointMasterController::class, 'update'])->name('bullet.point.master.update');
    Route::post('/bullet-point-master/update-bulk', [BulletPointMasterController::class, 'updateBulk'])->name('bullet.point.master.update.bulk');
    Route::post('/bullet-point-master/generate', [BulletPointMasterController::class, 'generateBulletPoints'])->name('bullet.point.master.generate');
    Route::get('/bullet-point-master/ai-prompt-rules', [BulletPointMasterController::class, 'aiPromptRules'])->name('bullet.point.master.ai.prompt.rules');
    Route::post('/bullet-point-master/ai-prompt-rules', [BulletPointMasterController::class, 'saveAiPromptRules'])->name('bullet.point.master.ai.prompt.rules.save');
    Route::post('/bullet-point-master/rewrite-bullet', [BulletPointMasterController::class, 'rewriteBulletPoint'])->name('bullet.point.master.rewrite.bullet');
    Route::post('/bullet-point-master/shopify-pull-one', [BulletPointMasterController::class, 'pullShopifyBulletsToMaster'])->name('bullet.point.master.shopify.pull.one');
    Route::post('/bullet-point-master/shopify-pull/start', [BulletPointMasterController::class, 'startShopifyPullJob'])->name('bullet.point.master.shopify.pull.start');
    Route::get('/bullet-point-master/shopify-pull/status', [BulletPointMasterController::class, 'shopifyPullJobStatus'])->name('bullet.point.master.shopify.pull.status');
    Route::post('/bullet-point-master/shopify-pull/pause', [BulletPointMasterController::class, 'pauseShopifyPullJob'])->name('bullet.point.master.shopify.pull.pause');
    Route::post('/bullet-point-master/shopify-pull/resume', [BulletPointMasterController::class, 'resumeShopifyPullJob'])->name('bullet.point.master.shopify.pull.resume');
    Route::post('/bullet-point-master/shopify-pull/stop', [BulletPointMasterController::class, 'stopShopifyPullJob'])->name('bullet.point.master.shopify.pull.stop');
    Route::get('/title-master-data', [ProductMasterController::class, 'getTitleMasterData'])->name('title.master.data');
    Route::get('/title-master/sku-options', [ProductMasterController::class, 'getTitleMasterSkuOptions'])->name('title.master.sku.options');
    Route::post('/title-master/save', [ProductMasterController::class, 'saveTitleData'])->name('title.master.save');
    Route::post('/title-master/ai/generate-titles', [ProductMasterController::class, 'generateTitlesWithAI'])->name('title.master.ai.generate');
    Route::post('/title-master/ai/generate-title-150', [ProductMasterController::class, 'generateTitle150WithAI'])->name('title.master.ai.generate.title150');
    Route::post('/title-master/ai/generate-title-100', [ProductMasterController::class, 'generateTitle100WithAI'])->name('title.master.ai.generate.title100');
    Route::post('/title-master/ai/generate-title-80', [ProductMasterController::class, 'generateTitle80WithAI'])->name('title.master.ai.generate.title80');
    Route::post('/title-master/ai/generate-title-75', [ProductMasterController::class, 'generateTitle75WithAI'])->name('title.master.ai.generate.title75');
    Route::post('/title-master/ai/generate-title-60', [ProductMasterController::class, 'generateTitle60WithAI'])->name('title.master.ai.generate.title60');
    Route::post('/title-master/ai/generate-ai-stack-drafts', [ProductMasterController::class, 'generateTitleMasterAiStackDrafts'])->name('title.master.ai.stack.drafts');
    Route::post('/api/amazon/push-title', [ProductMasterController::class, 'pushTitleToAmazon'])->name('amazon.push.title');
    Route::post('/api/amazon/push-bulk', [ProductMasterController::class, 'pushBulkToAmazon'])->name('amazon.push.bulk');
    Route::post('/api/marketplaces/push-title', [ProductMasterController::class, 'pushTitleToAllMarketplaces'])->name('marketplaces.push.title');
    Route::post('/api/marketplaces/push-bulk', [ProductMasterController::class, 'pushBulkToAllMarketplaces'])->name('marketplaces.push.bulk');
    Route::post('/api/marketplaces/push-single', [ProductMasterController::class, 'pushSingleMarketplace'])->name('marketplaces.push.single');
    Route::get('/api/marketplaces/push-status', [ProductMasterController::class, 'getMarketplacePushStatus'])->name('marketplaces.push.status');
    Route::post('/title-master/update-amazon', [ProductMasterController::class, 'updateTitlesToAmazon'])->name('title.master.update.amazon');
    Route::post('/title-master/update-platforms', [ProductMasterController::class, 'updateTitlesToPlatforms'])->name('title.master.update.platforms');
    Route::get('/videos-master', [\App\Http\Controllers\PurchaseMaster\VideosMasterController::class, 'videosMaster'])->name('videos.master');
    Route::get('/videos-master-data-view', [\App\Http\Controllers\PurchaseMaster\VideosMasterController::class, 'getVideosMasterData'])->name('videos.master.data');
    Route::post('/videos-master/save', [ProductMasterController::class, 'saveVideosData'])->name('videos.master.save');
    Route::get('/videos-master/upload-info', [\App\Http\Controllers\PurchaseMaster\VideosMasterController::class, 'uploadInfo'])->name('videos.master.upload.info');
    Route::post('/videos-master/upload-chunk', [\App\Http\Controllers\PurchaseMaster\VideosMasterController::class, 'uploadChunk'])->name('videos.master.upload.chunk');
    Route::get('/videos-master/download', [\App\Http\Controllers\PurchaseMaster\VideosMasterController::class, 'download'])->name('videos.master.download');
    Route::get('/videos-for-ads', [VideosForAdsController::class, 'index'])->name('videos.for.ads');
    Route::get('/videos-for-ads/data', [VideosForAdsController::class, 'getData'])->name('videos.for.ads.data');
    Route::post('/videos-for-ads/store', [VideosForAdsController::class, 'store'])->name('videos.for.ads.store');
    Route::delete('/videos-for-ads/{id}', [VideosForAdsController::class, 'destroy'])->name('videos.for.ads.destroy');
    Route::get('/videos-for-ads/audience-options', [VideosForAdsController::class, 'getAudienceOptions'])->name('videos.for.ads.audience.options');
    Route::post('/videos-for-ads/audience-options', [VideosForAdsController::class, 'storeAudienceOption'])->name('videos.for.ads.audience.options.store');
    Route::post('/videos-for-ads/import', [VideosForAdsController::class, 'import'])->name('videos.for.ads.import');

    // ── Video Ads Master — standalone Tabulator sheet (separate from
    // MarketingMaster\VideoAdsMasterController which serves the legacy
    // per-platform views). Uses its own table `video_ads_master` and the
    // `video_ads_hook_options` lookup for the dynamic HOOK NAME dropdown.
    Route::get('/video-ads-master',                       [\App\Http\Controllers\VideoAdsMasterController::class, 'index'])->name('video.ads.master');
    Route::get('/video-ads-master/data',                  [\App\Http\Controllers\VideoAdsMasterController::class, 'getData'])->name('video.ads.master.data');
    Route::get('/video-ads-master/media',                 [\App\Http\Controllers\VideoAdsMasterController::class, 'media'])->name('video.ads.master.media');
    Route::get('/video-ads-master/thumb',                 [\App\Http\Controllers\VideoAdsMasterController::class, 'thumb'])->name('video.ads.master.thumb');
    Route::get('/video-ads-master/file/{id}/{name}',      [\App\Http\Controllers\VideoAdsMasterController::class, 'uploadedFile'])->whereNumber('id')->where('name', '[A-Za-z0-9._-]+')->name('video.ads.master.file');
    Route::post('/video-ads-master/bulk-delete',          [\App\Http\Controllers\VideoAdsMasterController::class, 'bulkDestroy'])->name('video.ads.master.bulk.destroy');
    Route::post('/video-ads-master/video-chunk',         [\App\Http\Controllers\VideoAdsMasterController::class, 'uploadVideoChunk'])->name('video.ads.master.video.chunk');
    Route::post('/video-ads-master',                      [\App\Http\Controllers\VideoAdsMasterController::class, 'store'])->name('video.ads.master.store');
    Route::match(['put', 'post'], '/video-ads-master/{id}', [\App\Http\Controllers\VideoAdsMasterController::class, 'update'])->whereNumber('id')->name('video.ads.master.update');
    Route::delete('/video-ads-master/{id}',               [\App\Http\Controllers\VideoAdsMasterController::class, 'destroy'])->whereNumber('id')->name('video.ads.master.destroy');
    Route::post('/video-ads-master/{id}/copy',            [\App\Http\Controllers\VideoAdsMasterController::class, 'copy'])->whereNumber('id')->name('video.ads.master.copy');
    Route::put('/video-ads-master/{id}/check',            [\App\Http\Controllers\VideoAdsMasterController::class, 'toggleCheck'])->whereNumber('id')->name('video.ads.master.check');
    Route::put('/video-ads-master/{id}/ad-check',         [\App\Http\Controllers\VideoAdsMasterController::class, 'toggleAdCheck'])->whereNumber('id')->name('video.ads.master.ad.check');
    Route::put('/video-ads-master/{id}/checklist',        [\App\Http\Controllers\VideoAdsMasterController::class, 'saveChecklist'])->whereNumber('id')->name('video.ads.master.checklist');
    Route::put('/video-ads-master/{id}/redo-check',       [\App\Http\Controllers\VideoAdsMasterController::class, 'toggleRedo'])->whereNumber('id')->name('video.ads.master.redo.check');
    Route::put('/video-ads-master/{id}/redone-check',     [\App\Http\Controllers\VideoAdsMasterController::class, 'toggleRedone'])->whereNumber('id')->name('video.ads.master.redone.check');
    Route::put('/video-ads-master/{id}/creators',        [\App\Http\Controllers\VideoAdsMasterController::class, 'syncCreators'])->whereNumber('id')->name('video.ads.master.creators');
    Route::put('/video-ads-master/{id}/tiktok-creators', [\App\Http\Controllers\VideoAdsMasterController::class, 'syncTiktokCreators'])->whereNumber('id')->name('video.ads.master.tiktok.creators');
    Route::get('/video-ads-master/{id}/check-history',    [\App\Http\Controllers\VideoAdsMasterController::class, 'checkHistory'])->whereNumber('id')->name('video.ads.master.check.history');
    Route::post('/video-ads-master/hook-options',         [\App\Http\Controllers\VideoAdsMasterController::class, 'storeHookOption'])->name('video.ads.master.hook.options.store');
    Route::put('/video-ads-master/hook-options/{id}',    [\App\Http\Controllers\VideoAdsMasterController::class, 'updateHookOption'])->whereNumber('id')->name('video.ads.master.hook.options.update');
    Route::delete('/video-ads-master/hook-options/{id}', [\App\Http\Controllers\VideoAdsMasterController::class, 'destroyHookOption'])->whereNumber('id')->name('video.ads.master.hook.options.destroy');
    Route::post('/video-ads-master/audience-options',     [\App\Http\Controllers\VideoAdsMasterController::class, 'storeAudienceOption'])->name('video.ads.master.audience.options.store');
    Route::put('/video-ads-master/audience-options/{id}', [\App\Http\Controllers\VideoAdsMasterController::class, 'updateAudienceOption'])->whereNumber('id')->name('video.ads.master.audience.options.update');
    Route::delete('/video-ads-master/audience-options/{id}', [\App\Http\Controllers\VideoAdsMasterController::class, 'destroyAudienceOption'])->whereNumber('id')->name('video.ads.master.audience.options.destroy');
    Route::get('/video-ads-master/sample-csv',            [\App\Http\Controllers\VideoAdsMasterController::class, 'sampleCsv'])->name('video.ads.master.sample.csv');
    Route::get('/video-ads-master/export',                [\App\Http\Controllers\VideoAdsMasterController::class, 'export'])->name('video.ads.master.export');
    Route::post('/video-ads-master/import',               [\App\Http\Controllers\VideoAdsMasterController::class, 'import'])->name('video.ads.master.import');

    // FB Video Ads (video-for-ds)
    Route::get('/video-for-ds', [VideoForDsController::class, 'index'])->name('video.for.ds');
    Route::get('/video-for-ds/data', [VideoForDsController::class, 'getData'])->name('video.for.ds.data');
    Route::post('/video-for-ds/store', [VideoForDsController::class, 'store'])->name('video.for.ds.store');
    Route::delete('/video-for-ds/{id}', [VideoForDsController::class, 'destroy'])->name('video.for.ds.destroy');
    Route::get('/video-for-ds/audience-options', [VideoForDsController::class, 'getAudienceOptions'])->name('video.for.ds.audience.options');
    Route::post('/video-for-ds/audience-options', [VideoForDsController::class, 'storeAudienceOption'])->name('video.for.ds.audience.options.store');
    Route::post('/video-for-ds/import', [VideoForDsController::class, 'import'])->name('video.for.ds.import');
    Route::get('/video-for-ds/fb-insights', [VideoForDsController::class, 'getFbInsights'])->name('video.for.ds.fb.insights');
    Route::get('/video-for-ds/campaigns', [VideoForDsController::class, 'getCampaigns'])->name('video.for.ds.campaigns');
    Route::post('/video-for-ds/trigger-fb-sync', [VideoForDsController::class, 'triggerFbSync'])->name('video.for.ds.trigger.fb.sync');
    Route::get('/video-for-ds/sync-status', [VideoForDsController::class, 'getSyncStatus'])->name('video.for.ds.sync.status');
    Route::get('/video-for-ds/shopify-attribution', [VideoForDsController::class, 'shopifyAttribution'])->name('video.for.ds.shopify.attribution');

    // Facebook All Ads Sheet — generic CSV/Excel/TSV importer
    Route::get('/facebook-all-ads-sheet',                  [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'index'])->name('facebook.all.ads.sheet');
    Route::get('/facebook-all-ads-sheet/data',             [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'getData'])->name('facebook.all.ads.sheet.data');
    Route::get('/facebook-all-ads-sheet/batches',          [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'batches'])->name('facebook.all.ads.sheet.batches');
    Route::post('/facebook-all-ads-sheet/upload',          [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'upload'])->name('facebook.all.ads.sheet.upload');
    Route::post('/facebook-all-ads-sheet/ad-types',        [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'storeAdType'])->name('facebook.all.ads.sheet.ad.types.store');
    Route::post('/facebook-all-ads-sheet/b2b-b2c-options', [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'storeB2bB2cOption'])->name('facebook.all.ads.sheet.b2b.b2c.store');
    Route::get('/facebook-all-ads-sheet/tags',             [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'sheetTags'])->name('facebook.all.ads.sheet.tags');
    Route::post('/facebook-all-ads-sheet/tags',            [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'storeSheetTag'])->name('facebook.all.ads.sheet.tags.store');
    Route::post('/facebook-all-ads-sheet/landing-page',    [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'updateLandingPage'])->name('facebook.all.ads.sheet.landing.page');
    Route::post('/facebook-all-ads-sheet/tags/assign',     [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'assignSheetTags'])->name('facebook.all.ads.sheet.tags.assign');
    Route::post('/facebook-all-ads-sheet/tags/{id}/req',   [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'updateSheetTagReq'])->whereNumber('id')->name('facebook.all.ads.sheet.tags.req');
    Route::post('/facebook-all-ads-sheet/tags/{id}',       [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'updateSheetTag'])->whereNumber('id')->name('facebook.all.ads.sheet.tags.update');
    Route::post('/facebook-all-ads-sheet/tags/{id}/delete',[\App\Http\Controllers\FacebookAllAdsSheetController::class, 'destroySheetTag'])->whereNumber('id')->name('facebook.all.ads.sheet.tags.delete');
    Route::post('/facebook-all-ads-sheet/{id}/ad-type',    [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'updateAdType'])->whereNumber('id')->name('facebook.all.ads.sheet.ad.type');
    Route::post('/facebook-all-ads-sheet/{id}/b2b-b2c',    [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'updateB2bB2c'])->whereNumber('id')->name('facebook.all.ads.sheet.b2b.b2c');
    Route::post('/facebook-all-ads-sheet/{id}/ch',         [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'updateCh'])->whereNumber('id')->name('facebook.all.ads.sheet.ch');
    Route::post('/facebook-all-ads-sheet/{id}/creator',    [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'updateCreator'])->whereNumber('id')->name('facebook.all.ads.sheet.creator');
    Route::post('/facebook-all-ads-sheet/bulk-ch',         [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'bulkCh'])->name('facebook.all.ads.sheet.bulk.ch');

    // ACOS → Sbgt rule (editable bands). Same shape as the eBay
    // SBID rule on /ebay/campaign-ads — see EbayCampaignAdsController.
    Route::get('/facebook-all-ads-sheet/rule',             [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'getRule'])->name('facebook.all.ads.sheet.rule.get');
    Route::post('/facebook-all-ads-sheet/rule',            [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'saveRule'])->name('facebook.all.ads.sheet.rule.save');
    // Pushes per-campaign Sbgt as the new daily_budget on Meta.
    Route::post('/facebook-all-ads-sheet/push-sbgt',       [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'pushSbgt'])->name('facebook.all.ads.sheet.push.sbgt');
    // Auto Push switch: force the Meta daily budget to Sbgt whenever they differ.
    Route::post('/facebook-all-ads-sheet/budget-push-switch', [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'saveBudgetPushSwitch'])->name('facebook.all.ads.sheet.budget.push.switch');
    // Daily history series for the toolbar badges (impr/clk/spend/…).
    Route::get('/facebook-all-ads-sheet/badge-history',    [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'badgeHistory'])->name('facebook.all.ads.sheet.badge.history');
    // POST twin: the visible-campaign id list is too long for a GET query string.
    Route::post('/facebook-all-ads-sheet/badge-history',   [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'badgeHistory'])->name('facebook.all.ads.sheet.badge.history.post');
    // Yesterday / L7 totals for the Yesterday + Projected summary cards.
    Route::post('/facebook-all-ads-sheet/period-stats',    [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'periodStats'])->name('facebook.all.ads.sheet.period.stats');
    // Campaign audit (checklist + history).
    Route::get('/facebook-all-ads-sheet/audit',            [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'getAudit'])->name('facebook.all.ads.sheet.audit.get');
    Route::post('/facebook-all-ads-sheet/audit',           [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'saveAudit'])->name('facebook.all.ads.sheet.audit.save');

    // Facebook Ads Audit page (amazon-style: Fixed? + details, red/green 30-day dot + history)
    Route::get('/facebook-ads/audit',                      [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'auditPage'])->name('facebook.ads.audit');
    Route::get('/facebook-ads/audit/data',                 [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'auditPageData'])->name('facebook.ads.audit.data');
    Route::post('/facebook-ads/audit/save',                [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'auditPageSave'])->name('facebook.ads.audit.save');

    // Type-filtered variants (Video / Carousal). Reuse the same controller
    // and view; only `pageType` and the ad_type filter differ.
    Route::get('/facebook-video-ads-sheet',                [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'videoIndex'])->name('facebook.video.ads.sheet');
    Route::get('/facebook-carousal-ads-sheet',             [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'carousalIndex'])->name('facebook.carousal.ads.sheet');

    // Channel lenses over the same Meta Ads dataset — Facebook (CH=FB) and
    // Instagram (CH=Insta). Both reuse the /facebook-all-ads-sheet/* data
    // + action endpoints; only the CH filter differs.
    Route::get('/facebook-ads',                            [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'facebookIndex'])->name('facebook.ads.channel');
    // Facebook channel → one child page per ad_type (CH=FB intersected with that single ad_type).
    Route::get('/facebook-ads/group-video',                [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'facebookGroupVideoIndex'])->name('facebook.ads.channel.group.video');
    Route::get('/facebook-ads/group-carousal',             [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'facebookGroupCarousalIndex'])->name('facebook.ads.channel.group.carousal');
    Route::get('/facebook-ads/parent-video',               [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'facebookParentVideoIndex'])->name('facebook.ads.channel.parent.video');
    Route::get('/facebook-ads/parent-carousal',            [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'facebookParentCarousalIndex'])->name('facebook.ads.channel.parent.carousal');

    Route::get('/instagram-ads',                           [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'instagramIndex'])->name('instagram.ads.channel');
    // Instagram channel → one child page per ad_type (CH=Insta intersected with that single ad_type).
    Route::get('/instagram-ads/group-video',               [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'instagramGroupVideoIndex'])->name('instagram.ads.channel.group.video');
    Route::get('/instagram-ads/group-carousal',            [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'instagramGroupCarousalIndex'])->name('instagram.ads.channel.group.carousal');
    Route::get('/instagram-ads/parent-video',              [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'instagramParentVideoIndex'])->name('instagram.ads.channel.parent.video');
    Route::get('/instagram-ads/parent-carousal',           [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'instagramParentCarousalIndex'])->name('instagram.ads.channel.parent.carousal');

    // ── Music Store / Music School — same Meta dataset as /facebook-all-ads-sheet,
    // lensed to ad_type = MUSIC STORE / MUSIC SCHOOL. They reuse the Facebook
    // blade + all /facebook-all-ads-sheet/* data & action endpoints; only the
    // ad_type filter differs (just like the G Video / P Carousal child pages).
    Route::get('/music-store-ads-sheet',                   [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'musicStoreIndex'])->name('music.store.ads.sheet');
    Route::get('/music-school-ads-sheet',                  [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'musicSchoolIndex'])->name('music.school.ads.sheet');

    // B2B / B2C — same Meta sheet, lensed to the B2B / B2C tag. Same blade
    // and data endpoints as Music School; only the tag filter differs.
    Route::get('/b2b-ads-sheet',                           [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'b2bIndex'])->name('b2b.ads.sheet');
    Route::get('/b2c-ads-sheet',                           [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'b2cIndex'])->name('b2c.ads.sheet');
    Route::get('/b2b-b2c-ads/{option}',                    [\App\Http\Controllers\FacebookAllAdsSheetController::class, 'b2bB2cOptionIndex'])->where('option', '[A-Za-z0-9\-]+')->name('b2b.b2c.ads.sheet');

    // ── TikTok Video Ads — fully independent module (own tables, own
    // controller). Same page layout / filters as the Meta sheet but a
    // separate dataset sourced from TikTok uploads.
    Route::get('/tiktok-video-ads',                        [\App\Http\Controllers\TiktokVideoAdsController::class, 'index'])->name('tiktok.video.ads');
    Route::get('/tiktok-video-ads/data',                   [\App\Http\Controllers\TiktokVideoAdsController::class, 'getData'])->name('tiktok.video.ads.data');
    Route::get('/tiktok-video-ads/batches',                [\App\Http\Controllers\TiktokVideoAdsController::class, 'batches'])->name('tiktok.video.ads.batches');
    Route::post('/tiktok-video-ads/upload',                [\App\Http\Controllers\TiktokVideoAdsController::class, 'upload'])->name('tiktok.video.ads.upload');
    Route::post('/tiktok-video-ads/{id}/ad-type',          [\App\Http\Controllers\TiktokVideoAdsController::class, 'updateAdType'])->whereNumber('id')->name('tiktok.video.ads.ad.type');
    Route::get('/tiktok-video-ads/rule',                   [\App\Http\Controllers\TiktokVideoAdsController::class, 'getRule'])->name('tiktok.video.ads.rule.get');
    Route::post('/tiktok-video-ads/rule',                  [\App\Http\Controllers\TiktokVideoAdsController::class, 'saveRule'])->name('tiktok.video.ads.rule.save');
    Route::get('/tiktok-video-ads/badge-history',          [\App\Http\Controllers\TiktokVideoAdsController::class, 'badgeHistory'])->name('tiktok.video.ads.badge.history');
    Route::get('/tiktok-video-ads/audit',                  [\App\Http\Controllers\TiktokVideoAdsController::class, 'getAudit'])->name('tiktok.video.ads.audit.get');
    Route::post('/tiktok-video-ads/audit',                 [\App\Http\Controllers\TiktokVideoAdsController::class, 'saveAudit'])->name('tiktok.video.ads.audit.save');

    // ── YouTube Video Ads — fully independent module (own tables, own
    // controller). Same page layout / filters as the TikTok sheet but a
    // separate dataset sourced from YouTube uploads.
    Route::get('/youtube-video-ads-sheet',                 [\App\Http\Controllers\YoutubeVideoAdsController::class, 'index'])->name('youtube.video.ads');
    Route::get('/youtube-video-ads-sheet/data',            [\App\Http\Controllers\YoutubeVideoAdsController::class, 'getData'])->name('youtube.video.ads.data');
    Route::get('/youtube-video-ads-sheet/batches',         [\App\Http\Controllers\YoutubeVideoAdsController::class, 'batches'])->name('youtube.video.ads.batches');
    Route::post('/youtube-video-ads-sheet/upload',         [\App\Http\Controllers\YoutubeVideoAdsController::class, 'upload'])->name('youtube.video.ads.upload');
    Route::post('/youtube-video-ads-sheet/{id}/ad-type',   [\App\Http\Controllers\YoutubeVideoAdsController::class, 'updateAdType'])->whereNumber('id')->name('youtube.video.ads.ad.type');
    Route::get('/youtube-video-ads-sheet/rule',            [\App\Http\Controllers\YoutubeVideoAdsController::class, 'getRule'])->name('youtube.video.ads.rule.get');
    Route::post('/youtube-video-ads-sheet/rule',           [\App\Http\Controllers\YoutubeVideoAdsController::class, 'saveRule'])->name('youtube.video.ads.rule.save');
    Route::get('/youtube-video-ads-sheet/badge-history',   [\App\Http\Controllers\YoutubeVideoAdsController::class, 'badgeHistory'])->name('youtube.video.ads.badge.history');
    Route::get('/youtube-video-ads-sheet/audit',           [\App\Http\Controllers\YoutubeVideoAdsController::class, 'getAudit'])->name('youtube.video.ads.audit.get');
    Route::post('/youtube-video-ads-sheet/audit',          [\App\Http\Controllers\YoutubeVideoAdsController::class, 'saveAudit'])->name('youtube.video.ads.audit.save');
    Route::get('/bullet-points', [BulletPointMasterController::class, 'index'])->name('bullet.points');
    Route::get('/bullet-points-data', [BulletPointMasterController::class, 'getData'])->name('bullet.points.data');
    Route::post('/bullet-points/update', [BulletPointMasterController::class, 'update'])->name('bullet.points.update');
    Route::post('/bullet-points/generate', [BulletPointMasterController::class, 'generate'])->name('bullet.points.generate');
    Route::post('/bullet-points/save', [ProductMasterController::class, 'saveBulletData'])->name('bullet.points.save');
    Route::get('/product-description', [DescriptionMasterController::class, 'index'])->name('product.description');
    Route::get('/product-description-data', [DescriptionMasterController::class, 'getDescriptionMasterData'])->name('product.description.data');
    Route::post('/product-description/save', [ProductMasterController::class, 'saveDescriptionData'])->name('product.description.save');
    Route::post('/product-description/update', [DescriptionMasterController::class, 'pushDescriptionToMarketplaces'])->name('product.description.update');
    Route::post('/product-description/reset-marketplace', [DescriptionMasterController::class, 'resetMarketplaceDescription'])->name('product.description.reset');
    Route::post('/product-description/generate', [DescriptionMasterController::class, 'generateDescriptionWithAI'])->name('product.description.generate');
    Route::post('/product-description/fetch-amazon-aplus', [DescriptionMasterController::class, 'fetchAmazonAplusContent'])->name('product.description.fetch.amazon.aplus');
    Route::post('/product-description/regenerate-marketplace', [DescriptionMasterController::class, 'regenerateDescriptionForMarketplace'])->name('product.description.regenerate.marketplace');
    Route::post('/product-description/with-images', [DescriptionMasterController::class, 'getDescriptionWithImages'])->name('product.description.with.images');
    Route::post('/product-description/pull-shopify', [DescriptionMasterController::class, 'pullShopifyDescription'])->name('product.description.pull.shopify');
    Route::post('/product-description/shopify-pull-one', [DescriptionMasterController::class, 'pullShopifyDescriptionToMaster'])->name('product.description.shopify.pull.one');
    Route::get('/product-description/shopify-aplus', [DescriptionMasterController::class, 'showShopifyAplusContent'])->name('product.description.shopify.aplus.show');
    Route::get('/product-description/cj-aplus', [DescriptionMasterController::class, 'cjAplus'])->name('product.description.cj.aplus');
    Route::get('/product-description/cj-aplus/inline', [DescriptionMasterController::class, 'cjAplusInline'])->name('product.description.cj.aplus.inline');
    Route::get('/product-description/cj-aplus/pictures', [DescriptionMasterController::class, 'cjAplusPictures'])->name('product.description.cj.aplus.pictures');
    Route::post('/product-description/shopify-aplus/fetch', [DescriptionMasterController::class, 'fetchShopifyAplusContent'])->name('product.description.shopify.aplus.fetch');
    Route::post('/product-description/shopify-aplus/save', [DescriptionMasterController::class, 'saveShopifyAplusContent'])->name('product.description.shopify.aplus.save');
    Route::post('/product-description/shopify-pull/start', [DescriptionMasterController::class, 'startShopifyPullJob'])->name('product.description.shopify.pull.start');
    Route::get('/product-description/shopify-pull/status', [DescriptionMasterController::class, 'shopifyPullJobStatus'])->name('product.description.shopify.pull.status');
    Route::post('/product-description/shopify-pull/pause', [DescriptionMasterController::class, 'pauseShopifyPullJob'])->name('product.description.shopify.pull.pause');
    Route::post('/product-description/shopify-pull/resume', [DescriptionMasterController::class, 'resumeShopifyPullJob'])->name('product.description.shopify.pull.resume');
    Route::post('/product-description/shopify-pull/stop', [DescriptionMasterController::class, 'stopShopifyPullJob'])->name('product.description.shopify.pull.stop');
    Route::post('/product-description/pull-marketplace', [DescriptionMasterController::class, 'pullMarketplaceDescription'])->name('product.description.pull.marketplace');
    Route::post('/product-description/pull-all', [DescriptionMasterController::class, 'pullAllDescriptions'])->name('product.description.pull.all');
    Route::post('/product-description/save-marketplace', [DescriptionMasterController::class, 'saveMarketplaceDescription'])->name('product.description.save.marketplace');
    Route::get('/about-brand', [AboutBrandController::class, 'index'])->name('about.brand');
    Route::get('/about-brand-data', [AboutBrandController::class, 'getData'])->name('about.brand.data');
    Route::post('/about-brand/save', [AboutBrandController::class, 'save'])->name('about.brand.save');
    Route::get('/technical-specifications', [TechnicalSpecificationsController::class, 'index'])->name('technical.specifications');
    Route::get('/technical-specifications-data', [TechnicalSpecificationsController::class, 'getData'])->name('technical.specifications.data');
    Route::get('/technical-specifications-descriptions', [TechnicalSpecificationsController::class, 'descriptions'])->name('technical.specifications.descriptions');
    Route::post('/technical-specifications/save', [TechnicalSpecificationsController::class, 'save'])->name('technical.specifications.save');
    Route::post('/technical-specifications/push-ebay', [TechnicalSpecificationsController::class, 'pushEbay'])->name('technical.specifications.push.ebay');
    Route::get('/technical-specifications/column-options', [TechnicalSpecificationsController::class, 'columnOptions'])->name('technical.specifications.column.options');
    Route::post('/technical-specifications/add-columns', [TechnicalSpecificationsController::class, 'addColumns'])->name('technical.specifications.add.columns');
    Route::post('/technical-specifications/delete-columns', [TechnicalSpecificationsController::class, 'deleteColumns'])->name('technical.specifications.delete.columns');
    Route::post('/technical-specifications/save-source', [TechnicalSpecificationsController::class, 'saveSource'])->name('technical.specifications.save.source');
    Route::post('/technical-specifications/column-groups', [TechnicalSpecificationsController::class, 'saveColumnGroups'])->name('technical.specifications.column.groups');
    Route::post('/technical-specifications/hidden-fields', [TechnicalSpecificationsController::class, 'hideField'])->name('technical.specifications.hidden.fields');
    Route::post('/technical-specifications/hidden-fields/restore', [TechnicalSpecificationsController::class, 'restoreHiddenFields'])->name('technical.specifications.hidden.fields.restore');
    Route::get('/channel-item-data-masters', [\App\Http\Controllers\MarketPlace\ChannelItemDataMasterController::class, 'index'])->name('channel.item.data.master');
    Route::get('/channel-item-data-masters/data', [\App\Http\Controllers\MarketPlace\ChannelItemDataMasterController::class, 'data'])->name('channel.item.data.master.data');
    Route::get('/ebay1-data', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'index'])->name('ebay1.data');
    Route::get('/ebay1-data/rows', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'rows'])->name('ebay1.data.rows');
    Route::get('/ebay1-data/column-options', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'columnOptions'])->name('ebay1.data.column.options');
    Route::post('/ebay1-data/add-column', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'addColumn'])->name('ebay1.data.add.column');
    Route::post('/ebay1-data/push', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'pushSpecifics'])->name('ebay1.data.push');
    Route::post('/ebay1-data/cell-styles', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'saveCellStyles'])->name('ebay1.data.cell.styles');
    Route::get('/ebay1-data/ebay-categories', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'ebayCategories'])->name('ebay1.data.ebay.categories');
    Route::get('/ebay1-data/category-suggestions', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'categorySuggestions'])->name('ebay1.data.category.suggestions');
    Route::post('/ebay1-data/change-category', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'changeCategory'])->name('ebay1.data.change.category');
    Route::post('/ebay1-data/sync-category', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'syncCategories'])->name('ebay1.data.sync.category');
    Route::post('/ebay1-data/push-dimwt', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'pushDimWt'])->name('ebay1.data.push.dimwt');
    Route::get('/ebay1-data/missing-history', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'missingHistory'])->name('ebay1.data.missing.history');
    Route::post('/ebay1-data/missing-history', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'saveMissingHistory'])->name('ebay1.data.missing.history.save');
    Route::post('/ebay1-data/auto-push', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'setAutoPush'])->name('ebay1.data.auto.push');
    Route::post('/ebay1-data/nr-req', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'saveNrReq'])->name('ebay1.data.nr.req');
    Route::post('/ebay1-data/save-source', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'saveSource'])->name('ebay1.data.save.source');
    Route::post('/ebay1-data/edit-column', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'editColumn'])->name('ebay1.data.edit.column');
    Route::post('/ebay1-data/column-groups', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'saveColumnGroups'])->name('ebay1.data.column.groups');
    Route::post('/ebay1-data/delete-specific', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'deleteSpecific'])->name('ebay1.data.delete.specific');
    Route::post('/ebay1-data/pull', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'pullFromEbay'])->name('ebay1.data.pull');
    Route::get('/ebay1-data/export-csv', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'exportCsv'])->name('ebay1.data.export.csv');
    Route::post('/ebay1-data/import-csv', [\App\Http\Controllers\MarketPlace\Ebay1DataController::class, 'importCsv'])->name('ebay1.data.import.csv');
    // eBay 2 and eBay 3 Data: the same page and endpoints for their own accounts. eBay 1 is the main page and repeats its changes on these.
    foreach ([2 => \App\Http\Controllers\MarketPlace\Ebay2DataController::class, 3 => \App\Http\Controllers\MarketPlace\Ebay3DataController::class] as $ebayNo => $ebayCtl) {
        $ebayBase = '/ebay'.$ebayNo.'-item-data';
        $ebayName = 'ebay'.$ebayNo.'.item.data';
        Route::get($ebayBase, [$ebayCtl, 'index'])->name($ebayName);
        Route::get($ebayBase.'/rows', [$ebayCtl, 'rows'])->name($ebayName.'.rows');
        Route::get($ebayBase.'/column-options', [$ebayCtl, 'columnOptions'])->name($ebayName.'.column.options');
        Route::post($ebayBase.'/add-column', [$ebayCtl, 'addColumn'])->name($ebayName.'.add.column');
        Route::post($ebayBase.'/push', [$ebayCtl, 'pushSpecifics'])->name($ebayName.'.push');
        Route::post($ebayBase.'/cell-styles', [$ebayCtl, 'saveCellStyles'])->name($ebayName.'.cell.styles');
        Route::get($ebayBase.'/ebay-categories', [$ebayCtl, 'ebayCategories'])->name($ebayName.'.ebay.categories');
        Route::post($ebayBase.'/change-category', [$ebayCtl, 'changeCategory'])->name($ebayName.'.change.category');
        Route::post($ebayBase.'/sync-category', [$ebayCtl, 'syncCategories'])->name($ebayName.'.sync.category');
        Route::post($ebayBase.'/push-dimwt', [$ebayCtl, 'pushDimWt'])->name($ebayName.'.push.dimwt');
        Route::get($ebayBase.'/missing-history', [$ebayCtl, 'missingHistory'])->name($ebayName.'.missing.history');
        Route::post($ebayBase.'/missing-history', [$ebayCtl, 'saveMissingHistory'])->name($ebayName.'.missing.history.save');
        Route::post($ebayBase.'/auto-push', [$ebayCtl, 'setAutoPush'])->name($ebayName.'.auto.push');
        Route::post($ebayBase.'/nr-req', [$ebayCtl, 'saveNrReq'])->name($ebayName.'.nr.req');
        Route::post($ebayBase.'/save-source', [$ebayCtl, 'saveSource'])->name($ebayName.'.save.source');
        Route::post($ebayBase.'/edit-column', [$ebayCtl, 'editColumn'])->name($ebayName.'.edit.column');
        Route::post($ebayBase.'/column-groups', [$ebayCtl, 'saveColumnGroups'])->name($ebayName.'.column.groups');
        Route::post($ebayBase.'/delete-specific', [$ebayCtl, 'deleteSpecific'])->name($ebayName.'.delete.specific');
        Route::post($ebayBase.'/sync-from-main', [$ebayCtl, 'syncFromMain'])->name($ebayName.'.sync.from.main');
        Route::get($ebayBase.'/export-csv', [$ebayCtl, 'exportCsv'])->name($ebayName.'.export.csv');
        Route::post($ebayBase.'/import-csv', [$ebayCtl, 'importCsv'])->name($ebayName.'.import.csv');
    }
    // Temu 1, Temu 2 and Temu 3 Data: the same page for each Temu shop (category and item specifics as Temu holds them),

    // like Amz Data. A blank category column takes the value Amz Data / eBay 1 Data has for the same field. /temu1-data is another page.

    foreach ([

        1 => ['/temu1-item-data', \App\Http\Controllers\MarketPlace\Temu1DataController::class],

        2 => ['/temu2-item-data', \App\Http\Controllers\MarketPlace\Temu2DataController::class],

        3 => ['/temu3-item-data', \App\Http\Controllers\MarketPlace\Temu3DataController::class],

    ] as $temuNo => [$temuBase, $temuCtl]) {

        foreach ([

            '' => 'index', '/rows' => 'rows', '/column-options' => 'columnOptions', '/ebay-categories' => 'ebayCategories',

            '/missing-history' => 'missingHistory', '/category-field-targets' => 'categoryFieldTargets',

        ] as $temuPath => $temuMethod) {

            Route::get($temuBase.$temuPath, [$temuCtl, $temuMethod])->name('temu'.$temuNo.'.item.data'.str_replace('/', '.', $temuPath));

        }

        foreach ([

            '/add-column' => 'addColumn', '/push' => 'pushSpecifics', '/pull' => 'pullFromTemu', '/load-attributes' => 'loadAttributes', '/cell-styles' => 'saveCellStyles',

            '/change-category' => 'changeCategory', '/missing-history' => 'saveMissingHistory', '/auto-push' => 'setAutoPush',

            '/nr-req' => 'saveNrReq', '/save-source' => 'saveSource', '/edit-column' => 'editColumn',

            '/column-groups' => 'saveColumnGroups', '/delete-specific' => 'deleteSpecific', '/push-dimwt' => 'pushDimWt',

        ] as $temuPath => $temuMethod) {

            Route::post($temuBase.$temuPath, [$temuCtl, $temuMethod])->name('temu'.$temuNo.'.item.data.post'.str_replace('/', '.', $temuPath));
        }
        if ($temuNo > 1) {
            Route::post($temuBase.'/sync-from-temu1', [$temuCtl, 'syncFromTemu1'])->name('temu'.$temuNo.'.item.data.sync.from.temu1');
        }
        Route::get($temuBase.'/export-csv', [$temuCtl, 'exportCsv'])->name('temu'.$temuNo.'.item.data.export.csv');
        Route::post($temuBase.'/import-csv', [$temuCtl, 'importCsv'])->name('temu'.$temuNo.'.item.data.post.import.csv');
    }

    // TikTok 1 and TikTok 2 Data: the same page for each TikTok Shop (category and item specifics as TikTok holds them),
    // like Amz Data. A blank category column takes the value Amz Data / eBay 1 Data has for the same field.
    foreach ([
        1 => ['/tiktok1-item-data', \App\Http\Controllers\MarketPlace\TikTok1DataController::class],
        2 => ['/tiktok2-item-data', \App\Http\Controllers\MarketPlace\TikTok2DataController::class],
    ] as $ttNo => [$ttBase, $ttCtl]) {
        foreach ([
            '' => 'index', '/rows' => 'rows', '/column-options' => 'columnOptions', '/ebay-categories' => 'ebayCategories',
            '/missing-history' => 'missingHistory', '/category-field-targets' => 'categoryFieldTargets',
            '/category-suggestions' => 'categorySuggestions',
        ] as $ttPath => $ttMethod) {
            Route::get($ttBase.$ttPath, [$ttCtl, $ttMethod])->name('tiktok'.$ttNo.'.item.data'.str_replace('/', '.', $ttPath));
        }
        foreach ([
            '/add-column' => 'addColumn', '/push' => 'pushSpecifics', '/pull' => 'pullFromTikTok', '/load-attributes' => 'loadAttributes', '/cell-styles' => 'saveCellStyles',
            '/change-category' => 'changeCategory', '/missing-history' => 'saveMissingHistory', '/auto-push' => 'setAutoPush',
            '/nr-req' => 'saveNrReq', '/save-source' => 'saveSource', '/edit-column' => 'editColumn',
            '/column-groups' => 'saveColumnGroups', '/delete-specific' => 'deleteSpecific', '/push-dimwt' => 'pushDimWt',
        ] as $ttPath => $ttMethod) {
            Route::post($ttBase.$ttPath, [$ttCtl, $ttMethod])->name('tiktok'.$ttNo.'.item.data.post'.str_replace('/', '.', $ttPath));
        }
        if ($ttNo === 2) {
            Route::post($ttBase.'/sync-from-tiktok1', [$ttCtl, 'syncFromTikTok1'])->name('tiktok2.item.data.sync.from.tiktok1');
        }
        Route::get($ttBase.'/export-csv', [$ttCtl, 'exportCsv'])->name('tiktok'.$ttNo.'.item.data.export.csv');
        Route::post($ttBase.'/import-csv', [$ttCtl, 'importCsv'])->name('tiktok'.$ttNo.'.item.data.post.import.csv');
    }

    // Amz Data: the same page for Amazon (categories are product types, columns are the fields Amazon defines for each type).
    foreach ([
        '' => 'index', '/rows' => 'rows', '/column-options' => 'columnOptions', '/ebay-categories' => 'ebayCategories',
        '/missing-history' => 'missingHistory', '/category-field-targets' => 'categoryFieldTargets',
    ] as $amzPath => $amzMethod) {
        Route::get('/amz-data'.$amzPath, [\App\Http\Controllers\MarketPlace\Amz1DataController::class, $amzMethod])->name('amz.item.data'.str_replace('/', '.', $amzPath));
    }
    foreach ([
        '/add-column' => 'addColumn', '/push' => 'pushSpecifics', '/pull' => 'pullFromAmazon', '/load-attributes' => 'loadAttributes', '/cell-styles' => 'saveCellStyles',
        '/change-category' => 'changeCategory', '/missing-history' => 'saveMissingHistory', '/auto-push' => 'setAutoPush',
        '/nr-req' => 'saveNrReq', '/save-source' => 'saveSource', '/edit-column' => 'editColumn',
        '/column-groups' => 'saveColumnGroups', '/delete-specific' => 'deleteSpecific', '/change-product-type' => 'changeProductType', '/fetch-titles' => 'fetchTitles',
        '/create-tab' => 'createTab', '/remove-tab' => 'removeTab', '/push-dimwt' => 'pushDimWt',
    ] as $amzPath => $amzMethod) {
        Route::post('/amz-data'.$amzPath, [\App\Http\Controllers\MarketPlace\Amz1DataController::class, $amzMethod])->name('amz.item.data.post'.str_replace('/', '.', $amzPath));
    }
    Route::get('/amz-data/export-csv', [\App\Http\Controllers\MarketPlace\Amz1DataController::class, 'exportCsv'])->name('amz.item.data.export.csv');
    Route::post('/amz-data/import-csv', [\App\Http\Controllers\MarketPlace\Amz1DataController::class, 'importCsv'])->name('amz.item.data.post.import.csv');

    // Item Data of every other marketplace (Walmart, Shein, Reverb, Faire, Mercari ...): the same page, built from
    // App\Support\Marketplace\ChannelItemData. Data is entered with Import CSV and taken out with Export CSV.
    foreach (\App\Support\Marketplace\ChannelItemData::all() as $cidKey => $cid) {
        $cidCtl = \App\Http\Controllers\MarketPlace\ChannelItemDataController::class;
        foreach ([
            '' => 'index', '/rows' => 'rows', '/column-options' => 'columnOptions', '/ebay-categories' => 'ebayCategories',
            '/missing-history' => 'missingHistory', '/export-csv' => 'exportCsv',
        ] as $cidPath => $cidMethod) {
            Route::get($cid['base'].$cidPath, [$cidCtl, $cidMethod])->defaults('channel', $cidKey)->name($cid['route'].str_replace('/', '.', $cidPath));
        }
        foreach ([
            '/add-column' => 'addColumn', '/push' => 'pushSpecifics', '/cell-styles' => 'saveCellStyles',
            '/change-category' => 'changeCategory', '/missing-history' => 'saveMissingHistory', '/auto-push' => 'setAutoPush',
            '/nr-req' => 'saveNrReq', '/save-source' => 'saveSource', '/edit-column' => 'editColumn',
            '/column-groups' => 'saveColumnGroups', '/delete-specific' => 'deleteSpecific', '/import-csv' => 'importCsv', '/push-dimwt' => 'pushDimWt',
        ] as $cidPath => $cidMethod) {
            Route::post($cid['base'].$cidPath, [$cidCtl, $cidMethod])->defaults('channel', $cidKey)->name($cid['route'].'.post'.str_replace('/', '.', $cidPath));
        }
        // Item Data pages linked to Marketplace Export (Macy's, Best Buy, Doba, TopDawg, Purchasing Power): categories and
        // columns from the marketplace's template sheet (or API), values filled from the masters.
        if (\App\Support\Marketplace\ChannelItemData::isExportLinked($cidKey)) {
            Route::get($cid['base'].'/category-field-targets', [$cidCtl, 'linkedFieldTargets'])->defaults('channel', $cidKey)->name($cid['route'].'.category.field.targets');
            Route::post($cid['base'].'/load-attributes', [$cidCtl, 'linkedLoadFields'])->defaults('channel', $cidKey)->name($cid['route'].'.post.load.attributes');
            Route::post($cid['base'].'/import-template', [$cidCtl, 'linkedImportTemplate'])->defaults('channel', $cidKey)->name($cid['route'].'.post.import.template');
            Route::post($cid['base'].'/fill-masters', [$cidCtl, 'linkedFillMasters'])->defaults('channel', $cidKey)->name($cid['route'].'.post.fill.masters');
        }
    }
    Route::get('/description-for-html', [DescriptionForHtmlController::class, 'index'])->name('description.for.html');
    Route::get('/description-for-html-data', [DescriptionForHtmlController::class, 'getData'])->name('description.for.html.data');
    Route::post('/description-for-html/save', [DescriptionForHtmlController::class, 'save'])->name('description.for.html.save');
    Route::get('/images-a-plus-content', [ImagesAPlusContentController::class, 'index'])->name('images.a.plus.content');
    Route::get('/images-a-plus-content-data', [ImagesAPlusContentController::class, 'getData'])->name('images.a.plus.content.data');
    Route::post('/images-a-plus-content/save', [ImagesAPlusContentController::class, 'save'])->name('images.a.plus.content.save');
    Route::post('/images-a-plus-content/upload-image', [ImagesAPlusContentController::class, 'uploadImage'])->name('images.a.plus.content.upload');
    Route::get('/a-plus-content', [APlusContentController::class, 'index'])->name('a.plus.content');
    Route::get('/a-plus-content-data', [APlusContentController::class, 'getData'])->name('a.plus.content.data');
    Route::get('/a-plus-content/preview-html', [APlusContentController::class, 'previewHtml'])->name('a.plus.content.preview');
    Route::post('/a-plus-content/save', [APlusContentController::class, 'save'])->name('a.plus.content.save');
    Route::post('/a-plus-content/upload-image', [APlusContentController::class, 'uploadImage'])->name('a.plus.content.upload');
    Route::get('/features', fn () => view('features'))->name('features');
    Route::post('/features/save', [ProductMasterController::class, 'saveFeaturesData'])->name('features.save');
    Route::get('/catalogue/{first?}/{second?}', [CatalougeManagerController::class, 'catalouge_manager_index'])
        ->name('catalogue.manager');
    // channel index
    Route::get('/channel/promotion-master', [ChannelPromotionMasterController::class, 'channel_promotion_master_index'])
        ->name('promotion.master');

    Route::get('/channel/{firstChannel?}/{secondChannel?}', [ChannelMasterController::class, 'channel_master_index'])
        ->name('channel.master');
    Route::get('/channel-wise/{firstChannelWise?}/{secondChannelWise?}', [ChannelWiseController::class, 'channel_wise_index'])
        ->name('channel.wise');

    Route::get('/overall-amazon', action: [OverallAmazonController::class, 'overallAmazon'])->name('overall.amazon');

    Route::post('/overallAmazon/saveLowProfit', action: [OverallAmazonController::class, 'saveLowProfit']);
    Route::get('/amazon-pricing-cvr', action: [OverallAmazonController::class, 'amazonPricingCVR'])->name('amazon.pricing.cvr');
    Route::get('/amazon-tabulator-view', action: [OverallAmazonController::class, 'amazonTabulatorView'])->name('amazon.tabulator.view');
    Route::get('/serp-api-amz-raw-data', [AmazonSerpApiRawDataController::class, 'index'])->name('serp.api.amz.raw.data');
    Route::get('/serp-api-amz-raw-data/columns', [AmazonSerpApiRawDataController::class, 'columns'])->name('serp.api.amz.raw.data.columns');
    Route::get('/serp-api-amz-raw-data/data', [AmazonSerpApiRawDataController::class, 'data'])->name('serp.api.amz.raw.data.json');
    Route::get('/serp-api-amz-raw-data/cell', [AmazonSerpApiRawDataController::class, 'cell'])->name('serp.api.amz.raw.data.cell');
    Route::get('/amz-returns', [\App\Http\Controllers\MarketPlace\AmazonReturnsController::class, 'index'])->name('amz.returns');
    Route::get('/amz-returns/data', [\App\Http\Controllers\MarketPlace\AmazonReturnsController::class, 'data'])->name('amz.returns.data');
    Route::get('/ebay-returns', [\App\Http\Controllers\MarketPlace\EbayReturnsController::class, 'index'])->defaults('account', 'ebay1')->name('ebay.returns');
    Route::get('/ebay-returns/data', [\App\Http\Controllers\MarketPlace\EbayReturnsController::class, 'data'])->defaults('account', 'ebay1')->name('ebay.returns.data');
    Route::get('/ebay2-returns', [\App\Http\Controllers\MarketPlace\EbayReturnsController::class, 'index'])->defaults('account', 'ebay2')->name('ebay2.returns');
    Route::get('/ebay2-returns/data', [\App\Http\Controllers\MarketPlace\EbayReturnsController::class, 'data'])->defaults('account', 'ebay2')->name('ebay2.returns.data');
    Route::get('/ebay3-returns', [\App\Http\Controllers\MarketPlace\EbayReturnsController::class, 'index'])->defaults('account', 'ebay3')->name('ebay3.returns');
    Route::get('/ebay3-returns/data', [\App\Http\Controllers\MarketPlace\EbayReturnsController::class, 'data'])->defaults('account', 'ebay3')->name('ebay3.returns.data');
    Route::get('/temu-returns', [\App\Http\Controllers\MarketPlace\TemuReturnsController::class, 'index'])->defaults('account', 'temu1')->name('temu.returns');
    Route::get('/temu-returns/data', [\App\Http\Controllers\MarketPlace\TemuReturnsController::class, 'data'])->defaults('account', 'temu1')->name('temu.returns.data');
    Route::get('/temu2-returns', [\App\Http\Controllers\MarketPlace\TemuReturnsController::class, 'index'])->defaults('account', 'temu2')->name('temu2.returns');
    Route::get('/temu2-returns/data', [\App\Http\Controllers\MarketPlace\TemuReturnsController::class, 'data'])->defaults('account', 'temu2')->name('temu2.returns.data');
    Route::get('/tiktok-returns', [\App\Http\Controllers\MarketPlace\TikTokReturnsController::class, 'index'])->defaults('account', 'tiktok1')->name('tiktok.returns');
    Route::get('/tiktok-returns/data', [\App\Http\Controllers\MarketPlace\TikTokReturnsController::class, 'data'])->defaults('account', 'tiktok1')->name('tiktok.returns.data');
    Route::get('/tiktok2-returns', [\App\Http\Controllers\MarketPlace\TikTokReturnsController::class, 'index'])->defaults('account', 'tiktok2')->name('tiktok2.returns');
    Route::get('/tiktok2-returns/data', [\App\Http\Controllers\MarketPlace\TikTokReturnsController::class, 'data'])->defaults('account', 'tiktok2')->name('tiktok2.returns.data');
    Route::get('/temu3-returns', [\App\Http\Controllers\MarketPlace\TemuReturnsController::class, 'index'])->defaults('account', 'temu3')->name('temu3.returns');
    Route::get('/temu3-returns/data', [\App\Http\Controllers\MarketPlace\TemuReturnsController::class, 'data'])->defaults('account', 'temu3')->name('temu3.returns.data');
    Route::get('/walmart-returns', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'index'])->defaults('account', 'walmart')->name('walmart.returns');
    Route::get('/walmart-returns/data', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'data'])->defaults('account', 'walmart')->name('walmart.returns.data');
    Route::get('/shopifyb2c-returns', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'index'])->defaults('account', 'shopifyb2c')->name('shopifyb2c.returns');
    Route::get('/shopifyb2c-returns/data', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'data'])->defaults('account', 'shopifyb2c')->name('shopifyb2c.returns.data');
    Route::get('/reverb-returns', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'index'])->defaults('account', 'reverb')->name('reverb.returns');
    Route::get('/reverb-returns/data', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'data'])->defaults('account', 'reverb')->name('reverb.returns.data');
    Route::get('/newegg-returns', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'index'])->defaults('account', 'newegg')->name('newegg.returns');
    Route::get('/newegg-returns/data', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'data'])->defaults('account', 'newegg')->name('newegg.returns.data');
    Route::get('/shein-returns', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'index'])->defaults('account', 'shein')->name('shein.returns');
    Route::get('/shein-returns/data', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'data'])->defaults('account', 'shein')->name('shein.returns.data');
    Route::get('/faire-returns', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'index'])->defaults('account', 'faire')->name('faire.returns');
    Route::get('/faire-returns/data', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'data'])->defaults('account', 'faire')->name('faire.returns.data');
    Route::get('/macy-returns', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'index'])->defaults('account', 'macy')->name('macy.returns');
    Route::get('/macy-returns/data', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'data'])->defaults('account', 'macy')->name('macy.returns.data');
    Route::get('/bestbuy-returns', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'index'])->defaults('account', 'bestbuy')->name('bestbuy.returns');
    Route::get('/bestbuy-returns/data', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'data'])->defaults('account', 'bestbuy')->name('bestbuy.returns.data');
    Route::get('/purchasingpower-returns', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'index'])->defaults('account', 'purchasingpower')->name('purchasingpower.returns');
    Route::get('/purchasingpower-returns/data', [\App\Http\Controllers\MarketPlace\MarketplaceReturnsController::class, 'data'])->defaults('account', 'purchasingpower')->name('purchasingpower.returns.data');
    Route::get('/amazon-analytics/basket-promos', [AmazonBasketPromoController::class, 'index'])->name('amazon.analytics.basket.promos');
    Route::get('/amazon-analytics/basket-promos/check-sku', [AmazonBasketPromoController::class, 'checkSku'])->name('amazon.analytics.basket.promos.check.sku');
    Route::get('/amazon-analytics/basket-promos/{promotionId}/skus', [AmazonBasketPromoController::class, 'skus'])->name('amazon.analytics.basket.promos.skus');
    Route::get('/amazon-analytics/multi-buy', [AmazonMultiBuyController::class, 'show'])->name('amazon.analytics.multi.buy');
    Route::post('/amazon-analytics/multi-buy', [AmazonMultiBuyController::class, 'save'])->name('amazon.analytics.multi.buy.save');

    // Amazon Ads Variation Verification

    Route::get('/amz-buybox', [AmzBuyboxController::class, 'index'])->name('amz.buybox');
    Route::get('/amz-buybox/data', [AmzBuyboxController::class, 'data'])->name('amz.buybox.data');
    Route::post('/amz-buybox/pull', [AmzBuyboxController::class, 'startPull'])->name('amz.buybox.pull');
    Route::get('/amz-buybox/pull-status', [AmzBuyboxController::class, 'pullStatus'])->name('amz.buybox.pull.status');

    Route::get('/amz-reviews', [AmzReviewsController::class, 'index'])->name('amz.reviews');
    Route::get('/amz-reviews/data', [AmzReviewsController::class, 'data'])->name('amz.reviews.data');

    Route::get('/amz-cvr-issues', [AmzCvrIssuesController::class, 'index'])->name('amz.cvr.issues');
    Route::get('/amz-cvr-issues/data', [AmzCvrIssuesController::class, 'data'])->name('amz.cvr.issues.data');
    Route::get('/amz-cvr-issues/issue-types', [AmzCvrIssuesController::class, 'issueTypes'])->name('amz.cvr.issues.types');
    Route::post('/amz-cvr-issues/issue-types', [AmzCvrIssuesController::class, 'storeIssueType'])->name('amz.cvr.issues.types.store');
    Route::delete('/amz-cvr-issues/issue-types/{id}', [AmzCvrIssuesController::class, 'destroyIssueType'])->name('amz.cvr.issues.types.destroy');
    Route::post('/amz-cvr-issues/audit-history', [AmzCvrIssuesController::class, 'storeAuditHistory'])->name('amz.cvr.issues.history.store');

    Route::get('/amz-zero-views-diagnostic', [AmzZeroViewsDiagnosticController::class, 'index'])->name('amz.zero.views.diagnostic');
    Route::get('/amz-zero-views-diagnostic/data', [AmzZeroViewsDiagnosticController::class, 'data'])->name('amz.zero.views.diagnostic.data');
    Route::get('/amz-zero-views-diagnostic/export', [AmzZeroViewsDiagnosticController::class, 'export'])->name('amz.zero.views.diagnostic.export');
    Route::get('/amz-zero-views-diagnostic/filter-options', [AmzZeroViewsDiagnosticController::class, 'filterOptions'])->name('amz.zero.views.diagnostic.filter.options');
    Route::get('/amz-zero-views-diagnostic/run-status', [AmzZeroViewsDiagnosticController::class, 'runStatus'])->name('amz.zero.views.diagnostic.run.status');
    Route::get('/amz-zero-views-diagnostic/detail', [AmzZeroViewsDiagnosticController::class, 'detail'])->name('amz.zero.views.diagnostic.detail');
    Route::post('/amz-zero-views-diagnostic/run', [AmzZeroViewsDiagnosticController::class, 'startRun'])->name('amz.zero.views.diagnostic.run');
    Route::post('/amz-zero-views-diagnostic/run-selected', [AmzZeroViewsDiagnosticController::class, 'startRun'])->name('amz.zero.views.diagnostic.run.selected');
    Route::post('/amz-zero-views-diagnostic/run/{asin}', [AmzZeroViewsDiagnosticController::class, 'startRun'])->name('amz.zero.views.diagnostic.run.asin');
    Route::get('/amz-zero-views-diagnostic/{asin}', [AmzZeroViewsDiagnosticController::class, 'detail'])->name('amz.zero.views.diagnostic.show');

    Route::get('/amz-titles', [AmzTitlesController::class, 'index'])->name('amz.titles');
    Route::get('/amz-titles/data', [AmzTitlesController::class, 'data'])->name('amz.titles.data');
    Route::post('/amz-titles/pull', [AmzTitlesController::class, 'startPull'])->name('amz.titles.pull');
    Route::get('/amz-titles/pull-status', [AmzTitlesController::class, 'pullStatus'])->name('amz.titles.pull.status');
    Route::post('/amz-titles/ai-analyze', [AmzTitlesController::class, 'aiAnalyze'])->name('amz.titles.ai.analyze');
    Route::post('/amz-titles/negatives/suggest', [AmzTitlesController::class, 'suggestNegatives'])->name('amz.titles.negatives.suggest');
    Route::post('/amz-titles/negatives/approve', [AmzTitlesController::class, 'approveNegatives'])->name('amz.titles.negatives.approve');

    // Amz Listing Variation Verify (Parent / Required / Parent Vs Listed SKU)
    Route::get('/amz-listing-variation-verify', [AmzListingVariationVerifyController::class, 'index'])->name('amz.listing.variation.verify');
    Route::get('/amz-listing-variation-verify/data', [AmzListingVariationVerifyController::class, 'data'])->name('amz.listing.variation.verify.data');
    Route::post('/amz-listing-variation-verify/pull-listings', [AmzListingVariationVerifyController::class, 'pullListings'])->name('amz.listing.variation.verify.pull');

    Route::get('/mercari-with-ship-tabulator-view', [MercariWShipController::class, 'mercariWshipTabulatorView'])->name('mercari.wship.tabulator.view');
    Route::get('/mercari-with-ship-tabulator-data', [MercariWShipController::class, 'getMercariWshipTabulatorData'])->name('mercari.wship.tabulator.data');
    Route::post('/mercari-with-ship-price-sold/import', [MercariWShipController::class, 'importMercariWshipPriceSold'])->name('mercari.wship.price-sold.import');
    Route::get('/mercari-with-ship-price-sold/sample', [MercariWShipController::class, 'downloadMercariWshipPriceSoldSample'])->name('mercari.wship.price-sold.sample');
    Route::post('/mercari-with-ship-tabulator/save-status', [MercariWShipController::class, 'saveMercariWshipStatus'])->name('mercari.wship.tabulator.save-status');
    Route::post('/mercari-with-ship-tabulator/sop-sheet', [MercariWShipController::class, 'saveMercariWshipSopSheet'])->name('mercari.wship.tabulator.sop-sheet');
    Route::get('/mercari-without-ship-tabulator-view', [MercariWoShipController::class, 'mercariWoShipTabulatorView'])->name('mercari.woship.tabulator.view');
    Route::get('/mercari-without-ship-tabulator-data', [MercariWoShipController::class, 'getMercariWoShipTabulatorData'])->name('mercari.woship.tabulator.data');
    Route::post('/mercari-without-ship-price-sold/import', [MercariWoShipController::class, 'importMercariWoShipPriceSold'])->name('mercari.woship.price-sold.import');
    Route::get('/mercari-without-ship-price-sold/sample', [MercariWoShipController::class, 'downloadMercariWoShipPriceSoldSample'])->name('mercari.woship.price-sold.sample');
    Route::post('/mercari-without-ship-tabulator/save-status', [MercariWoShipController::class, 'saveMercariWoShipStatus'])->name('mercari.woship.tabulator.save-status');
    Route::post('/mercari-without-ship-tabulator/sop-sheet', [MercariWoShipController::class, 'saveMercariWoShipSopSheet'])->name('mercari.woship.tabulator.sop-sheet');

    // Fb Marketplace Analytics (tabulator)
    Route::get('/fb-marketplace-tabulator-view', [FbMarketplaceAnalyticsController::class, 'fbMarketplaceTabulatorView'])->name('fb.marketplace.tabulator.view');
    Route::get('/fb-marketplace-tabulator-data', [FbMarketplaceAnalyticsController::class, 'getFbMarketplaceTabulatorData'])->name('fb.marketplace.tabulator.data');
    Route::post('/fb-marketplace-price-sold/import', [FbMarketplaceAnalyticsController::class, 'importFbMarketplacePriceSold'])->name('fb.marketplace.price-sold.import');
    Route::get('/fb-marketplace-price-sold/sample', [FbMarketplaceAnalyticsController::class, 'downloadFbMarketplacePriceSoldSample'])->name('fb.marketplace.price-sold.sample');
    Route::post('/fb-marketplace-tabulator/save-status', [FbMarketplaceAnalyticsController::class, 'saveFbMarketplaceStatus'])->name('fb.marketplace.tabulator.save-status');
    Route::post('/fb-marketplace-tabulator/save-sprice', [FbMarketplaceAnalyticsController::class, 'saveFbMarketplaceSprice'])->name('fb.marketplace.tabulator.save-sprice');
    Route::get('/amazonpricing-cvr-tabular', action: [OverallAmazonController::class, 'amazonPricingCvrTabular'])->name('amazon.pricing.cvr.tabular');
    Route::get('/amazon-column-visibility', [OverallAmazonController::class, 'getAmazonColumnVisibility'])->name('amazon.column.visibility');
    Route::post('/amazon-column-visibility', [OverallAmazonController::class, 'saveAmazonColumnVisibility'])->name('amazon.column.visibility.save');
    Route::post('/amazon-badge-stats-save', [OverallAmazonController::class, 'saveAmazonBadgeStats']);
    Route::post('/amazon-cvr-rule-counts-save', [OverallAmazonController::class, 'saveAmazonCvrRuleCounts']);
    Route::get('/amazon-badge-chart-data', [OverallAmazonController::class, 'getAmazonBadgeChartData']);
    Route::get('/amazon-badge-prev-day', [OverallAmazonController::class, 'getAmazonBadgePrevDay']);
    Route::get('/amazon-kw-last-sbid-chart-data', [OverallAmazonController::class, 'getAmazonKwLastSbidChartData']);
    Route::match(['get', 'post'], '/amazon-data-json', action: [OverallAmazonController::class, 'amazonDataJson'])->name('amazon.data.json');
    Route::get('/amazon-campaign-data-by-sku', action: [OverallAmazonController::class, 'getCampaignDataBySku'])->name('amazon.campaign.data.by.sku');
    Route::post('/amazon/refresh-links', [OverallAmazonController::class, 'refreshAmazonLinks'])->name('amazon.refresh.links');
    Route::post('/save-amazon-nr', [OverallAmazonController::class, 'saveNrToDatabase']);
    Route::post('/save-amazon-variation', [OverallAmazonController::class, 'saveVariationToDatabase']);
    Route::post('/save-amazon-sprice', [OverallAmazonController::class, 'saveSpriceToDatabase']);
    Route::get('/amazon-standard-price', [OverallAmazonController::class, 'getAmazonStandardPrice']);
    Route::post('/amazon-clear-sprice', [OverallAmazonController::class, 'clearAmazonSprice']);
    Route::post('/apply-amazon-price', [OverallAmazonController::class, 'applyAmazonPrice'])->name('apply.amazon.price');
    Route::post('/amazon-push-prc', [OverallAmazonController::class, 'queueAmazonPushPrc'])->name('amazon.push-prc.queue');
    Route::get('/amazon-push-prc-status', [OverallAmazonController::class, 'amazonPushPrcJobStatus'])->name('amazon.push-prc.status');
    Route::post('/amazon-push-prc-cancel', [OverallAmazonController::class, 'cancelAmazonPushPrc'])->name('amazon.push-prc.cancel');
    Route::post('/amazon-pull-pushed-prices', [OverallAmazonController::class, 'pullPushedPricesNow'])->name('amazon.pull-pushed-prices');
    Route::post('/amazon-dil-prmt-push', [OverallAmazonController::class, 'pushAmazonDilPrmt'])->name('amazon.dil-prmt.push');
    Route::post('/amazon-cvr-cpn-push', [OverallAmazonController::class, 'pushAmazonCvrCpn'])->name('amazon.cvr-cpn.push');
    Route::get('/amazon-cvr-disc', [OverallAmazonController::class, 'amazonCvrDiscRules'])->name('amazon.cvr-disc');
    Route::post('/amazon-cvr-disc', [OverallAmazonController::class, 'amazonCvrDiscSaveRules'])->name('amazon.cvr-disc.save');
    Route::get('/amazon-review-disc', [OverallAmazonController::class, 'amazonReviewDiscRules'])->name('amazon.review-disc');
    Route::post('/amazon-review-disc', [OverallAmazonController::class, 'amazonReviewDiscSaveRules'])->name('amazon.review-disc.save');
    Route::get('/amazon-std-prc-vs-dil', [OverallAmazonController::class, 'amazonStdPrcVsDilRules'])->name('amazon.std-prc-vs-dil');
    Route::post('/amazon-std-prc-vs-dil', [OverallAmazonController::class, 'amazonStdPrcVsDilSaveRules'])->name('amazon.std-prc-vs-dil.save');
    Route::get('/amazon-cvr-price-rule', [OverallAmazonController::class, 'amazonCvrPriceRuleGet'])->name('amazon.cvr-price-rule');
    Route::post('/amazon-cvr-price-rule', [OverallAmazonController::class, 'amazonCvrPriceRuleSave'])->name('amazon.cvr-price-rule.save');
    Route::get('/amazon-decrease-rules', [OverallAmazonController::class, 'amazonDecreaseRulesGet'])->name('amazon.decrease-rules');
    Route::post('/amazon-decrease-rules', [OverallAmazonController::class, 'amazonDecreaseRulesSave'])->middleware('throttle:60,1')->name('amazon.decrease-rules.save');
    Route::get('/channel-price-rules/{channel}/{mode}', [\App\Http\Controllers\MarketPlace\ChannelPriceRulesController::class, 'get'])->whereIn('mode', ['dec', 'inc'])->name('channel-price-rules');
    Route::post('/channel-price-rules/{channel}/{mode}', [\App\Http\Controllers\MarketPlace\ChannelPriceRulesController::class, 'save'])->whereIn('mode', ['dec', 'inc'])->middleware('throttle:60,1')->name('channel-price-rules.save');
    Route::get('/amazon-increase-rules', [OverallAmazonController::class, 'amazonIncreaseRulesGet'])->name('amazon.increase-rules');
    Route::post('/amazon-increase-rules', [OverallAmazonController::class, 'amazonIncreaseRulesSave'])->middleware('throttle:60,1')->name('amazon.increase-rules.save');
    Route::get('/channel-lmp-cvr-disc-rule/{channel}', [\App\Http\Controllers\MarketPlace\ChannelLmpCvrDiscRuleController::class, 'get'])->name('channel.lmp-cvr-disc-rule');
    Route::post('/channel-lmp-cvr-disc-rule/{channel}', [\App\Http\Controllers\MarketPlace\ChannelLmpCvrDiscRuleController::class, 'save'])->name('channel.lmp-cvr-disc-rule.save');
    Route::get('/amazon-std-prc-vs-dil-history', [OverallAmazonController::class, 'amazonStdPrcVsDilHistory'])->name('amazon.std-prc-vs-dil.history');
    Route::post('/amazon-std-prc-vs-dil-history', [OverallAmazonController::class, 'amazonStdPrcVsDilSaveHistory'])->name('amazon.std-prc-vs-dil.history.save');
    Route::post('/push-shopify-b2c-price', [OverallAmazonController::class, 'pushShopifyB2CPrice'])->name('push.shopify.b2c.price');
    Route::post('/push-pls-price', [OverallAmazonController::class, 'pushPlsPrice'])->name('push.pls.price');
    Route::post('/update-sprice-status', [OverallAmazonController::class, 'updateSpriceStatus']);
    Route::post('/update-amazon-listed-live', [OverallAmazonController::class, 'updateListedLive']);
    Route::get('/amazon-export-pricing-cvr', [OverallAmazonController::class, 'exportAmazonPricingCVR'])->name('amazon.export.pricing.cvr');
    Route::get('/amazon-export-sprice-upload', [OverallAmazonController::class, 'exportAmazonSpriceUpload'])->name('amazon.export.sprice.upload');
    Route::get('/amazon-ratings-sample', [OverallAmazonController::class, 'downloadAmazonRatingsSample'])->name('amazon.ratings.sample');
    Route::get('/amazon-pricing-increase-decrease', action: [OverallAmazonController::class, 'amazonPriceIncreaseDecrease'])->name('amazon.pricing.increase');
    Route::post('/amazon/save-manual-link', [OverallAmazonController::class, 'saveManualLink'])->name('amazon.saveManualLink');
    Route::get('/amazon-pricing-increase', action: [OverallAmazonController::class, 'amazonPriceIncrease'])->name('amazon.pricing.inc');
    Route::post('/amazon/save-manual-link', [OverallAmazonController::class, 'saveManualLink'])->name('amazon.saveManualLink');
    Route::get('/getFilteredAmazonData', [OverallAmazonController::class, 'getFilteredAmazonData']);
    Route::post('/amazon-analytics/import', [OverallAmazonController::class, 'importAmazonAnalytics'])->name('amazon.analytics.import');
    Route::get('/amazon-analytics/export', [OverallAmazonController::class, 'exportAmazonAnalytics'])->name('amazon.analytics.export');
    Route::get('/amazon-analytics/sample', [OverallAmazonController::class, 'downloadSample'])->name('amazon.analytics.sample');
    Route::post('/import-amazon-ratings', [OverallAmazonController::class, 'importAmazonRatings']);
    Route::match(['get', 'post'], '/amazon/competitors', [OverallAmazonController::class, 'getAmazonCompetitors'])->name('amazon.competitors.get');
    Route::post('/amazon/lmp/ignore', [OverallAmazonController::class, 'toggleAmazonLmpIgnored'])->name('amazon.lmp.ignore');
    Route::post('/amazon/lmp/add', [OverallAmazonController::class, 'addAmazonLmp'])->name('amazon.lmp.add');
    Route::post('/amazon/lmp/update', [OverallAmazonController::class, 'updateAmazonLmp'])->name('amazon.lmp.update');
    Route::post('/amazon/lmp/delete', [OverallAmazonController::class, 'deleteAmazonLmp'])->name('amazon.lmp.delete.post');
    Route::delete('/amazon/lmp/delete', [OverallAmazonController::class, 'deleteAmazonLmp'])->name('amazon.lmp.delete');
    Route::post('/update-amazon-rating', [OverallAmazonController::class, 'updateAmazonRating']);
    Route::post('/save-amazon-checklist-to-history', [OverallAmazonController::class, 'saveAmazonChecklistToHistory']);
    Route::get('/get-amazon-seo-history', [OverallAmazonController::class, 'getAmazonSeoHistory']);
    Route::get('/amazon-metrics-history', [OverallAmazonController::class, 'getMetricsHistory'])->name('amazon.metrics.history');
    Route::get('/amazon-cvr-band-history', [OverallAmazonController::class, 'getCvrBandHistory'])->name('amazon.cvr-band.history');
    Route::get('/amazon-zero-sold-history', [OverallAmazonController::class, 'getZeroSoldHistory'])->name('amazon.zero-sold.history');
    Route::get('/amazon-cvr-disc-slab-history', [OverallAmazonController::class, 'getCvrDiscSlabHistory'])->name('amazon.cvr-disc-slab.history');
    Route::get('/amazon-dil-groi-slab-history', [OverallAmazonController::class, 'getDilGroiSlabHistory'])->name('amazon.dil-groi-slab.history');

    // "Refresh listings" button on every /listing-<marketplace> page
    Route::post('/listing-refresh-all', [\App\Http\Controllers\ListingRefreshController::class, 'startAll'])->name('listing.refresh.all.start');
    Route::get('/listing-refresh-all/status', [\App\Http\Controllers\ListingRefreshController::class, 'statusAll'])->name('listing.refresh.all.status');
    Route::post('/listing-refresh/{channel}', [\App\Http\Controllers\ListingRefreshController::class, 'start'])->name('listing.refresh.start');
    Route::get('/listing-refresh/{channel}/status', [\App\Http\Controllers\ListingRefreshController::class, 'status'])->name('listing.refresh.status');

    // ebay 2
    Route::get('/listing-ebaytwo', [ListingEbayTwoController::class, 'listingEbayTwo'])->name('listing.ebayTwo');
    Route::get('/listing_ebaytwo/view-data', [ListingEbayTwoController::class, 'getViewListingEbayTwoData']);
    Route::post('/listing_ebaytwo/save-status', [ListingEbayTwoController::class, 'saveStatus']);
    Route::post('/listing_ebaytwo/delete-listing', [ListingEbayTwoController::class, 'deleteListing']);
    Route::post('/listing_ebaytwo/relist', [ListingEbayTwoController::class, 'relistListing']);
    Route::post('/listing_ebaytwo/import', [ListingEbayTwoController::class, 'import'])->name('listing_ebaytwo.import');
    Route::get('/listing_ebaytwo/export', [ListingEbayTwoController::class, 'export'])->name('listing_ebaytwo.export');

    Route::get('ebayTwoAnalysis', action: [EbayTwoController::class, 'overallEbay']);
    Route::get('/ebay2/view-data', [EbayTwoController::class, 'getViewEbay2Data']);
    Route::get('ebayTwoPricingCVR', [EbayTwoController::class, 'ebayTwoPricingCVR'])->name('ebayTwo.pricing.cvr');
    Route::post('/update-all-ebay2-skus', [EbayTwoController::class, 'updateAllEbay2Skus']);
    Route::post('/ebay2/save-nr', [EbayTwoController::class, 'saveNrToDatabase']);
    Route::post('/ebay2/update-listed-live', [EbayTwoController::class, 'updateListedLive']);
    Route::post('/ebay2/save-low-profit-count', [EbayTwoController::class, 'saveLowProfit']);
    Route::post('/ebay2-analytics/import', [EbayTwoController::class, 'importEbayTwoAnalytics'])->name('ebay2.analytics.import');
    Route::get('/ebay2-analytics/export', [EbayTwoController::class, 'exportEbayTwoAnalytics'])->name('ebay2.analytics.export');
    Route::get('/ebay2-analytics/sample', [EbayTwoController::class, 'downloadSample'])->name('ebay2.analytics.sample');

    // ebay 3
    Route::get('/listing-ebaythree', [ListingEbayThreeController::class, 'listingEbayThree'])->name('listing.ebayThree');
    Route::get('/listing_ebaythree/view-data', [ListingEbayThreeController::class, 'getViewListingEbayThreeData']);
    Route::post('/listing_ebaythree/save-status', [ListingEbayThreeController::class, 'saveStatus']);
    Route::post('/listing_ebaythree/delete-listing', [ListingEbayThreeController::class, 'deleteListing']);
    Route::post('/listing_ebaythree/relist', [ListingEbayThreeController::class, 'relistListing']);
    Route::post('/listing_ebaythree/import', [ListingEbayThreeController::class, 'import'])->name('listing_ebaythree.import');
    Route::get('/listing_ebaythree/export', [ListingEbayThreeController::class, 'export'])->name('listing_ebaythree.export');

    Route::get('ebayThreeAnalysis', action: [EbayThreeController::class, 'overallthreeEbay']);
    Route::get('/ebay3/view-data', [EbayThreeController::class, 'getViewEbay3Data']);
    Route::get('ebayThreePricingCVR', [EbayThreeController::class, 'ebayThreePricingCVR'])->name('ebayThree.pricing.cvr');
    Route::post('/update-all-ebay3-skus', [EbayThreeController::class, 'updateAllEbay3Skus']);
    Route::post('/ebay3/save-nr', [EbayThreeController::class, 'saveNrToDatabase']);
    Route::post('/ebay3/save-sprice', [EbayThreeController::class, 'saveSpriceToDatabase']);
    Route::post('/ebay3/update-listed-live', [EbayThreeController::class, 'updateListedLive']);
    Route::post('/ebay3-analytics/import', [EbayThreeController::class, 'importEbayThreeAnalytics'])->name('ebay3.analytics.import');
    Route::get('/ebay3-analytics/export', [EbayThreeController::class, 'exportEbayThreeAnalytics'])->name('ebay3.analytics.export');
    Route::get('/ebay3-analytics/sample', [EbayThreeController::class, 'downloadSample'])->name('ebay3.analytics.sample');

    // Ebay 3 Listing Variation Verify (Parent / Required / Parent Vs Listed SKU)
    Route::get('/ebay3-listing-variation-verify', [Ebay3ListingVariationVerifyController::class, 'index'])->name('ebay3.listing.variation.verify');
    Route::get('/ebay3-listing-variation-verify/data', [Ebay3ListingVariationVerifyController::class, 'data'])->name('ebay3.listing.variation.verify.data');
    Route::post('/ebay3-listing-variation-verify/pull-listings', [Ebay3ListingVariationVerifyController::class, 'pullListings'])->name('ebay3.listing.variation.verify.pull');

    // eBay3 Tabulator View Routes
    Route::get('/ebay3-tabulator-view', [EbayThreeController::class, 'ebay3TabulatorView'])->name('ebay3.tabulator.view');
    Route::post('/ebay3/save-links', [EbayThreeController::class, 'saveLinks'])->name('ebay3.save.links');
    Route::get('/ebay3-data-json', [EbayThreeController::class, 'ebay3DataJson'])->name('ebay3.data.json');
    Route::get('/ebay3-cvr-price-rule', [EbayThreeController::class, 'ebay3CvrPriceRuleGet'])->name('ebay3.cvr-price-rule');
    Route::post('/ebay3-cvr-price-rule', [EbayThreeController::class, 'ebay3CvrPriceRuleSave'])->name('ebay3.cvr-price-rule.save');
    Route::get('/ebay3-badge-chart-data', [EbayThreeController::class, 'getEbay3BadgeChartData'])->name('ebay3.badge.chart.data');
    Route::get('/ebay3-metrics-history', [EbayThreeController::class, 'getEbay3MetricsHistory'])->name('ebay3.metrics.history');
    Route::get('/ebay3-column-visibility', [ChannelTabulatorColumnController::class, 'showEbay3'])->name('ebay3.column.visibility.get');
    Route::post('/ebay3-column-visibility', [ChannelTabulatorColumnController::class, 'storeEbay3'])->name('ebay3.column.visibility.set');
    Route::get('/tabulator-column-visibility', [ChannelTabulatorColumnController::class, 'show'])->name('tabulator.column.visibility.get');
    Route::post('/tabulator-column-visibility', [ChannelTabulatorColumnController::class, 'store'])->name('tabulator.column.visibility.set');
    Route::get('/tabulator-column-visibility-user', [ChannelTabulatorColumnController::class, 'showUser'])->name('tabulator.column.visibility.user.get');
    Route::post('/tabulator-column-visibility-user', [ChannelTabulatorColumnController::class, 'storeUser'])->name('tabulator.column.visibility.user.set');
    Route::get('/tabulator-column-order', [ChannelTabulatorColumnController::class, 'showOrder'])->name('tabulator.column.order.get');
    Route::post('/tabulator-column-order', [ChannelTabulatorColumnController::class, 'storeOrder'])->name('tabulator.column.order.set');
    Route::post('/update-ebay3-sprice-status', [EbayThreeController::class, 'updateEbay3SpriceStatus'])->name('ebay3.update.sprice.status');
    Route::post('/clear-all-sprice-ebay3', [EbayThreeController::class, 'clearAllSprice'])->name('ebay3.clear.all.sprice');

    // walmart
    Route::get('/zero-walmart', [WalmartZeroController::class, 'walmartZeroview'])->name('zero.walmart');
    Route::get('/zero_walmart/view-data', [WalmartZeroController::class, 'getViewWalmartZeroData']);
    Route::post('/zero_walmart/reason-action/update-data', [WalmartZeroController::class, 'updateReasonAction']);
    Route::get('/listing-walmart', [ListingWalmartController::class, 'listingWalmart'])->name('listing.walmart');
    Route::get('/listing_walmart/view-data', [ListingWalmartController::class, 'getViewListingWalmartData']);
    Route::post('/listing_walmart/save-status', [ListingWalmartController::class, 'saveStatus']);
    Route::post('/listing_walmart/import', [ListingWalmartController::class, 'import'])->name('listing_walmart.import');
    Route::get('/listing_walmart/export', [ListingWalmartController::class, 'export'])->name('listing_walmart.export');
    Route::get('/listing_walmart/sample', [ListingWalmartController::class, 'downloadSample'])->name('listing_walmart.sample');

    Route::post('/update-walmart-price', [WalmartZeroController::class, 'updateWalmartPrice'])->name('update.walmart.price');

    Route::get('walmartAnalysis', action: [WalmartControllerMarket::class, 'overallWalmart']);
    Route::get('/walmart/view-data', [WalmartControllerMarket::class, 'getViewWalmartData']);
    Route::get('walmartPricingCVR', [WalmartControllerMarket::class, 'walmartPricingCVR']);
    Route::post('/update-all-walmart-skus', [WalmartControllerMarket::class, 'updateAllWalmartSkus']);
    Route::post('/walmart/save-nr', [WalmartControllerMarket::class, 'saveNrToDatabase']);
    Route::post('/walmart/save-nrl', [WalmartControllerMarket::class, 'saveNrlToDatabase']);
    Route::post('/walmart/save-nra', [WalmartControllerMarket::class, 'saveNraToDatabase']);
    Route::post('/walmart/update-listed-live', [WalmartControllerMarket::class, 'updateListedLive']);
    Route::post('/walmart-analytics/import', [WalmartControllerMarket::class, 'importWalmartAnalytics'])->name('walmart.analytics.import');
    Route::get('/walmart-analytics/export', [WalmartControllerMarket::class, 'exportWalmartAnalytics'])->name('walmart.analytics.export');
    Route::get('/walmart-analytics/sample', [WalmartControllerMarket::class, 'downloadSample'])->name('walmart.analytics.sample');

    // Walmart Tabulator View Routes
    Route::get('walmart-tabulator-view', [WalmartControllerMarket::class, 'walmartTabulatorView'])->name('walmart.tabulator.view');
    Route::get('/walmart-data-json', [WalmartControllerMarket::class, 'walmartDataJson']);
    Route::get('/walmart-column-visibility', [WalmartControllerMarket::class, 'getWalmartColumnVisibility']);
    Route::post('/walmart-column-visibility', [WalmartControllerMarket::class, 'setWalmartColumnVisibility']);
    Route::get('/walmart-export', [WalmartControllerMarket::class, 'exportWalmartTabulatorData'])->name('walmart.export');
    Route::post('/walmart-import', [WalmartControllerMarket::class, 'importWalmartAnalytics'])->name('walmart.import');
    Route::post('/save-walmart-sprice', [WalmartControllerMarket::class, 'saveSpriceToDatabase']);
    Route::post('/save-walmart-buybox-price', [WalmartControllerMarket::class, 'saveBuyboxPrice']);
    Route::post('/save-walmart-manual-data', [WalmartControllerMarket::class, 'saveManualData']);
    Route::get('/walmart-ratings-sample', [WalmartControllerMarket::class, 'downloadWalmartRatingsSample'])->name('walmart.ratings.sample');
    Route::post('/import-walmart-ratings', [WalmartControllerMarket::class, 'importWalmartRatings'])->name('walmart.ratings.import');
    Route::post('/update-walmart-rating', [WalmartControllerMarket::class, 'updateWalmartRating'])->name('walmart.rating.update');

    // Walmart Sheet Upload Routes (Separate Controller) - Like Temu with Truncate
    Route::get('/walmart-sheet-upload', [App\Http\Controllers\MarketPlace\WalmartSheetUploadController::class, 'index'])->name('walmart.sheet.upload');
    Route::post('/walmart-sheet-sync-listed-prices', [App\Http\Controllers\MarketPlace\WalmartSheetUploadController::class, 'syncListedPricesFromApi'])->name('walmart-sheet-sync-listed-prices');
    Route::post('/walmart-sheet-upload-listing-views', [App\Http\Controllers\MarketPlace\WalmartSheetUploadController::class, 'uploadListingViewsData'])->name('walmart-sheet-upload-listing-views');
    Route::post('/walmart-sheet-sync-orders', [App\Http\Controllers\MarketPlace\WalmartSheetUploadController::class, 'syncOrdersFromApi'])->name('walmart-sheet-sync-orders');
    Route::get('/walmart-sheet-upload-data-json', [App\Http\Controllers\MarketPlace\WalmartSheetUploadController::class, 'getCombinedDataJson'])->name('walmart-sheet-upload-data-json');
    Route::get('/walmart-sheet-upload-summary', [App\Http\Controllers\MarketPlace\WalmartSheetUploadController::class, 'getSummaryStats'])->name('walmart-sheet-upload-summary');
    Route::post('/walmart-sheet-save-amazon-prices', [App\Http\Controllers\MarketPlace\WalmartSheetUploadController::class, 'saveAmazonPriceUpdates'])->name('walmart-sheet-save-amazon-prices');
    Route::post('/walmart-sheet-update-cell', [App\Http\Controllers\MarketPlace\WalmartSheetUploadController::class, 'updateCellData'])->name('walmart-sheet-update-cell');
    Route::post('/walmart-sheet-save-links', [App\Http\Controllers\MarketPlace\WalmartSheetUploadController::class, 'saveLinks'])->name('walmart-sheet-save-links');
    Route::get('/walmart-metrics-history', [App\Http\Controllers\MarketPlace\WalmartSheetUploadController::class, 'getMetricsHistory'])->name('walmart-metrics-history');
    Route::get('/walmart-campaign-data-by-sku', [App\Http\Controllers\MarketPlace\WalmartSheetUploadController::class, 'getCampaignDataBySku'])->name('walmart.campaign.data.by.sku');

    // Listing Audit amazon
    Route::get('/listing-amazon', [ListingAmazonController::class, 'listingAmazon'])->name('listing.amazon');
    Route::get('/listing_amazon/view-data', [ListingAmazonController::class, 'getViewListingAmazonData']);
    Route::get('/listing_amazon/daily-metrics', [ListingAmazonController::class, 'getDailyMetrics'])->name('listing.amazon.daily.metrics');
    Route::post('/listing_amazon/save-status', [ListingAmazonController::class, 'saveStatus']);
    Route::post('/listing_amazon/fetch-links', [ListingAmazonController::class, 'fetchAndUpdateLinks'])->name('listing.amazon.fetch.links');
    Route::post('/listing_amazon/import', [ListingAmazonController::class, 'import'])->name('listing_amazon.import');
    Route::get('/listing_amazon/export', [ListingAmazonController::class, 'export'])->name('listing_amazon.export');

    // Listing Mirror Routes - Multi-channel listing sync
    Route::get('/listing-mirror', [\App\Http\Controllers\ListingMirrorController::class, 'index'])->name('listing-mirror.index');
    Route::post('/listing-mirror/sync-inventory', [\App\Http\Controllers\ListingMirrorController::class, 'syncInventory'])->name('listing-mirror.sync-inventory');
    Route::post('/listing-mirror/sync-price', [\App\Http\Controllers\ListingMirrorController::class, 'syncPrice'])->name('listing-mirror.sync-price');
    Route::post('/listing-mirror/bulk-sync', [\App\Http\Controllers\ListingMirrorController::class, 'bulkSync'])->name('listing-mirror.bulk-sync');
    Route::get('/listing-mirror/sync-history', [\App\Http\Controllers\ListingMirrorController::class, 'getSyncHistory'])->name('listing-mirror.sync-history');
    Route::get('/listing-ebay', [ListingEbayController::class, 'listingEbay'])->name('listing.ebay');
    Route::post('/listing_ebay/import', [ListingEbayController::class, 'import'])->name('listing_ebay.import');
    Route::get('/listing_ebay/export', [ListingEbayController::class, 'export'])->name('listing_ebay.export');

    Route::get('/overall-amazon-fba', action: [OverallAmazonFbaController::class, 'overallAmazonFBA'])->name('overall.amazon.fba');
    Route::get('/overall-amazon-fbainv', action: [AmazonFbaInvController::class, 'amazonFbaInv'])->name('overall.amazon.fbainv');

    // Listing Audit ebay
    Route::get('/ebay', [EbayController::class, 'ebayView'])->name('ebay');
    Route::get('/ebay-tabulator-view', [EbayController::class, 'ebayTabulatorView'])->name('ebay.tabulator.view');
    Route::get('/volume-pricing', [\App\Http\Controllers\VolumePricingController::class, 'index'])->name('volume.pricing');
    Route::get('/volume-pricing/data', [\App\Http\Controllers\VolumePricingController::class, 'data'])->name('volume.pricing.data');
    Route::get('/volume-pricing/rules', [\App\Http\Controllers\VolumePricingController::class, 'rules'])->name('volume.pricing.rules');
    Route::post('/volume-pricing/rules', [\App\Http\Controllers\VolumePricingController::class, 'saveRule'])->name('volume.pricing.rules.save');
    Route::post('/volume-pricing/rules/{id}/toggle', [\App\Http\Controllers\VolumePricingController::class, 'toggleRule'])->whereNumber('id')->name('volume.pricing.rules.toggle');
    Route::delete('/volume-pricing/rules/{id}', [\App\Http\Controllers\VolumePricingController::class, 'deleteRule'])->whereNumber('id')->name('volume.pricing.rules.delete');
    Route::get('/ebay-volume-pricing', [EbayVolumePricingController::class, 'index'])->name('ebay.volume-pricing');
    Route::get('/ebay-volume-pricing/ship-slabs', [EbayVolumePricingController::class, 'shipSlabs'])->name('ebay.volume-pricing.ship-slabs');
    Route::get('/ebay-volume-pricing/rules', [EbayVolumePricingController::class, 'rules'])->name('ebay.volume-pricing.rules');
    Route::post('/ebay-volume-pricing/rules', [EbayVolumePricingController::class, 'saveRules'])->name('ebay.volume-pricing.rules.save');
    Route::post('/ebay-volume-pricing/push', [EbayVolumePricingController::class, 'push'])->name('ebay.volume-pricing.push');
    Route::get('/ebay-bundle-discount', [\App\Http\Controllers\MarketPlace\EbayBundleDiscountController::class, 'index'])->name('ebay.bundle-discount');
    Route::get('/ebay-bundle-discount/rule', [\App\Http\Controllers\MarketPlace\EbayBundleDiscountController::class, 'rule'])->name('ebay.bundle-discount.rule');
    Route::post('/ebay-bundle-discount/rule', [\App\Http\Controllers\MarketPlace\EbayBundleDiscountController::class, 'save'])->name('ebay.bundle-discount.rule.save');
    Route::get('/ebay-zero-sold-coupon/running', [EbayController::class, 'ebayZeroSoldRunning'])->name('ebay.zero-sold-coupon.running');
    // Coupon Automation switch per account (default OFF): strict 0-sold coupon run by the server, independent of Push on Reload
    Route::get('/ebay-coupon-automation', [EbayController::class, 'ebayCouponAutomationSetting'])->name('ebay.coupon-automation.show');
    Route::post('/ebay-coupon-automation', [EbayController::class, 'saveEbayCouponAutomation'])->name('ebay.coupon-automation.save');
    Route::get('/ebay2-coupon-automation', [EbayController::class, 'ebayCouponAutomationSetting'])->defaults('channel', 'ebay2')->name('ebay2.coupon-automation.show');
    Route::post('/ebay2-coupon-automation', [EbayController::class, 'saveEbayCouponAutomation'])->defaults('channel', 'ebay2')->name('ebay2.coupon-automation.save');
    Route::get('/ebay3-coupon-automation', [EbayController::class, 'ebayCouponAutomationSetting'])->defaults('channel', 'ebay3')->name('ebay3.coupon-automation.show');
    Route::post('/ebay3-coupon-automation', [EbayController::class, 'saveEbayCouponAutomation'])->defaults('channel', 'ebay3')->name('ebay3.coupon-automation.save');
    Route::get('/ebay-zero-sold-coupon', [EbayController::class, 'ebayZeroSoldCouponSetting'])->name('ebay.zero-sold-coupon.show');
    Route::post('/ebay-zero-sold-coupon', [EbayController::class, 'saveEbayZeroSoldCoupon'])->name('ebay.zero-sold-coupon.save');
    Route::get('/ebay2-zero-sold-coupon', [EbayController::class, 'ebayZeroSoldCouponSetting'])->defaults('channel', 'ebay2')->name('ebay2.zero-sold-coupon.show');
    Route::post('/ebay2-zero-sold-coupon', [EbayController::class, 'saveEbayZeroSoldCoupon'])->defaults('channel', 'ebay2')->name('ebay2.zero-sold-coupon.save');
    Route::get('/ebay3-zero-sold-coupon', [EbayController::class, 'ebayZeroSoldCouponSetting'])->defaults('channel', 'ebay3')->name('ebay3.zero-sold-coupon.show');
    Route::post('/ebay3-zero-sold-coupon', [EbayController::class, 'saveEbayZeroSoldCoupon'])->defaults('channel', 'ebay3')->name('ebay3.zero-sold-coupon.save');
    // EL30 Dil % Coupons: daily SKU count per slab (history dot next to each SKUs count)
    Route::get('/ebay-el30-cpn-history', [EbayController::class, 'el30CpnHistory'])->name('ebay.el30-cpn-history.show');
    Route::post('/ebay-el30-cpn-history', [EbayController::class, 'saveEl30CpnHistory'])->name('ebay.el30-cpn-history.save');
    Route::get('/ebay2-el30-cpn-history', [EbayController::class, 'el30CpnHistory'])->defaults('channel', 'ebay2')->name('ebay2.el30-cpn-history.show');
    Route::post('/ebay2-el30-cpn-history', [EbayController::class, 'saveEl30CpnHistory'])->defaults('channel', 'ebay2')->name('ebay2.el30-cpn-history.save');
    Route::get('/ebay3-el30-cpn-history', [EbayController::class, 'el30CpnHistory'])->defaults('channel', 'ebay3')->name('ebay3.el30-cpn-history.show');
    Route::post('/ebay3-el30-cpn-history', [EbayController::class, 'saveEl30CpnHistory'])->defaults('channel', 'ebay3')->name('ebay3.el30-cpn-history.save');

    // Ebay Listing Variation Verify (Parent / Required / Parent Vs Listed SKU)
    Route::get('/ebay-listing-variation-verify', [EbayListingVariationVerifyController::class, 'index'])->name('ebay.listing.variation.verify');
    Route::get('/ebay-listing-variation-verify/data', [EbayListingVariationVerifyController::class, 'data'])->name('ebay.listing.variation.verify.data');
    Route::post('/ebay-listing-variation-verify/pull-listings', [EbayListingVariationVerifyController::class, 'pullListings'])->name('ebay.listing.variation.verify.pull');

    Route::get('/ebay-pricing-data', [EbayController::class, 'ebayViewData'])->name('ebay.pricing.data');
    Route::get('/ebay-data-json', [EbayController::class, 'ebayDataJson'])->name('ebay.data.json');
    Route::get('/ebay-cvr-price-rule', [EbayController::class, 'ebayCvrPriceRuleGet'])->name('ebay.cvr-price-rule');
    Route::post('/ebay-cvr-price-rule', [EbayController::class, 'ebayCvrPriceRuleSave'])->name('ebay.cvr-price-rule.save');
    Route::get('/ebay-campaign-data-by-sku', [EbayController::class, 'getCampaignDataBySku'])->name('ebay.campaign.data.by.sku');
    Route::get('/ebay2-campaign-data-by-sku', [EbayTwoController::class, 'getCampaignDataBySku'])->name('ebay2.campaign.data.by.sku');
    Route::get('/ebay3-campaign-data-by-sku', [EbayThreeController::class, 'getCampaignDataBySku'])->name('ebay3.campaign.data.by.sku');
    Route::get('/ebay-metrics-history', [EbayController::class, 'getMetricsHistory'])->name('ebay.metrics.history');
    Route::get('/ebay-badge-chart-data', [EbayController::class, 'getEbayBadgeChartData'])->name('ebay.badge.chart.data');
    Route::get('/ebay-badge-prev-day', [EbayController::class, 'getEbayBadgePrevDay'])->name('ebay.badge.prev.day');
    Route::post('/ebay-badge-client-metrics', [EbayController::class, 'storeEbayBadgeClientMetrics'])->name('ebay.badge.client.metrics');
    Route::get('/ebay-ads-spend', [EbayController::class, 'getEbayAdsSpend'])->name('ebay.ads.spend');
    Route::get('/ebay-kw-pmt-spend-totals', [EbayController::class, 'getKwPmtSpendTotals'])->name('ebay.kw.pmt.spend.totals');
    Route::post('/update-ebay-rating', [EbayController::class, 'updateEbayRating']);
    Route::get('/ebay-ratings-sample', [EbayController::class, 'downloadEbayRatingsSample'])->name('ebay.ratings.sample');
    Route::post('/import-ebay-ratings', [EbayController::class, 'importEbayRatings']);
    Route::get('/ebay-column-visibility', [EbayController::class, 'getEbayColumnVisibility'])->name('ebay.column.visibility.get');
    Route::post('/ebay-column-visibility', [EbayController::class, 'setEbayColumnVisibility'])->name('ebay.column.visibility.set');
    Route::get('/ebay-export', [EbayController::class, 'exportEbayPricingData'])->name('ebay.export');
    Route::post('/ebay/saveLowProfit', [EbayController::class, 'saveLowProfit']);
    Route::post('/ebay-analytics/import', [EbayController::class, 'importEbayAnalytics'])->name('ebay.analytics.import');
    Route::get('/ebay-analytics/export', [EbayController::class, 'exportEbayAnalytics'])->name('ebay.analytics.export');
    Route::get('/ebay-analytics/sample', [EbayController::class, 'downloadSample'])->name('ebay.analytics.sample');

    // Route::post('/update-amazon-pricing', [OverallAmazonController::class, 'updatePrice'])->name('amazon.priceUpdate');
    Route::get('/check-amazon-auth', [OverallAmazonController::class, 'checkAmazonAuth']);

    Route::post('/update-fba-status-ebay', [EbayController::class, 'updateFbaStatusEbay'])
        ->name('update.fba.status-ebay');
    Route::get('/ebay-pricing-cvr', [EbayController::class, 'ebayPricingCVR'])->name('ebay.pricing.cvr');

    Route::get('/ebay-pricing-decrease', [EbayController::class, 'ebayPricingIncreaseDecrease'])->name('ebay.pricing.decrease');
    Route::get('/ebay-pricing-increase', action: [EbayController::class, 'ebayPricingIncrease'])->name('ebay.pricing.inc');
    Route::post('/save-nr-ebay', [EbayController::class, 'saveNrToDatabase'])->name('ebay.save.nr');
    Route::post('/save-sprice-ebay', [EbayTwoController::class, 'saveSpriceToDatabase'])->name('ebay.save.sprice');
    Route::post('/update-ebay-sprice-status', [EbayController::class, 'updateEbaySpriceStatus'])->name('ebay.update.sprice.status');
    Route::post('/update-listed-live-ebay', [EbayController::class, 'updateListedLive'])->name('ebay.update.listed.live');

    // eBay LMP (Lowest Marketplace Price) routes
    Route::get('/ebay-lmp-data', [EbayController::class, 'getEbayLmpData'])->name('ebay.lmp.data');
    Route::post('/ebay-lmp-add', [EbayController::class, 'addEbayLmp'])->name('ebay.lmp.add');
    Route::post('/ebay-lmp-update', [EbayController::class, 'updateEbayLmp'])->name('ebay.lmp.update');
    Route::post('/ebay-lmp-delete', [EbayController::class, 'deleteEbayLmp'])->name('ebay.lmp.delete');

    // Google LMP (Lowest Marketplace Price) routes
    Route::get('/google-lmp-data', [\App\Http\Controllers\MarketPlace\GoogleLmpController::class, 'getGoogleLmpData'])->name('google.lmp.data');
    Route::post('/google-lmp-add', [\App\Http\Controllers\MarketPlace\GoogleLmpController::class, 'addGoogleLmp'])->name('google.lmp.add');
    Route::post('/google-lmp-update', [\App\Http\Controllers\MarketPlace\GoogleLmpController::class, 'updateGoogleLmp'])->name('google.lmp.update');
    Route::post('/google-lmp-delete', [\App\Http\Controllers\MarketPlace\GoogleLmpController::class, 'deleteGoogleLmp'])->name('google.lmp.delete');
    Route::post('/google-lmp-import-search', [\App\Http\Controllers\MarketPlace\GoogleLmpController::class, 'importGoogleSearch'])->name('google.lmp.import');

    Route::get('/ebay-zero-view', action: [EbayZeroController::class, 'ebayZero'])->name('ebay.zero.view');
    Route::get('/ebay-low-visibility-view', action: [EbayLowVisibilityController::class, 'ebayLowVisibility'])->name('ebay.low.visibility.view');
    // Ebay 2 Listing Variation Verify (Parent / Required / Parent Vs Listed SKU)
    Route::get('/ebay2-listing-variation-verify', [Ebay2ListingVariationVerifyController::class, 'index'])->name('ebay2.listing.variation.verify');
    Route::get('/ebay2-listing-variation-verify/data', [Ebay2ListingVariationVerifyController::class, 'data'])->name('ebay2.listing.variation.verify.data');
    Route::post('/ebay2-listing-variation-verify/pull-listings', [Ebay2ListingVariationVerifyController::class, 'pullListings'])->name('ebay2.listing.variation.verify.pull');

    // Ebay 2 Variation Type: import current types (Trading API GetItem), edit, push (ReviseFixedPriceItem)
    Route::get('/ebay2-variation-type', [\App\Http\Controllers\MarketPlace\Ebay2VariationTypeController::class, 'index'])->name('ebay2.variation.type');
    Route::get('/ebay2-variation-type/data', [\App\Http\Controllers\MarketPlace\Ebay2VariationTypeController::class, 'data'])->name('ebay2.variation.type.data');
    Route::post('/ebay2-variation-type/import', [\App\Http\Controllers\MarketPlace\Ebay2VariationTypeController::class, 'import'])->name('ebay2.variation.type.import');
    Route::post('/ebay2-variation-type/save', [\App\Http\Controllers\MarketPlace\Ebay2VariationTypeController::class, 'save'])->name('ebay2.variation.type.save');
    Route::post('/ebay2-variation-type/push', [\App\Http\Controllers\MarketPlace\Ebay2VariationTypeController::class, 'push'])->name('ebay2.variation.type.push');
    Route::post('/ebay2-variation-type/save-values', [\App\Http\Controllers\MarketPlace\Ebay2VariationTypeController::class, 'saveValues'])->name('ebay2.variation.type.save.values');
    Route::post('/ebay2-variation-type/push-values', [\App\Http\Controllers\MarketPlace\Ebay2VariationTypeController::class, 'pushValues'])->name('ebay2.variation.type.push.values');

    // Ebay 3 Variation Type: same page and actions as Ebay 2, on the eBay 3 account
    Route::get('/ebay3-variation-type', [\App\Http\Controllers\MarketPlace\Ebay3VariationTypeController::class, 'index'])->name('ebay3.variation.type');
    Route::get('/ebay3-variation-type/data', [\App\Http\Controllers\MarketPlace\Ebay3VariationTypeController::class, 'data'])->name('ebay3.variation.type.data');
    Route::post('/ebay3-variation-type/import', [\App\Http\Controllers\MarketPlace\Ebay3VariationTypeController::class, 'import'])->name('ebay3.variation.type.import');
    Route::post('/ebay3-variation-type/save', [\App\Http\Controllers\MarketPlace\Ebay3VariationTypeController::class, 'save'])->name('ebay3.variation.type.save');
    Route::post('/ebay3-variation-type/push', [\App\Http\Controllers\MarketPlace\Ebay3VariationTypeController::class, 'push'])->name('ebay3.variation.type.push');
    Route::post('/ebay3-variation-type/save-values', [\App\Http\Controllers\MarketPlace\Ebay3VariationTypeController::class, 'saveValues'])->name('ebay3.variation.type.save.values');
    Route::post('/ebay3-variation-type/push-values', [\App\Http\Controllers\MarketPlace\Ebay3VariationTypeController::class, 'pushValues'])->name('ebay3.variation.type.push.values');

    // Listing Audit ebay2
    Route::get('/analytics/dil-badge-chart-data', [\App\Http\Controllers\MarketPlace\AnalyticsDilBadgeController::class, 'chart'])->name('analytics.dil.badge.chart');
    Route::get('/analytics/dil-badge-prev-day', [\App\Http\Controllers\MarketPlace\AnalyticsDilBadgeController::class, 'prevDay'])->name('analytics.dil.badge.prev');
    Route::post('/analytics/dil-badge-snapshot', [\App\Http\Controllers\MarketPlace\AnalyticsDilBadgeController::class, 'snapshot'])->name('analytics.dil.badge.snapshot');

    Route::get('/ebay2-tabulator-view', [EbayTwoController::class, 'ebay2TabulatorView'])->name('ebay2.tabulator.view');
    Route::post('/ebay2-pull-ended-listings', [EbayTwoController::class, 'pullEndedListings'])->name('ebay2.pull.ended');
    // eBay 1 / 2 / 3 tabulator views: after S PRC pushes, truncate the channel's metrics table and re-pull new prices.
    Route::post('/ebay-refresh-metrics/{channel}', [\App\Http\Controllers\MarketPlace\EbayMetricsRefreshController::class, 'start'])
        ->whereIn('channel', ['ebay1', 'ebay2', 'ebay3'])->name('ebay.refresh.metrics');
    Route::get('/ebay-refresh-metrics/{channel}/status', [\App\Http\Controllers\MarketPlace\EbayMetricsRefreshController::class, 'status'])
        ->whereIn('channel', ['ebay1', 'ebay2', 'ebay3'])->name('ebay.refresh.metrics.status');
    Route::post('/ebay2/save-links', [EbayTwoController::class, 'saveLinks'])->name('ebay2.save.links');
    Route::get('/ebay2op-tabulator-view', [EbayTwoController::class, 'ebay2opTabulatorView'])->name('ebay2op.tabulator.view');
    Route::get('/ebay2-data', [EbayTwoController::class, 'getViewEbayData'])->name('ebay2.data');
    Route::get('/ebay2-data-json', [EbayTwoController::class, 'ebay2DataJson'])->name('ebay2.data.json');
    Route::get('/ebay2-cvr-price-rule', [EbayTwoController::class, 'ebay2CvrPriceRuleGet'])->name('ebay2.cvr-price-rule');
    Route::post('/ebay2-cvr-price-rule', [EbayTwoController::class, 'ebay2CvrPriceRuleSave'])->name('ebay2.cvr-price-rule.save');
    Route::get('/ebay2op-data', [EbayTwoController::class, 'getViewEbayData'])->name('ebay2op.data');
    Route::get('/get-ebay2op-column-visibility', [EbayTwoController::class, 'getEbay2opColumnVisibility'])->name('ebay2op.column.visibility.get');
    Route::post('/set-ebay2op-column-visibility', [EbayTwoController::class, 'setEbay2opColumnVisibility'])->name('ebay2op.column.visibility.set');
    Route::get('/ebay2-metrics-history', [EbayTwoController::class, 'getMetricsHistory'])->name('ebay2.metrics.history');
    Route::get('/ebay2-ads-spend', [EbayTwoController::class, 'getEbay2AdsSpend'])->name('ebay2.ads.spend');
    Route::get('/get-ebay2-column-visibility', [EbayTwoController::class, 'getEbay2ColumnVisibility'])->name('ebay2.column.visibility.get');
    Route::post('/set-ebay2-column-visibility', [EbayTwoController::class, 'setEbay2ColumnVisibility'])->name('ebay2.column.visibility.set');
    Route::get('/export-ebay2-pricing-data', [EbayTwoController::class, 'exportEbay2PricingData'])->name('ebay2.export');
    Route::post('/save-ebay2-nr', [EbayTwoController::class, 'saveNrToDatabase'])->name('ebay2.save.nr');
    Route::post('/save-ebay2-sprice', [EbayTwoController::class, 'saveSpriceToDatabase'])->name('ebay2.save.sprice');
    Route::post('/update-ebay2-sprice-status', [EbayTwoController::class, 'updateEbay2SpriceStatus'])->name('ebay2.update.sprice.status');
    Route::post('/update-listed-live-ebay2', [EbayTwoController::class, 'updateListedLive'])->name('ebay2.update.listed.live');
    Route::post('/ebay2-analytics/import', [EbayTwoController::class, 'importEbayTwoAnalytics'])->name('ebay2.analytics.import');
    Route::get('/ebay2-analytics/export', [EbayTwoController::class, 'exportEbayTwoAnalytics'])->name('ebay2.analytics.export');
    Route::get('/ebay2-analytics/sample', [EbayTwoController::class, 'downloadSample'])->name('ebay2.analytics.sample');
    Route::get('/ebay2-pricing-cvr', [EbayTwoController::class, 'EbayTwoPricingCVR'])->name('ebay2.pricing.cvr');
    Route::get('/ebay2', [EbayTwoController::class, 'overallEbay'])->name('ebay2');

    // Listing Audit Macy
    Route::get('/listing-macys', [ListingMacysController::class, 'listingMacys'])->name('listing.macys');
    Route::get('/listing_macys/view-data', [ListingMacysController::class, 'getViewListingMacysData']);
    Route::post('/listing_macys/save-status', [ListingMacysController::class, 'saveStatus']);
    Route::post('/listing_macys/import', [ListingMacysController::class, 'import'])->name('listing_macys.import');
    Route::get('/listing_macys/export', [ListingMacysController::class, 'export'])->name('listing_macys.export');
    Route::get('/listing_macys/sample', [ListingMacysController::class, 'downloadSample'])->name('listing_macys.sample');
    Route::get('/macys', [MacyController::class, 'macyView'])->name('macys');
    Route::post('/macys/saveLowProfit', [MacyController::class, 'saveLowProfit']);
    Route::get('/macys-zero-view', action: [MacyZeroController::class, 'macyZeroView'])->name('macy.zero.view');
    Route::post('/macys-analytics/import', [MacyController::class, 'importMacysAnalytics'])->name('macys.analytics.import');
    Route::get('/macys-analytics/export', [MacyController::class, 'exportMacysAnalytics'])->name('macys.analytics.export');
    Route::get('/macys-analytics/sample', [MacyController::class, 'downloadSample'])->name('macys.analytics.sample');

    // Listing Audit shopifyB2C
    Route::get('/listing-shopifyb2c', [ListingShopifyB2CController::class, 'listingShopifyB2C'])->name('listing.shopifyb2c');
    Route::get('/listing_shopifyb2c/view-data', [ListingShopifyB2CController::class, 'getViewListingShopifyB2CData']);
    Route::post('/listing_shopifyb2c/save-status', [ListingShopifyB2CController::class, 'saveStatus']);
    Route::post('/listing_shopifyb2c/import', [ListingShopifyB2CController::class, 'import'])->name('listing_shopifyb2c.import');
    Route::get('/listing_shopifyb2c/export', [ListingShopifyB2CController::class, 'export'])->name('listing_shopifyb2c.export');
    Route::get('/listing_shopifyb2c/sample', [ListingShopifyB2CController::class, 'downloadSample'])->name('listing_shopifyb2c.sample');
    Route::get('/shopifyB2C-zero-view', action: [Shopifyb2cZeroController::class, 'shopifyb2cZeroView'])->name('shopifyB2C.zero.view');
    Route::get('/shopifyB2C-low-visibility-view', action: [Shopifyb2cLowVisibilityController::class, 'shopifyb2cLowVisibilityView'])->name('shopifyB2C.low.visibility.view');
    Route::get('/shopifyB2C', [Shopifyb2cController::class, 'shopifyb2cView'])->name('shopifyB2C');
    // old address still works: send bookmarks / old links to the new URL
    Route::redirect('/shopify-ads-master', '/shopify-ads-dashboard', 301);
    Route::redirect('/social-media-dashboard', '/shopify-ads-dashboard', 301);
    Route::get('/shopify-ads-dashboard', [ShopifyAdsMasterController::class, 'index'])->name('shopify.ads.master');
    Route::get('/shopify-ads-dashboard/data', [ShopifyAdsMasterController::class, 'data'])->name('shopify.ads.master.data');
    Route::get('/shopify-ads-dashboard/history', [ShopifyAdsMasterController::class, 'history'])->name('shopify.ads.master.history');
    Route::get('/shopify-ads-dashboard/channel-summary', [ShopifyAdsMasterController::class, 'channelSummary'])->name('shopify.ads.master.channel.summary');
    Route::get('/shopify-ads-master-duplicate', [\App\Http\Controllers\MarketPlace\ShopifyAdsMasterDuplicateController::class, 'index'])->name('shopify.ads.master.duplicate');
    Route::get('/shopify-ads-master-duplicate/data', [\App\Http\Controllers\MarketPlace\ShopifyAdsMasterDuplicateController::class, 'data'])->name('shopify.ads.master.duplicate.data');
    Route::get('/shopify-ads-master-duplicate/history', [\App\Http\Controllers\MarketPlace\ShopifyAdsMasterDuplicateController::class, 'history'])->name('shopify.ads.master.duplicate.history');
    Route::get('/shopify-ads-master-duplicate/channel-summary', [\App\Http\Controllers\MarketPlace\ShopifyAdsMasterDuplicateController::class, 'channelSummary'])->name('shopify.ads.master.duplicate.channel.summary');
    Route::post('/shopifyb2c/saveLowProfit', [Shopifyb2cController::class, 'saveLowProfit']);
    Route::post('/shopifyb2c-analytics/import', [Shopifyb2cController::class, 'importShopifyB2CAnalytics'])->name('shopifyb2c.analytics.import');
    Route::get('/shopifyb2c-analytics/export', [Shopifyb2cController::class, 'exportShopifyB2CAnalytics'])->name('shopifyb2c.analytics.export');
    Route::get('/shopifyb2c-analytics/sample', [Shopifyb2cController::class, 'downloadSample'])->name('shopifyb2c.analytics.sample');

    // listing Audit Wayfair
    Route::any('/update-wayfair-sku-pricing', [ListingWayfairController::class, 'updatePricing'])->name('wayfair.priceUpdate');
    Route::get('/listing-wayfair', [ListingWayfairController::class, 'listingWayfair'])->name('listing.wayfair');
    Route::get('/listing_wayfair/view-data', [ListingWayfairController::class, 'getViewListingWayfairData']);
    Route::post('/listing_wayfair/save-status', [ListingWayfairController::class, 'saveStatus']);
    Route::post('/listing_wayfair/verify-listings', [ListingWayfairController::class, 'verifyListings'])->name('listing_wayfair.verify');
    Route::post('/listing_wayfair/import', [ListingWayfairController::class, 'import'])->name('listing_wayfair.import');
    Route::get('/listing_wayfair/export', [ListingWayfairController::class, 'export'])->name('listing_wayfair.export');
    Route::get('/listing_wayfair/sample', [ListingWayfairController::class, 'downloadSample'])->name('listing_wayfair.sample');
    Route::get('/Wayfair', [WayfairController::class, 'wayfairView'])->name('Wayfair');
    Route::post('/wayfair/saveLowProfit', [WayfairController::class, 'saveLowProfit']);
    Route::post('/wayfair-analytics/import', [WayfairController::class, 'importWayfairAnalytics'])->name('wayfair.analytics.import');
    Route::get('/wayfair-analytics/export', [WayfairController::class, 'exportWayfairAnalytics'])->name('wayfair.analytics.export');
    Route::get('/wayfair-analytics/sample', [WayfairController::class, 'downloadSample'])->name('wayfair.analytics.sample');

    // listing Audit Neweggb2c
    Route::get('/neweggB2C', [Neweggb2cController::class, 'neweggB2CView'])->name('neweggB2C');
    Route::post('/neweggB2C/saveLowProfit', [Neweggb2cController::class, 'saveLowProfit']);
    Route::get('/Neweggb2c-zero-view', action: [Neweggb2cZeroController::class, 'neweggB2CZeroView'])->name('neweggb2c.zero.view');
    Route::get('/Neweggb2c-low-visibility-view', action: [Neweggb2cLowVisibilityController::class, 'neweggB2CLowVisibilityView'])->name('neweggb2c.low.visibility.view');
    Route::get('/zero-neweggb2b', [NeweggB2BZeroController::class, 'neweggB2BZeroview'])->name('zero.neweggb2b');
    Route::get('/zero_neweggb2b/view-data', [NeweggB2BZeroController::class, 'getViewNeweggB2BZeroData']);
    Route::post('/zero_neweggb2b/reason-action/update-data', [NeweggB2BZeroController::class, 'updateReasonAction']);
    Route::get('/listing-neweggb2c', [ListingNeweggB2CController::class, 'listingNeweggB2C'])->name('listing.neweggb2c');
    Route::get('/listing_neweggb2c/view-data', [ListingNeweggB2CController::class, 'getViewListingNeweggB2CData']);
    Route::post('/listing_neweggb2c/save-status', [ListingNeweggB2CController::class, 'saveStatus']);
    Route::post('/listing_neweggb2c/import', [ListingNeweggB2CController::class, 'import'])->name('listing_neweggb2c.import');
    Route::get('/listing_neweggb2c/export', [ListingNeweggB2CController::class, 'export'])->name('listing_neweggb2c.export');

    // listing audit reverb
    Route::get('/listing-reverb', [ListingReverbController::class, 'listingReverb'])->name('listing.reverb');
    Route::get('/listing_reverb/view-data', [ListingReverbController::class, 'getViewListingReverbData']);
    Route::post('/listing_reverb/save-status', [ListingReverbController::class, 'saveStatus']);
    Route::match(['get', 'post'], '/listing_reverb/categories', [ListingReverbController::class, 'searchCategories']);
    Route::get('/reverb', [ReverbController::class, 'reverbView'])->name('reverb');
    Route::post('/listing_reverb/import', [ListingReverbController::class, 'import'])->name('listing_reverb.import');
    Route::get('/listing_reverb/export', [ListingReverbController::class, 'export'])->name('listing_reverb.export');
    Route::get('/listing_reverb/sample', [ListingReverbController::class, 'downloadSample'])->name('listing_reverb.sample');
    Route::post('/reverb/saveLowProfit', [ReverbController::class, 'saveLowProfit']);

    // listing temu
    Route::get('/listing-temu', [ListingTemuController::class, 'listingTemu'])->name('listing.temu');
    Route::get('/listing_temu/view-data', [ListingTemuController::class, 'getViewListingTemuData']);
    Route::post('/listing_temu/save-status', [ListingTemuController::class, 'saveStatus']);
    Route::post('/listing_temu/import', [ListingTemuController::class, 'import'])->name('listing_temu.import');
    Route::post('/listing_temu/publish', [ListingTemuController::class, 'publish'])->name('listing_temu.publish');
    Route::post('/listing_temu/publish-preview', [ListingTemuController::class, 'publishPreview'])->name('listing_temu.publish.preview');
    Route::get('/listing_temu/incomplete-details', [ListingTemuController::class, 'incompleteDetails'])->name('listing_temu.incomplete.details');
    Route::post('/listing_temu/complete-incomplete', [ListingTemuController::class, 'completeIncomplete'])->name('listing_temu.incomplete.complete');
    Route::get('/listing_temu/export', [ListingTemuController::class, 'export'])->name('listing_temu.export');

    // listing temu 2
    Route::get('/listing-temu2', [ListingTemu2Controller::class, 'listingTemu2'])->name('listing.temu2');
    Route::get('/listing_temu2/view-data', [ListingTemu2Controller::class, 'getViewListingTemu2Data']);
    Route::post('/listing_temu2/save-status', [ListingTemu2Controller::class, 'saveStatus']);
    Route::post('/listing_temu2/auto-push-low-nroi', [ListingTemu2Controller::class, 'autoPushLowNroi'])->name('listing_temu2.auto_push_low_nroi');
    Route::post('/listing_temu2/import', [ListingTemu2Controller::class, 'import'])->name('listing_temu2.import');
    Route::post('/listing_temu2/publish', [ListingTemu2Controller::class, 'publish'])->name('listing_temu2.publish');
    // Temu 1 / 2 / 3: attribute values picked in the "missing attributes" window before publishing again.
    Route::post('/listing-temu-attributes/save', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingPublishCommonController::class, 'saveTemuAttributes'])->name('listing.temu.attributes.save');
    // Shein: same window for category attributes the SKU has no data for.
    Route::post('/listing-shein-attributes/save', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingPublishCommonController::class, 'saveSheinAttributes'])->name('listing.shein.attributes.save');
    // Amazon: fields Amazon said are missing, filled in the same window (kept on the Amz Data page).
    Route::post('/listing-amazon-attributes/save', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingPublishCommonController::class, 'saveAmazonAttributes'])->name('listing.amazon.attributes.save');
    // Alibaba: the live product to copy when Alibaba will not give a category's empty form.
    Route::post('/listing-alibaba-attributes/save', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingPublishCommonController::class, 'saveAlibabaAttributes'])->name('listing.alibaba.attributes.save');
    Route::post('/listing_temu2/publish-preview', [ListingTemu2Controller::class, 'publishPreview'])->name('listing_temu2.publish.preview');
    Route::get('/listing_temu2/export', [ListingTemu2Controller::class, 'export'])->name('listing_temu2.export');

    // listing temu 3
    Route::get('/listing-temu3', [ListingTemu3Controller::class, 'listingTemu3'])->name('listing.temu3');
    Route::get('/listing_temu3/view-data', [ListingTemu3Controller::class, 'getViewListingTemu3Data']);
    Route::post('/listing_temu3/save-status', [ListingTemu3Controller::class, 'saveStatus']);
    Route::post('/listing_temu3/import', [ListingTemu3Controller::class, 'import'])->name('listing_temu3.import');
    Route::post('/listing_temu3/publish', [ListingTemu3Controller::class, 'publish'])->name('listing_temu3.publish');
    Route::post('/listing_temu3/publish-preview', [ListingTemu3Controller::class, 'publishPreview'])->name('listing_temu3.publish.preview');
    Route::get('/listing_temu3/export', [ListingTemu3Controller::class, 'export'])->name('listing_temu3.export');

    Route::get('/listing-faire', [ListingFaireController::class, 'listingFaire'])->name('listing.faire');
    Route::get('/listing_faire/view-data', [ListingFaireController::class, 'getViewListingFaireData']);
    Route::post('/listing_faire/save-status', [ListingFaireController::class, 'saveStatus']);
    Route::post('/listing_faire/import', [ListingFaireController::class, 'import'])->name('listing_faire.import');
    Route::get('/listing_faire/export', [ListingFaireController::class, 'export'])->name('listing_faire.export');

    Route::post('/listing-common/publish-preview', [ListingPublishCommonController::class, 'preview'])->name('listing.common.publish.preview');
    Route::post('/listing-common/publish', [ListingPublishCommonController::class, 'publish'])->name('listing.common.publish');
    Route::get('/listing-common/publish-status', [ListingPublishCommonController::class, 'publishStatus'])->name('listing.common.publish.status');
    Route::get('/listing-common/existing-parents', [ListingPublishCommonController::class, 'existingParents'])->name('listing.common.existing-parents');
    Route::post('/listing-publish-preview', [ListingPublishCommonController::class, 'preview']);
    Route::post('/listing-publish', [ListingPublishCommonController::class, 'publish']);

    Route::get('/temu', [TemuController::class, 'temuView'])->name('temu');
    Route::get('/temu-pricing-cvr', [TemuController::class, 'temuPricingCVR'])->name('temu.pricing');
    Route::get('/temu-pricing-inc', [TemuController::class, 'temuPricingCVRinc'])->name('temu.pricing.inc');
    Route::get('/temu-pricing-dsc', [TemuController::class, 'temuPricingCVRdsc'])->name('temu.pricing.dsc');

    Route::post('/temu/save-sprice', [TemuController::class, 'saveSpriceToDatabase'])->name('temu.save-sprice');
    Route::post('/temu/save-ship', [TemuController::class, 'saveShipToDatabase']);

    Route::get('/temu-zero-view', [TemuZeroController::class, 'temuZeroView'])->name('temu.zero.view');
    Route::get('/temu-low-visiblity-view', [TemuLowVisibilityController::class, 'temuLowVisibilityView'])->name('temu.low.visibility.view');
    Route::post('/temu-analytics/import', [TemuController::class, 'importTemuAnalytics'])->name('temu.analytics.import');
    Route::get('/temu-analytics/export', [TemuController::class, 'exportTemuAnalytics'])->name('temu.analytics.export');
    Route::get('/temu-analytics/sample', [TemuController::class, 'downloadSample'])->name('temu.analytics.sample');

    // New Temu One — slim BestBuy-style tabulator (SKU, Links, INV, OV L30, Dil)
    Route::get('/new-temuone', [NewTemuoneController::class, 'index'])->name('newtemuone.index');
    Route::get('/new-temuone-data-json', [NewTemuoneController::class, 'dataJson'])->name('newtemuone.data.json');
    Route::post('/new-temuone-save-links', [NewTemuoneController::class, 'saveLinks'])->name('newtemuone.save.links');
    Route::post('/new-temuone-save-sprice', [NewTemuoneController::class, 'saveSprice'])->name('newtemuone.save.sprice');
    Route::post('/new-temuone-save-promo-base', [NewTemuoneController::class, 'savePromoBase'])->name('newtemuone.save.promo-base');
    Route::post('/new-temuone-recom-rules', [NewTemuoneController::class, 'saveRecomRules'])->name('newtemuone.recom.rules.save');
    Route::post('/new-temuone-recom-refresh', [NewTemuoneController::class, 'refreshRecomPrices'])->name('newtemuone.recom.refresh');
    Route::post('/new-temuone-big-sale/save', [NewTemuoneController::class, 'saveBigSale'])->name('newtemuone.big-sale.save');
    Route::post('/new-temuone-big-sale/deactivate', [NewTemuoneController::class, 'deactivateBigSale'])->name('newtemuone.big-sale.deactivate');
    Route::post('/new-temuone-big-sale/temu-preview', [NewTemuoneController::class, 'bigSaleTemuPreview'])->name('newtemuone.big-sale.temu-preview');
    Route::post('/new-temuone-big-sale/temu-enroll', [NewTemuoneController::class, 'bigSaleTemuEnroll'])->name('newtemuone.big-sale.temu-enroll');

    // Temu Actionalerts — Seller Center "Action needed" cards, with links to fix each one
    Route::get('/temu-action-alerts', [TemuActionAlertsController::class, 'index'])->name('temu.action.alerts');
    Route::get('/temu-action-alerts/data', [TemuActionAlertsController::class, 'data'])->name('temu.action.alerts.data');

    // Temu Traffic Boost — pull almost-sold-out stock, approve with the modal rules, push pre-sale back
    Route::get('/temu-traffic-boost', [TemuTrafficBoostController::class, 'index'])->name('temu.traffic.boost');
    Route::get('/temu-traffic-boost/data', [TemuTrafficBoostController::class, 'data'])->name('temu.traffic.boost.data');
    Route::post('/temu-traffic-boost/pull', [TemuTrafficBoostController::class, 'pull'])->name('temu.traffic.boost.pull');
    Route::post('/temu-traffic-boost/push', [TemuTrafficBoostController::class, 'push'])->name('temu.traffic.boost.push');
    Route::post('/temu-traffic-boost/rules', [TemuTrafficBoostController::class, 'saveRules'])->name('temu.traffic.boost.rules.save');

    // Temu 1 Raw Data — every Temu 1 API table, all columns as stored
    Route::get('/temu1-raw-data', [Temu1RawDataController::class, 'index'])->name('temu1.raw.data');
    Route::get('/temu1-raw-data/columns', [Temu1RawDataController::class, 'columns'])->name('temu1.raw.data.columns');
    Route::get('/temu1-raw-data/data', [Temu1RawDataController::class, 'data'])->name('temu1.raw.data.json');
    Route::get('/temu1-raw-data/cell', [Temu1RawDataController::class, 'cell'])->name('temu1.raw.data.cell');

    // Pricing by Channel — price / NPFT% / NROI% / id / buyer link of every active B2C channel, one row per SKU
    Route::get('/pricing-by-channel', [\App\Http\Controllers\MarketPlace\PricingByChannelController::class, 'index'])->name('pricing.by.channel');
    Route::get('/pricing-by-channel-data-json', [\App\Http\Controllers\MarketPlace\PricingByChannelController::class, 'dataJson'])->name('pricing.by.channel.data');
    Route::post('/pricing-by-channel-forget-cache', [\App\Http\Controllers\MarketPlace\PricingByChannelController::class, 'forgetCache'])->name('pricing.by.channel.forget');

    Route::get('/new-temu2', [NewTemutwoController::class, 'index'])->name('newtemutwo.index');
    Route::get('/new-temu2-data-json', [NewTemutwoController::class, 'dataJson'])->name('newtemutwo.data.json');
    Route::post('/new-temu2-save-links', [NewTemutwoController::class, 'saveLinks'])->name('newtemutwo.save.links');
    Route::post('/new-temu2-save-sprice', [NewTemutwoController::class, 'saveSprice'])->name('newtemutwo.save.sprice');
    Route::post('/new-temu2-save-promo-base', [NewTemutwoController::class, 'savePromoBase'])->name('newtemutwo.save.promo-base');
    Route::get('/new-temu2-promotion-setting', [NewTemutwoController::class, 'getPromotionSetting'])->name('newtemutwo.promotion.setting.get');
    Route::post('/new-temu2-promotion-setting', [NewTemutwoController::class, 'savePromotionSetting'])->name('newtemutwo.promotion.setting.save');
    Route::get('/new-temu2-promotion-eligibility', [NewTemutwoController::class, 'promotionEligibility'])->name('newtemutwo.promotion.eligibility');
    Route::get('/new-temu2-promotion-activities', [NewTemutwoController::class, 'promotionActivities'])->name('newtemutwo.promotion.activities');
    Route::post('/new-temu2-promotion-push', [NewTemutwoController::class, 'pushPromotion'])->name('newtemutwo.promotion.push');

    // Temu Tabulator View
    Route::get('/temu-tabulator', [TemuController::class, 'temuTabulatorView'])->name('temu.tabulator');
    Route::post('/temu-column-visibility', [TemuController::class, 'saveTemuColumnVisibility']);
    Route::get('/temu-column-visibility', [TemuController::class, 'getTemuColumnVisibility']);

    // Temu 2 Listing Variation Verify (Parent / Required / Parent Vs Listed SKU)
    Route::get('/temu2-listing-variation-verify', [Temu2ListingVariationVerifyController::class, 'index'])->name('temu2.listing.variation.verify');
    Route::get('/temu2-listing-variation-verify/data', [Temu2ListingVariationVerifyController::class, 'data'])->name('temu2.listing.variation.verify.data');
    Route::post('/temu2-listing-variation-verify/pull-listings', [Temu2ListingVariationVerifyController::class, 'pullListings'])->name('temu2.listing.variation.verify.pull');

    // Temu 2 Ads Variation Verification
    Route::get('/temu2-variation-verify', [Temu2VariationVerifyController::class, 'index'])->name('temu2.variation.verify');
    Route::get('/temu2-variation-verify/data', [Temu2VariationVerifyController::class, 'data'])->name('temu2.variation.verify.data');
    Route::post('/temu2-variation-verify/pull-listings', [Temu2VariationVerifyController::class, 'pullListings'])->name('temu2.variation.verify.pull');

    // Temu 2 Tabulator View — temu2_orders API (same pattern as /temu-tabulator)
    Route::get('/temu2-tabulator', [TemuController::class, 'temu2TabulatorView'])->name('temu2.tabulator');
    Route::get('/temu2/daily-data', [TemuController::class, 'getTemu2DailyData'])->name('temu2.daily.data');
    Route::get('/temu2/daily-data-l7', [TemuController::class, 'getTemu2DailyDataL7'])->name('temu2.daily.data.l7');
    Route::post('/temu2-column-visibility', [TemuController::class, 'saveTemu2ColumnVisibility']);
    Route::get('/temu2-column-visibility', [TemuController::class, 'getTemu2ColumnVisibility']);

    // Temu 3 Sales Data — reads temu3_api_orders (same source as /temu3-decrease)
    Route::get('/temu3-tabulator', [Temu3Controller::class, 'temu3TabulatorView'])->name('temu3.tabulator');
    Route::get('/temu3/daily-data', [Temu3Controller::class, 'getTemu3DailyData'])->name('temu3.daily.data');
    Route::get('/temu3/daily-data-l7', [Temu3Controller::class, 'getTemu3DailyDataL7'])->name('temu3.daily.data.l7');
    Route::post('/temu3/upload-daily-data-chunk', [Temu3Controller::class, 'uploadDailyDataTemu3Chunk']);
    Route::post('/temu3/upload-daily-data-l60-chunk', [Temu3Controller::class, 'uploadDailyDataTemu3L60Chunk']);
    Route::post('/temu3-column-visibility', [Temu3Controller::class, 'saveTemu3ColumnVisibility']);
    Route::get('/temu3-column-visibility', [Temu3Controller::class, 'getTemu3ColumnVisibility']);

    // Temu 2 pricing sheet upload disabled — use Open API sync
    Route::post('/temu2-pricing/upload', [TemuController::class, 'uploadTemu2Pricing'])->name('temu2.pricing.upload');
    Route::get('/temu2-pricing/sample', [TemuController::class, 'downloadTemu2PricingSample'])->name('temu2.pricing.sample');
    Route::post('/temu2/sync-metrics', [TemuController::class, 'syncTemu2MetricsFromApi'])->name('temu2.sync.metrics');

    // Temu 1 View Data Upload / scrape (Seller Center product clicks → temu_view_data; Ads API has no organic page views)
    Route::post('/temu-view-data/upload', [TemuController::class, 'uploadTemuViewData'])->name('temu.viewdata.upload');
    Route::get('/temu-view-data/sample', [TemuController::class, 'downloadTemuViewDataSample'])->name('temu.viewdata.sample');
    Route::post('/temu-view-data/scrape', [TemuController::class, 'scrapeTemuViewData'])->name('temu.viewdata.scrape');
    Route::post('/temu-view-data/import-json', [TemuController::class, 'importTemuViewDataJson'])->name('temu.viewdata.import.json');

    // Ads Views Upload (Temu Ads report Clicks Overall → temu_ads_views, joined by goods_id)
    Route::post('/temu-ads-views/upload', [TemuController::class, 'uploadTemuAdsViews'])->name('temu.adsviews.upload');
    Route::get('/temu-ads-views/sample', [TemuController::class, 'downloadTemuAdsViewsSample'])->name('temu.adsviews.sample');

    // Temu 2 View Data Upload (sheet → temu2_view_data)
    Route::post('/temu2-view-data/upload', [TemuController::class, 'uploadTemu2ViewData'])->name('temu2.viewdata.upload');
    Route::get('/temu2-view-data/sample', [TemuController::class, 'downloadTemu2ViewDataSample'])->name('temu2.viewdata.sample');

    // Temu Ad Data Upload
    Route::post('/temu-ad-data/upload', [TemuController::class, 'uploadTemuAdData'])->name('temu.addata.upload');

    Route::get('/temu-decrease-data', [TemuController::class, 'getTemuDecreaseData']);
    Route::get('/temu-decrease-data-l7', [TemuController::class, 'getTemuDecreaseDataL7'])->name('temu.decrease.l7');
    Route::get('/temu1-data', [TemuController::class, 'temu1DataView'])->name('temu1.data');
    // Temu 2 pricing (temu2_orders API; no ads / Amazon / eBay)
    Route::get('/temu2-decrease', function () {
        return redirect()->route('newtemutwo.index');
    })->name('temu2.decrease');

    // Temu 3 Analytics — sheet-only (no Open API). Price upload truncates temu3_pricing.
    Route::get('/temu3-decrease', [Temu3Controller::class, 'temu3DecreaseView'])->name('temu3.decrease');
    Route::get('/temu3-decrease-data', [Temu3Controller::class, 'getTemu3DecreaseData']);
    Route::get('/temu3-decrease-data-l7', [Temu3Controller::class, 'getTemu3DecreaseDataL7'])->name('temu3.decrease.l7');
    Route::post('/temu3-decrease-column-visibility', [Temu3Controller::class, 'saveTemu3DecreaseColumnVisibility']);
    Route::get('/temu3-decrease-column-visibility', [Temu3Controller::class, 'getTemu3DecreaseColumnVisibility']);
    Route::post('/temu3-decrease/save-links', [Temu3Controller::class, 'saveTemu3DecreaseLinks'])->name('temu3.decrease.save.links');
    Route::post('/temu3-pricing/upload', [Temu3Controller::class, 'uploadTemu3Pricing'])->name('temu3.pricing.upload');
    Route::get('/temu3-pricing/sample', [Temu3Controller::class, 'downloadTemu3PricingSample'])->name('temu3.pricing.sample');
    Route::post('/temu3-view-data/upload', [Temu3Controller::class, 'uploadTemu3ViewData'])->name('temu3.viewdata.upload');
    Route::get('/temu3-view-data/sample', [Temu3Controller::class, 'downloadTemu3ViewDataSample'])->name('temu3.viewdata.sample');
    Route::post('/temu3-pricing/update-price', [Temu3Controller::class, 'updateTemu3Price']);
    Route::post('/temu3-pricing/save-sprice', [Temu3Controller::class, 'saveTemu3Sprice']);
    Route::post('/temu3-pricing/save-sprice-batch', [Temu3Controller::class, 'saveTemu3SpriceBatch']);
    Route::post('/temu3/push-price', [Temu3Controller::class, 'pushTemu3Price'])->name('temu3.push.price');
    Route::post('/temu3/pull-price', [Temu3Controller::class, 'pullTemu3Price'])->name('temu3.pull.price');
    Route::post('/temu3-data-view/save-listing-fields', [Temu3Controller::class, 'saveTemu3ListingFieldsToDataView'])->name('temu3.dataview.save.listing');
    Route::post('/temu3-clear-sprice', [Temu3Controller::class, 'clearAllTemu3Sprice'])->name('temu3.clear.sprice');

    // Temu Ads (API) — temu.searchrec.ad.reports.goods.query raw store + Tabulator
    Route::controller(TemuAdsController::class)->group(function () {
        Route::get('/temu/ads', 'index')->name('temu.ads');
        Route::get('/temu/ads/data', 'getTemuAdsData')->name('temu.ads.data');
        Route::get('/temu/ads/raw/{id}', 'getRaw')->name('temu.ads.raw');
        Route::post('/temu/ads/refresh', 'refresh')->name('temu.ads.refresh');
        Route::post('/temu/ads/create', 'createAd')->name('temu.ads.create');
        Route::post('/temu/ads/create-bulk', 'createAdsBulk')->name('temu.ads.create-bulk');
        Route::post('/temu/ads/create-plan', 'createPlan')->name('temu.ads.create-plan');
        Route::post('/temu/ads/refresh-alerts', 'refreshAlerts')->name('temu.ads.refresh-alerts');
        Route::post('/temu/ads/predict-roas', 'predictRoas')->name('temu.ads.predict-roas');
        Route::post('/temu/ads/refresh-status', 'refreshStatus')->name('temu.ads.refresh-status');
        Route::get('/temu/ads/sold-roas-rules', 'getSoldRoasRules')->name('temu.ads.sold-roas-rules');
        Route::post('/temu/ads/sold-roas-rules', 'saveSoldRoasRules')->name('temu.ads.sold-roas-rules.save');
        Route::post('/temu/ads/sold-roas-rules/auto-run', 'setSoldRoasAutoRun')->name('temu.ads.sold-roas-rules.auto-run');
        Route::post('/temu/ads/sold-roas-rules/run-now', 'runSoldRoasRules')->name('temu.ads.sold-roas-rules.run-now');
        Route::get('/temu/ads/sold-roas-rules/run-status', 'soldRoasRunStatus')->name('temu.ads.sold-roas-rules.run-status');
        Route::get('/temu/ads/sold-roas-history', 'soldRoasHistory')->name('temu.ads.sold-roas-history');
        Route::get('/temu/ads/badge-history', 'badgeHistory')->name('temu.ads.badge-history');
        Route::post('/temu/ads/badge-snapshot', 'saveBadgeSnapshot')->name('temu.ads.badge-snapshot');
    });

    Route::controller(Temu1MissingAdsController::class)->group(function () {
        Route::get('/temu/ads/missing', 'index')->name('temu.ads.missing');
        Route::get('/temu/ads/missing/data', 'data')->name('temu.ads.missing.data');
    });

    // Temu 2 Ads (API) — same features as /temu/ads, using TEMU2_* credentials
    Route::controller(Temu2AdsController::class)->group(function () {
        Route::get('/temu2/ads', 'index')->name('temu2.ads');
        Route::get('/temu2/ads/data', 'getTemu2AdsData')->name('temu2.ads.data');
        Route::post('/temu2/ads/refresh', 'refresh')->name('temu2.ads.refresh');
        Route::post('/temu2/ads/create', 'createAd')->name('temu2.ads.create');
        Route::post('/temu2/ads/create-bulk', 'createAdsBulk')->name('temu2.ads.create-bulk');
        Route::post('/temu2/ads/push-roas', 'pushRoasRule')->name('temu2.ads.push-roas');
        Route::post('/temu2/ads/predict-roas', 'predictRoas')->name('temu2.ads.predict-roas');
        Route::post('/temu2/ads/refresh-status', 'refreshStatus')->name('temu2.ads.refresh-status');
        Route::get('/temu2/ads/color-rules', 'getColorRules')->name('temu2.ads.color-rules');
        Route::post('/temu2/ads/color-rules', 'saveColorRules')->name('temu2.ads.color-rules.save');
        Route::post('/temu2/ads/auto-pause', 'autoPause')->name('temu2.ads.auto-pause');
        Route::post('/temu2/ads/auto-pause-cron', 'toggleAutoPauseCron')->name('temu2.ads.auto-pause-cron');
        Route::post('/temu2/ads/toggle', 'toggleAd')->name('temu2.ads.toggle');
        Route::get('/temu2/ads/badge-history', 'badgeHistory')->name('temu2.ads.badge-history');
        Route::post('/temu2/ads/badge-snapshot', 'saveBadgeSnapshot')->name('temu2.ads.badge-snapshot');
        Route::post('/temu2/ads/upload-campaign-report', 'uploadCampaignReport')->name('temu2.ads.upload.campaign');
    });

    Route::controller(Temu2MissingAdsController::class)->group(function () {
        Route::get('/temu2/ads/missing', 'index')->name('temu2.ads.missing');
        Route::get('/temu2/ads/missing/data', 'data')->name('temu2.ads.missing.data');
    });
    Route::get('/temu-badge-history', [TemuController::class, 'getTemuBadgeHistory']);
    Route::post('/temu-pricing/update-price', [TemuController::class, 'updateTemuPrice']);
    Route::post('/temu-pricing/save-sprice', [TemuController::class, 'saveTemuSprice']);
    Route::post('/temu-pricing/save-sprice-batch', [TemuController::class, 'saveTemuSpriceBatch']);
    Route::post('/temu/push-price', [TemuController::class, 'pushTemuPrice'])->name('temu.push.price');
    Route::post('/temu/pull-price', [TemuController::class, 'pullTemuPrice'])->name('temu.pull.price');
    Route::post('/temu2/push-price', [TemuController::class, 'pushTemu2Price'])->name('temu2.push.price');
    Route::post('/temu2/pull-price', [TemuController::class, 'pullTemu2Price'])->name('temu2.pull.price');
    Route::post('/temu2-pricing/update-price', [TemuController::class, 'updateTemu2Price']);
    Route::post('/temu2-pricing/save-sprice', [TemuController::class, 'saveTemu2Sprice']);
    Route::post('/temu2-pricing/save-sprice-batch', [TemuController::class, 'saveTemu2SpriceBatch']);
    Route::post('/temu2-sync-data-view-from-temu', [TemuController::class, 'syncTemu2DataViewFromTemuDataView'])->name('temu2.sync.dataview');
    Route::post('/temu-decrease/save-listing-status', [TemuController::class, 'saveListingStatus']);
    Route::post('/temu-decrease/save-links', [TemuController::class, 'saveTemuDecreaseLinks'])->name('temu.decrease.save.links');
    Route::post('/temu-decrease/upload-campaign-report', [TemuController::class, 'uploadCampaignReport'])->name('temu.ads.upload.campaign');
    Route::post('/temu2-data-view/save-listing-fields', [TemuController::class, 'saveTemu2ListingFieldsToDataView'])->name('temu2.dataview.save.listing');

    // Temu LMP (table + upload)
    Route::get('/temu-lmp', [TemuController::class, 'temuLmpPage'])->name('temu.lmp');
    Route::post('/temu-lmp/upload', [TemuController::class, 'uploadTemuLmp'])->name('temu.lmp.upload');
    Route::post('/temu-lmp/save', [TemuController::class, 'saveTemuLmp'])->name('temu.lmp.save');

    // Temu Metrics and Cell Update
    Route::get('/temu-metrics-history', [TemuController::class, 'getTemuMetricsHistory'])->name('temu.metrics.history');
    Route::post('/temu-update-cell', [TemuController::class, 'updateTemuCellData'])->name('temu.update.cell');
    Route::post('/temu-save-amazon-prices', [TemuController::class, 'saveTemuAmazonPriceUpdates'])->name('temu.save.amazon.prices');
    Route::post('/temu-save-r-prices', [TemuController::class, 'saveTemuRPriceUpdates'])->name('temu.save.r.prices');
    Route::post('/temu-clear-sprice', [TemuController::class, 'clearAllTemuSprice'])->name('temu.clear.sprice');
    Route::post('/temu2-clear-sprice', [TemuController::class, 'clearAllTemu2Sprice'])->name('temu2.clear.sprice');
    Route::post('/temu-save-amazon-prices', [TemuController::class, 'saveTemuAmazonPriceUpdates'])->name('temu.save.amazon.prices');
    Route::post('/temu-store-daily-avg-views', [TemuController::class, 'storeDailyAvgViews'])->name('temu.store.daily.avg.views');
    Route::get('/temu-avg-views-history', [TemuController::class, 'getAvgViewsHistory'])->name('temu.avg.views.history');
    Route::get('/temu-latest-avg-views', [TemuController::class, 'getLatestAvgViews'])->name('temu.latest.avg.views');
    Route::post('/temu-pricing/save-starget', [TemuController::class, 'saveStarget'])->name('temu.save.starget');

    // Title-only ads page for channels that do not have their own ads screen.
    Route::get('/channel-ads/{channel}/missing', [ChannelMissingAdsController::class, 'index'])
        ->where('channel', '[A-Za-z0-9]+')
        ->name('channel.ads.missing');
    Route::get('/channel-ads/{channel}/missing/data', [ChannelMissingAdsController::class, 'data'])
        ->where('channel', '[A-Za-z0-9]+')
        ->name('channel.ads.missing.data');
    Route::get('/channel-ads/{channel}', [ChannelTitleAdsController::class, 'show'])
        ->where('channel', '[A-Za-z0-9]+')
        ->name('channel.title.ads');

    // Advertisement Master view routes
    Route::get('/advertisement-master', [AdvertisementMasterController::class, 'index'])->name('advertisement.master');
    Route::get('/advertisement-master/data', [AdvertisementMasterController::class, 'data'])->name('advertisement.master.data');
    Route::get('/advertisement-master/history', [AdvertisementMasterController::class, 'history'])->name('advertisement.master.history');
    Route::post('/advertisement-master/label', [AdvertisementMasterController::class, 'saveLabel'])->name('advertisement.master.label.save');
    Route::post('/advertisement-master/nr', [AdvertisementMasterController::class, 'saveNrReq'])->name('advertisement.master.nr.save');
    Route::post('/advertisement-master/row/delete', [AdvertisementMasterController::class, 'deleteRow'])->name('advertisement.master.row.delete');
    Route::post('/advertisement-master/data-alert/ignore', [AdvertisementMasterController::class, 'ignoreDataAlert'])->name('advertisement.master.data-alert.ignore');
    Route::post('/advertisement-master/data-alert/autofix', [AdvertisementMasterController::class, 'autofixDataAlert'])->name('advertisement.master.data-alert.autofix');
    Route::get('/variations-ads', [VariationsAdsController::class, 'index'])->name('advertisement.variations.ads');
    Route::get('/variations-ads/data', [VariationsAdsController::class, 'data'])->name('advertisement.variations.ads.data');
    Route::post('/variations-ads/save', [VariationsAdsController::class, 'save'])->name('advertisement.variations.ads.save');
    Route::get('/variations-ads/history', [VariationsAdsController::class, 'history'])->name('advertisement.variations.ads.history');

    // channel master index view routes
    Route::get('/expenses-analysis', [ExpensesController::class, 'expenses_master_index'])->name('expenses.master');
    Route::get('/health-analysis', [HealthController::class, 'health_master_index'])->name('health.master');

    // product master index view routes
    Route::get('/pricing.analysis', action: [PricingAnalysisController::class, 'pricingAnalysis'])->name('pricing.analysis');
    Route::get('/pRoi.analysis', action: [PrAnalysisController::class, 'pRoiAnalysis'])->name('pRoi.analysis');
    Route::get('/return.analysis', action: [ReturnAnalysisController::class, 'returnAnalysis'])->name('return.analysis');
    Route::get('/stock.analysis', action: [StockAnalysisController::class, 'stockAnalysis'])->name('stock.analysis');
    Route::get('/shortfall.analysis', action: [ShortFallAnalysisController::class, 'shortFallAnalysis'])->name('shortfall.analysis');
    Route::get('/costprice.analysis', action: [CostpriceAnalysisController::class, 'costpriceAnalysis'])->name('costprice.analysis');
    Route::get('/forecast.analysis', action: [ForecastAnalysisController::class, 'forecastAnalysis'])->name('forecast.analysis');
    Route::get('/product.ranking', [ForecastAnalysisController::class, 'productRanking'])->name('product.ranking');
    Route::get('/product.ranking/rules', [ForecastAnalysisController::class, 'productRankingRules'])->name('product.ranking.rules');
    Route::post('/product.ranking/rules', [ForecastAnalysisController::class, 'saveProductRankingRules'])->name('product.ranking.rules.save');
    Route::post('/product.ranking/multi', [ForecastAnalysisController::class, 'saveProductRankingMulti'])->name('product.ranking.multi.save');
    Route::get('/potential-sale-loss', [ForecastAnalysisController::class, 'potentialSaleLoss'])->name('potential.sale.loss');
    Route::get('/potential-sale-loss/data', [ForecastAnalysisController::class, 'potentialSaleLossData'])->name('potential.sale.loss.data');
    Route::get('/potential-sale-loss/history', [ForecastAnalysisController::class, 'potentialSaleLossHistory'])->name('potential.sale.loss.history');
    Route::get('/potential-sale-loss/tones', [ForecastAnalysisController::class, 'potentialSaleLossTones'])->name('potential.sale.loss.tones');
    Route::get('/forecast.analysis/spare-parts', [SpareController::class, 'purchaseSheet'])->name('forecast.analysis.spare-parts');
    Route::get('/transit', action: [ForecastAnalysisController::class, 'transit'])->name('transit');
    Route::get('/forecast-analysis/get-sku-quantity', action: [ForecastAnalysisController::class, 'getSkuQuantity'])->name('forecast.analysis.get.sku.quantity');
    Route::get('/forecast-analysis/history', action: [ForecastAnalysisController::class, 'getForecastAnalysisHistory'])->name('forecast.analysis.history');
    Route::get('/forecast-analysis/available-pct-history', [ForecastAnalysisController::class, 'getAvailablePctHistory'])->name('forecast.analysis.available.pct.history');
    Route::get('/forecast.analysis/get-r2s-data-for-export', action: [ForecastAnalysisController::class, 'getR2sDataForExport'])->name('forecast.analysis.get.r2s.export');

    // Pictures uploaded on /customer-care/all-issues (Image 1 / Image 2), by SKU, for the QC team.
    Route::get('/forecast-analysis/damage-images/counts', [\App\Http\Controllers\CustomerCare\DamageImagesController::class, 'counts'])->name('forecast.analysis.damage.images.counts');
    Route::get('/forecast-analysis/damage-images/pdf', [\App\Http\Controllers\CustomerCare\DamageImagesController::class, 'pdf'])->name('forecast.analysis.damage.images.pdf');
    Route::get('/forecast-analysis/damage-images', [\App\Http\Controllers\CustomerCare\DamageImagesController::class, 'show'])->name('forecast.analysis.damage.images');

    // Forecast Analysis archive / restore (server-side enforces president@5core.com only).
    Route::post('/forecast.analysis/archive', [ForecastAnalysisController::class, 'archiveRows'])->name('forecast.analysis.archive');
    Route::post('/forecast.analysis/delete-sku', [ForecastAnalysisController::class, 'deleteSku'])->name('forecast.analysis.delete.sku');
    Route::post('/forecast.analysis/restore', [ForecastAnalysisController::class, 'restoreRows'])->name('forecast.analysis.restore');
    Route::get('/forecast.analysis/archived', [ForecastAnalysisController::class, 'archivedForecastView'])->name('forecast.analysis.archived');
    Route::get('/forecast.analysis/archived/data', [ForecastAnalysisController::class, 'archivedForecastData'])->name('forecast.analysis.archived.data');

    // To Be DC routes
    Route::get('/tobedc_list', [ToBeDCController::class, 'index'])->name('tobedc.list');

    // Supplier routes
    Route::get('/supplier.list', [SupplierController::class, 'supplierList'])->name('supplier.list');
    Route::get('/supplier.list.json', [SupplierController::class, 'getSuppliersJson'])->name('supplier.list.json');
    Route::get('/supplier/categories.json', [SupplierController::class, 'getCategoriesJson'])->name('supplier.categories.json');
    Route::get('/supplier/drafts', [SupplierController::class, 'supplierDrafts'])->name('supplier.drafts');
    Route::post('/supplier/drafts', [SupplierController::class, 'saveSupplierDraft'])->name('supplier.drafts.save');
    Route::post('/supplier/drafts/delete', [SupplierController::class, 'deleteSupplierDraft'])->name('supplier.drafts.delete');
    Route::post('/supplier/drafts/form', [SupplierController::class, 'saveSupplierDraftForm'])->name('supplier.drafts.form');
    Route::post('/supplier/drafts/send', [SupplierController::class, 'sendSupplierDraft'])->name('supplier.drafts.send');
    Route::get('/supplier/forms/preview', [\App\Http\Controllers\PurchaseMaster\SupplierFormController::class, 'preview'])->name('supplier.forms.preview');
    Route::post('/supplier/forms/link', [\App\Http\Controllers\PurchaseMaster\SupplierFormController::class, 'link'])->name('supplier.forms.link');
    Route::post('/supplier/forms/{id}/reopen', [\App\Http\Controllers\PurchaseMaster\SupplierFormController::class, 'reopen'])->whereNumber('id')->name('supplier.forms.reopen');
    Route::post('/supplier/forms/{id}/apply', [\App\Http\Controllers\PurchaseMaster\SupplierFormController::class, 'applyToSupplier'])->whereNumber('id')->name('supplier.forms.apply');
    Route::get('/supplier/forms/responses', [\App\Http\Controllers\PurchaseMaster\SupplierFormController::class, 'responses'])->name('supplier.forms.responses');
    Route::post('/supplier.create', [SupplierController::class, 'postSupplier'])->name('supplier.create');
    Route::post('/supplier/bulk-update', [SupplierController::class, 'bulkUpdateSuppliers'])->name('supplier.bulk-update');
    Route::post('/supplier/{id}/approval-status', [SupplierController::class, 'updateApprovalStatus'])->name('supplier.approval-status');
    Route::post('/supplier/{id}/status', [SupplierController::class, 'updateSupplierStatus'])->whereNumber('id')->name('supplier.status');
    Route::post('/supplier/{id}/reference', [SupplierController::class, 'updateSupplierReference'])->whereNumber('id')->name('supplier.reference');
    Route::delete('/supplier/delete/{id}', [SupplierController::class, 'deleteSupplier'])->name('supplier.delete');
    Route::post('/forecast-analysis/link-supplier-parent', [\App\Http\Controllers\ProductMaster\ForecastAnalysisController::class, 'linkSupplierToParent'])->name('forecast.link-supplier-parent');

    Route::get('/supplier/{id}/bank-accounts', [SupplierController::class, 'getSupplierBankAccounts'])->name('supplier.bank.index');
    Route::post('/supplier/{id}/bank-accounts', [SupplierController::class, 'storeSupplierBankAccount'])->name('supplier.bank.store');
    Route::put('/supplier/{id}/bank-accounts/{accountId}', [SupplierController::class, 'updateSupplierBankAccount'])->name('supplier.bank.update');
    Route::delete('/supplier/{id}/bank-accounts/{accountId}', [SupplierController::class, 'deleteSupplierBankAccount'])->name('supplier.bank.delete');
    Route::get('/supplier/{id}/bank-history', [SupplierController::class, 'getSupplierBankHistory'])->name('supplier.bank.history');
    Route::get('/supplier/{id}/edit-history', [SupplierController::class, 'supplierEditHistory'])->whereNumber('id')->name('supplier.edit.history');

    Route::post('/supplier/import', [SupplierController::class, 'bulkImport'])->name('supplier.import');
    Route::get('/supplier/export', [SupplierController::class, 'exportSuppliers'])->name('supplier.export');
    Route::post('/supplier-rating', [SupplierController::class, 'storeRating'])->name('supplier.rating.save');

    // Catategory routes
    Route::get('/category.list', [CategoryController::class, 'categoryList'])->name('category.list');
    Route::get('/category.list/data', [CategoryController::class, 'categoryListData'])->name('category.list.data');
    Route::get('/category.list/supplier-data', [CategoryController::class, 'categorySupplierData'])->name('category.list.supplier.data');
    Route::get('/mfr-category-supplier', [\App\Http\Controllers\PurchaseMaster\MfrCategorySupplierController::class, 'index'])->name('mfr.category.supplier');
    Route::get('/mfr-category-supplier/data', [\App\Http\Controllers\PurchaseMaster\MfrCategorySupplierController::class, 'data'])->name('mfr.category.supplier.data');
    Route::get('/mfr-category-supplier/low-count', [\App\Http\Controllers\PurchaseMaster\MfrCategorySupplierController::class, 'lowCount'])->name('mfr.category.supplier.low-count');
    Route::get('/mfr-category-supplier/supplier/{id}', [\App\Http\Controllers\PurchaseMaster\MfrCategorySupplierController::class, 'supplierDetails'])->whereNumber('id')->name('mfr.category.supplier.details');
    Route::get('/id-master', [CategoryController::class, 'idMaster'])->name('id.master');
    Route::get('/id-master-data-view', [CategoryController::class, 'getIdMasterData'])->name('id.master.data');
    Route::get('/dim-wt-master', [CategoryController::class, 'dimWtMaster'])->name('dim.wt.master');
    Route::get('/qc-upgrade', [CategoryController::class, 'qcUpgrade'])->name('qc.upgrade');
    Route::get('/qc-masters', [CategoryController::class, 'qcMasters'])->name('qc.masters');
    Route::post('/qc-masters/update', [QcMastersController::class, 'update'])->name('qc.masters.update');
    Route::post('/qc-masters/upload-image', [QcMastersController::class, 'uploadImage'])->name('qc.masters.upload.image');
    Route::post('/qc-masters/delete-image', [QcMastersController::class, 'deleteImage'])->name('qc.masters.delete.image');
    Route::post('/qc-masters/upload-video', [QcMastersController::class, 'uploadVideo'])->name('qc.masters.upload.video');
    Route::post('/qc-masters/delete-video', [QcMastersController::class, 'deleteVideo'])->name('qc.masters.delete.video');
    Route::get('/dim-wt-master-ctn', [CategoryController::class, 'dimWtMasterCtn'])->name('dim.wt.master.ctn');
    Route::get('/dim-wt-master-data-view', [CategoryController::class, 'getDimWtMasterData'])->name('dim.wt.master.data');
    Route::get('/dim-wt-master/verified-history', [CategoryController::class, 'dimWtVerifiedHistory'])->name('dim.wt.master.verified.history');
    Route::get('/dim-wt-master/skus', [CategoryController::class, 'getSkusForDimWtDropdown'])->name('dim.wt.master.skus');
    Route::post('/dim-wt-master/store', [CategoryController::class, 'storeDimWtMaster'])->name('dim.wt.master.store');
    Route::post('/dim-wt-master/update', [CategoryController::class, 'updateDimWtMaster'])->name('dim.wt.master.update');
    Route::post('/instructions-item-pkg/update', [InstructionsItemPkgController::class, 'update'])->name('instructions.item.pkg.update');
    Route::post('/instructions-carton-design/update', [InstructionsCartonDesignController::class, 'update'])->name('instructions.carton.design.update');
    Route::post('/qc-improvement-req-before-item-pkg/update', [QcImprovementReqBeforeItemPkgController::class, 'update'])->name('qc.improvement.req.before.item.pkg.update');
    Route::post('/dim-wt-master/import', [CategoryController::class, 'importDimWtMaster'])->name('dim.wt.master.import');
    Route::post('/dim-wt-master/push-data', [CategoryController::class, 'pushDimWtDataToPlatforms'])->name('dim.wt.master.push');
    Route::get('/shipping-master', [CategoryController::class, 'shippingMaster'])->name('shipping.master');
    Route::get('/shipping-master-data-view', [CategoryController::class, 'getShippingMasterData'])->name('shipping.master.data');
    Route::get('/shipping-master/statuses', [CategoryController::class, 'getShippingMasterStatuses'])->name('shipping.master.statuses');
    Route::get('/shipping-master/skus', [CategoryController::class, 'getSkusForShippingMaster'])->name('shipping.master.skus');
    Route::post('/shipping-master/store', [CategoryController::class, 'storeShippingMaster'])->name('shipping.master.store');
    Route::post('/shipping-master/update', [CategoryController::class, 'updateShippingMaster'])->name('shipping.master.update');
    Route::post('/shipping-master/import', [CategoryController::class, 'importShippingMaster'])->name('shipping.master.import');
    Route::get('/shipping-master/history/{id}', [CategoryController::class, 'getShippingMasterHistory'])->whereNumber('id')->name('shipping.master.history');
    Route::get('/shipping-master/slab-history/{slabKey}', [CategoryController::class, 'getShippingSlabRateHistory'])->name('shipping.master.slab.history');
    Route::post('/shipping-master/slab-history', [CategoryController::class, 'storeShippingSlabRateHistory'])->name('shipping.master.slab.history.store');

    Route::get('/shipping-page-issues', [ShippingPageIssuesController::class, 'index'])->name('shipping.page.issues');
    Route::get('/shipping-page-issues/data', [ShippingPageIssuesController::class, 'data'])->name('shipping.page.issues.data');
    Route::get('/shipping-page-issues/ship', [ShippingPageIssuesController::class, 'shipForSkuLookup'])->name('shipping.page.issues.ship');
    Route::get('/shipping-page-issues/pin', [ShippingPageIssuesController::class, 'pinLookup'])->name('shipping.page.issues.pin');
    Route::get('/shipping-page-issues/summary', [ShippingPageIssuesController::class, 'summary'])->name('shipping.page.issues.summary');
    Route::get('/shipping-page-issues/history', [ShippingPageIssuesController::class, 'history'])->name('shipping.page.issues.history');
    Route::post('/shipping-page-issues', [ShippingPageIssuesController::class, 'store'])->name('shipping.page.issues.store');
    Route::put('/shipping-page-issues/{shippingPageIssue}', [ShippingPageIssuesController::class, 'update'])->name('shipping.page.issues.update');
    Route::delete('/shipping-page-issues/{shippingPageIssue}', [ShippingPageIssuesController::class, 'destroy'])->name('shipping.page.issues.destroy');
    Route::get('/general-specific-master', [CategoryController::class, 'generalSpecificMaster'])->name('general.specific.master');
    Route::get('/general-specific-master-data-view', [CategoryController::class, 'getGeneralSpecificMasterData'])->name('general.specific.master.data');
    Route::get('/general-specific-master/skus', [CategoryController::class, 'getSkusForDropdown'])->name('general.specific.master.skus');
    Route::post('/general-specific-master/store', [CategoryController::class, 'storeGeneralSpecificMaster'])->name('general.specific.master.store');
    Route::post('/general-specific-master/update', [CategoryController::class, 'updateGeneralSpecificMaster'])->name('general.specific.master.update');
    Route::post('/general-specific-master/import', [CategoryController::class, 'importGeneralSpecificMaster'])->name('general.specific.master.import');

    Route::get('/reverb-listing-master', [\App\Http\Controllers\ProductMaster\ReverbListingMasterController::class, 'index'])->name('reverb.listing.master');
    Route::get('/reverb-listing-master/data', [\App\Http\Controllers\ProductMaster\ReverbListingMasterController::class, 'data'])->name('reverb.listing.master.data');
    Route::post('/reverb-listing-master/update', [\App\Http\Controllers\ProductMaster\ReverbListingMasterController::class, 'update'])->name('reverb.listing.master.update');
    Route::get('/compliance-master', [CategoryController::class, 'complianceMaster'])->name('compliance.master');
    Route::get('/compliance-master-data-view', [CategoryController::class, 'getComplianceMasterData'])->name('compliance.master.data');
    Route::post('/compliance-master/store', [CategoryController::class, 'storeComplianceMaster'])->name('compliance.master.store');
    Route::post('/compliance-master/update', [CategoryController::class, 'updateComplianceMaster'])->name('compliance.master.update');
    Route::post('/compliance-master/batch-update', [CategoryController::class, 'batchUpdateComplianceMaster'])->name('compliance.master.batch.update');
    Route::post('/compliance-master/field-image', [CategoryController::class, 'uploadComplianceFieldImage'])->name('compliance.master.field.image');
    Route::post('/compliance-master/field-pdf', [CategoryController::class, 'uploadComplianceFieldPdf'])->name('compliance.master.field.pdf');
    Route::post('/compliance-master/field-file/delete', [CategoryController::class, 'deleteComplianceFieldFile'])->name('compliance.master.field.file.delete');
    Route::post('/compliance-master/import', [CategoryController::class, 'importComplianceMaster'])->name('compliance.master.import');
    Route::post('/compliance-master/badge-snapshot', [CategoryController::class, 'snapshotComplianceMasterBadges'])->name('compliance.master.badge.snapshot');
    Route::get('/compliance-master/doc-request/preview', [\App\Http\Controllers\PurchaseMaster\ComplianceDocRequestController::class, 'preview'])->name('compliance.doc.request.preview');
    Route::post('/compliance-master/doc-request/send', [\App\Http\Controllers\PurchaseMaster\ComplianceDocRequestController::class, 'send'])->name('compliance.doc.request.send');
    Route::post('/compliance-master/doc-request/save', [\App\Http\Controllers\PurchaseMaster\ComplianceDocRequestController::class, 'save'])->name('compliance.doc.request.save');
    Route::get('/compliance-master/doc-request/history', [\App\Http\Controllers\PurchaseMaster\ComplianceDocRequestController::class, 'history'])->name('compliance.doc.request.history');
    Route::get('/compliance-master/doc-request/{id}/file/{index}', [\App\Http\Controllers\PurchaseMaster\ComplianceDocRequestController::class, 'download'])->whereNumber(['id', 'index'])->name('compliance.doc.request.download');
    // One "Compliance <Badge>" page per badge (Battery, Wireless, ...), same table limited to that field.
    foreach (\App\Support\Compliance\CompliancePages::all() as $__cpSlug => $__cpPage) {
        Route::get($__cpPage['url'], [CategoryController::class, 'compliancePage'])->defaults('slug', $__cpSlug)->name($__cpPage['route']);
    }
    Route::get('/packing-instructions-master', [CategoryController::class, 'packingInstructionsMaster'])->name('packing.instructions.master');
    Route::get('/packing-instructions-master-data-view', [CategoryController::class, 'getComplianceMasterData'])->name('packing.instructions.master.data');
    Route::post('/packing-instructions-master/store', [CategoryController::class, 'storePackingInstructionsMaster'])->name('packing.instructions.master.store');
    Route::post('/packing-instructions-master/update', [CategoryController::class, 'updatePackingInstructionsMaster'])->name('packing.instructions.master.update');
    Route::post('/packing-instructions-master/clear', [CategoryController::class, 'clearPackingInstructionsMaster'])->name('packing.instructions.master.clear');
    Route::get('/packing-instructions-master/images', [CategoryController::class, 'listPackingInstructionImages'])->name('packing.instructions.master.images');
    Route::post('/packing-instructions-master/upload-image', [CategoryController::class, 'uploadPackingInstructionImage'])->name('packing.instructions.master.upload.image');
    Route::post('/packing-instructions-master/upload-cdr', [CategoryController::class, 'uploadPackingInstructionCdr'])->name('packing.instructions.master.upload.cdr');
    Route::post('/packing-instructions-master/delete-cdr', [CategoryController::class, 'deletePackingInstructionCdr'])->name('packing.instructions.master.delete.cdr');
    Route::post('/packing-instructions-master/delete-image', [CategoryController::class, 'deletePackingInstructionImage'])->name('packing.instructions.master.delete.image');
    Route::post('/packing-instructions-master/ai-defect-scan', [CategoryController::class, 'aiDefectScanPackingImage'])->name('packing.instructions.master.ai.scan');
    Route::get('/a-plus-images-master', [CategoryController::class, 'aPlusImagesMaster'])->name('a.plus.images.master');
    Route::get('/a-plus-images-master-data-view', [CategoryController::class, 'getAPlusImagesMasterData'])->name('a.plus.images.master.data');
    Route::post('/a-plus-images-master/store', [CategoryController::class, 'storeAPlusImagesMaster'])->name('a.plus.images.master.store');
    Route::post('/a-plus-images-master/import', [CategoryController::class, 'importAPlusImagesMaster'])->name('a.plus.images.master.import');
    Route::post('/a-plus-images-master/update-audit-suggestion', [CategoryController::class, 'updateAuditSuggestion'])->name('a.plus.images.master.update.audit');
    Route::post('/a-plus-images-master/update-db-link', [CategoryController::class, 'updateDBLink'])->name('a.plus.images.master.update.db');
    Route::post('/a-plus-images-master/upload-image', [CategoryController::class, 'uploadImage'])->name('a.plus.images.master.upload.image');
    Route::get('/a-plus-images-master/audit-history/{sku}', [CategoryController::class, 'getAuditHistory'])->name('a.plus.images.master.audit.history');
    Route::post('/a-plus-images-master/toggle-status', [CategoryController::class, 'toggleStatus'])->name('a.plus.images.master.toggle.status');
    Route::get('/a-plus-images-master/status-history/{sku}', [CategoryController::class, 'getStatusHistory'])->name('a.plus.images.master.status.history');
    Route::post('/a-plus-images-master/push', [CategoryController::class, 'pushData'])->name('a.plus.images.master.push');
    Route::get('/keywords-master', [CategoryController::class, 'keywordsMaster'])->name('keywords.master');
    Route::get('/keywords-master-data-view', [CategoryController::class, 'getKeywordsMasterData'])->name('keywords.master.data');
    Route::post('/keywords-master/store', [CategoryController::class, 'storeKeywordsMaster'])->name('keywords.master.store');
    Route::post('/keywords-master/import', [CategoryController::class, 'importKeywordsMaster'])->name('keywords.master.import');
    Route::get('/package-includes-master', [CategoryController::class, 'packageIncludesMaster'])->name('package.includes.master');
    Route::get('/package-includes-master-data-view', [CategoryController::class, 'getPackageIncludesMasterData'])->name('package.includes.master.data');
    Route::post('/package-includes-master/store', [CategoryController::class, 'storePackageIncludesMaster'])->name('package.includes.master.store');
    Route::post('/package-includes-master/import', [CategoryController::class, 'importPackageIncludesMaster'])->name('package.includes.master.import');
    Route::get('/qa-master', [CategoryController::class, 'qaMaster'])->name('qa.master');
    Route::get('/qa-master-data-view', [CategoryController::class, 'getQAMasterData'])->name('qa.master.data');
    Route::post('/qa-master/store', [CategoryController::class, 'storeQAMaster'])->name('qa.master.store');
    Route::post('/qa-master/import', [CategoryController::class, 'importQAMaster'])->name('qa.master.import');
    Route::get('/competitors-master', [CategoryController::class, 'competitorsMaster'])->name('competitors.master');
    Route::get('/competitors-master-data-view', [CategoryController::class, 'getCompetitorsMasterData'])->name('competitors.master.data');
    Route::post('/competitors-master/store', [CategoryController::class, 'storeCompetitorsMaster'])->name('competitors.master.store');
    Route::post('/competitors-master/import', [CategoryController::class, 'importCompetitorsMaster'])->name('competitors.master.import');
    Route::get('/target-keywords-master', [CategoryController::class, 'targetKeywordsMaster'])->name('target.keywords.master');
    Route::get('/target-keywords-master-data-view', [CategoryController::class, 'getTargetKeywordsMasterData'])->name('target.keywords.master.data');
    Route::get('/target-products-master', [CategoryController::class, 'targetProductsMaster'])->name('target.products.master');
    Route::get('/target-products-master-data-view', [CategoryController::class, 'getTargetProductsMasterData'])->name('target.products.master.data');
    Route::get('/tag-lines-master', [CategoryController::class, 'tagLinesMaster'])->name('tag.lines.master');
    Route::get('/tag-lines-master-data-view', [CategoryController::class, 'getTagLinesMasterData'])->name('tag.lines.master.data');
    Route::get('/group-master', [CategoryController::class, 'groupMaster'])->name('group.master');
    Route::get('/group-master-data-view', [CategoryController::class, 'getGroupMasterData'])->name('group.master.data');
    Route::get('/group-master-groups', [CategoryController::class, 'getProductGroups'])->name('group.master.groups');
    Route::get('/group-master-categories', [CategoryController::class, 'getProductCategories'])->name('group.master.categories');
    Route::post('/group-master-upload-excel', [CategoryController::class, 'uploadGroupMasterExcel'])->name('group.master.upload.excel');
    Route::post('/group-master-update-field', [CategoryController::class, 'updateProductField'])->name('group.master.update.field');
    Route::post('/group-master-store-group', [CategoryController::class, 'storeProductGroup'])->name('group.master.store.group');
    Route::post('/group-master-store-category', [CategoryController::class, 'storeProductCategory'])->name('group.master.store.category');
    Route::get('/seo-keywords-master', [CategoryController::class, 'seoKeywordsMaster'])->name('seo.keywords.master');
    Route::get('/seo-keywords-master-data-view', [CategoryController::class, 'getSeoKeywordsMasterData'])->name('seo.keywords.master.data');
    Route::post('/category.create', [CategoryController::class, 'postCategory'])->name('category.create');
    Route::delete('/category/delete/{id}', [CategoryController::class, 'destroy'])->name('category.delete');
    Route::post('/category/bulk-delete', [CategoryController::class, 'bulkDelete'])->name('category.bulk-delete');
    Route::get('/category/{id}/suppliers', [CategoryController::class, 'categorySuppliers'])->name('category.suppliers');
    Route::post('/category/{id}/suppliers', [CategoryController::class, 'categorySupplierStore'])->name('category.suppliers.store');
    Route::put('/category/{id}/suppliers/{supplierId}', [CategoryController::class, 'categorySupplierUpdate'])->name('category.suppliers.update');
    Route::delete('/category/{id}/suppliers/{supplierId}', [CategoryController::class, 'categorySupplierDetach'])->name('category.suppliers.detach');
    Route::post('/category/{id}/rows/delete', [CategoryController::class, 'categoryRowsDelete'])->name('category.rows.delete');
    Route::get('/category/sku-search', [CategoryController::class, 'categorySkuSearch'])->name('category.sku.search');
    Route::post('/category/rows/add', [CategoryController::class, 'categoryRowsAdd'])->name('category.rows.add');
    Route::post('/category/merge', [CategoryController::class, 'mergeCategories'])->name('category.merge');
    Route::post('/category/delete-many', [CategoryController::class, 'deleteCategories'])->name('category.delete-many');
    Route::post('/category/rename', [CategoryController::class, 'renameCategory'])->name('category.rename');

    // To Order Analysis routes
    Route::controller(ToOrderAnalysisController::class)->group(function () {
        Route::get('/test', 'test')->name('test');
        Route::get('/to-order-analysis', 'toOrderAnalysisNew')->name('to.order.analysis');
        Route::get('/to-order-analysis-new', 'toOrderAnalysisNew')->name('to.order.analysis.new');
        Route::get('/to-order-analysis/data', 'getToOrderAnalysis')->name('to.order.analysis.data');
        Route::get('/to-order-analysis/days-history', 'getDaysHistory')->name('to.order.analysis.days.history');
        Route::get('/to-order-analysis/badge-trends', 'getBadgeTrends')->name('to.order.analysis.badge.trends');
        Route::post('/update-link', 'updateLink')->name('update.rfq.link');
        Route::post('/to-order-analysis/bulk-update-supplier', 'bulkUpdateSupplier')->name('to.order.analysis.bulk.supplier');
        Route::post('/to-order-analysis/bulk-update-category', 'bulkUpdateCategory')->name('to.order.analysis.bulk.category');
        Route::post('/to-order-analysis/import-supplier', 'importSupplier')->name('to.order.analysis.import.supplier');
        Route::get('/to-order-analysis/import-supplier/sample', 'importSupplierSample')->name('to.order.analysis.import.supplier.sample');
        Route::get('/to-order-analysis/suppliers-by-category', 'suppliersByCategory')->name('to.order.analysis.suppliers.by.category');
        Route::get('/to-order-analysis/qc-issues', 'qcIssuesForSku')->name('to.order.analysis.qc.issues');
        Route::get('/forecast-analysis/pkg-qc-data', 'forecastPkgQcData')->name('forecast.analysis.pkg.qc.data');
        Route::post('/to-order-analysis/bulk-update-exec', 'bulkUpdateExec')->name('to.order.analysis.bulk.exec');
        Route::get('/to-order-analysis/pre-order-checklist', 'getPreOrderChecklist')->name('to.order.analysis.pre.checklist.get');
        Route::post('/to-order-analysis/pre-order-checklist', 'savePreOrderChecklist')->name('to.order.analysis.pre.checklist.save');
        Route::post('/to-order-analysis/pre-order-checklist/bulk', 'bulkSavePreOrderChecklist')->name('to.order.analysis.pre.checklist.bulk');
        Route::post('/mfrg-progresses/insert', 'storeMFRG')->name('mfrg.progresses.insert');
        Route::post('/save-to-order-review', 'storeToOrderReview')->name('save.to_order_review');
        Route::post('/to-order-analysis/delete', 'deleteToOrderAnalysis')->name('delete.to_order_analysis');
    });

    // To Order Analysis — issue reports (issue text, screenshot, video, corrective action + edit history)
    Route::get('/to-order-analysis/issue-reports', [ToOrderIssueReportController::class, 'index'])->name('to.order.analysis.issue.reports');
    Route::post('/to-order-analysis/issue-reports', [ToOrderIssueReportController::class, 'save'])->name('to.order.analysis.issue.reports.save');
    Route::post('/to-order-analysis/issue-reports/{id}/delete', [ToOrderIssueReportController::class, 'destroy'])->whereNumber('id')->name('to.order.analysis.issue.reports.delete');

    // Movement Analysis
    Route::get('/movement.analysis', action: [MovementAnalysisController::class, 'movementAnalysis'])->name('movement.analysis');
    Route::get('/movement-analysis', [MovementAnalysisController::class, 'movementAnalysisTable'])->name('movement.analysis.table');
    Route::get('/sales-by-dil-slab', [\App\Http\Controllers\ProductMaster\SalesByDilSlabController::class, 'index'])->name('sales.by.dil.slab');
    Route::get('/sales-by-dil-slab-badges', [\App\Http\Controllers\ProductMaster\SalesByDilSlabController::class, 'badges'])->name('sales.by.dil.slab.badges');
    Route::get('/sales-by-dil-slab-data', [\App\Http\Controllers\ProductMaster\SalesByDilSlabController::class, 'data'])->name('sales.by.dil.slab.data');
    Route::get('/sales-by-dil-slab-history', [\App\Http\Controllers\ProductMaster\SalesByDilSlabController::class, 'history'])->name('sales.by.dil.slab.history');
    Route::post('/sales-by-dil-slab-history', [\App\Http\Controllers\ProductMaster\SalesByDilSlabController::class, 'saveHistory'])->name('sales.by.dil.slab.history.save');
    Route::post('/sales-by-dil-slab/master-rule', [\App\Http\Controllers\MarketPlace\ChannelPromoPricingController::class, 'saveMasterDilSlabs'])->name('sales.by.dil.slab.master.rule');
    Route::post('/update-smsl', [MovementAnalysisController::class, 'updateSmsl'])->name('update-smsl');

    // Update Forecast Sheet
    Route::post('/update-forecast-data', [ForecastAnalysisController::class, 'updateForcastSheet'])->name('update.forecast.data');
    Route::post('/forecast-analysis/stamp-doa', [ForecastAnalysisController::class, 'stampDoaForPositiveTwoOrd'])->name('forecast.analysis.stamp.doa');

    // Purchase pipeline page executive assignment (To Order / MIP / R2S)
    Route::controller(PurchasePageExecController::class)->group(function () {
        Route::get('/purchase-page-exec/{pageKey}', 'show')->name('purchase.page.exec.show');
        Route::post('/purchase-page-exec/{pageKey}/assignment', 'updateAssignment')->name('purchase.page.exec.assignment');
        Route::post('/purchase-page-exec/options', 'storeOption')->name('purchase.page.exec.options');
    });

    // Purchase page info notes (HTML modal on purchase pages)
    Route::controller(PurchasePageInfoController::class)->group(function () {
        Route::get('/purchase-page-info/{pageKey}', 'show')->name('purchase.page.info.show');
        Route::post('/purchase-page-info/{pageKey}', 'update')->name('purchase.page.info.update');
    });

    // MFRG In Progress
    Route::controller(MFRGInProgressController::class)->group(function () {
        Route::get('/mfrg-in-progress', 'newMfrgView')->name('mfrg.in.progress');
        Route::get('/mfrg-in-progress-old', 'index')->name('mfrg.in.progress.old');
        Route::post('/mfrg-progresses/inline-update-by-sku', 'inlineUpdateBySku');
        Route::post('/mfrg-progresses/delete', 'deleteBySkus')->name('mfrg.progresses.delete');
        Route::post('/mfrg-progresses/restore', 'restoreBySkus')->name('mfrg.progresses.restore');
        Route::get('/mfrg-progresses/archived-count', 'archivedMfrgCount')->name('mfrg.progresses.archived-count');
        Route::post('/mfrg/bulk-update-delivery-date', 'bulkUpdateDeliveryDate')->name('mfrg.bulk-update-delivery-date');
        Route::get('/mfrg/all-suppliers-followup', 'getAllSuppliersFollowup')->name('mfrg.all-suppliers-followup');
        Route::post('/mfrg/update-supplier-next-followup', 'updateSupplierNextFollowup')->name('mfrg.update-supplier-next-followup');
        Route::get('/convert-currency', 'convert');
        Route::post('/ready-to-ship/insert', 'storeDataReadyToShip')->name('ready.to.ship.insert');

        Route::get('/mfrg-in-progress/new', 'newMfrgView')->name('mfrg.in.progress.new');
        Route::get('/mfrg-in-progress/data', 'getMfrgProgressData')->name('mfrg.in.progress.data');
        Route::post('/mfrg-in-progress/send-overdue-mail', 'sendOverdueMail')->name('mfrg.in.progress.send.overdue.mail');
        Route::get('/mfrg-in-progress/pre-mip-checklist', 'getPreMipChecklist')->name('mfrg.pre.mip.checklist.get');
        Route::post('/mfrg-in-progress/pre-mip-checklist', 'savePreMipChecklist')->name('mfrg.pre.mip.checklist.save');
        Route::post('/mfrg-in-progress/pre-mip-checklist/bulk', 'bulkSavePreMipChecklist')->name('mfrg.pre.mip.checklist.bulk');
    });

    Route::controller(MfrgProgressPoController::class)->group(function () {
        Route::post('/mfrg-progress-po/update', 'update')->name('mfrg.progress.po.update');
        Route::post('/mfrg-progress-po/bulk-update', 'bulkUpdate')->name('mfrg.progress.po.bulk-update');
    });

    // Follow-up History
    Route::controller(FollowUpHistoryController::class)->prefix('purchase-master/follow-up-history')->group(function () {
        Route::get('/', 'index')->name('follow.up.history');
        Route::get('/remarks', 'getRemarks')->name('follow.up.history.remarks');
        Route::get('/supplier/{supplierName}', 'getSupplierRemarks')->name('follow.up.history.supplier.remarks');
        Route::post('/store', 'store')->name('follow.up.history.store');
        Route::delete('/delete/{id}', 'destroy')->name('follow.up.history.delete');
    });

    // Ads Link
    Route::controller(AdsLinkController::class)->prefix('purchase-master/ads-link')->group(function () {
        Route::get('/', 'index')->name('ads.link.index');
        Route::get('/data', 'getData')->name('ads.link.data');
        Route::get('/parents', 'getParents')->name('ads.link.parents');
        Route::get('/filtered-skus', 'getFilteredSkus')->name('ads.link.filtered-skus');
        Route::get('/history', 'getHistory')->name('ads.link.history');
        Route::post('/linked-skus/add', 'addLinkedSku')->name('ads.link.linked-skus.add');
        Route::post('/linked-skus/bulk-link', 'bulkLinkSkus')->name('ads.link.linked-skus.bulk-link');
        Route::post('/linked-skus/remove', 'removeLinkedSku')->name('ads.link.linked-skus.remove');
        Route::post('/fields/list', 'saveListField')->name('ads.link.fields.list');
        Route::post('/fields/spl', 'saveSplField')->name('ads.link.fields.spl');
        Route::get('/campaigns', 'getCampaigns')->name('ads.link.campaigns');
        Route::post('/campaigns/link', 'linkCampaign')->name('ads.link.campaigns.link');
        Route::post('/campaigns/unlink', 'unlinkCampaign')->name('ads.link.campaigns.unlink');
        Route::post('/campaigns/merge', 'mergeKeywords')->name('ads.link.campaigns.merge');
    });

    // SKU Link LMP
    Route::controller(SkuLinkLmpController::class)->prefix('purchase-master/sku-link-lmp')->group(function () {
        Route::get('/', 'index')->name('sku.link.lmp.index');
        Route::get('/data', 'getData')->name('sku.link.lmp.data');
        Route::get('/parents', 'getParents')->name('sku.link.lmp.parents');
        Route::get('/lmp-data', 'getLmpData')->name('sku.link.lmp.lmp-data');
        Route::post('/linked-skus/add', 'addLinkedSku')->name('sku.link.lmp.linked-skus.add');
        Route::post('/linked-skus/bulk-link', 'bulkLinkSkus')->name('sku.link.lmp.linked-skus.bulk-link');
        Route::post('/linked-skus/remove', 'removeLinkedSku')->name('sku.link.lmp.linked-skus.remove');
        Route::post('/save-m', 'saveM')->name('sku.link.lmp.save-m');
        Route::post('/save-m-bulk', 'bulkSaveM')->name('sku.link.lmp.save-m-bulk');
        Route::get('/filtered-skus', 'getFilteredSkus')->name('sku.link.lmp.filtered-skus');
        Route::get('/history', 'getHistory')->name('sku.link.lmp.history');
    });

    // Legacy alias (old Link SKU path)
    Route::controller(SkuLinkLmpController::class)->prefix('purchase-master/link-sku')->group(function () {
        Route::get('/', 'index')->name('link.sku.index');
        Route::get('/data', 'getData')->name('link.sku.data');
        Route::get('/parents', 'getParents')->name('link.sku.parents');
        Route::get('/lmp-data', 'getLmpData')->name('link.sku.lmp-data');
        Route::post('/linked-skus/add', 'addLinkedSku')->name('link.sku.linked-skus.add');
        Route::post('/linked-skus/bulk-link', 'bulkLinkSkus')->name('link.sku.linked-skus.bulk-link');
        Route::post('/linked-skus/remove', 'removeLinkedSku')->name('link.sku.linked-skus.remove');
        Route::post('/save-m', 'saveM')->name('link.sku.save-m');
        Route::post('/save-m-bulk', 'bulkSaveM')->name('link.sku.save-m-bulk');
        Route::get('/filtered-skus', 'getFilteredSkus')->name('link.sku.filtered-skus');
        Route::get('/history', 'getHistory')->name('link.sku.history');
    });

    // Comparison
    Route::controller(ComparisonController::class)->prefix('purchase-master/comparison')->group(function () {
        Route::get('/', 'index')->name('comparison.index');
        Route::get('/sheet-view', 'sheetPage')->name('comparison.sheet.page');
        Route::get('/sheet-view-transposed', 'sheetTransposedPage')->name('comparison.sheet.transposed');
        Route::get('/data', 'getData')->name('comparison.data');
        Route::get('/parents', 'getParents')->name('comparison.parents');
        Route::post('/category/save', 'saveCategory')->name('comparison.category.save');
        Route::get('/category/suggest', 'suggestCategories')->name('comparison.category.suggest');
        Route::get('/suppliers-for-sku', 'suppliersForSku')->name('comparison.suppliers-for-sku');
        Route::get('/history', 'getHistory')->name('comparison.history');
        Route::get('/sheet', 'getSheet')->name('comparison.sheet.get');
        Route::get('/sheet/image', 'getSheetImage')->name('comparison.sheet.image');
        Route::post('/sheet/photo', 'uploadSheetPhoto')->name('comparison.sheet.photo');
        Route::post('/sheet/save', 'saveSheet')->name('comparison.sheet.save');
        Route::get('/purchase-description', 'purchaseDescription')->name('comparison.purchase-description');
        Route::post('/purchase-description', 'savePurchaseDescription')->name('comparison.purchase-description.save');
        Route::get('/specifications', 'specifications')->name('comparison.specifications');
        Route::post('/specifications', 'addSpecification')->name('comparison.specifications.add');
        Route::post('/specifications/rename', 'renameSpecification')->name('comparison.specifications.rename');
        Route::post('/specifications/merge', 'mergeSpecifications')->name('comparison.specifications.merge');
        Route::post('/sheet/import-google', 'importGoogleSheet')->name('comparison.sheet.import-google');
        Route::post('/sheet/sync-clink', 'syncFromClink')->name('comparison.sheet.sync-clink');
        Route::get('/shipping-slab-rate', 'shippingSlabRate')->name('comparison.shipping-slab-rate');
        Route::get('/lmp-rates', 'lmpRates')->name('comparison.lmp-rates');
        Route::post('/roi/save-cell', 'saveRoiCell')->name('comparison.roi.save-cell');
        Route::get('/qr-form/data', [\App\Http\Controllers\PurchaseMaster\ComparisonQuoteRequestController::class, 'data'])->name('comparison.qr.data');
        Route::get('/qr-form/suppliers', [\App\Http\Controllers\PurchaseMaster\ComparisonQuoteRequestController::class, 'suppliers'])->name('comparison.qr.suppliers');
        Route::post('/qr-form/ensure-suppliers', [\App\Http\Controllers\PurchaseMaster\ComparisonQuoteRequestController::class, 'ensureSuppliers'])->name('comparison.qr.ensure.suppliers');
        Route::get('/qr-form/draft', [\App\Http\Controllers\PurchaseMaster\ComparisonQuoteRequestController::class, 'draft'])->name('comparison.qr.draft');
        Route::post('/qr-form/send', [\App\Http\Controllers\PurchaseMaster\ComparisonQuoteRequestController::class, 'send'])->name('comparison.qr.send');
        Route::post('/qr-form/supplier-email', [\App\Http\Controllers\PurchaseMaster\ComparisonQuoteRequestController::class, 'saveSupplierEmail'])->name('comparison.qr.supplier-email');
        Route::post('/linked-skus/add', 'addLinkedSku')->name('comparison.linked-skus.add');
        Route::post('/linked-skus/bulk-link', 'bulkLinkSkus')->name('comparison.linked-skus.bulk-link');
        Route::post('/linked-skus/remove', 'removeLinkedSku')->name('comparison.linked-skus.remove');
    });

    // Purchase Specific (Spec column of every Purchase Comparison form)
    Route::controller(\App\Http\Controllers\PurchaseMaster\PurchaseSpecificController::class)->prefix('purchase-master/purchase-specific')->group(function () {
        Route::get('/', 'index')->name('purchase.specific.index');
        Route::get('/data', 'data')->name('purchase.specific.data');
        Route::post('/rename', 'rename')->name('purchase.specific.rename');
        Route::post('/merge', 'merge')->name('purchase.specific.merge');
        Route::post('/delete', 'destroy')->name('purchase.specific.delete');
        Route::post('/normalize-all', 'normalizeAll')->name('purchase.specific.normalize-all');
    });

    // Purchase Description (Tabulator; rows come from the CP Master data feed)
    Route::controller(\App\Http\Controllers\PurchaseMaster\PurchaseDescriptionController::class)->prefix('purchase-master/purchase-description')->group(function () {
        Route::get('/', 'index')->name('purchase.description.index');
        Route::get('/data', 'data')->name('purchase.description.data');
        Route::post('/save-bulk', 'saveBulk')->name('purchase.description.save-bulk');
    });

    // Purchase Specific Siblings (Tabulator; rows come from the CP Master data feed)
    Route::controller(\App\Http\Controllers\PurchaseMaster\PurchaseSpecificSiblingsController::class)->prefix('purchase-master/purchase-specific-siblings')->group(function () {
        Route::get('/', 'index')->name('purchase.specific.siblings.index');
        Route::get('/data', 'data')->name('purchase.specific.siblings.data');
        Route::post('/save', 'save')->name('purchase.specific.siblings.save');
        Route::post('/copy-specs', 'copySpecs')->name('purchase.specific.siblings.copy-specs');
    });

    // Ready To Ship
    Route::get('/ready-to-ship', [ReadyToShipController::class, 'index'])->name('ready.to.ship');
    Route::get('/ready-to-ship/packing-list-links', [ReadyToShipController::class, 'packingListLinksJson'])->name('ready.to.ship.packing.list.links');
    Route::get('/ready-to-ship/r2s-total', [ReadyToShipController::class, 'r2sTotal'])->name('ready.to.ship.r2s.total');
    Route::post('/ready-to-ship/inline-update-by-sku', [ReadyToShipController::class, 'inlineUpdateBySku']);
    Route::post('/ready-to-ship/revert-back-mfrg', [ReadyToShipController::class, 'revertBackMfrg']);
    Route::post('/ready-to-ship/move-to-transit', [ReadyToShipController::class, 'moveToTransit']);
    Route::post('/ready-to-ship/delete-items', [ReadyToShipController::class, 'deleteItems']);

    // China Load
    Route::get('/china-load', [ChinaLoadController::class, 'index'])->name('china.load');
    Route::post('/china-load/inline-update-by-sl', [ChinaLoadController::class, 'inlineUpdateBySl']);

    // China Inventory Followup (Tabulator: Image, Parent, SKU, Supplier)
    Route::get('/china-inventory-followup', [\App\Http\Controllers\PurchaseMaster\ChinaInventoryFollowupController::class, 'index'])->name('china.inventory.followup');
    Route::get('/china-inventory-followup/data', [\App\Http\Controllers\PurchaseMaster\ChinaInventoryFollowupController::class, 'data'])->name('china.inventory.followup.data');
    Route::post('/china-inventory-followup/store', [\App\Http\Controllers\PurchaseMaster\ChinaInventoryFollowupController::class, 'store'])->name('china.inventory.followup.store');
    Route::post('/china-inventory-followup/{id}/received', [\App\Http\Controllers\PurchaseMaster\ChinaInventoryFollowupController::class, 'markReceived'])->whereNumber('id')->name('china.inventory.followup.received');
    Route::get('/china-inventory-followup/{id}/history', [\App\Http\Controllers\PurchaseMaster\ChinaInventoryFollowupController::class, 'history'])->whereNumber('id')->name('china.inventory.followup.history');

    // On Sea Transit
    Route::get('/on-sea-transit', [OnSeaTransitController::class, 'index'])->name('on.sea.transit');
    Route::post('/on-sea-transit/inline-update-or-create', [OnSeaTransitController::class, 'inlineUpdateOrCreate']);
    Route::post('/on-sea-transit/sync-value', [OnSeaTransitController::class, 'syncValue']);
    Route::get('/on-sea-transit/details-history/{id}', [OnSeaTransitController::class, 'getDetailsHistory']);
    Route::post('/on-sea-transit/archive', [OnSeaTransitController::class, 'archive'])->name('on.sea.transit.archive');
    Route::post('/on-sea-transit/restore', [OnSeaTransitController::class, 'restore'])->name('on.sea.transit.restore');
    Route::post('/on-sea-transit/update-row', [OnSeaTransitController::class, 'updateRow'])->name('on.sea.transit.update-row');

    // On Road Transit
    Route::get('/on-road-transit', [OnRoadTransitController::class, 'index'])->name('on.road.transit');
    Route::post('/on-road-transit/inline-update-or-create', [OnRoadTransitController::class, 'inlineUpdateOrCreate']);

    // Transit Container Details
    Route::get('/transit-container-details', [TransitContainerDetailsController::class, 'index'])->name('transit.container.details');
    Route::get('/transit-container/next-tab-name', [TransitContainerDetailsController::class, 'nextTabName']);
    Route::post('/transit-container/add-tab', [TransitContainerDetailsController::class, 'addTab']);
    Route::post('/transit-container/save-row', [TransitContainerDetailsController::class, 'saveRow']);
    Route::post('/transit-container/dropdown-option', [TransitContainerDetailsController::class, 'addDropdownOption']);
    Route::post('/transit-container/sync-all-to-on-sea', [TransitContainerDetailsController::class, 'syncAllToOnSea']);
    Route::post('/upload-image', [TransitContainerDetailsController::class, 'uploadImage'])->name('transit.upload-image');
    Route::get('/transit-container-changes', [TransitContainerDetailsController::class, 'transitContainerChanges'])->name('transit.container.changes');
    Route::get('/transit-container-new', [TransitContainerDetailsController::class, 'transitContainerNew'])->name('transit.container.new');
    Route::post('/transit-container/save', [TransitContainerDetailsController::class, 'transitContainerStoreItems']);
    Route::post('/transit-container/delete', [TransitContainerDetailsController::class, 'deleteTransitItem']);
    Route::get('/transit-container/history', [TransitContainerDetailsController::class, 'getHistory']);

    Route::post('/inventory-warehouse/push', [InventoryWarehouseController::class, 'pushInventory'])->name('inventory.push');
    Route::post('/inventory-warehouse/push-single', [InventoryWarehouseController::class, 'pushSingleItem'])->name('inventory.push.single');
    Route::post('/inventory-warehouse/pull-shopify-inv', [InventoryWarehouseController::class, 'pullShopifyInventoryAfterPush'])->name('inventory.pull.shopify');
    Route::get('/inventory-warehouse', [InventoryWarehouseController::class, 'index'])->name('inventory.index');
    Route::get('/inventory-warehouse/check-pushed', [InventoryWarehouseController::class, 'checkPushed']);

    Route::get('/inventory-history', [InventoryHistoryController::class, 'index'])->name('inventory-history.index');
    Route::get('/inventory-history/get-data', [InventoryHistoryController::class, 'getData'])->name('inventory-history.get-data');
    Route::get('/inventory-history/get-stats', [InventoryHistoryController::class, 'getStats'])->name('inventory-history.get-stats');
    Route::post('/inventory-history/run-snapshot', [InventoryHistoryController::class, 'runSnapshot'])->name('inventory-history.run-snapshot');
    Route::get('/inventory-history/sku-rolling', [InventoryHistoryController::class, 'skuRollingHistory'])->name('inventory-history.sku-rolling');
    Route::post('/inventory-history/sku-tones', [InventoryHistoryController::class, 'skuTones'])->name('inventory-history.sku-tones');

    Route::get('/shopify-orders', [ShopifyOrdersController::class, 'index'])->name('shopify-orders.index');
    Route::get('/shopify-orders/get-data', [ShopifyOrdersController::class, 'getData'])->name('shopify-orders.get-data');
    Route::get('/shopify-orders/get-stats', [ShopifyOrdersController::class, 'getStats'])->name('shopify-orders.get-stats');

    Route::controller(ArrivedContainerController::class)->group(function () {
        Route::get('/arrived/container', 'index')->name('arrived.container');
        Route::post('/arrived/container/push', 'pushArrivedContainer');
        Route::post('/arrived/container/save-row', 'saveArrivedRow');
        Route::get('/arrived/container/history', 'getHistory');
        Route::get('/arrived/container/summary', 'containerSummary')->name('container.summary');
    });

    Route::controller(QcContainerController::class)->group(function () {
        Route::get('/qc/container', 'index')->name('qc.container');
        Route::get('/qc/container/specs', 'getSpecs')->name('qc.container.specs');
        Route::post('/qc/container/audit', 'saveAudit')->name('qc.container.audit');
        Route::post('/qc/container/action', 'addAction')->name('qc.container.action');
    });

    Route::controller(PricingContainerController::class)->group(function () {
        Route::get('/pricing/container', 'index')->name('pricing.container');
        Route::post('/pricing/container/save-po', 'savePo')->name('pricing.container.save-po');
        Route::post('/pricing/container/save-approval', 'saveApproval')->name('pricing.container.save-approval');
    });

    Route::controller(InvVerifyContainerController::class)->group(function () {
        Route::get('/inv-verify/container', 'index')->name('inv.verify.container');
        Route::post('/inv-verify/container/save-cartons', 'saveCartons')->name('inv.verify.container.save-cartons');
        Route::post('/inv-verify/container/save-discrepancy', 'saveDiscrepancy')->name('inv.verify.container.save-discrepancy');
        Route::post('/inv-verify/container/action', 'addAction')->name('inv.verify.container.action');
    });

    Route::controller(QualityEnhanceController::class)->group(function () {
        Route::get('/quality-enhance/list', 'index')->name('quality.enhance');
        Route::post('/quality-enhance/get-parent', 'getParentFromSKU')->name('quality.enhance.getParent');
        Route::get('/quality-enhance/data', 'getData')->name('quality.enhance.data');
        Route::post('/quality-enhance/save', 'saveQualityEnhance')->name('quality.enhance.save');
        Route::post('/quality-enhance/update', 'update')->name('quality.enhance.update');
        Route::post('/quality-enhance/upsert-by-sku', 'upsertBySku')->name('quality.enhance.upsertBySku');
    });

    Route::controller(ContainerPlanningController::class)->group(function () {
        Route::get('/container-planning', 'index')->name('container.planning');
        Route::get('/container-planning/data', 'getContainerPlannings')->name('container.planning.data');
        Route::get('/container-planning/po-details/{id}', 'getPoDetails');
        Route::post('/container-planning/save', 'saveContainerPlanning')->name('container.planning.save');
        Route::post('/container-planning/delete', 'deleteContainerPlanning')->name('container.planning.delete');
    });

    Route::controller(\App\Http\Controllers\PurchaseMaster\ContainerQuotationController::class)->group(function () {
        Route::get('/quotations-container', 'index')->name('container.quotations');
        Route::get('/quotations-container/data', 'data')->name('container.quotations.data');
        Route::post('/quotations-container/save', 'save')->name('container.quotations.save');
        Route::post('/quotations-container/quotes', 'saveQuotes')->name('container.quotations.quotes.save');
        Route::post('/quotations-container/quotes/screenshot', 'uploadScreenshot')->name('container.quotations.quotes.screenshot.upload');
        Route::get('/quotations-container/quotes/{id}/screenshot', 'screenshot')->whereNumber('id')->name('container.quotations.quotes.screenshot');
        Route::post('/quotations-container/quotes/update', 'updateQuote')->name('container.quotations.quotes.update');
        Route::post('/quotations-container/approve', 'approve')->name('container.quotations.approve');
        Route::post('/quotations-container/clear', 'clear')->name('container.quotations.clear');
        Route::post('/quotations-container/hide', 'hide')->name('container.quotations.hide');
    });

    Route::controller(\App\Http\Controllers\PurchaseMaster\ContainerQuoteRequestController::class)->group(function () {
        Route::get('/quotations-container/forwarders', 'forwarders')->name('container.quotations.forwarders');
        Route::post('/quotations-container/forwarders', 'saveForwarder')->name('container.quotations.forwarders.save');
        Route::post('/quotations-container/forwarders/update', 'updateForwarder')->name('container.quotations.forwarders.update');
        Route::post('/quotations-container/forwarders/selection', 'saveSelection')->name('container.quotations.forwarders.selection');
        Route::get('/quotations-container/forwarders/selected', 'selectedForwarders')->name('container.quotations.forwarders.selected');
        Route::get('/quotations-container/drafts', 'drafts')->name('container.quotations.drafts');
        Route::post('/quotations-container/drafts', 'saveDraft')->name('container.quotations.drafts.save');
        Route::post('/quotations-container/drafts/delete', 'deleteDraft')->name('container.quotations.drafts.delete');
        Route::post('/quotations-container/drafts/select', 'selectDraft')->name('container.quotations.drafts.select');
        Route::get('/quotations-container/history', 'history')->name('container.quotations.history');
        Route::post('/quotations-container/history', 'saveHistory')->name('container.quotations.history.save');
        Route::post('/quotations-container/history/delete', 'deleteHistory')->name('container.quotations.history.delete');
        Route::get('/quotations-container/mail-text', 'getText')->name('container.quotations.text');
        Route::post('/quotations-container/mail-text', 'saveText')->name('container.quotations.text.save');
        Route::get('/quotations-container/form-data', 'formData')->name('container.quotations.form.data');
        Route::get('/quotations-container/mail-preview', 'preview')->name('container.quotations.preview');
        Route::get('/quotations-container/request-draft', 'requestDraft')->name('container.quotations.request.draft');
        Route::post('/quotations-container/send-draft', 'sendDraft')->name('container.quotations.send.draft');
        Route::post('/quotations-container/send', 'send')->name('container.quotations.send');
        Route::post('/quotations-container/ack-change', 'acknowledgeChange')->name('container.quotations.ack');
    });

    // api data view routes
    Route::get('/shopify/products', [ShopifyController::class, 'getProducts']);

    // data save routes
    Route::post('/product_master/store', [ProductMasterController::class, 'store'])->name('product_master.store');
    Route::post('/product_master/duplicate', [ProductMasterController::class, 'duplicateSku'])->name('product_master.duplicate');
    Route::post('/product_master/update-field', [ProductMasterController::class, 'updateField'])->name('product_master.update-field');
    Route::post('/product_master/update-verified', [ProductMasterController::class, 'updateVerified'])->name('product_master.update-verified');
    Route::post('/product_master/update-verified-bulk', [ProductMasterController::class, 'updateVerifiedBulk'])->name('product_master.update-verified-bulk');
    Route::post('/product-master/import', [ProductMasterController::class, 'import'])->name('product_master.import');
    Route::post('/product-master/bulk-update-all', [ProductMasterController::class, 'bulkUpdateAll'])->name('product_master.bulk_update_all');
    Route::post('/product-master/restore-bulk-update', [ProductMasterController::class, 'restoreBulkUpdate'])->name('product_master.restore_bulk_update');
    Route::get('/product-master/download-template', [ProductMasterController::class, 'downloadTemplate'])->name('product_master.download_template');
    Route::post('/product-master/batch-update', [ProductMasterController::class, 'batchUpdate']);
    Route::get('/product-master/cp-history', [\App\Http\Controllers\ProductMaster\CpController::class, 'history'])->name('product_master.cp.history');
    Route::get('/product-master/cp-chart', [\App\Http\Controllers\ProductMaster\CpController::class, 'chart'])->name('product_master.cp.chart');
    Route::get('/product-master/cp-all-history', [\App\Http\Controllers\ProductMaster\CpController::class, 'allHistory'])->name('product_master.cp.all_history');
    Route::post('/product-master/cp-update', [\App\Http\Controllers\ProductMaster\CpController::class, 'update'])->name('product_master.cp.update');
    Route::post('/product-master/cp-approve', [\App\Http\Controllers\ProductMaster\CpController::class, 'approve'])->name('product_master.cp.approve');
    Route::post('/product-master/cp-unarchive', [\App\Http\Controllers\ProductMaster\CpController::class, 'unarchive'])->name('product_master.cp.unarchive');
    Route::post('/channel_master/store', [ChannelMasterController::class, 'store'])->name('channel_master.store');
    Route::post('/channel-master/update-sheet-link', [ChannelMasterController::class, 'updateSheetLink']);
    Route::post('/channels-master/toggle-flag', [ChannelMasterController::class, 'toggleCheckboxFlag']);
    Route::post('/channels-master/variation-type', [\App\Http\Controllers\Channels\ChannelVariationTypeController::class, 'save'])->name('channels.master.variation.type');
    Route::post('/channels-master/executive', [\App\Http\Controllers\Channels\ChannelExecutiveController::class, 'save'])->name('channels.master.executive');
    Route::post('/update-channel-type', [ChannelMasterController::class, 'updateType']);
    Route::post('/update-channel-percentage', [ChannelMasterController::class, 'updatePercentage']);

    // data update routes
    Route::post('/channel_master/update', [ChannelMasterController::class, 'update']);
    Route::post('/channel_master/update-name-type', [ChannelMasterController::class, 'updateNameAndType'])->name('channel_master.update_name_type');

    // data delete routes
    Route::delete('/product_master/delete', [ProductMasterController::class, 'destroy'])->name('product_master.destroy');

    // data archive routes
    // Route::post('/product_master/archive', [ProductMasterController::class, 'archive']);
    Route::get('/product_master/archived', [ProductMasterController::class, 'getArchived']);
    Route::post('/product_master/restore', [ProductMasterController::class, 'restore']);

    // reverb update
    Route::post('/update-reverb-column', [ReverbController::class, 'updateReverbColumn']);

    Route::post('/product-master/import-from-sheet', [ProductMasterController::class, 'importFromSheet']);
    Route::post('/product-master/sync-website-prices', [ProductMasterController::class, 'syncWebsitePrices'])->name('product_master.sync_website_prices');

    // amazon db save routes
    Route::post('/amazon/save-nr', [OverallAmazonController::class, 'saveNrToDatabase']);
    Route::post('/amazon/save-variation', [OverallAmazonController::class, 'saveVariationToDatabase']);
    Route::post('/amazon/update-listed-live', [OverallAmazonController::class, 'updateListedLive']);

    Route::post('/amazon/save-sprice', [OverallAmazonController::class, 'saveSpriceToDatabase'])->name('amazon.save-sprice');
    Route::post('/save-bid-cap', [OverallAmazonController::class, 'saveBidCap'])->name('amazon.save-bid-cap');

    Route::get('/movement-pricing-master', [MovementPricingMaster::class, 'MovementPricingMaster']);
    Route::get('/pricing-analysis-data-views', [MovementPricingMaster::class, 'getViewPricingAnalysisData']);
    Route::post('/pricing-master/save', [MovementPricingMaster::class, 'save']);

    Route::get('/ads-pricing-master', [AdsMasterController::class, 'adsMaster']);
    Route::get('/ads-pricing-analysis-data-views', [AdsMasterController::class, 'getViewPricingAnalysisData']);
    Route::post('/pricing-master/save', [AdsMasterController::class, 'save']);

    // "Save and Apply" on every pricing page: write S PRC in a detached server process (page may close).
    Route::post('/background-sprice-save', [\App\Http\Controllers\BackgroundSpriceSaveController::class, 'enqueue'])->name('background.sprice.save');
    Route::get('/background-sprice-save/{id}', [\App\Http\Controllers\BackgroundSpriceSaveController::class, 'status'])->name('background.sprice.status');

    // Per-channel PRMT%/CPN%/DSC%/Appr/Push Prc (not amazon_data_view)
    Route::post('/channel-promo-pricing/save', [ChannelPromoPricingController::class, 'save'])->name('channel.promo.pricing.save');
    Route::get('/channel-promo-pricing/{channel}/dil-prmt', [ChannelPromoPricingController::class, 'dilPrmtRules'])->name('channel.promo.dil-prmt.get');
    Route::post('/channel-promo-pricing/{channel}/dil-prmt', [ChannelPromoPricingController::class, 'saveDilPrmtRules'])->name('channel.promo.dil-prmt.save');
    Route::get('/channel-promo-pricing/{channel}/dil-bump', [ChannelPromoPricingController::class, 'dilBumpRules'])->name('channel.promo.dil-bump.get');
    Route::post('/channel-promo-pricing/{channel}/dil-bump', [ChannelPromoPricingController::class, 'saveDilBumpRules'])->name('channel.promo.dil-bump.save');
    Route::get('/channel-promo-pricing/{channel}/cvr-cpn', [ChannelPromoPricingController::class, 'cvrCpnRules'])->name('channel.promo.cvr-cpn.get');
    Route::post('/channel-promo-pricing/{channel}/cvr-cpn', [ChannelPromoPricingController::class, 'saveCvrCpnRules'])->name('channel.promo.cvr-cpn.save');
    Route::get('/channel-promo-pricing/{channel}/cvr-up-dn', [ChannelPromoPricingController::class, 'cvrUpDnRules'])->name('channel.promo.cvr-up-dn.get');
    Route::post('/channel-promo-pricing/{channel}/cvr-up-dn', [ChannelPromoPricingController::class, 'saveCvrUpDnRules'])->name('channel.promo.cvr-up-dn.save');
    Route::get('/channel-promo-pricing/{channel}/zero-sold-prc', [ChannelPromoPricingController::class, 'zeroSoldPrcRules'])->name('channel.promo.zero-sold-prc.get');
    Route::post('/channel-promo-pricing/{channel}/zero-sold-prc', [ChannelPromoPricingController::class, 'saveZeroSoldPrcRules'])->name('channel.promo.zero-sold-prc.save');
    Route::get('/channel-promo-pricing/{channel}/dil-sgroi', [ChannelPromoPricingController::class, 'dilSgroiRules'])->name('channel.promo.dil-sgroi.get');
    Route::post('/channel-promo-pricing/{channel}/dil-sgroi', [ChannelPromoPricingController::class, 'saveDilSgroiRules'])->name('channel.promo.dil-sgroi.save');
    Route::get('/marketplace-percentage', [MarketplacePercentageController::class, 'index'])->name('marketplace.percentage');
    Route::post('/marketplace-percentage', [MarketplacePercentageController::class, 'store'])->name('marketplace.percentage.store');
    Route::post('/marketplace-percentage/{id}', [MarketplacePercentageController::class, 'update'])->name('marketplace.percentage.update');
    Route::delete('/marketplace-percentage/{id}', [MarketplacePercentageController::class, 'destroy'])->name('marketplace.percentage.destroy');
    Route::get('/master-dil-rules', [MasterDilRuleController::class, 'index'])->name('master.dil.rules');
    Route::get('/master-dil-rules/data', [MasterDilRuleController::class, 'data'])->name('master.dil.rules.data');
    Route::post('/master-dil-rules', [MasterDilRuleController::class, 'save'])->name('master.dil.rules.save');
    Route::get('/channel-promo-pricing/{channel}/dil-groi', [ChannelPromoPricingController::class, 'dilGroiRules'])->name('channel.promo.dil-groi.get');
    Route::post('/channel-promo-pricing/{channel}/dil-groi', [ChannelPromoPricingController::class, 'saveDilGroiRules'])->name('channel.promo.dil-groi.save');
    Route::post('/channel-promo-pricing/{channel}/dil-groi/save-all', [ChannelPromoPricingController::class, 'saveDilGroiRulesAll'])->name('channel.promo.dil-groi.save-all');
    Route::get('/channel-promo-pricing/{channel}/dil-groi-history', [ChannelPromoPricingController::class, 'dilGroiSlabHistory'])->name('channel.promo.dil-groi.history');
    Route::get('/channel-promo-pricing/{channel}/ship-slabs', [ChannelPromoPricingController::class, 'shipSlabs'])->name('channel.promo.ship-slabs');
    Route::get('/channel-promo-pricing/{channel}/std-prc-vs-dil', [ChannelPromoPricingController::class, 'stdPrcVsDilRules'])->name('channel.promo.std-prc.get');
    Route::post('/channel-promo-pricing/{channel}/std-prc-vs-dil', [ChannelPromoPricingController::class, 'saveStdPrcVsDilRules'])->name('channel.promo.std-prc.save');
    Route::get('/channel-promo-pricing/{channel}/std-prc-vs-dil-history', [ChannelPromoPricingController::class, 'stdPrcVsDilHistory'])->name('channel.promo.std-prc.history');
    Route::post('/channel-promo-pricing/{channel}/std-prc-vs-dil-history', [ChannelPromoPricingController::class, 'saveStdPrcVsDilHistory'])->name('channel.promo.std-prc.history.save');
    Route::get('/channel-promo-pricing/{channel}/gt-sold-prc', [ChannelPromoPricingController::class, 'gtSoldPrcRules'])->name('channel.promo.gt-sold-prc.get');
    Route::post('/channel-promo-pricing/{channel}/gt-sold-prc', [ChannelPromoPricingController::class, 'saveGtSoldPrcRules'])->name('channel.promo.gt-sold-prc.save');
    Route::get('/channel-promo-pricing/{channel}/page-reload-push', [ChannelPromoPricingController::class, 'pageReloadPushSetting'])->name('channel.promo.page-reload-push.get');
    Route::post('/channel-promo-pricing/{channel}/page-reload-push', [ChannelPromoPricingController::class, 'savePageReloadPushSetting'])->name('channel.promo.page-reload-push.save');
    Route::get('/channel-promo-pricing/{channel}/sprice-active-rule', [ChannelPromoPricingController::class, 'spriceActiveRule'])->name('channel.promo.sprice-active-rule.get');
    Route::post('/channel-promo-pricing/{channel}/sprice-active-rule', [ChannelPromoPricingController::class, 'saveSpriceActiveRule'])->name('channel.promo.sprice-active-rule.save');
    Route::get('/channel-promo-pricing/{channel}/rule-apply-status', [ChannelPromoPricingController::class, 'ruleApplyStatus'])->name('channel.promo.rule-apply-status');
    Route::get('/channel-promo-pricing/{channel}/ignore-neg-snroi', [ChannelPromoPricingController::class, 'ignoreNegSnroiSetting'])->name('channel.promo.ignore-neg-snroi.get');
    Route::post('/channel-promo-pricing/{channel}/ignore-neg-snroi', [ChannelPromoPricingController::class, 'saveIgnoreNegSnroiSetting'])->name('channel.promo.ignore-neg-snroi.save');
    Route::post('/channel-push-sprice/{channel}', [ChannelPromoPricingController::class, 'queuePushSprice'])->name('channel.push-sprice.queue');
    Route::get('/channel-push-sprice/{channel}/status', [ChannelPromoPricingController::class, 'pushSpriceJobStatus'])->name('channel.push-sprice.status');
    Route::post('/channel-push-sprice/{channel}/cancel', [ChannelPromoPricingController::class, 'cancelPushSprice'])->name('channel.push-sprice.cancel');
    Route::post('/channel-push-sprice/{channel}/pull', [ChannelPromoPricingController::class, 'pullPushedPrices'])->name('channel.push-sprice.pull');
    Route::post('/channel-push-prmt/{channel}', [ChannelPromoPricingController::class, 'queuePushPrmt'])->name('channel.push-prmt.queue');
    Route::get('/channel-push-prmt/{channel}/status', [ChannelPromoPricingController::class, 'pushPrmtJobStatus'])->name('channel.push-prmt.status');
    Route::post('/channel-push-prmt/{channel}/cancel', [ChannelPromoPricingController::class, 'cancelPushPrmt'])->name('channel.push-prmt.cancel');
    Route::post('/channel-push-cpn/{channel}', [ChannelPromoPricingController::class, 'queuePushCpn'])->name('channel.push-cpn.queue');
    Route::get('/channel-push-cpn/{channel}/status', [ChannelPromoPricingController::class, 'pushCpnJobStatus'])->name('channel.push-cpn.status');
    Route::post('/channel-push-cpn/{channel}/cancel', [ChannelPromoPricingController::class, 'cancelPushCpn'])->name('channel.push-cpn.cancel');
    Route::post('/channel-end-sales/{channel}', [ChannelPromoPricingController::class, 'endAllSales'])->name('channel.end-sales');
    Route::post('/channel-end-coupons/{channel}', [ChannelPromoPricingController::class, 'endAllCoupons'])->name('channel.end-coupons');
    Route::post('/channel-apply-sprice-tpromo/{channel}', [ChannelPromoPricingController::class, 'applySpriceFromTPromo'])->name('channel.apply-sprice-tpromo');

    // ebay db save routes
    Route::post('/ebay/save-nr', [EbayController::class, 'saveNrToDatabase']);
    Route::post('/ebay/update-listed-live', [EbayController::class, 'updateListedLive']);
    Route::post('/ebay-one/save-sprice', [EbayController::class, 'saveSpriceToDatabase'])->name('ebay-one.save-sprice');
    Route::post('/ebay-clear-sprice', [EbayController::class, 'clearEbaySprice']);
    Route::post('/ebay/save-sprice', [EbayTwoController::class, 'saveSpriceToDatabase'])->name('ebay.save-sprice');

    Route::get('/listing_ebay/drafts', [ListingEbayController::class, 'getDrafts']);
    Route::post('/listing_ebay/create-draft', [ListingEbayController::class, 'createDraft']);
    Route::post('/listing_ebay/publish-draft', [ListingEbayController::class, 'publishDraft']);
    Route::post('/listing_ebay/delete-listing', [ListingEbayController::class, 'deleteListing']);
    Route::post('/listing_ebay/relist', [ListingEbayController::class, 'relistListing']);
    Route::post('/listing_ebay/save-status', [ListingEbayController::class, 'updateStatus']);
    Route::post('/listing_ebay/update-status', [ListingEbayController::class, 'updateStatus']);
    Route::post('/ebay-zero/reason-action/update', [EbayZeroController::class, 'updateReasonAction']);
    Route::post('/ebay-low-visibility/reason-action/update', [EbayLowVisibilityController::class, 'updateReasonAction']);
    // Shopify B2C route
    Route::post('/shopifyb2c/save-nr', [Shopifyb2cController::class, 'saveNrToDatabase']);
    Route::post('/shopifyb2c/update-listed-live', [Shopifyb2cController::class, 'updateListedLive']);
    Route::post('/shopify/save-sprice', [Shopifyb2cController::class, 'saveSpriceToDatabase']);
    Route::get('/shopify-pricing-cvr', [Shopifyb2cController::class, 'shopifyPricingCvr']);

    Route::post('/shopifyb2c-zero/reason-action/update', [Shopifyb2cZeroController::class, 'updateReasonAction']);
    Route::post('/shopifyb2c-low-visibility/reason-action/update', [Shopifyb2cLowVisibilityController::class, 'updateReasonAction']);

    // Macy route
    Route::post('/macy/save-nr', [MacyController::class, 'saveNrToDatabase']);
    Route::post('/macys/save-sprice', [MacyController::class, 'saveSpriceToDatabase'])->name('macy.save-sprice');
    Route::post('/macy/update-listed-live', [MacyController::class, 'updateListedLive']);
    Route::post('/macy-zero/reason-action/update', [MacyZeroController::class, 'updateReasonAction']);
    // Newegg B2C route
    Route::get('/listing-audit-neweggb2c', [ListingAuditNeweggb2cController::class, 'listingAuditNeweggb2c'])->name('listing.audit.neweggb2c');
    Route::get('/listing_audit_neweggb2c/view-data', [ListingAuditNeweggb2cController::class, 'getViewListingAuditNeweggb2cData']);
    Route::post('/neweggb2c/save-nr', [Neweggb2cController::class, 'saveNrToDatabase']);
    Route::post('/listing_audit_neweggb2c/save-na', [ListingAuditNeweggb2cController::class, 'saveAuditToDatabase']);
    Route::post('/neweggb2c-zero/reason-action/update', [Neweggb2cZeroController::class, 'updateReasonAction']);
    Route::post('/neweggb2c-low-visibility/reason-action/update', [Neweggb2cLowVisibilityController::class, 'updateReasonAction']);

    // Wayfaire route
    Route::post('/wayfair/save-nr', [WayfairController::class, 'saveNrToDatabase'])->name('wayfair.save.nr');
    Route::post('/wayfair/update-listed-live', [WayfairController::class, 'updateListedLive']);
    // Reverb route
    Route::post('/reverb/save-nr', [ReverbController::class, 'saveNrToDatabase']);
    Route::post('/reverb/update-listed-live', [ReverbController::class, 'updateListedLive']);
    Route::post('/reverb-data/import', [ReverbController::class, 'importReverbAnalytics'])->name('reverb.analytics.import');
    Route::get('/reverb-data/export', [ReverbController::class, 'exportReverbAnalytics'])->name('reverb.analytics.export');
    Route::get('/reverb-data/sample', [ReverbController::class, 'downloadSample'])->name('reverb.analytics.sample');

    // Temu route
    Route::post('/temu/save-nr', [TemuController::class, 'saveNrToDatabase']);
    Route::post('/temu/update-listed-live', [TemuController::class, 'updateListedLive']);
    Route::post('/temu-zero/reason-action/update', [TemuZeroController::class, 'updateReasonAction']);
    Route::post('/temu-low-visibility/reason-action/update', [TemuLowVisibilityController::class, 'updateReasonAction']);

    // aliExpress route
    Route::get('/listing-aliexpress', [ListingAliexpressController::class, 'listingAliexpress'])->name('listing.aliexpress');
    Route::get('/listing_aliexpress/view-data', [ListingAliexpressController::class, 'getViewListingAliexpressData']);
    Route::post('/listing_aliexpress/save-status', [ListingAliexpressController::class, 'saveStatus']);
    Route::post('/listing_aliexpress/import', [ListingAliexpressController::class, 'import'])->name('listing_aliexpress.import');
    Route::get('/listing_aliexpress/export', [ListingAliexpressController::class, 'export'])->name('listing_aliexpress.export');
    Route::get('/listing_aliexpress/sample', [ListingAliexpressController::class, 'downloadSample'])->name('listing_aliexpress.sample');

    Route::get('aliexpressAnalysis', action: [AliexpressController::class, 'overallAliexpress']);
    Route::get('/aliexpress/view-data', [AliexpressController::class, 'getViewAliexpressData']);
    // Route::post('/update-all-aliexpress-skus', [AliexpressController::class, 'updateAllaliexpressSkus']);
    Route::post('/aliexpress/save-nr', [AliexpressController::class, 'saveNrToDatabase']);
    Route::post('/aliexpress/update-listed-live', [AliexpressController::class, 'updateListedLive']);
    Route::post('/aliexpress-analytics/import', [AliexpressController::class, 'importAliexpressAnalytics'])->name('aliexpress.analytics.import');
    Route::get('/aliexpress-analytics/export', [AliexpressController::class, 'exportAliexpressAnalytics'])->name('aliexpress.analytics.export');
    Route::get('/aliexpress-analytics/sample', [AliexpressController::class, 'downloadSample'])->name('aliexpress.analytics.sample');

    // Aliexpress Daily Data routes
    Route::post('/aliexpress/upload-daily-data', [AliexpressController::class, 'uploadDailyDataChunk'])->name('aliexpress.upload.daily.data');
    Route::post('/aliexpress/upload-daily-data-l60', [AliexpressController::class, 'uploadDailyDataL60Chunk'])->name('aliexpress.upload.daily.data.l60');
    Route::get('/aliexpress/daily-data', [AliexpressController::class, 'getDailyData'])->name('aliexpress.get.daily.data');
    Route::get('/aliexpress/l60-sales', [AliexpressController::class, 'getL60Sales'])->name('aliexpress.get.l60.sales');
    Route::get('/aliexpress/tabulator-badges', [AliexpressController::class, 'getTabulatorBadgeStats'])->name('aliexpress.tabulator.badges');
    Route::post('/aliexpress/sync-daily-orders', [AliexpressController::class, 'syncTabulatorOrdersFromApi'])->name('aliexpress.sync.daily.orders');
    Route::get('/aliexpress-tabulator', [AliexpressController::class, 'aliexpressTabulatorView'])->name('aliexpress.tabulator.view');
    Route::get('/aliexpress-lmp', [AliexpressController::class, 'aliexpressLmpPage'])->name('aliexpress.lmp');
    Route::get('/aliexpress-lmp/data', [AliexpressController::class, 'getAliexpressLmpData'])->name('aliexpress.lmp.data');
    Route::post('/aliexpress-lmp/upload', [AliexpressController::class, 'uploadAliexpressLmp'])->name('aliexpress.lmp.upload');
    Route::post('/aliexpress-lmp/save', [AliexpressController::class, 'saveAliexpressLmp'])->name('aliexpress.lmp.save');
    Route::get('/aliexpress-lmp/sample', [AliexpressController::class, 'downloadAliexpressLmpSample'])->name('aliexpress.lmp.sample');
    // AliExpress Listing Variation Verify — listings from aliexpress_pricing_prices (/aliexpress-pricing)
    Route::get('/aliexpress-listing-variation-verify', [AliexpressListingVariationVerifyController::class, 'index'])->name('aliexpress.listing.variation.verify');
    Route::get('/aliexpress-listing-variation-verify/data', [AliexpressListingVariationVerifyController::class, 'data'])->name('aliexpress.listing.variation.verify.data');
    Route::post('/aliexpress-listing-variation-verify/pull-listings', [AliexpressListingVariationVerifyController::class, 'pullListings'])->name('aliexpress.listing.variation.verify.pull');

    Route::get('/alibaba-bundle-discount', [\App\Http\Controllers\MarketPlace\AlibabaBundleDiscountController::class, 'index'])->name('alibaba.bundle-discount');
    Route::get('/alibaba-bundle-discount/rule', [\App\Http\Controllers\MarketPlace\AlibabaBundleDiscountController::class, 'rule'])->name('alibaba.bundle-discount.rule');
    Route::post('/alibaba-bundle-discount/rule', [\App\Http\Controllers\MarketPlace\AlibabaBundleDiscountController::class, 'save'])->name('alibaba.bundle-discount.rule.save');
    Route::get('/alibaba-analytics', [AlibabaAnalyticsController::class, 'index'])->name('alibaba.analytics');
    Route::get('/alibaba-analytics/data', [AlibabaAnalyticsController::class, 'data'])->name('alibaba.analytics.data');
    Route::get('/alibaba-analytics/export', [AlibabaAnalyticsController::class, 'exportCsv'])->name('alibaba.analytics.export');
    Route::get('/alibaba-analytics/column-visibility', [AlibabaAnalyticsController::class, 'getColumnVisibility'])->name('alibaba.analytics.column.get');
    Route::post('/alibaba-analytics/column-visibility', [AlibabaAnalyticsController::class, 'setColumnVisibility'])->name('alibaba.analytics.column.set');
    Route::post('/alibaba-analytics/save-sprice', [AlibabaAnalyticsController::class, 'saveSprice'])->name('alibaba.analytics.save.sprice');
    Route::post('/alibaba-analytics/push-price', [AlibabaAnalyticsController::class, 'pushPrice'])->name('alibaba.analytics.push.price');
    Route::post('/alibaba-analytics/claim-daily-push', [AlibabaAnalyticsController::class, 'claimDailyPush'])->name('alibaba.analytics.claim.daily.push');
    Route::post('/alibaba-analytics/sync', [AlibabaAnalyticsController::class, 'sync'])->name('alibaba.analytics.sync');

    Route::get('/aliexpress-pricing', [AliexpressController::class, 'aliexpressPricingView'])->name('aliexpress.pricing.view');
    Route::get('/aliexpress/pricing-data', [AliexpressController::class, 'getPricingData'])->name('aliexpress.pricing.data');
    Route::post('/aliexpress/pricing-sync-api', [AliexpressController::class, 'syncPricingFromApi'])->name('aliexpress.pricing.sync.api');
    Route::post('/aliexpress/pricing-push-price', [AliexpressController::class, 'pushPricingPrice'])->name('aliexpress.pricing.push');
    // 0 Sold Automation (price cut for SKUs with no sale in 30 days): settings + live status for the pricing page
    // Best Buy + Macy's 0 Sold Automation (Mirakl discount price): /bestbuy-zero-sold-automation, /macys-zero-sold-automation
    Route::get('/{channel}-zero-sold-automation', [\App\Http\Controllers\MarketPlace\MiraklZeroSoldAutomationController::class, 'status'])
        ->whereIn('channel', ['bestbuy', 'macys', 'shein', 'reverb'])->name('mirakl.zero.sold.status');
    Route::post('/{channel}-zero-sold-automation', [\App\Http\Controllers\MarketPlace\MiraklZeroSoldAutomationController::class, 'save'])
        ->whereIn('channel', ['bestbuy', 'macys', 'shein', 'reverb'])->name('mirakl.zero.sold.save');
    Route::get('/aliexpress-zero-sold-automation', [AliexpressController::class, 'zeroSoldAutomationStatus'])->name('aliexpress.zero.sold.status');
    Route::post('/aliexpress-zero-sold-automation', [AliexpressController::class, 'saveZeroSoldAutomation'])->name('aliexpress.zero.sold.save');
    Route::post('/aliexpress/save-sprice', [AliexpressController::class, 'saveSpriceUpdates'])->name('aliexpress.pricing.save.sprice');
    Route::post('/aliexpress/save-links', [AliexpressController::class, 'saveLinks'])->name('aliexpress.pricing.save.links');
    Route::get('/aliexpress/badge-chart-data', [AliexpressController::class, 'badgeChartData'])->name('aliexpress.badge.chart');
    Route::post('/aliexpress-column-visibility', [AliexpressController::class, 'saveAliexpressColumnVisibility'])->name('aliexpress.save.column.visibility');
    Route::get('/aliexpress-column-visibility', [AliexpressController::class, 'getAliexpressColumnVisibility'])->name('aliexpress.get.column.visibility');

    // LQS Master (Active Channel image + channel)
    Route::get('/lqs-master', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'lqsMasterView'])->name('lqs.master.view');
    Route::get('/lqs-master/data', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'getLqsMasterData'])->name('lqs.master.data');
    Route::get('/lqs-master/lqs-chart/{channel}', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'getLqsMasterChart'])->name('lqs.master.chart');

    // LQS Data
    Route::get('/lqs-data', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'lqsDataView'])->name('lqs.data.view');
    Route::get('/lqs/data', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'getLqsData'])->name('lqs.data');
    Route::get('/lqs/badge-chart-data', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'badgeChartData'])->name('lqs.badge.chart');

    // LQS Amz
    Route::get('/lqs-amz', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'lqsAmzView'])->name('lqs.amz.view');
    Route::get('/lqs/amz/data', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'getLqsAmzData'])->name('lqs.amz.data');
    Route::get('/lqs/amz/badge-chart-data', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'lqsAmzBadgeChartData'])->name('lqs.amz.badge.chart');
    Route::post('/lqs/amz/refresh-jungle-scout', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'refreshJungleScoutData'])->name('lqs.amz.refresh.js');
    Route::post('/lqs/amz/api-sync', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'startAmzApiSync'])->name('lqs.amz.api.sync');
    Route::get('/lqs/amz/api-sync/status', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'amzApiSyncStatus'])->name('lqs.amz.api.sync.status');
    Route::post('/lqs/amz/action', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'saveLqsAmzAction'])->name('lqs.amz.action.save');
    Route::get('/lqs/amz/action-history/{sku}', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'getLqsAmzActionHistory'])->name('lqs.amz.action.history');
    Route::get('/lqs/amz/cvr-history', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'getLqsAmzCvrHistory'])->name('lqs.amz.cvr.history');
    Route::get('/lqs/amz/rating-pulse', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'ratingPulse'])->name('lqs.amz.rating.pulse');
    Route::get('/lqs/amz/mobile/{asin}', [App\Http\Controllers\MarketPlace\LqsMasterController::class, 'lqsAmzMobileView'])->where('asin', '[A-Za-z0-9]{10}')->name('lqs.amz.mobile');

    // LQS Marketplaces (same functions as /lqs-amz; API metrics when available, sheet upload otherwise)
    foreach (\App\Support\Lqs\LqsMarketplaceCatalog::all() as $lqsSlug => $_lqsConfig) {
        $lqsController = \App\Support\Lqs\LqsMarketplaceCatalog::controllerFqn($lqsSlug);
        Route::get("/lqs-{$lqsSlug}", [$lqsController, 'view'])->name("lqs.{$lqsSlug}.view");
        Route::get("/lqs/{$lqsSlug}/data", [$lqsController, 'data'])->name("lqs.{$lqsSlug}.data");
        Route::get("/lqs/{$lqsSlug}/badge-chart-data", [$lqsController, 'badgeChart'])->name("lqs.{$lqsSlug}.badge.chart");
        Route::post("/lqs/{$lqsSlug}/action", [$lqsController, 'saveAction'])->name("lqs.{$lqsSlug}.action.save");
        Route::get("/lqs/{$lqsSlug}/action-history/{sku}", [$lqsController, 'actionHistory'])->name("lqs.{$lqsSlug}.action.history");
        Route::get("/lqs/{$lqsSlug}/cvr-history", [$lqsController, 'cvrHistory'])->name("lqs.{$lqsSlug}.cvr.history");
        Route::get("/lqs/{$lqsSlug}/rating-pulse", [$lqsController, 'ratingPulse'])->name("lqs.{$lqsSlug}.rating.pulse");
        Route::get("/lqs/{$lqsSlug}/sheet/sample", [$lqsController, 'downloadSample'])->name("lqs.{$lqsSlug}.sample");
        Route::get("/lqs/{$lqsSlug}/sheet/download", [$lqsController, 'downloadSheet'])->name("lqs.{$lqsSlug}.download");
        Route::post("/lqs/{$lqsSlug}/sheet/upload", [$lqsController, 'uploadSheet'])->name("lqs.{$lqsSlug}.upload");
    }

    // eBay / eBay 2 / eBay 3: AI audit + live eBay API scoring (each account uses its own API credentials)
    foreach (\App\Services\Lqs\EbayLqsApiSyncService::slugs() as $ebaySlug) {
        $ebayLqsController = \App\Support\Lqs\LqsMarketplaceCatalog::controllerFqn($ebaySlug);
        Route::get("/lqs/{$ebaySlug}/audit/prompt", [$ebayLqsController, 'auditPrompt'])->name("lqs.{$ebaySlug}.audit.prompt");
        Route::post("/lqs/{$ebaySlug}/audit/prompt", [$ebayLqsController, 'saveAuditPrompt'])->name("lqs.{$ebaySlug}.audit.prompt.save");
        Route::post("/lqs/{$ebaySlug}/audit/run", [$ebayLqsController, 'runAudit'])->name("lqs.{$ebaySlug}.audit.run");
        Route::post("/lqs/{$ebaySlug}/api-score", [$ebayLqsController, 'apiScore'])->name("lqs.{$ebaySlug}.api.score");
        Route::post("/lqs/{$ebaySlug}/api-sync", [$ebayLqsController, 'startApiSync'])->name("lqs.{$ebaySlug}.api.sync");
        Route::get("/lqs/{$ebaySlug}/api-sync/status", [$ebayLqsController, 'apiSyncStatus'])->name("lqs.{$ebaySlug}.api.sync.status");
    }
    // Temu / Temu 2: live Temu API scoring (no AI audit modal; each account uses its own API credentials)
    foreach (\App\Services\Lqs\TemuLqsApiSyncService::slugs() as $temuSlug) {
        $temuLqsController = \App\Support\Lqs\LqsMarketplaceCatalog::controllerFqn($temuSlug);
        Route::post("/lqs/{$temuSlug}/api-score", [$temuLqsController, 'apiScore'])->name("lqs.{$temuSlug}.api.score");
        Route::post("/lqs/{$temuSlug}/api-sync", [$temuLqsController, 'startApiSync'])->name("lqs.{$temuSlug}.api.sync");
        Route::get("/lqs/{$temuSlug}/api-sync/status", [$temuLqsController, 'apiSyncStatus'])->name("lqs.{$temuSlug}.api.sync.status");
    }
    // Best Buy, Macy's + Purchasing Power: live Mirakl offer-feed scoring (no AI audit modal)
    foreach (App\Services\Lqs\MiraklLqsApiSyncService::slugs() as $miraklSlug) {
        $miraklController = 'App\\Http\\Controllers\\MarketPlace\\Lqs\\Lqs'.ucfirst($miraklSlug).'Controller';
        Route::post("/lqs/{$miraklSlug}/api-score", [$miraklController, 'apiScore'])->name("lqs.{$miraklSlug}.api.score");
        Route::post("/lqs/{$miraklSlug}/api-sync", [$miraklController, 'startApiSync'])->name("lqs.{$miraklSlug}.api.sync");
        Route::get("/lqs/{$miraklSlug}/api-sync/status", [$miraklController, 'apiSyncStatus'])->name("lqs.{$miraklSlug}.api.sync.status");
    }
    // Doba: live goods/detail scoring (no AI audit modal)
    Route::post('/lqs/doba/api-score', [App\Http\Controllers\MarketPlace\Lqs\LqsDobaController::class, 'apiScore'])->name('lqs.doba.api.score');
    Route::post('/lqs/doba/api-sync', [App\Http\Controllers\MarketPlace\Lqs\LqsDobaController::class, 'startApiSync'])->name('lqs.doba.api.sync');
    Route::get('/lqs/doba/api-sync/status', [App\Http\Controllers\MarketPlace\Lqs\LqsDobaController::class, 'apiSyncStatus'])->name('lqs.doba.api.sync.status');
    // Reverb: live /my/listings scoring (no AI audit modal)
    Route::post('/lqs/reverb/api-score', [App\Http\Controllers\MarketPlace\Lqs\LqsReverbController::class, 'apiScore'])->name('lqs.reverb.api.score');
    Route::post('/lqs/reverb/api-sync', [App\Http\Controllers\MarketPlace\Lqs\LqsReverbController::class, 'startApiSync'])->name('lqs.reverb.api.sync');
    Route::get('/lqs/reverb/api-sync/status', [App\Http\Controllers\MarketPlace\Lqs\LqsReverbController::class, 'apiSyncStatus'])->name('lqs.reverb.api.sync.status');
    // Wayfair: scored from app records (Product Master content, listing state, price/stock; no AI audit modal)
    Route::post('/lqs/wayfair/api-score', [App\Http\Controllers\MarketPlace\Lqs\LqsWayfairController::class, 'apiScore'])->name('lqs.wayfair.api.score');
    Route::post('/lqs/wayfair/api-sync', [App\Http\Controllers\MarketPlace\Lqs\LqsWayfairController::class, 'startApiSync'])->name('lqs.wayfair.api.sync');
    Route::get('/lqs/wayfair/api-sync/status', [App\Http\Controllers\MarketPlace\Lqs\LqsWayfairController::class, 'apiSyncStatus'])->name('lqs.wayfair.api.sync.status');
    // Shein: scored from the synced Shein products (images, attributes, shelf state, stock, price) plus pushed content
    Route::post('/lqs/shein/api-score', [App\Http\Controllers\MarketPlace\Lqs\LqsSheinController::class, 'apiScore'])->name('lqs.shein.api.score');
    Route::post('/lqs/shein/api-sync', [App\Http\Controllers\MarketPlace\Lqs\LqsSheinController::class, 'startApiSync'])->name('lqs.shein.api.sync');
    Route::get('/lqs/shein/api-sync/status', [App\Http\Controllers\MarketPlace\Lqs\LqsSheinController::class, 'apiSyncStatus'])->name('lqs.shein.api.sync.status');
    // TopDawg: scored from the synced TopDawg products (title, price, MSRP, stock, TDID) plus pushed content; no API calls
    Route::post('/lqs/topdawg/api-score', [App\Http\Controllers\MarketPlace\Lqs\LqsTopdawgController::class, 'apiScore'])->name('lqs.topdawg.api.score');
    Route::post('/lqs/topdawg/api-sync', [App\Http\Controllers\MarketPlace\Lqs\LqsTopdawgController::class, 'startApiSync'])->name('lqs.topdawg.api.sync');
    Route::get('/lqs/topdawg/api-sync/status', [App\Http\Controllers\MarketPlace\Lqs\LqsTopdawgController::class, 'apiSyncStatus'])->name('lqs.topdawg.api.sync.status');
    // Faire: scored from the live Faire product API (GET /products/{id})
    Route::post('/lqs/faire/api-score', [App\Http\Controllers\MarketPlace\Lqs\LqsFaireController::class, 'apiScore'])->name('lqs.faire.api.score');
    Route::post('/lqs/faire/api-sync', [App\Http\Controllers\MarketPlace\Lqs\LqsFaireController::class, 'startApiSync'])->name('lqs.faire.api.sync');
    Route::get('/lqs/faire/api-sync/status', [App\Http\Controllers\MarketPlace\Lqs\LqsFaireController::class, 'apiSyncStatus'])->name('lqs.faire.api.sync.status');
    // Alibaba: scored from the live ICBU product API (/icbu/product/get)
    Route::post('/lqs/alibaba/api-score', [App\Http\Controllers\MarketPlace\Lqs\LqsAlibabaController::class, 'apiScore'])->name('lqs.alibaba.api.score');
    Route::post('/lqs/alibaba/api-sync', [App\Http\Controllers\MarketPlace\Lqs\LqsAlibabaController::class, 'startApiSync'])->name('lqs.alibaba.api.sync');
    Route::get('/lqs/alibaba/api-sync/status', [App\Http\Controllers\MarketPlace\Lqs\LqsAlibabaController::class, 'apiSyncStatus'])->name('lqs.alibaba.api.sync.status');
    // Newegg / PLS / Business 5 Core B2B: scored from synced catalog data (no API calls)
    Route::post('/lqs/newegg/api-score', [App\Http\Controllers\MarketPlace\Lqs\LqsNeweggController::class, 'apiScore'])->name('lqs.newegg.api.score');
    Route::post('/lqs/newegg/api-sync', [App\Http\Controllers\MarketPlace\Lqs\LqsNeweggController::class, 'startApiSync'])->name('lqs.newegg.api.sync');
    Route::get('/lqs/newegg/api-sync/status', [App\Http\Controllers\MarketPlace\Lqs\LqsNeweggController::class, 'apiSyncStatus'])->name('lqs.newegg.api.sync.status');
    Route::post('/lqs/pls/api-score', [App\Http\Controllers\MarketPlace\Lqs\LqsPlsController::class, 'apiScore'])->name('lqs.pls.api.score');
    Route::post('/lqs/pls/api-sync', [App\Http\Controllers\MarketPlace\Lqs\LqsPlsController::class, 'startApiSync'])->name('lqs.pls.api.sync');
    Route::get('/lqs/pls/api-sync/status', [App\Http\Controllers\MarketPlace\Lqs\LqsPlsController::class, 'apiSyncStatus'])->name('lqs.pls.api.sync.status');
    Route::post('/lqs/b5cb2b/api-score', [App\Http\Controllers\MarketPlace\Lqs\LqsB5cb2bController::class, 'apiScore'])->name('lqs.b5cb2b.api.score');
    Route::post('/lqs/b5cb2b/api-sync', [App\Http\Controllers\MarketPlace\Lqs\LqsB5cb2bController::class, 'startApiSync'])->name('lqs.b5cb2b.api.sync');
    Route::get('/lqs/b5cb2b/api-sync/status', [App\Http\Controllers\MarketPlace\Lqs\LqsB5cb2bController::class, 'apiSyncStatus'])->name('lqs.b5cb2b.api.sync.status');
    Route::post('/lqs/shopify/seo/sync', [App\Http\Controllers\MarketPlace\Lqs\LqsShopifyController::class, 'syncSeo'])->name('lqs.shopify.seo.sync');

    // ebay variation
    Route::get('/zero-ebayvariation', [EbayVariationZeroController::class, 'ebayVariationZeroview'])->name('zero.ebayvariation');
    Route::get('/zero_ebayvariation/view-data', [EbayVariationZeroController::class, 'getViewEbayVariationZeroData']);
    Route::post('/zero_ebayvariation/reason-action/update-data', [EbayVariationZeroController::class, 'updateReasonAction']);
    Route::get('/listing-ebayvariation', [ListingEbayVariationController::class, 'listingEbayVariation'])->name('listing.ebayvariation');
    Route::get('/listing_ebayvariation/view-data', [ListingEbayVariationController::class, 'getViewListingEbayVariationData']);
    Route::post('/listing_ebayvariation/save-status', [ListingEbayVariationController::class, 'saveStatus']);
    Route::post('/listing_ebayvariation/import', [ListingEbayVariationController::class, 'import'])->name('listing_ebayvariation.import');
    Route::get('/listing_ebayvariation/export', [ListingEbayVariationController::class, 'export'])->name('listing_ebayvariation.export');

    // listing Faire
    // listing TiktokShop
    Route::get('/listing-tiktokshop', [ListingTiktokShopController::class, 'listingTiktokShop'])->name('listing.tiktokshop');
    Route::get('/listing_tiktokshop/view-data', [ListingTiktokShopController::class, 'getViewListingTiktokShopData']);
    Route::post('/listing_tiktokshop/save-status', [ListingTiktokShopController::class, 'saveStatus']);
    Route::post('/listing_tiktokshop/import', [ListingTiktokShopController::class, 'import'])->name('listing_tiktokshop.import');
    Route::get('/listing_tiktokshop/export', [ListingTiktokShopController::class, 'export'])->name('listing_tiktokshop.export');

    // listing TikTok 2
    Route::get('/listing-tiktokshop2', [ListingTiktokShopTwoController::class, 'listingTiktokShopTwo'])->name('listing.tiktokshop2');
    Route::get('/listing_tiktokshop2/view-data', [ListingTiktokShopTwoController::class, 'getViewListingTiktokShopTwoData']);
    Route::post('/listing_tiktokshop2/save-status', [ListingTiktokShopTwoController::class, 'saveStatus']);
    Route::post('/listing_tiktokshop2/import', [ListingTiktokShopTwoController::class, 'import'])->name('listing_tiktokshop2.import');
    Route::get('/listing_tiktokshop2/export', [ListingTiktokShopTwoController::class, 'export'])->name('listing_tiktokshop2.export');

    Route::get('walmartPricingCVR', [TiktokShopController::class, 'tiktokPricingCVR'])->name('tiktok.pricing.cvr');
    Route::post('/update-all-tiktok-skus', [TiktokShopController::class, 'updateAllTiktokSkus']);
    Route::post('/tiktok/save-nr', [TiktokShopController::class, 'saveNrToDatabase']);

    // listing MercariWShip
    // FBMarketplace
    Route::get('/listing-fbmarketplace', [ListingFBMarketplaceController::class, 'listingFBMarketplace'])->name('listing.fbmarketplace');
    Route::get('/listing_fbmarketplace/view-data', [ListingFBMarketplaceController::class, 'getViewListingFBMarketplaceData']);
    Route::post('/listing_fbmarketplace/save-status', [ListingFBMarketplaceController::class, 'saveStatus']);
    Route::post('/listing_fbmarketplace/import', [ListingFBMarketplaceController::class, 'import'])->name('listing_fbmarketplace.import');
    Route::get('/listing_fbmarketplace/export', [ListingFBMarketplaceController::class, 'export'])->name('listing_fbmarketplace.export');

    // Business5Core
    //  Pls
    Route::get('/listing-pls', [ListingPlsController::class, 'listingPls'])->name('listing.pls');
    Route::get('/listing_pls/view-data', [ListingPlsController::class, 'getViewListingPlsData']);
    Route::post('/listing_pls/save-status', [ListingPlsController::class, 'saveStatus']);
    Route::post('/listing_pls/import', [ListingPlsController::class, 'import'])->name('listing_pls.import');
    Route::get('/listing_pls/export', [ListingPlsController::class, 'export'])->name('listing_pls.export');

    //  AutoDS
    Route::get('/zero-autods', [AutoDSZeroController::class, 'autoDSZeroview'])->name('zero.autods');
    Route::get('/zero_autods/view-data', [AutoDSZeroController::class, 'getViewAutoDSZeroData']);
    Route::post('/zero_autods/reason-action/update-data', [AutoDSZeroController::class, 'updateReasonAction']);
    Route::get('/listing-autods', [ListingAutoDSController::class, 'listingAutoDS'])->name('listing.autods');
    Route::get('/listing_autods/view-data', [ListingAutoDSController::class, 'getViewListingAutoDSData']);
    Route::post('/listing_autods/save-status', [ListingAutoDSController::class, 'saveStatus']);
    Route::post('/listing_autods/import', [ListingAutoDSController::class, 'import'])->name('listing_autods.import');
    Route::get('/listing_autods/export', [ListingAutoDSController::class, 'export'])->name('listing_autods.export');

    // MercariWoShip
    // Mercari w/o Ship uses the same sheet listing page, data and save endpoints as the other sheet channels.
    Route::get('/listing-mercariwoship', [ListingSheetCatalogController::class, 'show'])->defaults('channel', 'mercariwoship')->name('listing.mercariwoship');
    Route::post('/listing_mercariwoship/import', [ListingMercariWoShipController::class, 'import'])->name('listing_mercariwoship.import');
    Route::get('/listing_mercariwoship/export', [ListingMercariWoShipController::class, 'export'])->name('listing_mercariwoship.export');

    // Poshmark
    Route::get('/zero-poshmark', [PoshmarkZeroController::class, 'poshmarkZeroview'])->name('zero.poshmark');
    Route::get('/zero_poshmark/view-data', [PoshmarkZeroController::class, 'getViewPoshmarkZeroData']);
    Route::post('/zero_poshmark/reason-action/update-data', [PoshmarkZeroController::class, 'updateReasonAction']);
    Route::get('/listing-poshmark', [ListingPoshmarkController::class, 'listingPoshmark'])->name('listing.poshmark');
    Route::get('/listing_poshmark/view-data', [ListingPoshmarkController::class, 'getViewListingPoshmarkData']);
    Route::post('/listing_poshmark/save-status', [ListingPoshmarkController::class, 'saveStatus']);
    Route::post('/listing_poshmark/import', [ListingPoshmarkController::class, 'import'])->name('listing_poshmark.import');
    Route::get('/listing_poshmark/export', [ListingPoshmarkController::class, 'export'])->name('listing_poshmark.export');

    // Depop (manual / CSV catalog until API exists)
    Route::get('/listing-depop', [ListingDepopController::class, 'listingDepop'])->name('listing.depop');
    Route::get('/listing_depop/view-data', [ListingDepopController::class, 'getViewListingDepopData']);
    Route::post('/listing_depop/save-status', [ListingDepopController::class, 'saveStatus']);
    Route::post('/listing_depop/import', [ListingDepopController::class, 'import'])->name('listing.depop.import');
    Route::get('/listing_depop/template', [ListingDepopController::class, 'template'])->name('listing.depop.template');
    Route::get('/listing_depop/export', [ListingDepopController::class, 'export'])->name('listing.depop.export');

    Route::get('/listing-{channel}', [ListingSheetCatalogController::class, 'show'])
        ->where('channel', \App\Support\Marketplace\SheetListingCatalog::routePattern())
        ->name('listing.sheet');
    Route::get('/listing_{channel}/view-data', [ListingSheetCatalogController::class, 'data'])
        ->where('channel', \App\Support\Marketplace\SheetListingCatalog::routePattern());
    Route::post('/listing_{channel}/save-status', [ListingSheetCatalogController::class, 'saveStatus'])
        ->where('channel', \App\Support\Marketplace\SheetListingCatalog::routePattern());
    Route::post('/listing_{channel}/save-status-bulk', [ListingSheetCatalogController::class, 'saveStatusBulk'])
        ->where('channel', \App\Support\Marketplace\SheetListingCatalog::routePattern());
    Route::get('/listing_{channel}/doc', [ListingSheetCatalogController::class, 'showDoc'])
        ->where('channel', \App\Support\Marketplace\SheetListingCatalog::routePattern())
        ->name('listing.sheet.doc.show');
    Route::post('/listing_{channel}/doc', [ListingSheetCatalogController::class, 'saveDoc'])
        ->where('channel', \App\Support\Marketplace\SheetListingCatalog::routePattern())
        ->name('listing.sheet.doc');
    Route::post('/listing_{channel}/import', [ListingSheetCatalogController::class, 'import'])
        ->where('channel', \App\Support\Marketplace\SheetListingCatalog::routePattern())
        ->name('listing.sheet.import');
    Route::get('/listing_{channel}/template', [ListingSheetCatalogController::class, 'template'])
        ->where('channel', \App\Support\Marketplace\SheetListingCatalog::routePattern())
        ->name('listing.sheet.template');
    Route::get('/listing_{channel}/export', [ListingSheetCatalogController::class, 'export'])
        ->where('channel', \App\Support\Marketplace\SheetListingCatalog::routePattern())
        ->name('listing.sheet.export');

    // CJ Dropshipping: ticked SKUs exported as CJ's own "Create Product" import template.
    Route::post('/listing_cjdropshipping/cj-export/prepare', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\CjDropshippingExportController::class, 'prepare'])->name('listing.cj.export.prepare');
    Route::post('/listing_cjdropshipping/cj-export/check', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\CjDropshippingExportController::class, 'check'])->name('listing.cj.export.check');
    Route::post('/listing_cjdropshipping/cj-export/suggest', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\CjDropshippingExportController::class, 'suggest'])->name('listing.cj.export.suggest');
    Route::post('/listing_cjdropshipping/cj-export/download', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\CjDropshippingExportController::class, 'download'])->name('listing.cj.export.download');

    // Shein
    Route::get('/listing-shein', [ListingSheinController::class, 'listingShein'])->name('listing.shein');
    Route::get('/listing_shein/view-data', [ListingSheinController::class, 'getViewListingSheinData']);
    Route::post('/listing_shein/save-status', [ListingSheinController::class, 'saveStatus']);
    Route::post('/listing_shein/import', [ListingSheinController::class, 'import'])->name('listing_shein.import');
    Route::get('/listing_shein/export', [ListingSheinController::class, 'export'])->name('listing_shein.export');

    Route::post('/shein/save-nr', [SheinController::class, 'saveNrToDatabase']);

    // Shein Daily Data routes (API sync)
    Route::post('/shein/sync-orders', [SheinController::class, 'syncOrdersFromApi'])->name('shein.sync.orders');
    Route::get('/shein/daily-data', [SheinController::class, 'getDailyData'])->name('shein.get.daily.data');
    Route::get('/shein/l60-sales', [SheinController::class, 'getL60Sales'])->name('shein.get.l60.sales');
    Route::get('/shein-tabulator', [SheinController::class, 'sheinTabulatorView'])->name('shein.tabulator.view');
    Route::post('/shein-column-visibility', [SheinController::class, 'saveSheinColumnVisibility'])->name('shein.save.column.visibility');
    Route::get('/shein-column-visibility', [SheinController::class, 'getSheinColumnVisibility'])->name('shein.get.column.visibility');

    // Shein Listing Variation Verify — listings from shein_pricing_prices (/shein-pricing)
    Route::get('/shein-listing-variation-verify', [SheinListingVariationVerifyController::class, 'index'])->name('shein.listing.variation.verify');
    Route::get('/shein-listing-variation-verify/data', [SheinListingVariationVerifyController::class, 'data'])->name('shein.listing.variation.verify.data');
    Route::post('/shein-listing-variation-verify/pull-listings', [SheinListingVariationVerifyController::class, 'pullListings'])->name('shein.listing.variation.verify.pull');

    // Shein Pricing Page (API sync)
    Route::get('/shein-pricing', [SheinController::class, 'sheinPricingView'])->name('shein.pricing.view');
    Route::get('/shein/pricing-data', [SheinController::class, 'getSheinPricingData'])->name('shein.pricing.data');
    Route::post('/shein/sync-pricing', [SheinController::class, 'syncPricingFromApi'])->name('shein.sync.pricing');
    Route::post('/shein/save-sprice', [SheinController::class, 'saveSheinSpriceUpdates'])->name('shein.pricing.save.sprice');
    Route::post('/shein/pricing-push-price', [SheinController::class, 'pushPricingPrice'])->name('shein.pricing.push');
    Route::post('/shein/save-links', [SheinController::class, 'saveLinks'])->name('shein.pricing.save.links');
    Route::post('/shein/lmp/add', [SheinController::class, 'saveLmpEntry'])->name('shein.pricing.lmp.add');
    Route::post('/shein/lmp/update', [SheinController::class, 'updateLmpEntry'])->name('shein.pricing.lmp.update');
    Route::post('/shein/lmp/delete', [SheinController::class, 'deleteLmpEntry'])->name('shein.pricing.lmp.delete');
    Route::get('/shein/badge-chart-data', [SheinController::class, 'sheinBadgeChartData'])->name('shein.badge.chart');

    // faire
    Route::get('faireAnalysis', action: [FaireController::class, 'overallFaire']);
    Route::get('/faire/view-data', [FaireController::class, 'getViewFaireData']);
    Route::get('fairePricingCVR', [FaireController::class, 'fairePricingCVR'])->name('faire.pricing.cvr');
    Route::post('/update-all-faire-skus', [FaireController::class, 'updateAllFaireSkus']);
    Route::post('/faire/save-nr', [FaireController::class, 'saveNrToDatabase']);
    Route::post('/faire/update-listed-live', [FaireController::class, 'updateListedLive']);
    Route::post('/faire-analytics/import', [FaireController::class, 'importFaireAnalytics'])->name('faire.analytics.import');
    Route::get('/faire-analytics/export', [FaireController::class, 'exportFaireAnalytics'])->name('faire.analytics.export');
    Route::get('/faire-analytics/sample', [FaireController::class, 'downloadSample'])->name('faire.analytics.sample');

    // Faire Daily Data routes
    Route::post('/faire/upload-daily-data', [FaireController::class, 'uploadDailyDataChunk'])->name('faire.upload.daily.data');
    Route::get('/faire/daily-data', [FaireController::class, 'getDailyData'])->name('faire.get.daily.data');
    Route::get('/faire-tabulator', [FaireController::class, 'faireTabulatorView'])->name('faire.tabulator.view');
    // Faire Listing Variation Verify — listings from Faire products API (faire_metric)
    Route::get('/faire-listing-variation-verify', [FaireListingVariationVerifyController::class, 'index'])->name('faire.listing.variation.verify');
    Route::get('/faire-listing-variation-verify/data', [FaireListingVariationVerifyController::class, 'data'])->name('faire.listing.variation.verify.data');
    Route::post('/faire-listing-variation-verify/pull-listings', [FaireListingVariationVerifyController::class, 'pullListings'])->name('faire.listing.variation.verify.pull');

    Route::get('/faire-pricing', [FaireController::class, 'fairePricingView'])->name('faire.pricing.view');
    Route::get('/faire/pricing-data', [FaireController::class, 'getFairePricingData'])->name('faire.pricing.data');
    Route::post('/faire/pricing-upload-views', [FaireController::class, 'uploadViews'])->name('faire.pricing.upload.views');
    Route::get('/faire/pricing-views-sample', [FaireController::class, 'downloadViewsSample'])->name('faire.pricing.views.sample');
    Route::post('/faire/pricing-sync-from-api', [FaireController::class, 'syncPricingFromApi'])->name('faire.pricing.sync.api');
    Route::post('/faire/pricing-save-sprice', [FaireController::class, 'saveFaireSpriceUpdates'])->name('faire.pricing.save.sprice');
    Route::post('/faire/push-price', [FaireController::class, 'pushPriceToFaire'])->name('faire.pricing.push.price');
    Route::post('/faire/save-links', [FaireController::class, 'saveLinks'])->name('faire.pricing.save.links');
    Route::get('/faire/badge-chart-data', [FaireController::class, 'faireBadgeChartData'])->name('faire.pricing.badge.chart');
    Route::get('/faire/pricing-column-visibility', [FaireController::class, 'getFairePricingColumnVisibility'])->name('faire.pricing.column.get');
    Route::post('/faire/pricing-column-visibility', [FaireController::class, 'setFairePricingColumnVisibility'])->name('faire.pricing.column.set');

    // pls
    Route::get('plsPricingCVR', [PlsController::class, 'plsPricingCVR'])->name('pls.pricing.cvr');
    
    // PLS Sales (Last 30 Days)
    Route::get('/pls-sales', [PlsController::class, 'salesView'])->name('pls.sales');
    Route::get('/pls-sales-data-json', [PlsController::class, 'salesDataJson']);
    
    // PLS Listing Variation Verify — listings from pls_products (/pls-pricing)
    Route::get('/pls-listing-variation-verify', [PlsListingVariationVerifyController::class, 'index'])->name('pls.listing.variation.verify');
    Route::get('/pls-listing-variation-verify/data', [PlsListingVariationVerifyController::class, 'data'])->name('pls.listing.variation.verify.data');
    Route::post('/pls-listing-variation-verify/pull-listings', [PlsListingVariationVerifyController::class, 'pullListings'])->name('pls.listing.variation.verify.pull');

    // PLS Pricing
    Route::get('/pls-pricing', [PlsController::class, 'pricingView'])->name('pls.pricing');
    Route::get('/pls-pricing-data-json', [PlsController::class, 'pricingDataJson']);
    Route::get('/pls-zero-sold-coupon', [\App\Http\Controllers\MarketPlace\PlsZeroSoldCouponController::class, 'show']);
    Route::post('/pls-zero-sold-coupon', [\App\Http\Controllers\MarketPlace\PlsZeroSoldCouponController::class, 'save']);
    Route::get('/pls-zero-sold-coupon/running', [\App\Http\Controllers\MarketPlace\PlsZeroSoldCouponController::class, 'running']);
    Route::post('/save-pls-sprice', [PlsController::class, 'savePlsSprice']);
    Route::post('/pls-kick-blue-push', [PlsController::class, 'kickBluePush'])->name('pls.kick.blue.push');
    Route::post('/pls-clear-sprice', [PlsController::class, 'clearPlsSprice']);
    Route::post('/pls/save-links', [PlsController::class, 'saveLinks'])->name('pls.save.links');
    // Business5Core
    Route::get('business5corePricingCVR', [Business5coreController::class, 'business5corePricingCVR'])->name('business5core.pricing.cvr');

    // instagram shop
    Route::get('instagramPricingCVR', [InstagramController::class, 'instagramPricingCVR'])->name('instagram.pricing.cvr');
    Route::post('/instagram/save-nr', [InstagramController::class, 'saveNrToDatabase']);

    // fbshop
    Route::get('fbshopPricingCVR', [FbshopController::class, 'fbshopPricingCVR'])->name('fbshop.pricing.cvr');
    Route::post('/fbshop/save-nr', [FbshopController::class, 'saveNrToDatabase']);

    // fb marketplace

    // mercari w ship
    Route::get('mercariAnalysis', action: [MercariWShipController::class, 'overallMercariWship']);
    Route::get('/mercariwship/view-data', [MercariWShipController::class, 'getViewMercariWshipData']);
    Route::get('mercariWshipPricingCVR', [MercariWShipController::class, 'mercariWshipPricingCVR'])->name('mercariwship.pricing.cvr');
    Route::post('/update-all-mercariwship-skus', [MercariWShipController::class, 'updateAllMercariWshipSkus']);
    Route::post('/mercariwship/save-nr', [MercariWShipController::class, 'saveNrToDatabase']);
    Route::post('/mercariwship/update-listed-live', [MercariWShipController::class, 'updateListedLive']);
    Route::post('/mercariwship-analytics/import', [MercariWShipController::class, 'importMercariWshipAnalytics'])->name('mercariwship.analytics.import');
    Route::get('/mercariwship-analytics/export', [MercariWShipController::class, 'exportMercariWshipAnalytics'])->name('mercariwship.analytics.export');
    Route::get('/mercariwship-analytics/sample', [MercariWShipController::class, 'downloadSample'])->name('mercariwship.analytics.sample');

    // mercari wo ship
    Route::get('/mercariwoship/view-data', [MercariWoShipController::class, 'getViewMercariWoShipData']);
    Route::get('mercariwoshipPricingCVR', [MercariWoShipController::class, 'MercariWoShipPricingCVR'])->name('mercariwoship.pricing.cvr');
    Route::post('/update-all-mercariwoship-skus', [MercariWoShipController::class, 'updateAllMercariWoShipSkus']);
    Route::post('/mercariwoship/save-nr', [MercariWoShipController::class, 'saveNrToDatabase']);
    Route::post('/mercariwoship/update-listed-live', [MercariWoShipController::class, 'updateListedLive']);
    Route::post('/mercariwoship-analytics/import', [MercariWoShipController::class, 'importMercariWoShipAnalytics'])->name('mercariwoship.analytics.import');
    Route::get('/mercariwoship-analytics/export', [MercariWoShipController::class, 'exportMercariWoShipAnalytics'])->name('mercariwoship.analytics.export');
    Route::get('/mercariwoship-analytics/sample', [MercariWoShipController::class, 'downloadSample'])->name('mercariwoship.analytics.sample');

    //  Spocket
    Route::get('/zero-spocket', [SpocketZeroController::class, 'spocketZeroview'])->name('zero.spocket');
    Route::get('/zero_spocket/view-data', [SpocketZeroController::class, 'getViewSpocketZeroData']);
    Route::post('/zero_spocket/reason-action/update-data', [SpocketZeroController::class, 'updateReasonAction']);
    Route::get('/listing-spocket', [ListingSpocketController::class, 'listingSpocket'])->name('listing.spocket');
    Route::get('/listing_spocket/view-data', [ListingSpocketController::class, 'getViewListingSpocketData']);
    Route::post('/listing_spocket/save-status', [ListingSpocketController::class, 'saveStatus']);

    // Zendrop
    Route::get('/zero-zendrop', [ZendropZeroController::class, 'zendropZeroview'])->name('zero.zendrop');
    Route::get('/zero_zendrop/view-data', [ZendropZeroController::class, 'getViewZendropZeroData']);
    Route::post('/zero_zendrop/reason-action/update-data', [ZendropZeroController::class, 'updateReasonAction']);
    Route::get('/listing-zendrop', [ListingZendropController::class, 'listingZendrop'])->name('listing.zendrop');
    Route::get('/listing_zendrop/view-data', [ListingZendropController::class, 'getViewListingZendropData']);
    Route::post('/listing_zendrop/save-status', [ListingZendropController::class, 'saveStatus']);

    // Syncee
    Route::get('/zero-syncee', [SynceeZeroController::class, 'synceeZeroview'])->name('zero.syncee');
    Route::get('/zero_syncee/view-data', [SynceeZeroController::class, 'getViewSynceeZeroData']);
    Route::post('/zero_syncee/reason-action/update-data', [SynceeZeroController::class, 'updateReasonAction']);
    Route::get('/listing-syncee', [ListingSynceeController::class, 'listingSyncee'])->name('listing.syncee');
    Route::get('/listing_syncee/view-data', [ListingSynceeController::class, 'getViewListingSynceeData']);
    Route::post('/listing_syncee/save-status', [ListingSynceeController::class, 'saveStatus']);
    Route::post('/listing_syncee/import', [ListingSynceeController::class, 'import'])->name('listing_syncee.import');
    Route::get('/listing_syncee/export', [ListingSynceeController::class, 'export'])->name('listing_syncee.export');

    // Offerup
    Route::get('/offerup/analytics', [OfferUpAnalyticsController::class, 'index'])->name('offerup.analytics');
    Route::get('/offerup/analytics/data', [OfferUpAnalyticsController::class, 'data'])->name('offerup.analytics.data');
    Route::get('/zero-offerup', [OfferupZeroController::class, 'offerupZeroview'])->name('zero.offerup');
    Route::get('/zero_offerup/view-data', [OfferupZeroController::class, 'getViewOfferupZeroData']);
    Route::post('/zero_offerup/reason-action/update-data', [OfferupZeroController::class, 'updateReasonAction']);
    Route::get('/listing-offerup', [ListingOfferupController::class, 'listingOfferup'])->name('listing.offerup');
    Route::get('/listing_offerup/view-data', [ListingOfferupController::class, 'getViewListingOfferupData']);
    Route::post('/listing_offerup/save-status', [ListingOfferupController::class, 'saveStatus']);

    // listing Newegg B2B
    Route::get('/listing-neweggb2b', [ListingNeweggB2BController::class, 'listingNeweggB2B'])->name('listing.neweggb2b');
    Route::get('/listing_neweggb2b/view-data', [ListingNeweggB2BController::class, 'getViewListingNeweggB2BData']);
    Route::post('/listing_neweggb2b/save-status', [ListingNeweggB2BController::class, 'saveStatus']);
    Route::post('/listing_neweggb2b/import', [ListingNeweggB2BController::class, 'import'])->name('listing_neweggb2b.import');
    Route::get('/listing_neweggb2b/export', [ListingNeweggB2BController::class, 'export'])->name('listing_neweggb2b.export');

    Route::get('/listing-topdawg', [ListingTopDawgController::class, 'listingTopDawg'])->name('listing.topdawg');
    Route::get('/listing_topdawg/view-data', [ListingTopDawgController::class, 'getViewListingTopDawgData']);
    Route::post('/listing_topdawg/save-status', [ListingTopDawgController::class, 'saveStatus']);
    Route::post('/listing_topdawg/import', [ListingTopDawgController::class, 'import'])->name('listing_topdawg.import');
    Route::get('/listing_topdawg/export', [ListingTopDawgController::class, 'export'])->name('listing_topdawg.export');

    Route::get('/listing-alibaba', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingAlibabaController::class, 'listingAlibaba'])->name('listing.alibaba');
    Route::get('/listing_alibaba/view-data', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingAlibabaController::class, 'getViewListingAlibabaData']);
    Route::post('/listing_alibaba/save-status', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingAlibabaController::class, 'saveStatus']);
    Route::post('/listing_alibaba/import', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingAlibabaController::class, 'import'])->name('listing_alibaba.import');
    Route::get('/listing_alibaba/export', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingAlibabaController::class, 'export'])->name('listing_alibaba.export');
    Route::get('/listing-b5cb2b', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingB5cB2bController::class, 'listingB5cB2b'])->name('listing.b5cb2b');
    Route::get('/listing_b5cb2b/view-data', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingB5cB2bController::class, 'getViewListingB5cB2bData']);
    Route::post('/listing_b5cb2b/save-status', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingB5cB2bController::class, 'saveStatus']);
    Route::post('/listing_b5cb2b/import', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingB5cB2bController::class, 'import'])->name('listing_b5cb2b.import');
    Route::get('/listing_b5cb2b/export', [\App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingB5cB2bController::class, 'export'])->name('listing_b5cb2b.export');

    Route::get('/listing-purchasingpower', [ListingPurchasingPowerController::class, 'listingPurchasingPower'])->name('listing.purchasingpower');
    Route::get('/listing_purchasingpower/view-data', [ListingPurchasingPowerController::class, 'getViewListingPurchasingPowerData']);
    Route::post('/listing_purchasingpower/save-status', [ListingPurchasingPowerController::class, 'saveStatus']);
    Route::post('/listing_purchasingpower/import', [ListingPurchasingPowerController::class, 'import'])->name('listing_purchasingpower.import');
    Route::get('/listing_purchasingpower/export', [ListingPurchasingPowerController::class, 'export'])->name('listing_purchasingpower.export');

    // Appscenic
    Route::get('/zero-appscenic', [AppscenicZeroController::class, 'appscenicZeroview'])->name('zero.appscenic');
    Route::get('/zero_appscenic/view-data', [AppscenicZeroController::class, 'getViewAppscenicZeroData']);
    Route::post('/zero_appscenic/reason-action/update-data', [AppscenicZeroController::class, 'updateReasonAction']);
    Route::get('/listing-appscenic', [ListingAppscenicController::class, 'listingAppscenic'])->name('listing.appscenic');
    Route::get('/listing_appscenic/view-data', [ListingAppscenicController::class, 'getViewListingAppscenicData']);
    Route::post('/listing_appscenic/save-status', [ListingAppscenicController::class, 'saveStatus']);

    // listing fbshop
    Route::get('/zero-fbshop', [FBShopZeroController::class, 'fbShopZeroview'])->name('zero.fbshop');
    Route::get('/zero_fbshop/view-data', [FBShopZeroController::class, 'getViewFBShopZeroData']);
    Route::post('/zero_fbshop/reason-action/update-data', [FBShopZeroController::class, 'updateReasonAction']);
    Route::get('/listing-fbshop', [ListingFBShopController::class, 'listingFBShop'])->name('listing.fbshop');
    Route::get('/listing_fbshop/view-data', [ListingFBShopController::class, 'getViewListingFBShopData']);
    Route::post('/listing_fbshop/save-status', [ListingFBShopController::class, 'saveStatus']);
    Route::post('/listing_fbshop/import', [ListingFBShopController::class, 'import'])->name('listing_fbshop.import');
    Route::get('/listing_fbshop/export', [ListingFBShopController::class, 'export'])->name('listing_fbshop.export');

    // Instagram Shop
    Route::get('/zero-instagramshop', [InstagramShopZeroController::class, 'instagramShopZeroview'])->name('zero.instagramshop');
    Route::get('/zero_instagramshop/view-data', [InstagramShopZeroController::class, 'getViewInstagramShopZeroData']);
    Route::post('/zero_instagramshop/reason-action/update-data', [InstagramShopZeroController::class, 'updateReasonAction']);
    Route::get('/listing-instagramshop', [ListingInstagramShopController::class, 'listingInstagramShop'])->name('listing.instagramshop');
    Route::get('/listing_instagramshop/view-data', [ListingInstagramShopController::class, 'getViewListingInstagramShopData']);
    Route::post('/listing_instagramshop/save-status', [ListingInstagramShopController::class, 'saveStatus']);
    Route::post('/listing_instagramshop/import', [ListingInstagramShopController::class, 'import'])->name('listing_instagramshop.import');
    Route::get('/listing_instagramshop/export', [ListingInstagramShopController::class, 'export'])->name('listing_instagramshop.export');

    // listing Yamibuy
    Route::get('/zero-yamibuy', [YamibuyZeroController::class, 'yamibuyZeroview'])->name('zero.yamibuy');
    Route::get('/zero_yamibuy/view-data', [YamibuyZeroController::class, 'getViewYamibuyZeroData']);
    Route::post('/zero_yamibuy/reason-action/update-data', [YamibuyZeroController::class, 'updateReasonAction']);
    Route::get('/listing-yamibuy', [ListingYamibuyController::class, 'listingYamibuy'])->name('listing.yamibuy');
    Route::get('/listing_yamibuy/view-data', [ListingYamibuyController::class, 'getViewListingYamibuyData']);
    Route::post('/listing_yamibuy/save-status', [ListingYamibuyController::class, 'saveStatus']);
    Route::post('/listing_yamibuy/import', [ListingYamibuyController::class, 'import'])->name('listing_yamibuy.import');
    Route::get('/listing_yamibuy/export', [ListingYamibuyController::class, 'export'])->name('listing_yamibuy.export');

    // DH Gate
    Route::get('/dhgate/analytics', [DHGateAnalyticsController::class, 'index'])->name('dhgate.analytics');
    Route::get('/dhgate/analytics/data', [DHGateAnalyticsController::class, 'data'])->name('dhgate.analytics.data');

    // CJ Dropshipping
    Route::get('/cjdropshipping/analytics', [CjDropshippingAnalyticsController::class, 'index'])->name('cjdropshipping.analytics');
    Route::get('/cjdropshipping/analytics/data', [CjDropshippingAnalyticsController::class, 'data'])->name('cjdropshipping.analytics.data');
    Route::post('/cjdropshipping/analytics/save-sprice', [CjDropshippingAnalyticsController::class, 'saveSprice'])->name('cjdropshipping.analytics.save-sprice');
    Route::post('/cjdropshipping/analytics/upload', [CjDropshippingAnalyticsController::class, 'upload'])->name('cjdropshipping.analytics.upload');

    // listing DHGate
    // listing Walmart Canada
    Route::get('/zero-swgearexchange', [SWGearExchangeZeroController::class, 'swGearExchangeZeroview'])->name('zero.swgearexchange');
    Route::get('/zero_swgearexchange/view-data', [SWGearExchangeZeroController::class, 'getViewSWGearExchangeZeroData']);
    Route::post('/zero_swgearexchange/reason-action/update-data', [SWGearExchangeZeroController::class, 'updateReasonAction']);
    Route::get('/listing-swgearexchange', [ListingSWGearExchangeController::class, 'listingSWGearExchange'])->name('listing.swgearexchange');
    Route::get('/listing_swgearexchange/view-data', [ListingSWGearExchangeController::class, 'getViewListingSWGearExchangeData']);
    Route::post('/listing_swgearexchange/save-status', [ListingSWGearExchangeController::class, 'saveStatus']);
    Route::post('/listing_swgearexchange/import', [ListingSWGearExchangeController::class, 'import'])->name('listing_swgearexchange.import');
    Route::get('/listing_swgearexchange/export', [ListingSWGearExchangeController::class, 'export'])->name('listing_swgearexchange.export');

    // Permissions
    // Route::get('/permissions', [NewPermissionController::class, 'index'])->name('permissions');
    // Route::post('/permissions/store', [NewPermissionController::class, 'store'])->name('permissions.store');

    // listing Bestbuy USA
    Route::get('/zero-bestbuyusa', [BestbuyUSAZeroController::class, 'bestbuyUSAZeroview'])->name('zero.bestbuyusa');
    Route::get('/bestbuyusa-analytics', [BestbuyUSAZeroController::class, 'bestbuyUSAZeroAnalytics'])->name('zero.bestbuyusa.analytics');
    Route::get('/zero_bestbuyusa/view-data', [BestbuyUSAZeroController::class, 'getViewBestbuyUSAZeroData']);
    Route::post('/zero_bestbuyusa/update-listed-live', [BestbuyUSAZeroController::class, 'updateListedLive']);
    Route::post('/zero_bestbuyusa/reason-action/update-data', [BestbuyUSAZeroController::class, 'updateReasonAction']);
    Route::get('/listing-bestbuyusa', [ListingBestbuyUSAController::class, 'listingBestbuyUSA'])->name('listing.bestbuyusa');
    Route::get('/listing_bestbuyusa/view-data', [ListingBestbuyUSAController::class, 'getViewListingBestbuyUSAData']);
    Route::post('/listing_bestbuyusa/save-status', [ListingBestbuyUSAController::class, 'saveStatus']);
    Route::post('/listing_bestbuyusa/import', [ListingBestbuyUSAController::class, 'import'])->name('listing_bestbuyusa.import');
    Route::get('/listing_bestbuyusa/export', [ListingBestbuyUSAController::class, 'export'])->name('listing_bestbuyusa.export');
    Route::post('/bestbuyusa-analytics/import', [BestbuyUSAZeroController::class, 'importBestBuyUsaAnalytics'])->name('bestbuyusa.analytics.import');
    Route::get('/bestbuyusa-analytics/export', [BestbuyUSAZeroController::class, 'exportBestBuyUsaAnalytics'])->name('bestbuyusa.analytics.export');
    Route::get('/bestbuyusa-analytics/sample', [BestbuyUSAZeroController::class, 'downloadSample'])->name('bestbuyusa.analytics.sample');

    // MM video posted route
    Route::controller(VideoPostedController::class)->group(function () {
        Route::get('/markrting-master/video-posted', 'videoPostedView')->name('mm.video.posted');
        Route::get('/videoPosted/view-data', 'getViewVideoPostedData');
        Route::post('/video-posted/save', 'storeOrUpdate')->name('video_posted_value.store_or_update');

        Route::get('/marketing-master/product-video-upload', 'productVideoUploadView')->name('mm.product.video.upload');
        Route::get('/product-video-upload/view-data', 'getProductVideoUploadData');
        Route::post('/product-video-upload/save', 'productVideoUploadUpdate')->name('mm.product.video.upload.save');

        Route::get('/marketing-master/assembly-video-req', 'assemblyVideoReq')->name('mm.assembly.video.posted');
        Route::get('/assembly-video-req/view-data', 'getAssemblyVideoPostedData');
        Route::post('/assembly-video-req/save', 'asseblyStoreOrUpdate')->name('assembly_video_req.store_or_update');

        Route::get('/marketing-master/assembly-video-upload', 'assemblyVideoUploadView')->name('mm.assembly.video.upload');
        Route::get('/assembly-video-upload/view-data', 'getAssemblyVideoUploadData');
        Route::post('/assembly-video-upload/save', 'assemblyVideoUploadUpdate')->name('assembly_video_upload.store_or_update');

        Route::get('/marketing-master/3d-video-req', 'threeDVideoReq')->name('mm.3d.video.posted');
        Route::get('/3d-video-req/view-data', 'getThreeDVideoPostedData');
        Route::post('/3d-video-req/save', 'threeDStoreOrUpdate')->name('3d_video_req.store_or_update');

        Route::get('/marketing-master/3d-video-upload', 'threeDVideoUploadView')->name('mm.3d.video.upload');
        Route::get('/3d-video-upload/view-data', 'getThreeDVideoUploadData');
        Route::post('/3d-video-upload/save', 'threeDVideoUploadUpdate')->name('3d_video_upload.store_or_update');

        Route::get('/marketing-master/360-video-req', 'three60VideoReq')->name('mm.360.video.posted');
        Route::get('/360-video-req/view-data', 'getThree60VideoPostedData');
        Route::post('/360-video-req/save', 'three60StoreOrUpdate')->name('360_video_req.store_or_update');

        Route::get('/marketing-master/360-video-upload', 'three60VideoUploadView')->name('mm.360.video.upload');
        Route::get('/360-video-upload/view-data', 'getThree60VideoUploadData');
        Route::post('/360-video-upload/save', 'three60VideoUploadUpdate')->name('360_video_upload.store_or_update');

        Route::get('/marketing-master/benefits-video-req', 'benefitsVideoReq')->name('mm.benefits.video.posted');
        Route::get('/benefits-video-req/view-data', 'getBenefitsVideoPostedData');
        Route::post('/benefits-video-req/save', 'benefitsStoreOrUpdate')->name('benefits_video_req.store_or_update');

        Route::get('/marketing-master/benefits-video-upload', 'benefitsVideoUploadView')->name('mm.benefits.video.upload');
        Route::get('/benefits-video-upload/view-data', 'getBenefitsVideoUploadData');
        Route::post('/benefits-video-upload/save', 'benefitsVideoUploadUpdate')->name('benefits_video_upload.store_or_update');

        Route::get('/marketing-master/diy-video-req', 'diyVideoReq')->name('mm.diy.video.posted');
        Route::get('/diy-video-req/view-data', 'getDiyVideoPostedData');
        Route::post('/diy-video-req/save', 'diyStoreOrUpdate')->name('diy_video_req.store_or_update');

        Route::get('/marketing-master/diy-video-upload', 'diyVideoUploadView')->name('mm.diy.video.upload');
        Route::get('/diy-video-upload/view-data', 'getDiyVideoUploadData');
        Route::post('/diy-video-upload/save', 'diyVideoUploadUpdate')->name('diy_video_upload.store_or_update');

        Route::get('/marketing-master/shoppable-video-req', 'shoppableVideoReq')->name('mm.shoppable.video.posted');
        Route::get('/shoppable-video-req/view-data', 'getShoppableVideoPostedData');
        Route::post('/shoppable-video-req/save', 'shoppableStoreOrUpdate')->name('shoppable_video_req.store_or_update');

        Route::post('/video-import', 'import')->name('video.import');
    });

    Route::controller(ClaimReimbursementController::class)->group(function () {
        Route::get('/claim-reimbursement', 'index')->name('claim.reimbursement');
        Route::get('/claim-reimbursement/view-data', 'getViewClaimReimbursementData');
        Route::get('/claim-reimbursement/pending-summary', 'getPendingSummary')->name('claim.reimbursement.pending-summary');
        Route::get('/claim-reimbursement/sku-supplier', 'getSkuSupplier')->name('claim.reimbursement.sku-supplier');
        Route::post('/claim-reimbursement/save', 'saveClaimReimbursement')->name('claim.reimbursement.save');
        Route::post('/claim-reimbursement/{id}/update', 'updateClaim')->name('claim.reimbursement.update');
        Route::post('/claim-reimbursement/{id}/items', 'updateClaimItems')->name('claim.reimbursement.items');
        Route::post('/claim-reimbursement/{id}/video', 'updateVideo')->name('claim.reimbursement.video');
        Route::post('/claim-reimbursement/{id}/received-amount', 'updateReceivedAmount')->name('claim.reimbursement.received-amount');
        Route::post('/claim-reimbursement/{id}/action', 'addAction')->name('claim.reimbursement.action');
        Route::post('/claim-reimbursement/{id}/details-note', 'updateDetailsNote')->name('claim.reimbursement.details-note');
        Route::post('/claim-reimbursement/{id}/follow-up', 'updateFollowUpDate')->name('claim.reimbursement.follow-up');
        Route::post('/claim-reimbursement/{id}/archive', 'toggleArchive')->name('claim.reimbursement.archive');
    });

    Route::controller(VideoAdsMasterController::class)->group(function () {
        Route::get('/tiktok-video-ad', 'tiktokIndex')->name('tiktok.ads.master');
        Route::get('/tikotok-video-ads', 'getTikTokVideoAdsData');
        Route::post('/tiktok-video-ads/save', 'saveTiktokVideoAds')->name('tiktok_video_ads.save');

        Route::get('/facebook-video-ad', 'facebookVideoAdView')->name('facebook.ads.master');
        Route::get('/facebook-video-ads', 'getFacebookVideoAdsData');
        Route::post('/facebook-video-ads/save', 'saveFacebookVideoAds')->name('facebook_video_ads.save');

        // Facebook Video Ads Groups and Categories (using Group Master's groups/categories)
        Route::post('/facebook-video-ads-update-field', 'updateFacebookVideoAdField')->name('facebook.video.ads.update.field');
        Route::post('/facebook-video-ads-upload-excel', 'uploadFacebookVideoAdsExcel')->name('facebook.video.ads.upload.excel');
        Route::get('/facebook-video-ads-download-excel', 'downloadFacebookVideoAdsExcel')->name('facebook.video.ads.download.excel');

        Route::get('/facebook-feed-ad', 'facebookFeedAdView')->name('facebook.feed.ads.master');
        Route::get('/facebook-feed-ads', 'getFacebookFeedAdsData');
        Route::post('/facebook-feed-ads/save', 'saveFacebookFeedAds')->name('facebook_feed_ads.save');

        Route::get('/facebook-reel-ad', 'facebookReelAdView')->name('facebook.reel.ads.master');
        Route::get('/facebook-reel-ads', 'getFacebookReelAdsData');
        Route::post('/facebook-reel-ads/save', 'saveFacebookReelAds')->name('facebook_reel_ads.save');

        Route::get('/instagram-video-ad', 'InstagramVideoAdView')->name('instagram.ads.master');
        Route::get('/instagram-video-ads', 'getInstagramVideoAdsData');
        Route::post('/instagram-video-ads/save', 'saveInstagramVideoAds')->name('instagram_video_ads.save');

        Route::get('/instagram-feed-ad', 'instagramFeedAdView')->name('instagram.feed.ads.master');

        Route::get('/instagram-feed-ads', 'getInstagramFeedAdsData');
        Route::post('/instagram-feed-ads/save', 'saveInstagramFeedAds')->name('instagram_feed_ads.save');

        Route::get('/instagram-reel-ad', 'instagramReelAdView')->name('instagram.reel.ads.master');
        Route::get('/instagram-reel-ads', 'getInstagramReelAdsData');
        Route::post('/instagram-reel-ads/save', 'saveInstagramReelAds')->name('instagram_reel_ads.save');

        Route::get('/youtube-video-ad', 'youtubeVideoAdView')->name('youtube.ads.master');
        Route::get('/youtube-video-ads', 'getYoutubeVideoAdsData');
        Route::post('/youtube-video-ads/save', 'saveYoutubeVideoAds')->name('youtube_video_ads.save');

        Route::get('/youtube-shorts-ad', 'youtubeShortsAdView')->name('youtube.shorts.ads.master');
        Route::get('/youtube-shorts-ads', 'getYoutubeShortsAdsData');
        Route::post('/youtube-shorts-ads/save', 'saveYoutubeShortsAds')->name('youtube_shorts_ads.save');
    });

    Route::controller(ShoppableVideoController::class)->group(function () {
        Route::get('/shoppable-video/one-ration', 'oneRation')->name('one.ration');
        Route::get('/one-ration-video/view-data', 'getOneRatioVideoData');
        Route::post('/one-ration-video/save', 'saveOneRationVideo');

        Route::get('/shoppable-video/four-ration', 'fourRation')->name('four.ration');
        Route::get('/four-ration-video/view-data', 'getFourRatioVideoData');
        Route::post('/four-ration-video/save', 'saveFourRationVideo');

        Route::get('/shoppable-video/nine-ration', 'nineRation')->name('nine.ration');
        Route::get('/nine-ration-video/view-data', 'getNineRatioVideoData');
        Route::post('/nine-ration-video/save', 'saveNineRationVideo');
        Route::post('/nine-ration-video/change-ratio', 'changeNineRationRatio');
        Route::post('/nine-ration-video/import', 'importNineRationVideo');
        Route::get('/nine-ration-video/export', 'exportNineRationVideo');

        Route::get('/shoppable-video/sixteen-ration', 'sixteenRation')->name('sixteen.ration');
        Route::get('/sixteen-ration-video/view-data', 'getSixteenRatioVideoData');
        Route::post('/sixteen-ration-video/save', 'saveSixteenRationVideo');
        Route::post('/sixteen-ration-video/change-ratio', 'changeSixteenRationRatio');
        Route::post('/sixteen-ration-video/import', 'importSixteenRationVideo');
        Route::get('/sixteen-ration-video/export', 'exportSixteenRationVideo');
    });

    Route::controller(\App\Http\Controllers\MarketingMaster\RationVideoUploadController::class)->prefix('ration-video')->group(function () {
        Route::post('/upload-chunk', 'chunk');
        Route::post('/{ratio}/upload', 'finish')->whereIn('ratio', ['nine', 'sixteen']);
        Route::get('/uploads', 'index');
        Route::get('/uploads/{id}/download', 'download')->whereNumber('id');
        Route::delete('/uploads/{id}', 'destroy')->whereNumber('id');
        Route::get('/download', 'downloadCurrent');
    });

    Route::controller(CampaignImportController::class)->group(function () {
        Route::get('campaign', 'index')->name('campaign');
        Route::get('/campaign/under-utilised/', 'budgetUnderUtilised')->name('campaign.under');
        Route::get('/campaign/over-utilised/', 'budgetOverUtilised')->name('campaign.over');
        Route::post('/upload-csv', 'upload');
        Route::post('campaigns/update-note', 'updateField')->name('campaigns.update-note');
        Route::post('/campaigns/data', 'getCampaigns')->name('campaigns.data');
        Route::get('/campaigns/list', 'getCampaignsData')->name('campaigns.list');
        // Route::post('/campaign/save', 'storeOrUpdateCampaign')->name('campaign.save');
    });

    Route::controller(AmazonSpBudgetController::class)->group(function () {
        Route::get('/amazon-sp/amz-utilized-bgt-kw', 'amzUtilizedBgtKw')->name('amazon-sp.amz-utilized-bgt-kw');
        Route::get('/amazon-sp/get-amz-utilized-bgt-kw', 'getAmzUtilizedBgtKw');
        Route::get('/amazon-sp/get-utilization-chart-data', 'getAmazonUtilizationChartData');
        Route::get('/amazon-sp/get-utilization-counts', 'getAmazonUtilizationCounts');
        Route::post('/update-amazon-sp-bid-price', 'updateAmazonSpBidPrice');
        Route::put('/update-keywords-bid-price', 'updateCampaignKeywordsBid');

        // Consolidated Amazon Utilized pages (KW, PT, HL)
        Route::get('/amazon/utilized/kw/ads/data', 'getAmazonUtilizedKwAdsData');
        Route::get('/amazon/utilized/kw/parent-datsheet-info', 'getAmazonUtilizedParentDatsheetInfo');
        Route::get('/amazon/utilized/pt/ads/data', 'getAmazonUtilizedPtAdsData');
        Route::get('/amazon/get-utilization-counts', 'getAmazonUtilizationCounts');
        Route::get('/amazon/get-utilization-chart-data', 'getAmazonUtilizationChartData');
        Route::get('/amazon/utilized/chart/filter', 'filterAmazonUtilizedChart')->name('amazon.utilized.chart.filter');

        // ACOS Action History Routes
        Route::post('/amazon/save-acos-action-history', 'saveAcosActionHistory');
        Route::get('/amazon/get-acos-action-history', 'getAcosActionHistory');

        Route::get('/amazon-sp/amz-utilized-bgt-pt', 'amzUtilizedBgtPt')->name('amazon-sp.amz-utilized-bgt-pt');
        Route::get('/amazon-sp/get-amz-utilized-bgt-pt', 'getAmzUtilizedBgtPt');
        Route::put('/update-amazon-sp-targets-bid-price', 'updateCampaignTargetsBid');
        Route::post('/update-amazon-nr-nrl-fba', 'updateNrNRLFba');

        // SBID M and Approve routes
        Route::post('/save-amazon-sbid-m', 'saveAmazonSbidM');
        Route::post('/approve-amazon-sbid', 'approveAmazonSbid');
    });

    Route::controller(AmazonSbBudgetController::class)->group(function () {
        Route::get('/amazon-sb/amz-utilized-bgt-hl', 'amzUtilizedBgtHl')->name('amazon-sb.amz-utilized-bgt-hl');
        Route::get('/amazon-sb/get-amz-utilized-bgt-hl', 'getAmzUtilizedBgtHl');
        Route::post('/update-amazon-sb-bid-price', 'updateAmazonSbBidPrice');
        Route::put('/amazon-sb/update-keywords-bid-price', 'updateCampaignKeywordsBid');

        // Consolidated Amazon HL Utilized (JSON API for legacy consumers)
        Route::get('/amazon/utilized/hl/ads/data', 'getAmazonUtilizedHlAdsData');

        Route::get('/amazon-sb/amz-under-utilized-bgt-hl', 'amzUnderUtilizedBgtHl')->name('amazon-sb.amz-under-utilized-bgt-hl');
        Route::get('/amazon-sb/get-amz-under-utilized-bgt-hl', 'getAmzUnderUtilizedBgtHl');
        Route::post('/update-amazon-under-sb-bid-price', 'updateUnderAmazonSbBidPrice');
    });

    Route::controller(AmzUnderUtilizedBgtController::class)->group(function () {
        Route::get('/amazon-sp/amz-under-utilized-bgt-kw', 'amzUnderUtilizedBgtKw')->name('amazon-sp.amz-under-utilized-bgt-kw');
        Route::get('/amazon-sp/get-amz-under-utilized-bgt-kw', 'getAmzUnderUtilizedBgtKw');
        Route::post('/update-amazon-under-utilized-sp-bid-price', 'updateAmazonSpBidPrice');
        Route::put('/update-keywords-bid-price', 'updateCampaignKeywordsBid');
        Route::put('/update-amz-under-targets-bid-price', 'updateCampaignTargetsBid');

        Route::get('/amazon-sp/amz-under-utilized-bgt-pt', 'amzUnderUtilizedBgtPt')->name('amazon-sp.amz-under-utilized-bgt-pt');
        Route::get('/amazon-sp/get-amz-under-utilized-bgt-pt', 'getAmzUnderUtilizedBgtPt');
    });

    Route::controller(AmzCorrectlyUtilizedController::class)->group(function () {
        Route::get('/amazon/correctly-utilized-bgt-kw', 'correctlyUtilizedKw')->name('amazon.amz-correctly-utilized-bgt-kw');
        Route::get('/get-amz-correctly-utilized-bgt-kw', 'getAmzCorrectlyUtilizedBgtKw');

        Route::get('/amazon/correctly-utilized-bgt-hl', 'correctlyUtilizedHl')->name('amazon.amz-correctly-utilized-bgt-hl');
        Route::get('/get-amz-correctly-utilized-bgt-hl', 'getAmzCorrectlyUtilizedBgtHl');

        Route::get('/amazon/correctly-utilized-bgt-pt', 'correctlyUtilizedPt')->name('amazon.amz-correctly-utilized-bgt-pt');
        Route::get('/get-amz-correctly-utilized-bgt-pt', 'getAmzCorrectlyUtilizedBgtPt');
    });

    Route::controller(AmazonAdRunningController::class)->group(function () {
        Route::get('/amazon/ad-running/list', 'index')->name('amazon.ad-running.list');
        Route::get('/amazon/ad-running/data', 'getAmazonAdRunningData');
    });

    Route::controller(AmazonPinkDilAdController::class)->group(function () {
        Route::get('/amazon/pink-dil/kw/ads', 'amazonPinkDilKwAds')->name('amazon.pink.dil.kw.ads');
        Route::get('/amazon/pink-dil/kw/ads/data', 'getAmazonPinkDilKwAdsData');

        Route::get('/amazon/pink-dil/pt/ads', 'amazonPinkDilPtAds')->name('amazon.pink.dil.pt.ads');
        Route::get('/amazon/pink-dil/pt/ads/data', 'getAmazonPinkDilPtAdsData');
    });

    Route::get('/ai-title-manager', [\App\Http\Controllers\ProductMaster\ProductMasterController::class, 'aiTitleManager'])->name('ai.title.manager');
    Route::get('/api/ai-title-data', [\App\Http\Controllers\ProductMaster\ProductMasterController::class, 'getAiTitleData'])->name('ai.title.data');
    Route::post('/api/ai-title-generate', [\App\Http\Controllers\ProductMaster\ProductMasterController::class, 'generateAiTitle'])->name('ai.title.generate');
    Route::post('/api/ai-title-push', [\App\Http\Controllers\ProductMaster\ProductMasterController::class, 'pushTitleToMarketplace'])->name('ai.title.push');

    // FaceBook Adds Manager
    Route::controller(FacebookAddsManagerController::class)->group(function () {
        Route::post('/meta-ads/sync-meta-api', 'syncMetaAdsFromApi')->name('meta.ads.sync');

        // Group management routes
        Route::get('/meta-ads/group/list', 'getMetaAdGroups')->name('meta.ads.group.list');
        Route::post('/meta-ads/group/store', 'storeGroup')->name('meta.ads.group.store');
        Route::delete('/meta-ads/group/delete', 'deleteMetaAdGroup')->name('meta.ads.group.delete');

        // Import/Export routes
        Route::post('/meta-ads/import', 'importAds')->name('meta.ads.import');
        Route::post('/meta-ads/export', 'exportAds')->name('meta.ads.export');

        // Raw Facebook Ads Data routes
        Route::get('/meta-ads/raw-data', 'showRawAdsData')->name('meta.ads.raw');
        Route::get('/meta-ads/raw-data/fetch', 'fetchRawAdsData')->name('meta.ads.raw.data');
        Route::get('/meta-ads/saved-raw', 'showSavedRawAds')->name('meta.ads.saved.raw');
        Route::get('/meta-ads/saved-raw/data', 'getSavedRawAdsData')->name('meta.ads.saved.raw.data');
        Route::get('/meta-ads/saved-raw/sales-stats', 'getSavedRawAdsSalesStats')->name('meta.ads.saved.raw.sales.stats');
        Route::get('/meta-ads/saved-raw/export', 'exportSavedRawAds')->name('meta.ads.saved.raw.export');
        Route::get('/meta-ads/test-connection', 'testMetaApiConnection')->name('meta.ads.test.connection');
    });

    // Meta Ads Manager - Comprehensive Module
    Route::controller(\App\Http\Controllers\MarketingMaster\MetaAdsManagerController::class)->group(function () {
        // Dashboard
        Route::get('/meta-ads-manager/dashboard', 'dashboard')->name('meta.ads.manager.dashboard');

        // Accounts
        Route::get('/meta-ads-manager/accounts', 'accounts')->name('meta.ads.manager.accounts');
        Route::get('/meta-ads-manager/accounts/data', 'accountsData')->name('meta.ads.manager.accounts.data');

        // Campaigns
        Route::get('/meta-ads-manager/campaigns', 'campaigns')->name('meta.ads.manager.campaigns');
        Route::get('/meta-ads-manager/campaigns/data', 'campaignsData')->name('meta.ads.manager.campaigns.data');
        Route::post('/meta-ads-manager/campaigns/groups', 'storeGroup')->name('meta.ads.manager.campaigns.groups.store');
        Route::post('/meta-ads-manager/campaigns/ad-types', 'storeAdType')->name('meta.ads.manager.campaigns.ad-types.store');
        Route::post('/meta-ads-manager/campaigns/{campaignId}/group', 'updateCampaignGroup')->name('meta.ads.manager.campaigns.group.update');
        Route::post('/meta-ads-manager/campaigns/{campaignId}/parent', 'updateCampaignParent')->name('meta.ads.manager.campaigns.parent.update');
        Route::post('/meta-ads-manager/campaigns/{campaignId}/ad-type', 'updateCampaignAdType')->name('meta.ads.manager.campaigns.ad-type.update');

        // AdSets
        Route::get('/meta-ads-manager/adsets', 'adsets')->name('meta.ads.manager.adsets');
        Route::get('/meta-ads-manager/adsets/data', 'adsetsData')->name('meta.ads.manager.adsets.data');

        // Ads
        Route::get('/meta-ads-manager/ads', 'ads')->name('meta.ads.manager.ads');
        Route::get('/meta-ads-manager/ads/data', 'adsData')->name('meta.ads.manager.ads.data');

        // Actions
        Route::post('/meta-ads-manager/update-status', 'updateStatus')->name('meta.ads.manager.update.status');
        Route::post('/meta-ads-manager/update-budget', 'updateBudget')->name('meta.ads.manager.update.budget');
        Route::post('/meta-ads-manager/bulk-update', 'bulkUpdate')->name('meta.ads.manager.bulk.update');

        // Automation
        Route::get('/meta-ads-manager/automation', 'automation')->name('meta.ads.manager.automation');
        Route::get('/meta-ads-manager/automation/create', 'createRule')->name('meta.ads.manager.automation.create');
        Route::post('/meta-ads-manager/automation', 'storeRule')->name('meta.ads.manager.automation.store');
        Route::get('/meta-ads-manager/automation/{id}/edit', 'editRule')->name('meta.ads.manager.automation.edit');
        Route::put('/meta-ads-manager/automation/{id}', 'updateRule')->name('meta.ads.manager.automation.update');
        Route::delete('/meta-ads-manager/automation/{id}', 'deleteRule')->name('meta.ads.manager.automation.delete');

        // Logs
        Route::get('/meta-ads-manager/logs', 'logs')->name('meta.ads.manager.logs');

        // Export
        Route::get('/meta-ads-manager/export', 'export')->name('meta.ads.manager.export');
    });

    // FB Sales (CSV template upload + grid)
    Route::controller(FacebookMarketplaceController::class)->group(function () {
        Route::get('/facebook-marketplace',              'index')->name('facebook.marketplace');
        Route::get('/facebook-marketplace/data',         'getData')->name('facebook.marketplace.data');
        Route::get('/facebook-marketplace/template',     'downloadTemplate')->name('facebook.marketplace.template');
        Route::post('/facebook-marketplace/upload',      'upload')->name('facebook.marketplace.upload');
        Route::delete('/facebook-marketplace/{id}',      'destroy')->name('facebook.marketplace.destroy')->whereNumber('id');
    });

    Route::controller(InstagramAdsManagerController::class)->group(function () {
        Route::get('/instagram-ads-control/data', 'index')->name('instagram.ads.index');
    });

    Route::controller(YoutubeAdsManagerController::class)->group(function () {
        Route::get('/youtube-ads-control/data', 'index')->name('youtube.ads.index');
    });

    Route::controller(AmazonACOSController::class)->group(function () {
        Route::get('/amazon-acos-kw-control', 'amazonAcosKwControl')->name('amazon.acos.kw.control');
        Route::get('/amazon-acos-kw-control-data', 'amazonAcosKwControlData')->name('amazon.acos.kw.control.data');
        Route::get('/amazon-acos-pt-control', 'amazonAcosPtControl')->name('amazon.acos.pt.control');
        Route::get('/amazon-acos-pt-control-data', 'amazonAcosPtControlData')->name('amazon.acos.pt.control.data');

        Route::put('/update-amazon-campaign-bgt-price', 'updateAmazonCampaignBgt');
        Route::post('/toggle-amazon-sp-campaign-status', 'toggleAmazonSpCampaignStatus');
        Route::post('/toggle-amazon-sb-campaign-status', 'toggleAmazonSbCampaignStatus');
        Route::post('/toggle-amazon-sku-ads', 'toggleAmazonSkuAds');
        Route::put('/update-amazon-sb-campaign-bgt-price', 'updateAmazonSbCampaignBgt');
    });

    Route::controller(AmazonCPCZeroController::class)->group(function () {
        Route::get('/amazon-kw-cpc-zero/list', 'getKwCpcZeroView')->name('amazon.kw.cpc.zero.list');
        Route::get('/amazon-kw-cpc-zero-view-data', 'getKwCpcZeroData');
        Route::get('/amazon-pt-cpc-zero/list', 'getPtCpcZeroView')->name('amazon.pt.cpc.zero.list');
        Route::get('/amazon-pt-cpc-zero-view-data', 'getPtCpcZeroData');
    });

    Route::controller(AmazonFbaAcosController::class)->group(function () {
        Route::get('/amazon-fba/acos-kw-control', 'amazonFbaAcosKwView')->name('amazon.fba.acos.kw.control');
        Route::get('/amazon-fba/acos-kw-control-data', 'amazonFbaAcosKwControlData')->name('amazon.fba.acos.kw.control.data');
        Route::get('/amazon-fba/acos-pt-control', 'amazonFbaAcosPtView')->name('amazon.fba.acos.pt.control');
        Route::get('/amazon-fba/acos-pt-control-data', 'amazonFbaAcosPtControlData')->name('amazon.fba.acos.pt.control.data');
    });

    // Amazon FBA bid automation health endpoint (last command run info; public for monitoring).
    Route::get('/amazon/fba/bid-auto-update/health', function () {
        $health = cache()->get('amazon_fba_bid_update_health');

        if (empty($health)) {
            return response()->json([
                'status' => 'NO_DATA',
                'health' => null,
            ]);
        }

        return response()->json([
            'status' => 'OK',
            'health' => $health,
        ]);
    })->withoutMiddleware([\App\Http\Middleware\Authenticate::class]);

    // ebay ads section — utilization / ACOS / pink-dil pages removed.
    // NR save stays because the live eBay page still posts to it.
    Route::controller(EbayOverUtilizedBgtController::class)->group(function () {
        Route::post('/update-ebay-nr-data', 'updateNrData');
    });

    // Ads Rule PMT + Multi Buy: each eBay account has its own ranges, On/Off switch and discounts.
    foreach (['ebay1' => '/ebay', 'ebay2' => '/ebay2', 'ebay3' => '/ebay3'] as $ebayRulesAccount => $ebayRulesBase) {
        $ebayRulesCtl = \App\Http\Controllers\Campaigns\EbayAccountRulesController::class;
        $ebayRulesName = $ebayRulesAccount === 'ebay1' ? 'ebay' : $ebayRulesAccount;
        Route::get($ebayRulesBase.'/campaign-ads/pmt-category-bids', [$ebayRulesCtl, 'getPmtCategoryBids'])->defaults('account', $ebayRulesAccount)->name($ebayRulesName.'.campaign.ads.pmt.category.bids');
        Route::post($ebayRulesBase.'/campaign-ads/pmt-category-bids', [$ebayRulesCtl, 'savePmtCategoryBids'])->defaults('account', $ebayRulesAccount)->name($ebayRulesName.'.campaign.ads.pmt.category.bids.save');
        Route::post($ebayRulesBase.'/campaign-ads/pmt-rule-switch', [$ebayRulesCtl, 'savePmtRuleSwitch'])->defaults('account', $ebayRulesAccount)->name($ebayRulesName.'.campaign.ads.pmt.rule.switch');
        Route::get($ebayRulesBase.'/campaign-ads/ebay-update-status', [$ebayRulesCtl, 'getEbayUpdateStatus'])->defaults('account', $ebayRulesAccount)->name($ebayRulesName.'.campaign.ads.ebay.update.status');
        Route::get($ebayRulesBase.'/campaign-ads/category-options', [$ebayRulesCtl, 'getCategoryOptions'])->defaults('account', $ebayRulesAccount)->name($ebayRulesName.'.campaign.ads.category.options');
        Route::post($ebayRulesBase.'/campaign-ads/category-override', [$ebayRulesCtl, 'saveCategoryOverride'])->defaults('account', $ebayRulesAccount)->name($ebayRulesName.'.campaign.ads.category.override');
        Route::get($ebayRulesBase.'/campaign-ads/multi-buy-rule', [$ebayRulesCtl, 'getMultiBuyRule'])->defaults('account', $ebayRulesAccount)->name($ebayRulesName.'.campaign.ads.multi.buy');
        Route::post($ebayRulesBase.'/campaign-ads/multi-buy-rule', [$ebayRulesCtl, 'saveMultiBuyRule'])->defaults('account', $ebayRulesAccount)->name($ebayRulesName.'.campaign.ads.multi.buy.save');
    }

    Route::controller(EbayCampaignAdsController::class)->group(function () {
        Route::get('/ebay/campaign-ads', 'index')->name('ebay.campaign.ads');
        Route::get('/ebay/campaign-ads/badges', 'getBadgeSummary')->name('ebay.campaign.ads.badges');
        Route::get('/ebay/campaign-ads/data', 'getData')->name('ebay.campaign.ads.data');
        Route::get('/ebay/campaign-ads/relist-health', 'relistHealth')->name('ebay.campaign.ads.relist.health');
        Route::post('/ebay/campaign-ads/relist-health/run', 'relistHealthRun')->middleware('throttle:6,1')->name('ebay.campaign.ads.relist.health.run');
        Route::get('/ebay/y-spend-history', 'ySpendHistory')->name('ebay.y.spend.history');
        Route::get('/ebay/listing-report-history', 'listingReportHistory')->name('ebay.listing.report.history');
        Route::get('/ebay/campaign-ads/rule', 'getRule')->name('ebay.campaign.ads.rule');
        Route::post('/ebay/campaign-ads/rule', 'saveRule')->name('ebay.campaign.ads.rule.save');
        Route::get('/ebay/campaign-ads/dil-rule', 'getDilRule')->name('ebay.campaign.ads.dil.rule');
        Route::post('/ebay/campaign-ads/dil-rule', 'saveDilRule')->name('ebay.campaign.ads.dil.rule.save');
        Route::post('/ebay/campaign-ads/push-selected', 'pushSelected')->name('ebay.campaign.ads.push.selected');
        Route::get('/ebay/campaign-ads/campaigns', 'getCampaignList')->name('ebay.campaign.ads.campaigns');
        Route::post('/ebay/campaign-ads/enroll', 'enrollInCampaign')->name('ebay.campaign.ads.enroll');
        Route::post('/ebay/campaign-ads/auto-enroll-eligible', 'autoEnrollEligibleHttp')->name('ebay.campaign.ads.auto.enroll');
    });

    Route::controller(\App\Http\Controllers\Campaigns\EbayPromotedStoresController::class)->group(function () {
        Route::get('/ebay/promoted-stores', 'index')->name('ebay.promoted.stores');
        Route::get('/ebay/promoted-stores/data', 'data')->name('ebay.promoted.stores.data');
        Route::post('/ebay/promoted-stores/fetch', 'fetch')->middleware('throttle:6,1')->name('ebay.promoted.stores.fetch');
        Route::post('/ebay/promoted-stores/campaign-name', 'saveCampaignName')->name('ebay.promoted.stores.campaign.name');
    });

    Route::controller(EbayKwPromotedController::class)->group(function () {
        Route::get('/ebay/kw-promoted', 'index')->name('ebay.kw.promoted');
        Route::get('/ebay/kw-promoted/data', 'data')->name('ebay.kw.promoted.data');
        Route::match(['get', 'post'], '/ebay/kw-promoted/sbid-rule', 'sbidRule')->name('ebay.kw.promoted.sbid-rule');
        Route::match(['get', 'post'], '/ebay/kw-promoted/bgt-rules', 'budgetRules')->name('ebay.kw.promoted.bgt-rules');
        Route::post('/ebay/kw-promoted/pull', 'pull')->name('ebay.kw.promoted.pull');
        Route::get('/ebay/kw-promoted/pull-status', 'pullStatus')->name('ebay.kw.promoted.pull.status');
    });

    Route::controller(EbayKwPromotedController::class)->group(function () {
        Route::get('/ebay2/kw-promoted', 'index')->defaults('account', 'ebay2')->name('ebay2.kw.promoted');
        Route::get('/ebay2/kw-promoted/data', 'data')->defaults('account', 'ebay2')->name('ebay2.kw.promoted.data');
        Route::match(['get', 'post'], '/ebay2/kw-promoted/sbid-rule', 'sbidRule')->defaults('account', 'ebay2')->name('ebay2.kw.promoted.sbid-rule');
        Route::match(['get', 'post'], '/ebay2/kw-promoted/bgt-rules', 'budgetRules')->defaults('account', 'ebay2')->name('ebay2.kw.promoted.bgt-rules');
        Route::post('/ebay2/kw-promoted/budget-cap', 'saveBudgetCap')->defaults('account', 'ebay2')->name('ebay2.kw.promoted.budget-cap');
        Route::post('/ebay2/kw-promoted/pull', 'pull')->defaults('account', 'ebay2')->name('ebay2.kw.promoted.pull');
        Route::get('/ebay2/kw-promoted/pull-status', 'pullStatus')->defaults('account', 'ebay2')->name('ebay2.kw.promoted.pull.status');
    });

    Route::controller(Ebay2CampaignAdsController::class)->group(function () {
        Route::get('/ebay2/campaign-ads', 'index')->name('ebay2.campaign.ads');
        Route::get('/ebay2/campaign-ads/badges', 'getBadgeSummary')->name('ebay2.campaign.ads.badges');
        Route::get('/ebay2/campaign-ads/data', 'getData')->name('ebay2.campaign.ads.data');
        Route::get('/ebay2/campaign-ads/relist-health', 'relistHealth')->name('ebay2.campaign.ads.relist.health');
        Route::post('/ebay2/campaign-ads/relist-health/run', 'relistHealthRun')->middleware('throttle:6,1')->name('ebay2.campaign.ads.relist.health.run');
        Route::get('/ebay2/listing-report-history', 'listingReportHistory')->name('ebay2.listing.report.history');
        Route::post('/ebay2/campaign-ads/push-selected', 'pushSelected')->name('ebay2.campaign.ads.push.selected');
        Route::get('/ebay2/campaign-ads/campaigns', 'getCampaignList')->name('ebay2.campaign.ads.campaigns');
        Route::post('/ebay2/campaign-ads/enroll', 'enrollInCampaign')->name('ebay2.campaign.ads.enroll');
        Route::post('/ebay2/campaign-ads/auto-enroll-eligible', 'autoEnrollEligibleHttp')->name('ebay2.campaign.ads.auto.enroll');
    });

    Route::controller(Ebay3CampaignAdsController::class)->group(function () {
        Route::get('/ebay3/campaign-ads', 'index')->name('ebay3.campaign.ads');
        Route::get('/ebay3/campaign-ads/badges', 'getBadgeSummary')->name('ebay3.campaign.ads.badges');
        Route::get('/ebay3/campaign-ads/data', 'getData')->name('ebay3.campaign.ads.data');
        Route::get('/ebay3/campaign-ads/campaigns', 'getCampaignList')->name('ebay3.campaign.ads.campaigns');
        Route::post('/ebay3/campaign-ads/enroll', 'enrollInCampaign')->name('ebay3.campaign.ads.enroll');
    });

    Route::controller(EbayPMPAdsController::class)->group(function () {
        Route::get('/ebay/pmp/ads/data', 'getEbayPmpAdsData');
        Route::get('/ebay/pmp/debug/ebay-views/{sku}', 'debugEbaySkuViews')->where('sku', '.*');
        Route::get('/ebay/pmp/ads/filter', 'filterEbayPmpAds')->name('ebay.pmp.ads.filter');
        Route::get('/ebay/pmp/ads/campaign-chart', 'getCampaignChartData')->name('ebay.pmp.ads.campaign-chart');
        Route::post('/update-ebay-pmt-percenatge', 'updateEbayPercentage');
        Route::post('/update-ebay-pmt-sprice', 'saveEbayPMTSpriceToDatabase');
    });

    Route::controller(EbayMissingAdsController::class)->group(function () {
        Route::get('/ebay/ads/missing', 'index')->name('ebay.ads.missing');
        Route::get('/ebay/ads/missing/data', 'data')->name('ebay.ads.missing.data');
        Route::get('/ebay/ad-missing/list', 'index')->name('ebay.missing.ads');
        Route::get('/ebay/ad-missing/data', 'getEbayMissingAdsData');
        Route::post('/update-ebay-nrl-data', 'updateNrlData');
    });

    Route::controller(Ebay2MissingAdsController::class)->group(function () {
        Route::get('/ebay2/ads/missing', 'index')->name('ebay2.ads.missing');
        Route::get('/ebay2/ads/missing/data', 'data')->name('ebay2.ads.missing.data');
    });

    Route::controller(Ebay3MissingAdsController::class)->group(function () {
        Route::get('/ebay3/ads/missing', 'index')->name('ebay3.ads.missing');
        Route::get('/ebay3/ads/missing/data', 'data')->name('ebay3.ads.missing.data');
    });

    Route::controller(EbayViewsController::class)->group(function () {
        Route::get('/ebay-views/list', 'index')->name('ebay.views.data');
        Route::get('/ebay-views/get-data', 'getEbayViewsData');
    });

    // ebay 2 ads section — page routes removed; only the shared NR-data endpoint
    // is preserved here because `resources/views/market-places/ebayTwoAnalysis.blade.php`
    // still calls it.
    Route::controller(Ebay2PMTAdController::class)->group(function () {
        Route::post('/update-ebay2-nr-data', 'updateEbay2NrData');
    });

    // ebay 3 ads section — utilization / ACOS / pink-dil / keywords / running pages removed.
    // NR save stays because the live eBay 3 page still posts to it.
    Route::controller(Ebay3UtilizedAdsController::class)->group(function () {
        Route::post('/update-ebay3-nr-data', 'updateEbay3NrData');
    });

    Route::controller(WalmartUtilisationController::class)->group(function () {
        Route::get('/walmart/utilized/kw', 'index')->name('walmart.utilized.kw');
        Route::get('/walmart/over/utilized', 'overUtilisedView')->name('walmart.over.utilized');
        Route::get('/walmart/under/utilized', 'underUtilisedView')->name('walmart.under.utilized');
        Route::get('/walmart/correctly/utilized', 'correctlyUtilisedView')->name('walmart.correctly.utilized');
        Route::get('/walmart/utilized/kw/data', 'getWalmartAdsData');
    });

    Route::controller(WalmartMissingAdsController::class)->group(function () {
        Route::get('/walmart/missing/ads', 'index')->name('walmart.missing.ads');
        Route::get('/walmart/missing/ads/data', 'data')->name('walmart.missing.ads.data');
    });

    Route::controller(WalmartRunningAdsController::class)->group(function () {
        Route::get('/walmart/running/ads', 'index')->name('walmart.running.ads');
        Route::get('/walmart/running/ads/data', 'getWalmartRunningAdsData');
        Route::get('/adv-walmart/ad-running/save-data', 'getAdvWalmartRunningSaveData')->name('adv-walmart.ad-running.save-data');
    });
    // Missing Google Shopping Ads — parent grid + Inv + manual campaign link (+ like /amazon-ads/missing)
    Route::controller(GoogleShoppingAdsMissingController::class)->group(function () {
        Route::get('/google/shopping/missing', 'index')->name('google.shopping.ads.missing');
        Route::get('/google/shopping/missing/data', 'data')->name('google.shopping.ads.missing.data');
        Route::get('/google/shopping/missing/campaigns', 'campaigns')->name('google.shopping.ads.missing.campaigns');
        Route::post('/google/shopping/missing/link', 'link')->name('google.shopping.ads.missing.link');
        Route::post('/google/shopping/missing/unlink', 'unlink')->name('google.shopping.ads.missing.unlink');
        Route::post('/google/shopping/missing/delete', 'delete')->name('google.shopping.ads.missing.delete');
        Route::post('/google/shopping/missing/create', 'create')->name('google.shopping.ads.missing.create');
        Route::post('/google/shopping/missing/ai-negatives', 'aiNegativeKeywords')->name('google.shopping.ads.missing.ai-negatives');
        Route::post('/google/shopping/missing/push-negatives', 'pushNegativeKeywords')->name('google.shopping.ads.missing.push-negatives');
    });

    Route::controller(GoogleShoppingCampaignsController::class)->group(function () {
        Route::get('/google/shopping/google-shopping', 'index')->name('google.shopping.campaigns');
        Route::get('/google/shopping/google-shopping/data', 'data')->name('google.shopping.campaigns.data');
        Route::get('/google/shopping/google-shopping/rule', 'getRule')->name('google.shopping.campaigns.rule');
        Route::post('/google/shopping/google-shopping/rule', 'saveRule')->name('google.shopping.campaigns.rule.save');
        Route::get('/google/shopping/google-shopping/bgt-views-rule', 'getBgtViewsRule')->name('google.shopping.campaigns.bgt-views-rule');
        Route::post('/google/shopping/google-shopping/bgt-views-rule', 'saveBgtViewsRule')->name('google.shopping.campaigns.bgt-views-rule.save');
        Route::get('/google/shopping/google-shopping/bgt-cvr-rule', 'getBgtCvrRule')->name('google.shopping.campaigns.bgt-cvr-rule');
        Route::post('/google/shopping/google-shopping/bgt-cvr-rule', 'saveBgtCvrRule')->name('google.shopping.campaigns.bgt-cvr-rule.save');
        Route::get('/google/shopping/google-shopping/bgt-prc-rule', 'getBgtPrcRule')->name('google.shopping.campaigns.bgt-prc-rule');
        Route::post('/google/shopping/google-shopping/bgt-prc-rule', 'saveBgtPrcRule')->name('google.shopping.campaigns.bgt-prc-rule.save');
        Route::get('/google/shopping/google-shopping/bgt-acos-lt-rule', 'getBgtAcosLtRule')->name('google.shopping.campaigns.bgt-acos-lt-rule');
        Route::post('/google/shopping/google-shopping/bgt-acos-lt-rule', 'saveBgtAcosLtRule')->name('google.shopping.campaigns.bgt-acos-lt-rule.save');
        Route::get('/google/shopping/google-shopping/bgt-dil-rule', 'getBgtDilRule')->name('google.shopping.campaigns.bgt-dil-rule');
        Route::post('/google/shopping/google-shopping/bgt-dil-rule', 'saveBgtDilRule')->name('google.shopping.campaigns.bgt-dil-rule.save');
        Route::post('/google/shopping/google-shopping/push-sbgt', 'pushSbgtShoppingBudgets')->name('google.shopping.campaigns.push.sbgt');
        Route::post('/google/shopping/google-shopping/push-sbid', 'pushSbidShopping')->name('google.shopping.campaigns.push.sbid');
        Route::post('/google/shopping/google-shopping/toggle-status', 'toggleCampaignStatus')->name('google.shopping.campaigns.toggle.status');
        Route::post('/google/shopping/google-shopping/fix-item-ids', 'fixItemIds')->name('google.shopping.campaigns.fix.item.ids');
        Route::get('/google/shopping/google-shopping/campaign-skus', 'campaignSkus')->name('google.shopping.campaigns.campaign.skus');
        Route::post('/google/shopping/google-shopping/campaign-sku-action', 'campaignSkuAction')->name('google.shopping.campaigns.campaign.sku.action');
        Route::post('/google/shopping/google-shopping/keyword-planner', 'keywordPlannerIdeas')->name('google.shopping.campaigns.keyword.planner');
        Route::post('/google/shopping/google-shopping/keyword-planner/forecast', 'keywordPlannerForecast')->name('google.shopping.campaigns.keyword.planner.forecast');
        Route::post('/google/shopping/google-shopping/pull-data', 'pullData')->name('google.shopping.campaigns.pull.data');
        Route::get('/google/shopping/google-shopping/badge-history', 'badgeHistory')->name('google.shopping.campaigns.badge.history');
        Route::get('/google/shopping/google-shopping/badge-kpis', 'badgeKpis')->name('google.shopping.campaigns.badge.kpis');
        Route::get('/google/shopping/google-shopping/badge-util-dots', 'badgeUtilDots')->name('google.shopping.campaigns.badge.util');
        Route::get('/google/shopping/google-shopping/sbgt-history', 'sbgtHistory')->name('google.shopping.campaigns.sbgt.history');
        Route::get('/google/shopping/google-shopping/sbgt-breakdown', 'sbgtBreakdown')->name('google.shopping.campaigns.sbgt.breakdown');
        Route::post('/google/shopping/google-shopping/u7-distribution', 'u7Distribution')->name('google.shopping.campaigns.u7.distribution');
        Route::post('/google/shopping/google-shopping/u7-distribution-history', 'u7DistributionHistory')->name('google.shopping.campaigns.u7.history');
        Route::get('/google/shopping/google-shopping/negative-keywords', 'negativeKeywords')->name('google.shopping.campaigns.negatives');
        Route::post('/google/shopping/google-shopping/negative-keywords/add', 'addNegativeKeywords')->name('google.shopping.campaigns.negatives.add');

        // "Revised" page — campaign + negative-keyword count + amazon-style red/green audit dot & history
        Route::get('/google/shopping/google-shopping/revised', 'revisedPage')->name('google.shopping.campaigns.revised');
        Route::get('/google/shopping/google-shopping/revised/data', 'revisedPageData')->name('google.shopping.campaigns.revised.data');
        Route::post('/google/shopping/google-shopping/revised/save', 'revisedPageSave')->name('google.shopping.campaigns.revised.save');

        // Google Shopping Ads Audit page (amazon-style: Fixed? + details, red/green 30-day dot + history)
        Route::get('/google/shopping/google-shopping/audit', 'auditPage')->name('google.shopping.audit');
        Route::get('/google/shopping/google-shopping/audit/data', 'auditPageData')->name('google.shopping.audit.data');
        Route::post('/google/shopping/google-shopping/audit/save', 'auditPageSave')->name('google.shopping.audit.save');
    });

    // Google N Targeting (negative keywords) — KW cousins + push, same format as /amazon-ads/fbm-targeting
    Route::controller(\App\Http\Controllers\Campaigns\GoogleNegTargetingController::class)->group(function () {
        Route::get('/google/shopping/neg-targeting', 'index')->name('google.neg-targeting');
        Route::get('/google/shopping/neg-targeting/data', 'data')->name('google.neg-targeting.data');
        Route::post('/google/shopping/neg-targeting/push-check', 'pushCheck')->name('google.neg-targeting.push-check');
        Route::post('/google/shopping/neg-targeting/push', 'push')->name('google.neg-targeting.push');
        Route::post('/google/shopping/neg-targeting/pull', 'pull')->name('google.neg-targeting.pull');
        Route::get('/google/shopping/neg-targeting/pull-status', 'pullStatus')->name('google.neg-targeting.pull-status');
        Route::get('/google/shopping/neg-targeting/cousins/parents', 'cousinParents')->name('google.neg-targeting.cousins.parents');
        Route::post('/google/shopping/neg-targeting/cousins/add', 'cousinAdd')->name('google.neg-targeting.cousins.add');
        Route::post('/google/shopping/neg-targeting/cousins/remove', 'cousinRemove')->name('google.neg-targeting.cousins.remove');
        Route::post('/google/shopping/neg-targeting/cousins/name', 'cousinName')->name('google.neg-targeting.cousins.name');
    });

    // Missing Google SERP Ads — parent grid + Inv + manual campaign link (+ like /amazon-ads/missing)
    Route::controller(GoogleSerpAdsMissingController::class)->group(function () {
        Route::get('/google/shopping/google-serp/missing', 'index')->name('google.serp.ads.missing');
        Route::get('/google/shopping/google-serp/missing/data', 'data')->name('google.serp.ads.missing.data');
        Route::get('/google/shopping/google-serp/missing/campaigns', 'campaigns')->name('google.serp.ads.missing.campaigns');
        Route::post('/google/shopping/google-serp/missing/link', 'link')->name('google.serp.ads.missing.link');
        Route::post('/google/shopping/google-serp/missing/unlink', 'unlink')->name('google.serp.ads.missing.unlink');
    });

    // Google SERP campaigns — same grid + rule storage as Google Shopping above, but filtered to
    // campaigns whose name contains the word "SEARCH" (e.g. "DRUM THRONES SEARCH").
    Route::controller(GoogleSerpCampaignsController::class)->group(function () {
        Route::get('/google/shopping/google-serp', 'index')->name('google.serp.campaigns');
        Route::get('/google/shopping/google-serp/data', 'data')->name('google.serp.campaigns.data');
        Route::get('/google/shopping/google-serp/rule', 'getRule')->name('google.serp.campaigns.rule');
        Route::post('/google/shopping/google-serp/rule', 'saveRule')->name('google.serp.campaigns.rule.save');
        Route::post('/google/shopping/google-serp/push-sbgt', 'pushSbgtShoppingBudgets')->name('google.serp.campaigns.push.sbgt');
        Route::post('/google/shopping/google-serp/push-sbid', 'pushSbidShopping')->name('google.serp.campaigns.push.sbid');
        Route::get('/google/shopping/google-serp/badge-history', 'badgeHistory')->name('google.serp.campaigns.badge.history');
        Route::get('/google/shopping/google-serp/sbgt-history', 'sbgtHistory')->name('google.serp.campaigns.sbgt.history');
        Route::get('/google/shopping/google-serp/sbgt-breakdown', 'sbgtBreakdown')->name('google.serp.campaigns.sbgt.breakdown');
        Route::post('/google/shopping/google-serp/u7-distribution', 'u7Distribution')->name('google.serp.campaigns.u7.distribution');
        Route::post('/google/shopping/google-serp/u7-distribution-history', 'u7DistributionHistory')->name('google.serp.campaigns.u7.history');

        // Google SERP Ads Audit page (amazon-style: Fixed? + details, red/green 30-day dot + history)
        Route::get('/google/shopping/google-serp/audit', 'auditPage')->name('google.serp.audit');
        Route::get('/google/shopping/google-serp/audit/data', 'auditPageData')->name('google.serp.audit.data');
        Route::post('/google/shopping/google-serp/audit/save', 'auditPageSave')->name('google.serp.audit.save');
    });

    // YouTube Missing Ads — grandparents + multi-parent quick search
    Route::controller(GoogleYoutubeAdsMissingController::class)->group(function () {
        Route::get('/google/shopping/youtube-ads/missing', 'index')->name('google.youtube.ads.missing');
        Route::get('/google/shopping/youtube-ads/missing/data', 'data')->name('google.youtube.ads.missing.data');
        Route::post('/google/shopping/youtube-ads/missing/grandparent', 'createGrandparent')->name('google.youtube.ads.missing.grandparent.create');
        Route::get('/google/shopping/youtube-ads/missing/parents/search', 'searchParents')->name('google.youtube.ads.missing.parents.search');
        Route::post('/google/shopping/youtube-ads/missing/parents/link', 'linkParent')->name('google.youtube.ads.missing.parents.link');
        Route::post('/google/shopping/youtube-ads/missing/parents/unlink', 'unlinkParent')->name('google.youtube.ads.missing.parents.unlink');
    });

    // YouTube Ads — same grid + rule storage as Google Shopping above, but filtered to
    // campaigns whose name ends with the suffix " YT" (e.g. "CAR AUDIO Curiosity Gap Hook YT").
    Route::controller(GoogleYoutubeAdsCampaignsController::class)->group(function () {
        Route::get('/google/shopping/youtube-ads', 'index')->name('google.youtube.ads.campaigns');
        Route::get('/google/shopping/youtube-ads/data', 'data')->name('google.youtube.ads.campaigns.data');
        Route::get('/google/shopping/youtube-ads/rule', 'getRule')->name('google.youtube.ads.campaigns.rule');
        Route::post('/google/shopping/youtube-ads/rule', 'saveRule')->name('google.youtube.ads.campaigns.rule.save');
        Route::get('/google/shopping/youtube-ads/pause-rule', 'getPauseRule')->name('google.youtube.ads.campaigns.pause.rule');
        Route::post('/google/shopping/youtube-ads/pause-rule', 'savePauseRule')->name('google.youtube.ads.campaigns.pause.rule.save');
        Route::get('/google/shopping/youtube-ads/video-audit', 'getVideoAudit')->name('google.youtube.ads.campaigns.video.audit');
        Route::post('/google/shopping/youtube-ads/video-audit', 'saveVideoAudit')->name('google.youtube.ads.campaigns.video.audit.save');
        Route::get('/google/shopping/youtube-ads/video-ai-audit', 'getVideoAiAudit')->name('google.youtube.ads.campaigns.video.ai.audit');
        Route::post('/google/shopping/youtube-ads/video-ai-audit', 'runVideoAiAudit')->name('google.youtube.ads.campaigns.video.ai.audit.run');
        Route::post('/google/shopping/youtube-ads/video-ai-prompt', 'saveVideoAiPrompt')->name('google.youtube.ads.campaigns.video.ai.prompt.save');
        Route::post('/google/shopping/youtube-ads/campaign-attr', 'saveCampaignAttr')->name('google.youtube.ads.campaigns.attr.save');
        Route::post('/google/shopping/youtube-ads/campaign-attr-option', 'saveCampaignAttrOption')->name('google.youtube.ads.campaigns.attr.option.save');
        Route::post('/google/shopping/youtube-ads/push-sbgt', 'pushSbgtShoppingBudgets')->name('google.youtube.ads.campaigns.push.sbgt');
        Route::post('/google/shopping/youtube-ads/push-pause', 'pushPauseRule')->name('google.youtube.ads.campaigns.push.pause');
        Route::get('/google/shopping/youtube-ads/pause-script', 'latestPauseScript')->name('google.youtube.ads.campaigns.pause.script');
        Route::get('/google/shopping/youtube-ads/badge-history', 'badgeHistory')->name('google.youtube.ads.campaigns.badge.history');
        Route::get('/google/shopping/youtube-ads/sbgt-history', 'sbgtHistory')->name('google.youtube.ads.campaigns.sbgt.history');
        Route::get('/google/shopping/youtube-ads/sbgt-breakdown', 'sbgtBreakdown')->name('google.youtube.ads.campaigns.sbgt.breakdown');
        Route::post('/google/shopping/youtube-ads/u7-distribution', 'u7Distribution')->name('google.youtube.ads.campaigns.u7.distribution');
        Route::post('/google/shopping/youtube-ads/u7-distribution-history', 'u7DistributionHistory')->name('google.youtube.ads.campaigns.u7.history');

        // YouTube Ads Audit page (amazon-style: Fixed? + details, red/green 30-day dot + history)
        Route::get('/google/shopping/youtube-ads/audit', 'auditPage')->name('google.youtube.ads.audit');
        Route::get('/google/shopping/youtube-ads/audit/data', 'auditPageData')->name('google.youtube.ads.audit.data');
        Route::post('/google/shopping/youtube-ads/audit/save', 'auditPageSave')->name('google.youtube.ads.audit.save');
    });

    Route::controller(GoogleAdsController::class)->group(function () {
        Route::get('/google/shopping', 'index')->name('google.shopping');
        Route::get('/google/shopping/running', 'googleShoppingAdsRunning')->name('google.shopping.running');
        Route::get('/google/shopping/utilized', 'googleShoppingUtilizedView')->name('google.shopping.utilized');
        Route::get('/google/shopping/get-utilization-counts', 'getGoogleShoppingUtilizationCounts')->name('google.shopping.utilization.counts');
        Route::get('/google/shopping/get-utilization-chart-data', 'getGoogleShoppingUtilizationChartData')->name('google.shopping.utilization.chart.data');
        Route::get('/google/shopping/report', 'googleShoppingAdsReport')->name('google.shopping.report');

        // Chart filter routes
        Route::get('/google/shopping/chart/filter', 'filterGoogleShoppingChart')->name('google.shopping.chart.filter');
        Route::get('/google/shopping/running/chart/filter', 'filterGoogleShoppingRunningChart')->name('google.shopping.running.chart.filter');
        Route::get('/google/shopping/campaign/chart-data', 'getGoogleShoppingCampaignChartData');
        Route::get('/google/shopping/campaign/acos-chart-data', 'getGoogleShoppingCampaignAcosChartData');
        Route::get('/google/shopping/campaign/cvr-price-chart-data', 'getGoogleShoppingCampaignCvrPriceChartData');
        Route::get('/google/shopping/overall-acos-chart-data', 'getGoogleShoppingOverallAcosChartData');
        Route::get('/google/shopping/overall-cvr-price-chart-data', 'getGoogleShoppingOverallCvrPriceChartData');
        Route::get('/google/shopping/report/chart/filter', 'filterGoogleShoppingReportChart')->name('google.shopping.report.chart.filter');

        // Toggle campaign status
        Route::post('/google/shopping/toggle-campaign-status', 'toggleGoogleShoppingCampaignStatus')->name('google.shopping.toggle.campaign.status');
        Route::post('/google/shopping/toggle-bulk-campaign-status', 'toggleBulkGoogleShoppingCampaignStatus')->name('google.shopping.toggle.bulk.campaign.status');

        Route::get('/google/shopping/data', 'getGoogleShoppingAdsData');
        Route::get('/google/shopping/ads-report/data', 'getGoogleShoppingAdsReportData');

        Route::post('/update-google-ads-bid-price', 'updateGoogleAdsCampaignSbid');
        Route::post('/update-google-nr-data', 'updateGoogleNrData');
        Route::post('/bulk-update-google-nr-data', 'bulkUpdateGoogleNrData');
    });

    Route::controller(TiktokAdsController::class)->group(function () {
        Route::get('/tiktok/ads', 'index')->name('tiktokshop.ads');
        Route::get('/tiktok/utilized/data', 'getUtilizedData')->name('tiktok.utilized.data');
        Route::post('/tiktok/utilized/upload', 'uploadUtilized')->name('tiktok.utilized.upload');
        Route::post('/tiktok/utilized/update', 'updateUtilized')->name('tiktok.utilized.update');
    });

    Route::controller(PinterestAdsController::class)->group(function () {
        Route::get('/pinterest-ads', 'index')->name('pinterest.ads');
        Route::get('/pinterest-ads/data', 'data')->name('pinterest.ads.data');
    });

    Route::controller(ChatGptAdsController::class)->group(function () {
        Route::get('/chatgpt-ads', 'index')->name('chatgpt.ads');
        Route::get('/chatgpt-ads/data', 'data')->name('chatgpt.ads.data');
        Route::get('/chatgpt-ads/summary', 'summary')->name('chatgpt.ads.summary');
        Route::get('/chatgpt-ads/raw', 'raw')->name('chatgpt.ads.raw');
        Route::get('/chatgpt-ads/raw/data', 'rawData')->name('chatgpt.ads.raw.data');
    });

    Route::get('/fb-shop-ads', [\App\Http\Controllers\Campaigns\FbShopAdsController::class, 'index'])->name('fb.shop.ads');
    Route::get('/topdawg-ads', [\App\Http\Controllers\Campaigns\TopdawgAdsController::class, 'index'])->name('topdawg.ads');
    Route::get('/depop-ads', [\App\Http\Controllers\Campaigns\DepopAdsController::class, 'index'])->name('depop.ads');
    Route::get('/depop-ads/data', [\App\Http\Controllers\Campaigns\DepopAdsController::class, 'data'])->name('depop.ads.data');
    Route::post('/depop-ads/upload', [\App\Http\Controllers\Campaigns\DepopAdsController::class, 'upload'])->name('depop.ads.upload');
    Route::get('/tiktok-1-website', [\App\Http\Controllers\Campaigns\Tiktok1WebsiteController::class, 'index'])->name('tiktok1.website');

    Route::controller(RedditAdsController::class)->group(function () {
        Route::get('/reddit-ads', 'index')->name('reddit.ads');
        Route::get('/reddit-ads/data', 'data')->name('reddit.ads.data');
    });

    Route::controller(Tiktok1MissingAdsController::class)->group(function () {
        Route::get('/tiktok-1/ads/missing', 'index')->name('tiktok1.ads.missing');
        Route::get('/tiktok-1/ads/missing/data', 'data')->name('tiktok1.ads.missing.data');
    });

    Route::controller(Tiktok2MissingAdsController::class)->group(function () {
        Route::get('/tiktok-2/ads/missing', 'index')->name('tiktok2.ads.missing');
        Route::get('/tiktok-2/ads/missing/data', 'data')->name('tiktok2.ads.missing.data');
    });

    Route::controller(TiktokGmvAdsRawDataController::class)->group(function () {
        Route::get('/tiktok-gmv-ads-raw-data', 'index')->name('tiktok.gmv.ads.raw');
        Route::get('/tiktok-gmv-ads-raw-data/data', 'getData')->name('tiktok.gmv.ads.raw.data');
    });

    Route::controller(Tiktok2GmvAdsRawDataController::class)->group(function () {
        Route::get('/tiktok2-gmv-ads-raw-data', 'index')->name('tiktok2.gmv.ads.raw');
        Route::get('/tiktok2-gmv-ads-raw-data/data', 'getData')->name('tiktok2.gmv.ads.raw.data');
    });

    Route::controller(\App\Http\Controllers\Campaigns\TiktokGmvMaxCampaignsController::class)->group(function () {
        Route::get('/tiktok-gmv-max-campaigns', 'index')->name('tiktok.gmv.max.campaigns');
        Route::get('/tiktok-gmv-max-campaigns/data', 'data')->name('tiktok.gmv.max.campaigns.data');
        Route::post('/tiktok-gmv-max-campaigns/push-budget', 'pushBudget')->name('tiktok.gmv.max.campaigns.push.budget');
        Route::post('/tiktok-gmv-max-campaigns/push-budgets', 'pushBudgets')->name('tiktok.gmv.max.campaigns.push.budgets');
        Route::get('/tiktok-gmv-max-campaigns/push-log', 'pushLog')->name('tiktok.gmv.max.campaigns.push.log');
    });

    Route::controller(\App\Http\Controllers\Campaigns\Tiktok2GmvMaxCampaignsController::class)->group(function () {
        Route::get('/tiktok2-gmv-max-campaigns', 'index')->name('tiktok2.gmv.max.campaigns');
        Route::get('/tiktok2-gmv-max-campaigns/data', 'data')->name('tiktok2.gmv.max.campaigns.data');
        Route::post('/tiktok2-gmv-max-campaigns/push-budget', 'pushBudget')->name('tiktok2.gmv.max.campaigns.push.budget');
        Route::post('/tiktok2-gmv-max-campaigns/push-budgets', 'pushBudgets')->name('tiktok2.gmv.max.campaigns.push.budgets');
        Route::get('/tiktok2-gmv-max-campaigns/push-log', 'pushLog')->name('tiktok2.gmv.max.campaigns.push.log');
    });

    Route::controller(\App\Http\Controllers\Campaigns\TiktokDashboardController::class)->group(function () {
        Route::get('/tiktok-dashboard', 'index')->name('tiktok.dashboard');
        Route::get('/tiktok-dashboard/creatives', 'creatives')->name('tiktok.dashboard.creatives');
        Route::get('/tiktok-dashboard/badge-tones', 'badgeTones')->name('tiktok.dashboard.badge.tones');
        Route::get('/tiktok-dashboard/badge-history', 'badgeHistory')->name('tiktok.dashboard.badge.history');
        Route::get('/tiktok-dashboard/rule', 'getRule')->name('tiktok.dashboard.rule.get');
        Route::post('/tiktok-dashboard/rule', 'saveRule')->name('tiktok.dashboard.rule.save');
        Route::post('/tiktok-dashboard/auto-push', 'saveAutoPush')->name('tiktok.dashboard.auto.push');
    });

    Route::controller(\App\Http\Controllers\Campaigns\Tiktok2DashboardController::class)->group(function () {
        Route::get('/tiktok2-dashboard', 'index')->name('tiktok2.dashboard');
        Route::get('/tiktok2-dashboard/data', 'data')->name('tiktok2.dashboard.data');
    });

    Route::controller(TiktokVideoQualityController::class)->group(function () {
        Route::get('/tiktok-video-quality', 'index')->name('tiktok.video.quality');
        Route::get('/tiktok-video-quality/data', 'getData')->name('tiktok.video.quality.data');
    });

    // TikTok Missing Ads — same grandparents as YouTube, separate parent links (tiktok_g_parents)
    Route::controller(TiktokAdsMissingController::class)->group(function () {
        Route::get('/tiktok/ads/missing', 'index')->name('tiktok.ads.missing');
        Route::get('/tiktok/ads/missing/data', 'data')->name('tiktok.ads.missing.data');
        Route::post('/tiktok/ads/missing/grandparent', 'createGrandparent')->name('tiktok.ads.missing.grandparent.create');
        Route::get('/tiktok/ads/missing/parents/search', 'searchParents')->name('tiktok.ads.missing.parents.search');
        Route::post('/tiktok/ads/missing/parents/link', 'linkParent')->name('tiktok.ads.missing.parents.link');
        Route::post('/tiktok/ads/missing/parents/unlink', 'unlinkParent')->name('tiktok.ads.missing.parents.unlink');
    });
    Route::prefix('repricer/amazon-search')->name('repricer.amazon-search.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RePricer\AmazonSearchController::class, 'index'])->name('index');
        Route::post('/search', [\App\Http\Controllers\RePricer\AmazonSearchController::class, 'search'])->name('search');
        Route::get('/history', [\App\Http\Controllers\RePricer\AmazonSearchController::class, 'getSearchHistory'])->name('history');
        Route::get('/results', [\App\Http\Controllers\RePricer\AmazonSearchController::class, 'getResults'])->name('results');
        Route::get('/filter-options', [\App\Http\Controllers\RePricer\AmazonSearchController::class, 'getFilterOptions'])->name('filter-options');
        Route::get('/raw-response', [\App\Http\Controllers\RePricer\AmazonSearchController::class, 'getRawResponse'])->name('raw-response');
        Route::get('/skus', [\App\Http\Controllers\RePricer\AmazonSearchController::class, 'getSkus'])->name('skus');
        Route::post('/store-competitors', [\App\Http\Controllers\RePricer\AmazonSearchController::class, 'storeCompetitors'])->name('store-competitors');
    });

    Route::prefix('repricer/ebay-search')->name('repricer.ebay-search.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RePricer\EbaySearchController::class, 'index'])->name('index');
        Route::post('/search', [\App\Http\Controllers\RePricer\EbaySearchController::class, 'search'])->name('search');
        Route::get('/history', [\App\Http\Controllers\RePricer\EbaySearchController::class, 'getSearchHistory'])->name('history');
        Route::get('/results', [\App\Http\Controllers\RePricer\EbaySearchController::class, 'getResults'])->name('results');
        Route::get('/filter-options', [\App\Http\Controllers\RePricer\EbaySearchController::class, 'getFilterOptions'])->name('filter-options');
        Route::get('/skus', [\App\Http\Controllers\RePricer\EbaySearchController::class, 'getSkus'])->name('skus');
        Route::post('/store-competitors', [\App\Http\Controllers\RePricer\EbaySearchController::class, 'storeCompetitors'])->name('store-competitors');
    });

    Route::prefix('repricer/reverb-search')->name('repricer.reverb-search.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RePricer\ReverbSearchController::class, 'index'])->name('index');
        Route::post('/search', [\App\Http\Controllers\RePricer\ReverbSearchController::class, 'search'])->name('search');
        Route::get('/history', [\App\Http\Controllers\RePricer\ReverbSearchController::class, 'getSearchHistory'])->name('history');
        Route::get('/results', [\App\Http\Controllers\RePricer\ReverbSearchController::class, 'getResults'])->name('results');
        Route::get('/filter-options', [\App\Http\Controllers\RePricer\ReverbSearchController::class, 'getFilterOptions'])->name('filter-options');
        Route::get('/skus', [\App\Http\Controllers\RePricer\ReverbSearchController::class, 'getSkus'])->name('skus');
        Route::post('/store-competitors', [\App\Http\Controllers\RePricer\ReverbSearchController::class, 'storeCompetitors'])->name('store-competitors');
    });

    Route::prefix('repricer/macy-search')->name('repricer.macy-search.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RePricer\MacySearchController::class, 'index'])->name('index');
        Route::post('/search', [\App\Http\Controllers\RePricer\MacySearchController::class, 'search'])->name('search');
        Route::get('/history', [\App\Http\Controllers\RePricer\MacySearchController::class, 'getSearchHistory'])->name('history');
        Route::get('/results', [\App\Http\Controllers\RePricer\MacySearchController::class, 'getResults'])->name('results');
        Route::get('/filter-options', [\App\Http\Controllers\RePricer\MacySearchController::class, 'getFilterOptions'])->name('filter-options');
        Route::get('/skus', [\App\Http\Controllers\RePricer\MacySearchController::class, 'getSkus'])->name('skus');
        Route::post('/store-competitors', [\App\Http\Controllers\RePricer\MacySearchController::class, 'storeCompetitors'])->name('store-competitors');
    });

    Route::prefix('repricer/bestbuy-search')->name('repricer.bestbuy-search.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RePricer\BestbuySearchController::class, 'index'])->name('index');
        Route::post('/search', [\App\Http\Controllers\RePricer\BestbuySearchController::class, 'search'])->name('search');
        Route::get('/history', [\App\Http\Controllers\RePricer\BestbuySearchController::class, 'getSearchHistory'])->name('history');
        Route::get('/results', [\App\Http\Controllers\RePricer\BestbuySearchController::class, 'getResults'])->name('results');
        Route::get('/filter-options', [\App\Http\Controllers\RePricer\BestbuySearchController::class, 'getFilterOptions'])->name('filter-options');
        Route::get('/skus', [\App\Http\Controllers\RePricer\BestbuySearchController::class, 'getSkus'])->name('skus');
        Route::post('/store-competitors', [\App\Http\Controllers\RePricer\BestbuySearchController::class, 'storeCompetitors'])->name('store-competitors');
    });

    Route::prefix('repricer/google-search')->name('repricer.google-search.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RePricer\GoogleSearchController::class, 'index'])->name('index');
        Route::post('/search', [\App\Http\Controllers\RePricer\GoogleSearchController::class, 'search'])->name('search');
        Route::get('/history', [\App\Http\Controllers\RePricer\GoogleSearchController::class, 'getSearchHistory'])->name('history');
        Route::get('/results', [\App\Http\Controllers\RePricer\GoogleSearchController::class, 'getResults'])->name('results');
        Route::get('/skus', [\App\Http\Controllers\RePricer\GoogleSearchController::class, 'getSkus'])->name('skus');
        Route::post('/store-competitors', [\App\Http\Controllers\RePricer\GoogleSearchController::class, 'storeCompetitors'])->name('store-competitors');
    });

    // TikTok Shop competitor search — backed by Apify (SerpApi has no TikTok engine).
    Route::prefix('repricer/tiktok-search')->name('repricer.tiktok-search.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RePricer\TiktokSearchController::class, 'index'])->name('index');
        Route::post('/search', [\App\Http\Controllers\RePricer\TiktokSearchController::class, 'search'])->name('search');
        Route::get('/history', [\App\Http\Controllers\RePricer\TiktokSearchController::class, 'getSearchHistory'])->name('history');
        Route::get('/results', [\App\Http\Controllers\RePricer\TiktokSearchController::class, 'getResults'])->name('results');
        Route::get('/filter-options', [\App\Http\Controllers\RePricer\TiktokSearchController::class, 'getFilterOptions'])->name('filter-options');
        Route::get('/raw-response', [\App\Http\Controllers\RePricer\TiktokSearchController::class, 'getRawResponse'])->name('raw-response');
        Route::get('/skus', [\App\Http\Controllers\RePricer\TiktokSearchController::class, 'getSkus'])->name('skus');
        Route::post('/store-competitors', [\App\Http\Controllers\RePricer\TiktokSearchController::class, 'storeCompetitors'])->name('store-competitors');
    });

    // Shein competitor search — SerpApi has no Shein engine, so this hits
    // `engine=google_shopping` and filters merchants where source ~ "Shein".
    Route::prefix('repricer/shein-search')->name('repricer.shein-search.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RePricer\SheinSearchController::class, 'index'])->name('index');
        Route::post('/search', [\App\Http\Controllers\RePricer\SheinSearchController::class, 'search'])->name('search');
        Route::get('/history', [\App\Http\Controllers\RePricer\SheinSearchController::class, 'getSearchHistory'])->name('history');
        Route::get('/results', [\App\Http\Controllers\RePricer\SheinSearchController::class, 'getResults'])->name('results');
        Route::get('/filter-options', [\App\Http\Controllers\RePricer\SheinSearchController::class, 'getFilterOptions'])->name('filter-options');
        Route::get('/raw-response', [\App\Http\Controllers\RePricer\SheinSearchController::class, 'getRawResponse'])->name('raw-response');
        Route::get('/skus', [\App\Http\Controllers\RePricer\SheinSearchController::class, 'getSkus'])->name('skus');
        Route::post('/store-competitors', [\App\Http\Controllers\RePricer\SheinSearchController::class, 'storeCompetitors'])->name('store-competitors');
    });
    
    // =========================================================================
    // JUNGLESCOUT COMPETITOR SALES ANALYSIS
    // =========================================================================
    Route::prefix('junglescout/competitor-sales')->name('junglescout.competitor-sales.')->group(function () {
        Route::get('/asin', [\App\Http\Controllers\JungleScout\CompetitorSalesController::class, 'getCompetitorSales'])->name('asin');
        Route::post('/compare', [\App\Http\Controllers\JungleScout\CompetitorSalesController::class, 'compareCompetitors'])->name('compare');
        Route::get('/top-sellers', [\App\Http\Controllers\JungleScout\CompetitorSalesController::class, 'getTopSellers'])->name('top-sellers');
        Route::get('/buy-box-stats', [\App\Http\Controllers\JungleScout\CompetitorSalesController::class, 'getBuyBoxStats'])->name('buy-box-stats');
    });

    Route::prefix('repricer/amz-comp-jungle')->name('repricer.amz-comp-jungle.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RePricer\AmzCompJungleController::class, 'index'])->name('index');
        Route::get('/kws', [\App\Http\Controllers\RePricer\AmzCompJungleController::class, 'getKws'])->name('kws');
        Route::get('/competitor-asins', [\App\Http\Controllers\RePricer\AmzCompJungleController::class, 'getCompetitorAsins'])->name('competitor-asins');
        Route::post('/save-kw', [\App\Http\Controllers\RePricer\AmzCompJungleController::class, 'saveKw'])->name('save-kw');
        Route::post('/save-asins', [\App\Http\Controllers\RePricer\AmzCompJungleController::class, 'saveAsins'])->name('save-asins');
        Route::post('/save-asins-bulk', [\App\Http\Controllers\RePricer\AmzCompJungleController::class, 'saveAsinsBulk'])->name('save-asins-bulk');
        Route::get('/import-template', [\App\Http\Controllers\RePricer\AmzCompJungleController::class, 'importTemplate'])->name('import-template');
        Route::post('/import', [\App\Http\Controllers\RePricer\AmzCompJungleController::class, 'import'])->name('import');
    });

    // Removed duplicate route - using /facebook-video-ad (singular) from VideoAdsMasterController instead
    // Route::get('/facebook-video-ads', [FacebookAdsController::class, 'facebookVideoAds'])->name('facebook.video.ads');
    Route::get('/facebook-video-ads-data', [FacebookAdsController::class, 'facebookVideoAdsData'])->name('facebook.video.ads.data');

    Route::controller(FbaDataController::class)->group(function () {
        Route::get('fba-view-page', 'fbaPageView');
        Route::get('fba-dispatch-page', 'fbaDispatchPageView');
        Route::get('fba-ads-pt', 'fbaAdsPt');
        Route::get('fba-data-json', 'fbaDataJson');
        Route::post('push-fba-price', 'pushFbaPrice');
        Route::post('update-fba-sprice-status', 'updateSpriceStatus');
        Route::get('fba-ads-pt-data-json', 'fbaAdsPtDataJson');
        Route::get('fba-manual-export', 'exportFbaManualData');
        Route::post('fba-manual-import', 'importFbaManualData');
        Route::get('fba-manual-sample', 'downloadSampleTemplate');
        Route::post('fba-ship-calculations-sync', 'syncFbaShipCalculations');
        Route::post('update-fba-sku-manual-data', 'updateFbaSkuManualData');
        Route::get('fba-dispatch-column-visibility', 'getFbaDispatchColumnVisibility');
        Route::post('fba-dispatch-column-visibility', 'setFbaDispatchColumnVisibility');
        Route::get('fba-column-visibility', 'getFbaColumnVisibility');
        Route::post('fba-column-visibility', 'setFbaColumnVisibility');
        Route::get('fba-metrics-history', 'getMetricsHistory');
        Route::get('fba-badge-chart-data', 'fbaBadgeChartData');
        Route::post('update-fba-listing-status', 'updateFbaListingStatus');
        Route::get('fba-fee-breakdown', 'fbaFeeBreakdown');
        Route::get('fba-amazon-channel-ads', 'fbaAmazonChannelAds');
    });
    Route::controller(FBAAnalysticsController::class)->group(function () {

        Route::get('fba-analytics-page', 'fbaPageView');
        Route::get('fba-analytics-data-json', 'fbaDataJson');
        Route::get('fba-monthly-sales/{sku}', 'getFbaMonthlySales');
        Route::post('update-fba-manual-data', 'updateFbaManualData');
    });


    // Audit Master
    Route::prefix('audit-master')->group(function () {
        Route::get('/cc-messages-audit', [AuditMasterController::class, 'ccMessagesAudit'])->name('audit.master.cc.messages');
        Route::get('/cc-return-audit', [AuditMasterController::class, 'ccReturnAudit'])->name('audit.master.cc.return');
        Route::get('/cc-replacement-audit', [AuditMasterController::class, 'ccReplacementAudit'])->name('audit.master.cc.replacement');
        Route::get('/cc-shipping-audit', [AuditMasterController::class, 'ccShippingAudit'])->name('audit.master.cc.shipping');

        // Audit modal API (dynamic params, save, history)
        Route::get('/parameters', [AuditMasterController::class, 'getAuditConfig'])->name('audit.master.parameters');
        Route::post('/audits',    [AuditMasterController::class, 'storeAudit'])->name('audit.master.audits.store');
        Route::get('/audits',     [AuditMasterController::class, 'getAuditHistory'])->name('audit.master.audits.history');
        Route::get('/audits/{id}', [AuditMasterController::class, 'showAudit'])
            ->whereNumber('id')
            ->name('audit.master.audits.show');

        // Agent-wise KPI panel (top-of-page summary + score history per agent)
        Route::get('/agent-kpis', [AuditMasterController::class, 'getAgentKpis'])->name('audit.master.agent.kpis');

        // Audit parameter administration (gated to ADMIN_EMAILS in controller)
        Route::post('/parameters/manage',         [AuditMasterController::class, 'storeParameter'])
            ->name('audit.master.parameters.store');
        Route::put('/parameters/manage/{id}',     [AuditMasterController::class, 'updateParameter'])
            ->whereNumber('id')
            ->name('audit.master.parameters.update');
        Route::delete('/parameters/manage/{id}',  [AuditMasterController::class, 'destroyParameter'])
            ->whereNumber('id')
            ->name('audit.master.parameters.destroy');

        // Shipping Health (dynamic parameters on CC Shipping Audit)
        Route::get('/shipping-health/config', [AuditMasterController::class, 'getShippingHealthConfig'])
            ->name('audit.master.shipping.health.config');
        Route::post('/shipping-health/assessments', [AuditMasterController::class, 'storeShippingHealthAssessment'])
            ->name('audit.master.shipping.health.store');
        Route::get('/shipping-health/history', [AuditMasterController::class, 'getShippingHealthHistory'])
            ->name('audit.master.shipping.health.history');
        Route::post('/shipping-health/parameters/manage', [AuditMasterController::class, 'storeShippingHealthParameter'])
            ->name('audit.master.shipping.health.parameters.store');
        Route::put('/shipping-health/parameters/manage/{id}', [AuditMasterController::class, 'updateShippingHealthParameter'])
            ->whereNumber('id')
            ->name('audit.master.shipping.health.parameters.update');
        Route::delete('/shipping-health/parameters/manage/{id}', [AuditMasterController::class, 'destroyShippingHealthParameter'])
            ->whereNumber('id')
            ->name('audit.master.shipping.health.parameters.destroy');

        // SOP (Standard Operating Procedure) content per audit module.
        // GET is open to everyone with access to the page; POST is gated to
        // SOP_ADMIN_EMAILS in the controller (president@5core.com, software5@5core.com).
        Route::get('/sop',  [AuditMasterController::class, 'getSop'])->name('audit.master.sop.get');
        Route::post('/sop', [AuditMasterController::class, 'saveSop'])->name('audit.master.sop.save');
    });

    Route::post('/channel-promotion/store', [ChannelPromotionMasterController::class, 'storeOrUpdatePromotion']);

    // eBay Refresh Token Generation Routes (must be before catch-all routes)
    // Unified route for all eBay accounts (eBay1, eBay2, eBay3)
    Route::get('/ebay/generate-token', [\App\Http\Controllers\EbayTokenController::class, 'generate'])->name('ebay.token.generate');
    Route::match(['get', 'post'], '/ebay/token-callback', [\App\Http\Controllers\EbayTokenController::class, 'callback'])->name('ebay.token.callback');
    // Team directory + hierarchy (read-only, visible to all logged-in team members)
    Route::get('/team-view', [\App\Http\Controllers\TeamViewController::class, 'index'])->name('team.view');
    // ATE (Auto Task Event): rules that create one-time tasks from a page column and/or a chat keyword
    Route::get('/ace/meta', [\App\Http\Controllers\AceController::class, 'meta'])->name('ace.meta');
    Route::get('/ace', [\App\Http\Controllers\AceController::class, 'index'])->name('ace.index');
    Route::get('/ace/all', [\App\Http\Controllers\AceController::class, 'all'])->name('ace.all');
    Route::get('/ace/badge-rules', [\App\Http\Controllers\AceController::class, 'badgeRules'])->name('ace.badge.rules');
    Route::post('/ace/badge-snapshot', [\App\Http\Controllers\AceController::class, 'badgeSnapshot'])->name('ace.badge.snapshot');
    Route::post('/ace/{id}/badge-fire', [\App\Http\Controllers\AceController::class, 'badgeFire'])->whereNumber('id')->name('ace.badge.fire');
    Route::post('/ace/preview', [\App\Http\Controllers\AceController::class, 'preview'])->name('ace.preview');
    Route::post('/ace', [\App\Http\Controllers\AceController::class, 'store'])->name('ace.store');
    Route::put('/ace/{id}', [\App\Http\Controllers\AceController::class, 'update'])->whereNumber('id')->name('ace.update');
    Route::post('/ace/{id}/forms/{kind}/submit', [\App\Http\Controllers\AceController::class, 'submitForm'])->whereNumber('id')->whereIn('kind', ['checklist', 'update'])->name('ace.forms.submit');
    Route::get('/ace/{id}/update-reports', [\App\Http\Controllers\AceController::class, 'updateReports'])->whereNumber('id')->name('ace.updateReports');
    Route::post('/ace/{id}/toggle', [\App\Http\Controllers\AceController::class, 'toggle'])->whereNumber('id')->name('ace.toggle');
    Route::post('/ace/{id}/run', [\App\Http\Controllers\AceController::class, 'runNow'])->whereNumber('id')->name('ace.run');
    Route::delete('/ace/{id}', [\App\Http\Controllers\AceController::class, 'destroy'])->whereNumber('id')->name('ace.destroy');
    // Peer star-reviews (Personal / Team / R&R) given by any logged-in team member
    // Logged-in user's own review summary (topbar "Review" pill + modal)
    Route::get('/team-view/my-review', [\App\Http\Controllers\TeamViewController::class, 'myReview'])->name('team.view.my-review');
    // Open (or create) a 1:1 chat with a team member, then redirect into it
    Route::get('/team-view/chat/{user}', [\App\Http\Controllers\TeamViewController::class, 'chatWith'])->whereNumber('user')->name('team.view.chat');
    Route::get('/team-view/reviews/{user}', [\App\Http\Controllers\TeamViewController::class, 'reviewShow'])->whereNumber('user')->name('team.view.review.show');
    Route::post('/team-view/reviews/{user}', [\App\Http\Controllers\TeamViewController::class, 'reviewStore'])->whereNumber('user')->name('team.view.review.store');
    // Company meeting rooms: mandatory recording, AI minutes and auto-generated tasks
    Route::get('/meetings', [\App\Http\Controllers\MeetingController::class, 'index'])->name('meetings.index');
    Route::post('/meetings', [\App\Http\Controllers\MeetingController::class, 'store'])->name('meetings.store');
    Route::get('/meetings/members', [\App\Http\Controllers\MeetingController::class, 'members'])->name('meetings.members');
    Route::post('/meetings/request', [\App\Http\Controllers\MeetingController::class, 'requestStore'])->name('meetings.request');
    Route::post('/meetings/link', [\App\Http\Controllers\MeetingController::class, 'createLink'])->name('meetings.link');
    Route::get('/meetings/sent', [\App\Http\Controllers\MeetingController::class, 'sent'])->name('meetings.sent');
    Route::get('/meetings/requests', [\App\Http\Controllers\MeetingController::class, 'requests'])->name('meetings.requests');
    Route::post('/meetings/{meeting}/rsvp', [\App\Http\Controllers\MeetingController::class, 'rsvp'])->name('meetings.rsvp');
    Route::post('/meetings/{meeting}/stop-recurring', [\App\Http\Controllers\MeetingController::class, 'stopRecurring'])->whereNumber('meeting')->name('meetings.recurrence.stop');
    Route::post('/meetings/{meeting}/postpone', [\App\Http\Controllers\MeetingController::class, 'postpone'])->whereNumber('meeting')->name('meetings.postpone');
    Route::get('/meetings/minutes', [\App\Http\Controllers\MeetingController::class, 'minutesIndex'])->name('meetings.minutes.index');
    Route::get('/meetings/{meeting}/room', [\App\Http\Controllers\MeetingController::class, 'room'])->name('meetings.room');
    Route::post('/meetings/{meeting}/end', [\App\Http\Controllers\MeetingController::class, 'end'])->name('meetings.end');
    Route::get('/meetings/google/status', [\App\Http\Controllers\MeetingController::class, 'googleStatus'])->name('meetings.google.status');
    Route::get('/meetings/reschedules', [\App\Http\Controllers\MeetingController::class, 'reschedules'])->name('meetings.reschedules');
    Route::post('/meetings/reschedules/{reschedule}/decide', [\App\Http\Controllers\MeetingController::class, 'rescheduleDecide'])->whereNumber('reschedule')->name('meetings.reschedules.decide');
    Route::post('/meetings/{meeting}/reschedule', [\App\Http\Controllers\MeetingController::class, 'reschedule'])->whereNumber('meeting')->name('meetings.reschedule');
    Route::get('/meetings/{meeting}/minutes', [\App\Http\Controllers\MeetingController::class, 'minutesShow'])->name('meetings.minutes.show');
    Route::post('/meetings/{meeting}/minutes/regenerate', [\App\Http\Controllers\MeetingController::class, 'regenerate'])->name('meetings.minutes.regenerate');
    Route::delete('/meetings/{meeting}', [\App\Http\Controllers\MeetingController::class, 'destroy'])->name('meetings.destroy');
    Route::get('/meetings/{meeting}/recordings/{recording}', [\App\Http\Controllers\MeetingController::class, 'recordingFile'])->name('meetings.recording.file');

    // Google Meet integration (same section): availability, President Summary, details, MOM, tasks, recordings, Google sync
    Route::get('/meetings/availability', [\App\Http\Controllers\MeetingController::class, 'availability'])->name('meetings.availability');
    Route::get('/meetings/overview', [\App\Http\Controllers\MeetingManageController::class, 'overview'])->name('meetings.overview');
    Route::get('/meetings/google/connect', [\App\Http\Controllers\MeetingManageController::class, 'googleConnect'])->name('meetings.google.connect');
    Route::get('/meetings/google/callback', [\App\Http\Controllers\MeetingManageController::class, 'googleCallback'])->name('meetings.google.callback');
    Route::post('/meetings/google/disconnect', [\App\Http\Controllers\MeetingManageController::class, 'googleDisconnect'])->name('meetings.google.disconnect');
    Route::get('/meetings/{meeting}', [\App\Http\Controllers\MeetingManageController::class, 'show'])->whereNumber('meeting')->name('meetings.show');
    Route::put('/meetings/{meeting}', [\App\Http\Controllers\MeetingManageController::class, 'update'])->whereNumber('meeting')->name('meetings.update');
    Route::post('/meetings/{meeting}/cancel', [\App\Http\Controllers\MeetingManageController::class, 'cancel'])->whereNumber('meeting')->name('meetings.cancel');
    Route::post('/meetings/{meeting}/google-sync', [\App\Http\Controllers\MeetingManageController::class, 'googleSync'])->whereNumber('meeting')->name('meetings.google.sync');
    Route::post('/meetings/{meeting}/time', [\App\Http\Controllers\MeetingManageController::class, 'saveTime'])->whereNumber('meeting')->name('meetings.time');
    Route::post('/meetings/{meeting}/recording-links', [\App\Http\Controllers\MeetingManageController::class, 'addRecording'])->whereNumber('meeting')->name('meetings.recordings.add');
    Route::delete('/meetings/{meeting}/recording-links/{recording}', [\App\Http\Controllers\MeetingManageController::class, 'deleteRecording'])->whereNumber('meeting')->name('meetings.recordings.delete');
    Route::get('/meetings/{meeting}/recording-links/{recording}/file', [\App\Http\Controllers\MeetingManageController::class, 'recordingDownload'])->whereNumber('meeting')->name('meetings.recordings.download');
    Route::post('/meetings/{meeting}/recordings/google-sync', [\App\Http\Controllers\MeetingManageController::class, 'syncGoogleRecordings'])->whereNumber('meeting')->name('meetings.recordings.google');
    Route::put('/meetings/{meeting}/mom', [\App\Http\Controllers\MeetingManageController::class, 'saveMom'])->whereNumber('meeting')->name('meetings.mom.save');
    Route::post('/meetings/{meeting}/tasks', [\App\Http\Controllers\MeetingManageController::class, 'addTask'])->whereNumber('meeting')->name('meetings.tasks.add');
    Route::put('/meetings/{meeting}/tasks/{item}', [\App\Http\Controllers\MeetingManageController::class, 'updateTask'])->whereNumber('meeting')->name('meetings.tasks.update');
    Route::delete('/meetings/{meeting}/tasks/{item}', [\App\Http\Controllers\MeetingManageController::class, 'deleteTask'])->whereNumber('meeting')->name('meetings.tasks.delete');
    // Task Manager Routes
    Route::get('/tasks', [\App\Http\Controllers\TaskController::class, 'index'])->name('tasks.index');
    Route::get('/tasks/summary', [\App\Http\Controllers\TaskController::class, 'taskSummary'])->name('tasks.summary');
    Route::get('/tasks/score-history', [\App\Http\Controllers\TaskController::class, 'scoreHistory'])->name('tasks.scoreHistory');
    Route::get('/tasks/overdue-history', [\App\Http\Controllers\TaskController::class, 'overdueHistory'])->name('tasks.overdueHistory');
    Route::get('/tasks/metric-history', [\App\Http\Controllers\TaskController::class, 'metricHistory'])->name('tasks.metricHistory');
    Route::get('/tasks/overdue-rules', [\App\Http\Controllers\TaskOverdueRuleController::class, 'index'])->name('tasks.overdueRules');
    Route::post('/tasks/overdue-rules', [\App\Http\Controllers\TaskOverdueRuleController::class, 'store'])->name('tasks.overdueRules.store');
    Route::put('/tasks/overdue-rules/{rule}', [\App\Http\Controllers\TaskOverdueRuleController::class, 'update'])->whereNumber('rule')->name('tasks.overdueRules.update');
    Route::delete('/tasks/overdue-rules/{rule}', [\App\Http\Controllers\TaskOverdueRuleController::class, 'destroy'])->whereNumber('rule')->name('tasks.overdueRules.destroy');
    Route::get('/tasks/summary-stats', [\App\Http\Controllers\TaskController::class, 'taskSummaryStats'])->name('tasks.summaryStats');
    // Chat Rules (directors only; the controller checks) — bot messages on conditions from the Task Summary columns.
    Route::get('/chat-rules', [\App\Http\Controllers\ChatRuleController::class, 'index'])->name('chat.rules.index');
    Route::post('/chat-rules', [\App\Http\Controllers\ChatRuleController::class, 'store'])->name('chat.rules.store');
    Route::post('/chat-rules/preview', [\App\Http\Controllers\ChatRuleController::class, 'preview'])->name('chat.rules.preview');
    Route::post('/chat-rules/{id}/toggle', [\App\Http\Controllers\ChatRuleController::class, 'toggle'])->whereNumber('id')->name('chat.rules.toggle');
    Route::post('/chat-rules/{id}/run', [\App\Http\Controllers\ChatRuleController::class, 'run'])->whereNumber('id')->name('chat.rules.run');
    Route::delete('/chat-rules/{id}', [\App\Http\Controllers\ChatRuleController::class, 'destroy'])->whereNumber('id')->name('chat.rules.destroy');
    Route::get('/tasks/yesterday-done', [\App\Http\Controllers\TaskController::class, 'yesterdayDone'])->name('tasks.yesterdayDone');
    Route::get('/tasks/yesterday-time-history', [\App\Http\Controllers\TaskController::class, 'yesterdayTimeHistory'])->name('tasks.yesterdayTimeHistory');
    Route::get('/tasks/yesterday-done-history', [\App\Http\Controllers\TaskController::class, 'yesterdayDoneHistory'])->name('tasks.yesterdayDoneHistory');
    Route::get('/tasks/data', [\App\Http\Controllers\TaskController::class, 'getData'])->name('tasks.data');
    Route::get('/tasks/automated', [\App\Http\Controllers\TaskController::class, 'automatedIndex'])->name('tasks.automated');
    Route::get('/tasks/automated/data', [\App\Http\Controllers\TaskController::class, 'getAutomatedData'])->name('tasks.automatedData');
    Route::get('/tasks/automated/bot-tasks', [\App\Http\Controllers\TaskController::class, 'botTasks'])->name('tasks.botTasks');
    Route::get('/tasks/automated/archived/data', [\App\Http\Controllers\TaskController::class, 'getArchivedAutomatedData'])->name('tasks.automatedArchivedData');
    Route::post('/tasks/automated/archived/restore', [\App\Http\Controllers\TaskController::class, 'restoreArchivedAutomated'])->name('tasks.automatedArchivedRestore');
    Route::get('/tasks/automated/create', [\App\Http\Controllers\TaskController::class, 'automatedCreate'])->name('tasks.automatedCreate');
    Route::post('/tasks/automated/store', [\App\Http\Controllers\TaskController::class, 'automatedStore'])->name('tasks.automatedStore');
    Route::get('/tasks/automated/{id}/edit', [\App\Http\Controllers\TaskController::class, 'automatedEdit'])->name('tasks.automatedEdit');
    Route::put('/tasks/automated/{id}', [\App\Http\Controllers\TaskController::class, 'automatedUpdate'])->name('tasks.automatedUpdate');
    Route::post('/tasks/automated/{id}/l2', [\App\Http\Controllers\TaskController::class, 'updateAutomatedL2'])->name('tasks.automatedL2.update');
    Route::post('/tasks/automated/{id}/sop', [\App\Http\Controllers\TaskController::class, 'updateAutomatedSop'])->name('tasks.automatedSop.update');
    Route::get('/tasks/automated/{id}/sop-page', [\App\Http\Controllers\AutomatedTaskSopPageController::class, 'show'])->name('tasks.automatedSopPage.show');
    Route::get('/tasks/automated/{id}/sop-page/edit', [\App\Http\Controllers\AutomatedTaskSopPageController::class, 'edit'])->name('tasks.automatedSopPage.edit');
    Route::post('/tasks/automated/{id}/sop-page', [\App\Http\Controllers\AutomatedTaskSopPageController::class, 'createFromFile'])->name('tasks.automatedSopPage.create');
    Route::post('/tasks/automated/{id}/sop-page/ensure', [\App\Http\Controllers\AutomatedTaskSopPageController::class, 'ensure'])->name('tasks.automatedSopPage.ensure');
    Route::put('/tasks/automated/{id}/sop-page', [\App\Http\Controllers\AutomatedTaskSopPageController::class, 'update'])->name('tasks.automatedSopPage.update');
    Route::post('/tasks/automated/{id}/sop-page/ai-revise', [\App\Http\Controllers\AutomatedTaskSopPageController::class, 'reviseWithAi'])->name('tasks.automatedSopPage.revise');
    Route::delete('/tasks/automated/{id}', [\App\Http\Controllers\TaskController::class, 'automatedDestroy'])->name('tasks.automatedDestroy');
    Route::post('/tasks/automated/expire-daily', [\App\Http\Controllers\TaskController::class, 'expireDailyAutomatedTasks'])->name('tasks.expireDailyAutomated');

    Route::get('/tasks/checklist/cl/{clId}', [\App\Http\Controllers\AutomatedTaskChecklistController::class, 'showByClId'])
        ->where('clId', 'CL-[0-9]+')
        ->name('tasks.checklist.byClId');
    Route::get('/tasks/automated/{automateTaskId}/checklist', [\App\Http\Controllers\AutomatedTaskChecklistController::class, 'show'])->name('tasks.automatedChecklist.show');
    Route::post('/tasks/automated/{automateTaskId}/checklist', [\App\Http\Controllers\AutomatedTaskChecklistController::class, 'save'])->name('tasks.automatedChecklist.save');
    Route::post('/tasks/automated/{automateTaskId}/checklist/submit', [\App\Http\Controllers\AutomatedTaskChecklistController::class, 'submit'])->name('tasks.automatedChecklist.submit');
    Route::get('/tasks/automated/{automateTaskId}/checklist/template', [\App\Http\Controllers\AutomatedTaskChecklistController::class, 'downloadTemplate'])->name('tasks.automatedChecklist.template.download');
    Route::post('/tasks/automated/{automateTaskId}/checklist/template', [\App\Http\Controllers\AutomatedTaskChecklistController::class, 'uploadTemplate'])->name('tasks.automatedChecklist.template.upload');
    Route::get('/tasks/automated/{automateTaskId}/checklist/history', [\App\Http\Controllers\AutomatedTaskChecklistController::class, 'history'])->name('tasks.automatedChecklist.history');
    Route::get('/tasks/automated/{automateTaskId}/update-form', [\App\Http\Controllers\AutomatedTaskUpdateController::class, 'show'])->name('tasks.automatedUpdate.show');
    Route::post('/tasks/automated/{automateTaskId}/update-form', [\App\Http\Controllers\AutomatedTaskUpdateController::class, 'save'])->name('tasks.automatedUpdate.save');
    Route::post('/tasks/automated/{automateTaskId}/update-form/submit', [\App\Http\Controllers\AutomatedTaskUpdateController::class, 'submit'])->name('tasks.automatedUpdate.submit');
    Route::get('/tasks/automated/{automateTaskId}/update-form/template', [\App\Http\Controllers\AutomatedTaskUpdateController::class, 'downloadTemplate'])->name('tasks.automatedUpdate.template.download');
    Route::post('/tasks/automated/{automateTaskId}/update-form/template', [\App\Http\Controllers\AutomatedTaskUpdateController::class, 'uploadTemplate'])->name('tasks.automatedUpdate.template.upload');
    Route::get('/tasks/automated/{automateTaskId}/update-form/history', [\App\Http\Controllers\AutomatedTaskUpdateController::class, 'history'])->name('tasks.automatedUpdate.history');
    Route::get('/tasks/automated/{id}/subtasks', [\App\Http\Controllers\TaskController::class, 'automatedSubtasks'])->name('tasks.automatedSubtasks');
    Route::post('/tasks/automated/{id}/subtasks', [\App\Http\Controllers\TaskController::class, 'storeAutomatedSubtask'])->name('tasks.automatedSubtasks.store');
    Route::get('/tasks/today-deleted/data', [\App\Http\Controllers\TaskController::class, 'todayDeletedData'])->name('tasks.todayDeleted.data');
    Route::post('/tasks/today-deleted/{id}/revert', [\App\Http\Controllers\TaskController::class, 'revertTodayDeletedTask'])->name('tasks.todayDeleted.revert');
    Route::post('/tasks/today-deleted/bulk-revert', [\App\Http\Controllers\TaskController::class, 'bulkRevertTodayDeleted'])->name('tasks.todayDeleted.bulkRevert');
    Route::get('/tasks/missed', [\App\Http\Controllers\TaskController::class, 'missedIndex'])->name('tasks.missed');
    Route::get('/tasks/missed/data', [\App\Http\Controllers\TaskController::class, 'missedData'])->name('tasks.missedData');
    Route::get('/tasks/deleted', [\App\Http\Controllers\TaskController::class, 'deletedIndex'])->name('tasks.deleted');
    Route::get('/tasks/deleted/data', [\App\Http\Controllers\TaskController::class, 'deletedData'])->name('tasks.deletedData');
    Route::post('/tasks/deleted/{id}/revive', [\App\Http\Controllers\TaskController::class, 'reviveDeletedTask'])->name('tasks.deleted.revive');
    Route::get('/tasks/deleted-l30-active-hours', [\App\Http\Controllers\TaskController::class, 'deletedL30ActiveHours'])->name('tasks.deletedL30ActiveHours');
    Route::get('/tasks/deleted-badge-stats', [\App\Http\Controllers\TaskController::class, 'deletedBadgeStats'])->name('tasks.deletedBadgeStats');
    Route::post('/tasks/set-selected-user', [\App\Http\Controllers\TaskController::class, 'setSelectedUser'])->name('tasks.setSelectedUser');
    Route::get('/get-user-rr', [\App\Http\Controllers\TaskController::class, 'getUserRR'])->name('tasks.getUserRR');
    Route::post('/tasks/store-user-rr', [\App\Http\Controllers\TaskController::class, 'storeUserRR'])->name('tasks.storeUserRR');
    Route::get('/tasks/get-user-rr-data', [\App\Http\Controllers\TaskController::class, 'getUserRRData'])->name('tasks.getUserRRData');
    // Designation-level R&R for Task Summary (magnifying-glass column)
    Route::get('/tasks/designation-rr', [\App\Http\Controllers\TaskController::class, 'getDesignationRR'])->name('tasks.designationRR.get');
    Route::post('/tasks/designation-rr/generate', [\App\Http\Controllers\TaskController::class, 'generateDesignationRR'])->name('tasks.designationRR.generate');
    Route::post('/tasks/designation-rr/items', [\App\Http\Controllers\TaskController::class, 'addDesignationRRItem'])->name('tasks.designationRR.add');
    Route::post('/tasks/designation-rr/suggest', [\App\Http\Controllers\TaskController::class, 'suggestDesignationRRItem'])->name('tasks.designationRR.suggest');
    Route::patch('/tasks/designation-rr/items/{id}', [\App\Http\Controllers\TaskController::class, 'updateDesignationRRItem'])->whereNumber('id')->name('tasks.designationRR.update');
    Route::delete('/tasks/designation-rr/items/{id}', [\App\Http\Controllers\TaskController::class, 'deleteDesignationRRItem'])->whereNumber('id')->name('tasks.designationRR.delete');
    Route::post('/tasks/designation-rr/progress', [\App\Http\Controllers\TaskController::class, 'updateUserRRProgress'])->name('tasks.designationRR.progress');
    // CL R&R — Checklist of checkpoints under each R&R item (per designation)
    Route::get('/tasks/designation-rr/checklist', [\App\Http\Controllers\TaskController::class, 'getDesignationChecklist'])->name('tasks.designationRR.checklist.get');
    Route::post('/tasks/designation-rr/checklist/generate', [\App\Http\Controllers\TaskController::class, 'generateDesignationChecklist'])->name('tasks.designationRR.checklist.generate');
    Route::post('/tasks/designation-rr/checklist/items', [\App\Http\Controllers\TaskController::class, 'addDesignationChecklistItem'])->name('tasks.designationRR.checklist.add');
    Route::post('/tasks/designation-rr/checklist/suggest', [\App\Http\Controllers\TaskController::class, 'suggestDesignationChecklistItem'])->name('tasks.designationRR.checklist.suggest');
    Route::patch('/tasks/designation-rr/checklist/items/{id}', [\App\Http\Controllers\TaskController::class, 'updateDesignationChecklistItem'])->whereNumber('id')->name('tasks.designationRR.checklist.update');
    Route::delete('/tasks/designation-rr/checklist/items/{id}', [\App\Http\Controllers\TaskController::class, 'deleteDesignationChecklistItem'])->whereNumber('id')->name('tasks.designationRR.checklist.delete');
    Route::post('/tasks/designation-rr/checklist/progress', [\App\Http\Controllers\TaskController::class, 'toggleUserChecklistProgress'])->name('tasks.designationRR.checklist.progress');
    Route::post('/tasks/designation-rr/checklist/submit', [\App\Http\Controllers\TaskController::class, 'submitUserChecklist'])->name('tasks.designationRR.checklist.submit');
    // CL Gen — Global, team-wide checklist (one shared list for every user)
    Route::get('/tasks/general-checklist', [\App\Http\Controllers\TaskController::class, 'getGeneralChecklist'])->name('tasks.generalChecklist.get');
    Route::post('/tasks/general-checklist/generate', [\App\Http\Controllers\TaskController::class, 'generateGeneralChecklist'])->name('tasks.generalChecklist.generate');
    Route::post('/tasks/general-checklist/items', [\App\Http\Controllers\TaskController::class, 'addGeneralChecklistItem'])->name('tasks.generalChecklist.add');
    Route::patch('/tasks/general-checklist/items/{id}', [\App\Http\Controllers\TaskController::class, 'updateGeneralChecklistItem'])->whereNumber('id')->name('tasks.generalChecklist.update');
    Route::delete('/tasks/general-checklist/items/{id}', [\App\Http\Controllers\TaskController::class, 'deleteGeneralChecklistItem'])->whereNumber('id')->name('tasks.generalChecklist.delete');
    Route::post('/tasks/general-checklist/progress', [\App\Http\Controllers\TaskController::class, 'toggleUserGeneralChecklistProgress'])->name('tasks.generalChecklist.progress');
    // CL Mgr — Senior / Manager checklist per designation, with juniors roll-up
    Route::get('/tasks/mgr-checklist', [\App\Http\Controllers\TaskController::class, 'getDesignationMgrChecklist'])->name('tasks.mgrChecklist.get');
    Route::post('/tasks/mgr-checklist/generate', [\App\Http\Controllers\TaskController::class, 'generateDesignationMgrChecklist'])->name('tasks.mgrChecklist.generate');
    Route::post('/tasks/mgr-checklist/items', [\App\Http\Controllers\TaskController::class, 'addDesignationMgrCheckpoint'])->name('tasks.mgrChecklist.add');
    Route::patch('/tasks/mgr-checklist/items/{id}', [\App\Http\Controllers\TaskController::class, 'updateDesignationMgrCheckpoint'])->whereNumber('id')->name('tasks.mgrChecklist.update');
    Route::delete('/tasks/mgr-checklist/items/{id}', [\App\Http\Controllers\TaskController::class, 'deleteDesignationMgrCheckpoint'])->whereNumber('id')->name('tasks.mgrChecklist.delete');
    Route::post('/tasks/mgr-checklist/progress', [\App\Http\Controllers\TaskController::class, 'toggleUserMgrProgress'])->name('tasks.mgrChecklist.progress');
    Route::post('/tasks/mgr-checklist/juniors', [\App\Http\Controllers\TaskController::class, 'addManagerJunior'])->name('tasks.mgrChecklist.juniors.add');
    Route::delete('/tasks/mgr-checklist/juniors', [\App\Http\Controllers\TaskController::class, 'removeManagerJunior'])->name('tasks.mgrChecklist.juniors.remove');
    // Task Summary "Role" column — org_level dropdown + Mgr tags modal
    Route::post('/tasks/users/org-level', [\App\Http\Controllers\TaskController::class, 'updateUserOrgLevel'])->name('tasks.users.orgLevel');
    Route::post('/tasks/users/designation', [\App\Http\Controllers\TaskController::class, 'updateUserDesignation'])->name('tasks.users.designation');
    Route::post('/tasks/users/name', [\App\Http\Controllers\TaskController::class, 'updateUserName'])->name('tasks.users.name');
    Route::post('/tasks/users/shift', [\App\Http\Controllers\TaskController::class, 'updateUserShift'])->name('tasks.users.shift');
    Route::get('/tasks/user-dashboard', [\App\Http\Controllers\TaskController::class, 'getUserDashboard'])->name('tasks.userDashboard.get');
    Route::get('/tasks/user-performance-history', [\App\Http\Controllers\TaskController::class, 'getUserPerformanceHistory'])->name('tasks.userPerformanceHistory.get');
    Route::get('/tasks/user-score-history', [\App\Http\Controllers\TaskController::class, 'getUserScoreHistory'])->name('tasks.userScoreHistory.get');
    // KPI — page badges from badges_data (Task Summary "KPI" column)
    Route::get('/tasks/user-kpis', [\App\Http\Controllers\TaskController::class, 'getUserKpis'])->name('tasks.userKpis.get');
    Route::post('/tasks/user-kpis', [\App\Http\Controllers\TaskController::class, 'addUserKpi'])->name('tasks.userKpis.add');
    Route::post('/tasks/user-kpis/generate', [\App\Http\Controllers\TaskController::class, 'generateUserKpis'])->name('tasks.userKpis.generate');
    Route::post('/tasks/user-kpis/suggest', [\App\Http\Controllers\TaskController::class, 'suggestUserKpi'])->name('tasks.userKpis.suggest');
    Route::delete('/tasks/user-kpis', [\App\Http\Controllers\TaskController::class, 'removeUserKpi'])->name('tasks.userKpis.remove');
    // Floating "Salary" icon: own current + future salary; only president@5core.com can set the future salary
    Route::get('/salary-fab', [\App\Http\Controllers\SalaryFabController::class, 'show'])->middleware('auth')->name('salaryFab.show');
    Route::get('/salary-fab/tat-history', [\App\Http\Controllers\SalaryFabController::class, 'tatHistory'])->middleware('auth')->name('salaryFab.tatHistory');
    Route::get('/salary-fab/dar-history', [\App\Http\Controllers\SalaryFabController::class, 'darHistory'])->middleware('auth')->name('salaryFab.darHistory');
    Route::get('/salary-fab/scope-items', [\App\Http\Controllers\SalaryFabController::class, 'scopeItems'])->middleware('auth')->name('salaryFab.scopeItems');
    Route::get('/salary-fab/overdue-history', [\App\Http\Controllers\SalaryFabController::class, 'overdueHistory'])->middleware('auth')->name('salaryFab.overdueHistory');
    Route::post('/salary-fab/future', [\App\Http\Controllers\SalaryFabController::class, 'setFuture'])->middleware('auth')->name('salaryFab.setFuture');
    Route::get('/salary-fab/user/{user}', [\App\Http\Controllers\SalaryFabController::class, 'forUser'])->whereNumber('user')->middleware('auth')->name('salaryFab.user');
    // Floating "SOP" icon: the SOP / Do's / Don'ts of the current page (5Core users edit)
    Route::get('/page-sop', [\App\Http\Controllers\PageSopController::class, 'show'])->middleware('auth')->name('pageSop.show');
    Route::post('/page-sop', [\App\Http\Controllers\PageSopController::class, 'save'])->middleware('auth')->name('pageSop.save');
    // Floating "Rule Book" icon: everyone reads; only president@5core.com and software5@5core.com create / edit
    Route::get('/rule-book', [\App\Http\Controllers\RuleBookController::class, 'index'])->middleware('auth')->name('ruleBook.index');
    Route::post('/rule-book', [\App\Http\Controllers\RuleBookController::class, 'store'])->middleware('auth')->name('ruleBook.store');
    Route::put('/rule-book/{id}', [\App\Http\Controllers\RuleBookController::class, 'update'])->whereNumber('id')->middleware('auth')->name('ruleBook.update');
    Route::delete('/rule-book/{id}', [\App\Http\Controllers\RuleBookController::class, 'destroy'])->whereNumber('id')->middleware('auth')->name('ruleBook.destroy');
    Route::post('/rule-book/{id}/move', [\App\Http\Controllers\RuleBookController::class, 'move'])->whereNumber('id')->middleware('auth')->name('ruleBook.move');
    // Floating "Penalty" icon: users see their own; only president@5core.com adds points, rules and slabs
    Route::get('/penalty-fab', [\App\Http\Controllers\PenaltyFabController::class, 'show'])->middleware('auth')->name('penaltyFab.show');
    Route::get('/penalty-fab/history', [\App\Http\Controllers\PenaltyFabController::class, 'history'])->middleware('auth')->name('penaltyFab.history');
    Route::post('/penalty-fab/entries', [\App\Http\Controllers\PenaltyFabController::class, 'storeEntry'])->middleware('auth')->name('penaltyFab.entries.store');
    Route::delete('/penalty-fab/entries/{id}', [\App\Http\Controllers\PenaltyFabController::class, 'destroyEntry'])->middleware('auth')->whereNumber('id')->name('penaltyFab.entries.destroy');
    Route::post('/penalty-fab/rules', [\App\Http\Controllers\PenaltyFabController::class, 'saveRule'])->middleware('auth')->name('penaltyFab.rules.save');
    Route::post('/penalty-fab/rules/run', [\App\Http\Controllers\PenaltyFabController::class, 'runRules'])->middleware('auth')->name('penaltyFab.rules.run');
    Route::post('/penalty-fab/rules/{id}/toggle', [\App\Http\Controllers\PenaltyFabController::class, 'toggleRule'])->middleware('auth')->whereNumber('id')->name('penaltyFab.rules.toggle');
    Route::delete('/penalty-fab/rules/{id}', [\App\Http\Controllers\PenaltyFabController::class, 'destroyRule'])->middleware('auth')->whereNumber('id')->name('penaltyFab.rules.destroy');
    Route::post('/penalty-fab/slabs', [\App\Http\Controllers\PenaltyFabController::class, 'saveSlabs'])->middleware('auth')->name('penaltyFab.slabs.save');
    Route::post('/penalty-fab/corrections', [\App\Http\Controllers\PenaltyFabController::class, 'addCorrection'])->middleware('auth')->name('penaltyFab.corrections.add');
    Route::delete('/penalty-fab/corrections/{id}', [\App\Http\Controllers\PenaltyFabController::class, 'deleteCorrection'])->middleware('auth')->whereNumber('id')->name('penaltyFab.corrections.delete');
    Route::get('/tasks/overdue-nudge', [\App\Http\Controllers\TaskController::class, 'getOverdueNudge'])->name('tasks.overdueNudge.get');
    Route::get('/tasks/tat-nudge', [\App\Http\Controllers\TaskController::class, 'getTatNudge'])->name('tasks.tatNudge.get');
    Route::get('/tasks/user-incentives', [\App\Http\Controllers\TaskController::class, 'getUserIncentives'])->name('tasks.userIncentives.get');
    Route::post('/tasks/user-incentives/sync', [\App\Http\Controllers\TaskController::class, 'syncUserIncentives'])->name('tasks.userIncentives.sync');
    Route::get('/incentives', [\App\Http\Controllers\TaskController::class, 'incentivesPage'])->name('incentives.index');
    Route::get('/incentives/history', [\App\Http\Controllers\TaskController::class, 'incentiveHistory'])->name('incentives.history');
    Route::post('/incentives', [\App\Http\Controllers\TaskController::class, 'updateIncentives'])->name('incentives.update');
    Route::post('/incentives/transfer', [\App\Http\Controllers\TaskController::class, 'transferIncentives'])->name('incentives.transfer');
    Route::delete('/incentives/{id}', [\App\Http\Controllers\TaskController::class, 'deleteIncentive'])->whereNumber('id')->name('incentives.destroy');
    Route::post('/incentives/extend', [\App\Http\Controllers\TaskController::class, 'extendIncentiveDate'])->name('incentives.extend');
    Route::post('/incentives/request-new', [\App\Http\Controllers\TaskController::class, 'requestNewIncentive'])->name('incentives.request.new');
    Route::post('/incentives/claim', [\App\Http\Controllers\TaskController::class, 'claimIncentive'])->name('incentives.claim');
    Route::post('/incentives/extend-requests/review', [\App\Http\Controllers\TaskController::class, 'reviewIncentiveExtend'])->name('incentives.extend.review');
    Route::post('/incentives/alerts/clear', [\App\Http\Controllers\TaskController::class, 'clearIncentiveAlerts'])->name('incentives.alerts.clear');
    // Legacy recognition badges (pool + awards)
    Route::get('/tasks/user-badges', [\App\Http\Controllers\TaskController::class, 'getUserBadges'])->name('tasks.userBadges.get');
    Route::post('/tasks/user-badges/award', [\App\Http\Controllers\TaskController::class, 'awardUserBadge'])->name('tasks.userBadges.award');
    Route::delete('/tasks/user-badges/award', [\App\Http\Controllers\TaskController::class, 'removeUserBadge'])->name('tasks.userBadges.remove');
    Route::post('/tasks/badges', [\App\Http\Controllers\TaskController::class, 'createBadge'])->name('tasks.badges.create');
    Route::delete('/tasks/badges/{id}', [\App\Http\Controllers\TaskController::class, 'deleteBadge'])->whereNumber('id')->name('tasks.badges.delete');
    Route::post('/tasks/upload-image', [\App\Http\Controllers\TaskController::class, 'uploadImage'])->name('tasks.uploadImage');
    Route::get('/tasks/training-video', [\App\Http\Controllers\TaskController::class, 'getTrainingVideo'])->name('tasks.trainingVideo.get');
    Route::post('/tasks/training-video', [\App\Http\Controllers\TaskController::class, 'saveTrainingVideo'])->name('tasks.trainingVideo.save');
    Route::get('/tasks/users-list', [\App\Http\Controllers\TaskController::class, 'getUsersList'])->name('tasks.usersList');
    Route::get('/tasks/upload', [\App\Http\Controllers\TaskController::class, 'uploadIndex'])->name('tasks.upload');
    Route::get('/tasks/download-template', [\App\Http\Controllers\TaskController::class, 'downloadTemplate'])->name('tasks.downloadTemplate');
    Route::post('/tasks/import-csv', [\App\Http\Controllers\TaskController::class, 'importCsv'])->name('tasks.importCsv');
    Route::get('/tasks/create', [\App\Http\Controllers\TaskController::class, 'create'])->name('tasks.create');
    Route::post('/tasks', [\App\Http\Controllers\TaskController::class, 'store'])->name('tasks.store');
    Route::get('/tasks/bulk-create', [\App\Http\Controllers\TaskController::class, 'bulkCreate'])->name('tasks.bulkCreate');
    Route::post('/tasks/bulk-store', [\App\Http\Controllers\TaskController::class, 'bulkStore'])->name('tasks.bulkStore');
    Route::post('/tasks/bulk-update', [\App\Http\Controllers\TaskController::class, 'bulkUpdate'])->name('tasks.bulkUpdate');
    Route::post('/tasks/bulk-duplicate', [\App\Http\Controllers\TaskController::class, 'bulkDuplicate'])->name('tasks.bulkDuplicate');
    Route::post('/tasks/bulk-status', [\App\Http\Controllers\TaskController::class, 'bulkStatus'])->name('tasks.bulkStatus');
    Route::post('/tasks/bulk-complete', [\App\Http\Controllers\TaskController::class, 'bulkComplete'])->name('tasks.bulkComplete');
    Route::get('/tasks/{id}/subtasks', [\App\Http\Controllers\TaskController::class, 'subtasks'])->name('tasks.subtasks');
    Route::post('/tasks/{id}/subtasks', [\App\Http\Controllers\TaskController::class, 'storeSubtask'])->name('tasks.subtasks.store');
    Route::get('/tasks/{id}', [\App\Http\Controllers\TaskController::class, 'show'])->name('tasks.show');
    Route::get('/tasks/{id}/edit', [\App\Http\Controllers\TaskController::class, 'edit'])->name('tasks.edit');
    Route::put('/tasks/{id}', [\App\Http\Controllers\TaskController::class, 'update'])->name('tasks.update');
    Route::delete('/tasks/missed/{id}', [\App\Http\Controllers\TaskController::class, 'destroyMissed'])->whereNumber('id')->name('tasks.missed.destroy');
    Route::delete('/tasks/{id}', [\App\Http\Controllers\TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::get('/tasks/{id}/done-checklist', [\App\Http\Controllers\TaskController::class, 'doneChecklist'])->name('tasks.doneChecklist');
    Route::get('/tasks/{id}/done-checklist-review', [\App\Http\Controllers\TaskController::class, 'doneChecklistReview'])->name('tasks.doneChecklistReview');
    Route::post('/tasks/{id}/complete', [\App\Http\Controllers\TaskController::class, 'complete'])->name('tasks.complete');
    Route::post('/tasks/{id}/chat', [\App\Http\Controllers\TaskController::class, 'openChat'])->whereNumber('id')->name('tasks.chat');
    Route::post('/tasks/{id}/update-status', [\App\Http\Controllers\TaskController::class, 'updateStatus'])->name('tasks.updateStatus');
    Route::post('/tasks/{id}/convert-to-automated', [\App\Http\Controllers\TaskController::class, 'convertToAutomated'])->whereNumber('id')->name('tasks.convertToAutomated');

    // Resources Master (R&R / training / checklists / media / links)
    Route::prefix('resources-master')->middleware('auth')->name('resources-master.')->group(function () {
        Route::get('/', [ResourcesMasterController::class, 'dashboard'])->name('dashboard');
        Route::get('/data', [ResourcesMasterController::class, 'data'])->name('data');
        Route::get('/section/{section}', [ResourcesMasterController::class, 'section'])->name('section');
        Route::post('/bulk-upload', [ResourcesMasterController::class, 'bulkUpload'])->name('bulk-upload');
        Route::post('/import/csv', [ResourcesMasterController::class, 'importCsv'])->name('import.csv');
        Route::post('/import/zip', [ResourcesMasterController::class, 'importZip'])->name('import.zip');
        Route::post('/store', [ResourcesMasterController::class, 'store'])->name('store');
        Route::post('/tags', [ResourcesMasterController::class, 'storeTag'])->name('tags.store');
        Route::delete('/tags', [ResourcesMasterController::class, 'destroyTag'])->name('tags.destroy');
        Route::put('/item/{resource}', [ResourcesMasterController::class, 'update'])->name('update');
        Route::delete('/item/{resource}', [ResourcesMasterController::class, 'destroy'])->name('destroy');
        Route::post('/restore/{id}', [ResourcesMasterController::class, 'restore'])->whereNumber('id')->name('restore');
        Route::delete('/force/{id}', [ResourcesMasterController::class, 'forceDestroy'])->whereNumber('id')->name('force-destroy');
        Route::get('/item/{resource}/download', [ResourcesMasterController::class, 'download'])->name('download');
        Route::get('/item/{resource}/preview', [ResourcesMasterController::class, 'preview'])->name('preview');
        Route::get('/item/{resource}/thumbnail', [ResourcesMasterController::class, 'thumbnail'])->name('thumbnail');
        Route::post('/item/{resource}/view', [ResourcesMasterController::class, 'logView'])->name('view-log');
        Route::post('/item/{resource}/watch', [ResourcesMasterController::class, 'watch'])->name('watch');
    });

    Route::prefix('resources')->name('resources.')->group(function () {
        Route::get('/', [ResourcesController::class, 'index'])->name('index');
        Route::get('/data', [ResourcesController::class, 'data'])->name('data');
        Route::post('/link', [ResourcesController::class, 'storeLink'])->name('link.store');
        Route::post('/file', [ResourcesController::class, 'storeFile'])->name('file.store');
        Route::post('/folder', [ResourcesController::class, 'storeFolder'])->name('folder.store');
        Route::put('/item/{driverData}', [ResourcesController::class, 'update'])->whereNumber('driverData')->name('update');
        Route::delete('/item/{driverData}', [ResourcesController::class, 'destroy'])->whereNumber('driverData')->name('destroy');
        Route::put('/folder/{folder}', [ResourcesController::class, 'updateFolder'])->whereNumber('folder')->name('folder.update');
        Route::delete('/folder/{folder}', [ResourcesController::class, 'destroyFolder'])->whereNumber('folder')->name('folder.destroy');
        Route::get('/item/{driverData}/download', [ResourcesController::class, 'download'])->whereNumber('driverData')->name('download');
        Route::get('/item/{driverData}/preview', [ResourcesController::class, 'preview'])->whereNumber('driverData')->name('preview');
    });

    // User management routes
    // Access (HR / President only) is enforced in the controller so we can show a custom message.
    Route::get('/users/add', [UserController::class, 'index'])
        ->middleware('auth')
        ->name('users.add');

    Route::get('/org-mails', [\App\Http\Controllers\OrgMailsController::class, 'index'])
        ->middleware('auth')
        ->name('org.mails');
    Route::get('/org-mails/data', [\App\Http\Controllers\OrgMailsController::class, 'data'])
        ->middleware('auth')
        ->name('org.mails.data');
    Route::post('/org-mails/unread', [\App\Http\Controllers\OrgMailsController::class, 'unread'])
        ->middleware('auth')
        ->name('org.mails.unread');

    Route::middleware('auth')->prefix('ebay-listing-errors')->controller(\App\Http\Controllers\MarketPlace\EbayListingErrorsController::class)->group(function () {
        Route::get('/', 'index')->name('ebay.listing.errors');
        Route::get('/data', 'data')->name('ebay.listing.errors.data');
        Route::post('/check', 'check')->name('ebay.listing.errors.check');
        Route::post('/refresh', 'refresh')->name('ebay.listing.errors.refresh');
        Route::post('/push', 'push')->name('ebay.listing.errors.push');
    });

    Route::middleware('auth')->prefix('category-specifics')->controller(\App\Http\Controllers\CategorySpecificsController::class)->group(function () {
        Route::get('/', 'index')->name('category.specifics');
        Route::get('/data', 'data')->name('category.specifics.data');
        Route::get('/aspects', 'aspects')->name('category.specifics.aspects');
        Route::post('/map', 'saveMap')->name('category.specifics.map');
        Route::post('/unmap', 'removeMap')->name('category.specifics.unmap');
    });

    Route::get('/indeed', [IndeedController::class, 'index'])
        ->middleware('auth')
        ->name('indeed');

    Route::put('/users/{user}', [UserController::class, 'update'])
        ->middleware('auth')
        ->name('users.update');

    Route::post('/users/{user}/avatar', [UserController::class, 'uploadAvatar'])
        ->middleware('auth')
        ->name('users.avatar.upload');

    Route::delete('/users/{user}', [UserController::class, 'destroy'])
        ->middleware('auth')
        ->name('users.destroy');

    Route::post('/users/{user}/deactivate', [UserController::class, 'deactivate'])
        ->middleware('auth')
        ->name('users.deactivate');

    Route::post('/users/{id}/restore', [UserController::class, 'restore'])
        ->middleware('auth')
        ->whereNumber('id')
        ->name('users.restore');

    Route::post('/users/import', [UserController::class, 'importData'])
        ->middleware('auth')
        ->name('users.import');

    Route::post('/users/{user}/toggle-salary-visibility', [UserController::class, 'toggleSalaryVisibility'])
        ->middleware('auth')
        ->name('users.toggleSalaryVisibility');

    Route::post('/users/{user}/toggle-stay-logged-in', [UserController::class, 'toggleStayLoggedIn'])
        ->middleware('auth')
        ->name('users.toggleStayLoggedIn');

    Route::get('/settings/users', [UserSettingsController::class, 'index'])
        ->middleware('auth')
        ->name('user-settings.index');
    Route::post('/settings/users/bulk', [UserSettingsController::class, 'bulk'])
        ->middleware('auth')
        ->name('user-settings.bulk');
    Route::post('/settings/users/{id}/activate', [UserSettingsController::class, 'activate'])
        ->middleware('auth')
        ->whereNumber('id')
        ->name('user-settings.activate');
    Route::post('/settings/users/{id}/deactivate', [UserSettingsController::class, 'deactivate'])
        ->middleware('auth')
        ->whereNumber('id')
        ->name('user-settings.deactivate');
    Route::post('/settings/users/{id}/password', [UserSettingsController::class, 'resetPassword'])
        ->middleware('auth')
        ->whereNumber('id')
        ->name('user-settings.password');
    Route::post('/settings/users/{id}/kick', [UserSettingsController::class, 'kick'])
        ->middleware('auth')
        ->whereNumber('id')
        ->name('user-settings.kick');
    Route::put('/settings/users/{id}', [UserSettingsController::class, 'update'])
        ->middleware('auth')
        ->whereNumber('id')
        ->name('user-settings.update');
    Route::delete('/settings/users/{id}', [UserSettingsController::class, 'destroy'])
        ->middleware('auth')
        ->whereNumber('id')
        ->name('user-settings.destroy');

    // Bank details: update only (blank fields are ignored so nothing is ever wiped)
    Route::post('/users/{user}/bank', [UserController::class, 'updateBank'])
        ->middleware('auth')
        ->name('users.bank.update');

    // Resume file (view restricted to president/hr; edit restricted to hr — enforced in controller)
    Route::get('/users/{user}/resume', [UserController::class, 'showResume'])
        ->middleware('auth')
        ->name('users.resume.show');

    Route::post('/users/{user}/resume', [UserController::class, 'uploadResume'])
        ->middleware('auth')
        ->name('users.resume.upload');

    Route::delete('/users/{user}/resume', [UserController::class, 'deleteResume'])
        ->middleware('auth')
        ->name('users.resume.delete');

    // Docs: multiple links/files per user (view restricted to president/hr; edit to hr — enforced in controller)
    Route::get('/users/{user}/docs', [UserController::class, 'listDocs'])
        ->middleware('auth')
        ->name('users.docs.index');

    Route::post('/users/{user}/docs', [UserController::class, 'storeDoc'])
        ->middleware('auth')
        ->name('users.docs.store');

    Route::get('/users/{user}/docs/{doc}/download', [UserController::class, 'downloadDoc'])
        ->middleware('auth')
        ->whereNumber('doc')
        ->name('users.docs.download');

    Route::delete('/users/{user}/docs/{doc}', [UserController::class, 'deleteDoc'])
        ->middleware('auth')
        ->whereNumber('doc')
        ->name('users.docs.delete');

    Route::get('/users/export', [UserController::class, 'exportData'])
        ->middleware('auth')
        ->name('users.export');

    Route::post('/users/copy-salary-lm-to-pp', [UserController::class, 'copySalaryLmToPp'])
        ->middleware('auth')
        ->name('users.copySalaryLmToPp');

    // Payroll
    Route::prefix('payroll')->middleware(['auth', 'can:payroll.manage'])->name('payroll.')->group(function () {
        Route::get('/', [PayrollController::class, 'index'])->name('index');
        Route::get('/month/{payrollMonth}/data', [PayrollController::class, 'monthData'])->name('month.data');
        Route::post('/month', [PayrollController::class, 'storeMonth'])->name('month.store');
        Route::put('/month/{payrollMonth}', [PayrollController::class, 'updateMonth'])->name('month.update');
        Route::post('/month/{payrollMonth}/sync-employees', [PayrollController::class, 'syncEmployees'])->name('month.sync-employees');
        Route::post('/month/{payrollMonth}/sync-final-hours', [PayrollController::class, 'syncFinalHours'])->name('month.sync-final-hours');
        Route::post('/month/{payrollMonth}/recalculate', [PayrollController::class, 'recalculate'])->name('month.recalculate');
        Route::post('/month/{payrollMonth}/toggle-lock', [PayrollController::class, 'toggleLock'])->name('month.toggle-lock');
        Route::post('/month/{payrollMonth}/components', [PayrollController::class, 'storeComponent'])->name('month.components.store');
        Route::post('/month/{payrollMonth}/payments', [PayrollController::class, 'storePaymentDeduction'])->name('month.payments.store');
        Route::post('/month/{payrollMonth}/generate-payslips', [PayrollController::class, 'generatePayslips'])->name('month.generate-payslips');
        Route::post('/month/{payrollMonth}/release-payslips', [PayrollController::class, 'releasePayslips'])->name('month.release-payslips');
        Route::post('/month/{payrollMonth}/release-it', [PayrollController::class, 'releaseItStatements'])->name('month.release-it');
        Route::get('/month/{payrollMonth}/export', [PayrollController::class, 'exportMonth'])->name('month.export');
        Route::get('/month/{payrollMonth}/payout-sheet', [PayrollController::class, 'exportPayoutSheet'])->name('month.payout-sheet');
        Route::put('/employee-salary/{payrollEmployeeSalary}', [PayrollController::class, 'updateEmployeeSalary'])->name('employee-salary.update');
        Route::post('/employee-salary/{payrollEmployeeSalary}/document', [PayrollController::class, 'uploadEmployeeDocument'])->name('employee-salary.document.upload');
        Route::get('/employee-salary/{payrollEmployeeSalary}/document/{type}', [PayrollController::class, 'downloadEmployeeDocument'])->name('employee-salary.document.download');
        Route::delete('/employee-salary/{payrollEmployeeSalary}/document/{type}', [PayrollController::class, 'deleteEmployeeDocument'])->name('employee-salary.document.delete');
        Route::put('/components/{payrollSalaryComponent}', [PayrollController::class, 'updateComponent'])->name('components.update');
        Route::delete('/components/{payrollSalaryComponent}', [PayrollController::class, 'destroyComponent'])->name('components.destroy');
        Route::delete('/payments/{payrollPaymentDeduction}', [PayrollController::class, 'destroyPaymentDeduction'])->name('payments.destroy');
        Route::get('/payslip/{payrollPayslip}', [PayrollController::class, 'viewPayslip'])->name('payslip.view');
        Route::get('/payslip/{payrollPayslip}/print', [PayrollController::class, 'viewPayslipPrint'])->name('payslip.print');
        Route::get('/month/{payrollMonth}/salary-slip/{user}', [PayrollController::class, 'downloadSalarySlip'])->name('salary-slip.download');
        Route::get('/increments', [PayrollController::class, 'incrementsList'])->name('increments.list');
        Route::post('/increments', [PayrollController::class, 'storeIncrement'])->name('increments.store');
        Route::post('/increments/bulk', [PayrollController::class, 'bulkSetIncrements'])->name('increments.bulk');
        Route::post('/increments/copy', [PayrollController::class, 'copyIncrements'])->name('increments.copy');
        Route::get('/increments/export', [PayrollController::class, 'exportIncrements'])->name('increments.export');
        Route::get('/previous-records', [PayrollController::class, 'previousRecords'])->name('previous-records');
        Route::post('/previous-records', [PayrollController::class, 'storePreviousRecord'])->name('previous-records.store');
        Route::post('/previous-records/import', [PayrollController::class, 'importPreviousCsv'])->name('previous-records.import');
        Route::get('/arrears', [PayrollController::class, 'arrearsList'])->name('arrears.list');
        Route::post('/arrears', [PayrollController::class, 'storeArrear'])->name('arrears.store');
        Route::post('/arrears/{payrollArrear}/apply', [PayrollController::class, 'applyArrear'])->name('arrears.apply');
        Route::delete('/arrears/{payrollArrear}', [PayrollController::class, 'destroyArrear'])->name('arrears.destroy');
        Route::get('/settlements', [PayrollController::class, 'settlementsList'])->name('settlements.list');
        Route::post('/settlements', [PayrollController::class, 'storeSettlement'])->name('settlements.store');
        Route::post('/settlements/{payrollSettlement}/process', [PayrollController::class, 'processSettlement'])->name('settlements.process');
    });

    // Attendance & WFH Monitoring
    Route::prefix('attendance')->middleware('auth')->name('attendance.')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->name('index');
        Route::get('/status', [AttendanceController::class, 'status'])->name('status');
        Route::post('/clock-in', [AttendanceController::class, 'clockIn'])->name('clock-in');
        Route::post('/clock-out', [AttendanceController::class, 'clockOut'])->name('clock-out');
        Route::post('/heartbeat', [AttendanceController::class, 'heartbeat'])->name('heartbeat');
        Route::post('/pause', [AttendanceController::class, 'pause'])->name('pause');
        Route::post('/resume', [AttendanceController::class, 'resume'])->name('resume');

        Route::get('/monitor', [AttendanceMonitorController::class, 'index'])->name('monitor');
        Route::get('/monitor/team-data', [AttendanceMonitorController::class, 'teamData'])->name('monitor.team-data');
        Route::get('/summary', [AttendanceSummaryController::class, 'index'])->name('summary');
        Route::get('/summary/data', [AttendanceSummaryController::class, 'data'])->name('summary.data');
        Route::get('/speed-test', [SpeedTestController::class, 'index'])->name('speed-test');
        Route::get('/team-video', [AttendanceLiveController::class, 'teamWall'])->name('live.team');
        Route::get('/live/session/{liveSession}/frame', [AttendanceLiveController::class, 'frame'])->name('live.frame');
        Route::post('/live/session/{liveSession}/ping', [AttendanceLiveController::class, 'ping'])->name('live.ping');
        Route::post('/live/session/{liveSession}/stop', [AttendanceLiveController::class, 'stop'])->name('live.stop');
        Route::post('/live/session/{liveSession}/recording', [AttendanceLiveController::class, 'storeRecording'])->name('live.recording');
        Route::get('/live/session/{liveSession}/recording', [AttendanceLiveController::class, 'showRecording'])->name('live.recording.show');
        Route::get('/camera-access', [\App\Http\Controllers\Attendance\AttendanceCameraAccessController::class, 'index'])->name('camera-access');
        Route::post('/camera-access/{user}', [\App\Http\Controllers\Attendance\AttendanceCameraAccessController::class, 'update'])->whereNumber('user')->name('camera-access.update');
        Route::get('/camera-access/status', [\App\Http\Controllers\Attendance\AttendanceCameraAccessController::class, 'status'])->name('camera-access.status');
        Route::get('/live/{user}/camera', [AttendanceLiveController::class, 'cameraFrame'])->name('live.camera');
        Route::post('/live/{user}/camera/off', [AttendanceLiveController::class, 'cameraTurnOff'])->whereNumber('user')->name('live.camera.off');
        Route::get('/live/{user}', [AttendanceLiveController::class, 'show'])->name('live.show');
        Route::post('/live/{user}/start', [AttendanceLiveController::class, 'start'])->name('live.start');
        Route::get('/shifts', [\App\Http\Controllers\Attendance\AttendanceShiftController::class, 'index'])->name('shifts');
        Route::post('/shifts/bulk', [\App\Http\Controllers\Attendance\AttendanceShiftController::class, 'bulkUpdate'])->name('shifts.bulk');
        Route::post('/shifts/{user}', [\App\Http\Controllers\Attendance\AttendanceShiftController::class, 'update'])->whereNumber('user')->name('shifts.update');
        Route::get('/payroll', [AttendancePayrollController::class, 'index'])->name('payroll.index');
        Route::get('/payroll/export', [AttendancePayrollController::class, 'export'])->name('payroll.export');
        Route::post('/payroll/lines/{user}', [AttendancePayrollController::class, 'saveLine'])->name('payroll.lines');
        Route::get('/employee/{user}/timeline', [AttendanceMonitorController::class, 'employeeTimeline'])->name('employee.timeline');
        Route::get('/employee/{user}/screenshots', [AttendanceMonitorController::class, 'employeeScreenshots'])->name('employee.screenshots');
        Route::get('/employee/{user}/captures', [AttendanceMonitorController::class, 'employeeCaptures'])->name('employee.captures');
        Route::get('/employee/{user}', [AttendanceMonitorController::class, 'employeeDetail'])->name('employee');
        Route::post('/employee/{user}/analyze', [AttendanceMonitorController::class, 'analyzeDay'])->name('analyze');
        Route::post('/employee/{user}/checkup', [AttendanceMonitorController::class, 'checkupUser'])->name('checkup');
        Route::post('/flags/{flag}/review', [AttendanceMonitorController::class, 'reviewFlag'])->name('flags.review');
        Route::get('/policies', [AttendanceMonitorController::class, 'policies'])->name('policies');
        Route::post('/policies', [AttendanceMonitorController::class, 'storePolicy'])->name('policies.store');
        Route::get('/agent', [AttendanceMonitorController::class, 'agentDownload'])->name('agent');
        Route::get('/agent/download', [AttendanceMonitorController::class, 'agentInstallerDownload'])->name('agent.download');
        Route::get('/agent/download/mac/{arch}', [AttendanceMonitorController::class, 'agentMacDownload'])
            ->where('arch', 'universal|arm64|x64')
            ->name('agent.download.mac');
        Route::post('/agent/mark-uninstalled', [AttendanceMonitorController::class, 'markAgentUninstalled'])->name('agent.mark-uninstalled');
        Route::get('/screenshots/{screenshot}', [AttendanceAgentController::class, 'showScreenshot'])->name('screenshots.show');
    });

    // API endpoint for active users
    Route::get('/api/users/active', [UserController::class, 'getActiveUsers'])
        ->middleware('auth')
        ->name('api.users.active');

    // R&R checklist — team-wide tabulator view (must be declared before /users/{user}/... )
    Route::get('/users/rr-checklist', [UserRRPortfolioController::class, 'checklist'])
        ->middleware('auth')
        ->name('users.rr-checklist.index');

    Route::get('/users/rr-checklist/data', [UserRRPortfolioController::class, 'checklistData'])
        ->middleware('auth')
        ->name('users.rr-checklist.data');

    Route::get('/users/{user}/rr-portfolio', [UserRRPortfolioController::class, 'show'])
        ->middleware('auth')
        ->name('users.rr-portfolio.show');

    Route::post('/users/{user}/rr-portfolio', [UserRRPortfolioController::class, 'upload'])
        ->middleware('auth')
        ->name('users.rr-portfolio.upload');

    Route::post('/users/{user}/rr-portfolio/assignment/{assignment}/fits', [UserRRPortfolioController::class, 'updateFits'])
        ->middleware('auth')
        ->name('users.rr-portfolio.assignment.fits');

    // Performance Management Routes
    Route::prefix('performance')->middleware('auth')->name('performance.')->group(function () {
        // Dashboard Routes
        Route::get('/dashboard', [\App\Http\Controllers\PerformanceManagement\PerformanceDashboardController::class, 'employeeDashboard'])->name('dashboard');
        Route::get('/manager-dashboard', [\App\Http\Controllers\PerformanceManagement\PerformanceDashboardController::class, 'managerDashboard'])->name('manager.dashboard');
        Route::get('/admin-dashboard', [\App\Http\Controllers\PerformanceManagement\PerformanceDashboardController::class, 'adminDashboard'])->name('admin.dashboard');
        Route::get('/create-review', [\App\Http\Controllers\PerformanceManagement\PerformanceDashboardController::class, 'createReview'])->name('create.review');
        Route::get('/chart-data/{employeeId}', [\App\Http\Controllers\PerformanceManagement\PerformanceDashboardController::class, 'getChartData'])->name('chart.data');

        // Designation Management (Admin Only)
        Route::prefix('designations')->name('designations.')->group(function () {
            Route::get('/', [\App\Http\Controllers\PerformanceManagement\DesignationController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\PerformanceManagement\DesignationController::class, 'store'])->name('store');
            Route::put('/{designation}', [\App\Http\Controllers\PerformanceManagement\DesignationController::class, 'update'])->name('update');
            Route::delete('/{designation}', [\App\Http\Controllers\PerformanceManagement\DesignationController::class, 'destroy'])->name('destroy');
        });

        // Checklist Management (Admin Only)
        Route::prefix('checklist')->name('checklist.')->group(function () {
            Route::get('/{designationId}', [\App\Http\Controllers\PerformanceManagement\ChecklistController::class, 'getChecklist'])->name('get');
            Route::get('/category/{category}', [\App\Http\Controllers\PerformanceManagement\ChecklistController::class, 'getCategory'])->name('category.get');
            Route::post('/category', [\App\Http\Controllers\PerformanceManagement\ChecklistController::class, 'storeCategory'])->name('category.store');
            Route::put('/category/{category}', [\App\Http\Controllers\PerformanceManagement\ChecklistController::class, 'updateCategory'])->name('category.update');
            Route::delete('/category/{category}', [\App\Http\Controllers\PerformanceManagement\ChecklistController::class, 'destroyCategory'])->name('category.destroy');
            Route::get('/item/{item}', [\App\Http\Controllers\PerformanceManagement\ChecklistController::class, 'getItem'])->name('item.get');
            Route::post('/item', [\App\Http\Controllers\PerformanceManagement\ChecklistController::class, 'storeItem'])->name('item.store');
            Route::put('/item/{item}', [\App\Http\Controllers\PerformanceManagement\ChecklistController::class, 'updateItem'])->name('item.update');
            Route::delete('/item/{item}', [\App\Http\Controllers\PerformanceManagement\ChecklistController::class, 'destroyItem'])->name('item.destroy');
            Route::post('/reorder-categories', [\App\Http\Controllers\PerformanceManagement\ChecklistController::class, 'reorderCategories'])->name('reorder.categories');
            Route::post('/reorder-items', [\App\Http\Controllers\PerformanceManagement\ChecklistController::class, 'reorderItems'])->name('reorder.items');
            Route::get('/export/{designationIdOrName}', [\App\Http\Controllers\PerformanceManagement\ChecklistController::class, 'exportCsv'])->name('export');
            Route::post('/import/{designationIdOrName}', [\App\Http\Controllers\PerformanceManagement\ChecklistController::class, 'importCsv'])->name('import');
        });

        // Performance Review Routes (specific routes before {id} to avoid conflicts)
        Route::prefix('reviews')->name('reviews.')->group(function () {
            Route::get('/', [\App\Http\Controllers\PerformanceManagement\PerformanceReviewController::class, 'index'])->name('index');
            Route::get('/create', [\App\Http\Controllers\PerformanceManagement\PerformanceReviewController::class, 'create'])->name('create');
            Route::get('/employee/{employeeId}/stats', [\App\Http\Controllers\PerformanceManagement\PerformanceReviewController::class, 'getEmployeeStats'])->name('employee.stats');
            Route::post('/', [\App\Http\Controllers\PerformanceManagement\PerformanceReviewController::class, 'store'])->name('store');
            Route::get('/{id}', [\App\Http\Controllers\PerformanceManagement\PerformanceReviewController::class, 'show'])->name('show')->where('id', '[0-9]+');
        });
    });

    // Warehouse Management System (WMS) — register before generic {first}/{second} routes
    Route::prefix('wms')->middleware(['auth', 'wms.portal'])->name('wms.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Wms\WmsPortalController::class, 'dashboard'])->name('dashboard');
        Route::get('/structure', [\App\Http\Controllers\Wms\WmsPortalController::class, 'structure'])->name('structure');
        Route::get('/inventory-by-location', [\App\Http\Controllers\Wms\WmsPortalController::class, 'inventoryByLocation'])->name('inventory');
        Route::get('/scan', [\App\Http\Controllers\Wms\WmsPortalController::class, 'scan'])->name('scan');
        Route::get('/movements', [\App\Http\Controllers\Wms\WmsPortalController::class, 'movements'])->name('movements');
        Route::get('/pick', [\App\Http\Controllers\Wms\WmsPortalController::class, 'pick'])->name('pick');
        Route::get('/putaway', [\App\Http\Controllers\Wms\WmsPortalController::class, 'putaway'])->name('putaway');
        Route::get('/locate', [\App\Http\Controllers\Wms\WmsPortalController::class, 'locate'])->name('locate');

        Route::prefix('data')->name('data.')->group(function () {
            $c = \App\Http\Controllers\Wms\WmsWebDataController::class;
            Route::put('/warehouse/{id}', [$c, 'updateWarehouse'])->name('warehouse.update');
            Route::post('/zones', [$c, 'storeZone'])->name('zones.store');
            Route::put('/zones/{id}', [$c, 'updateZone'])->name('zones.update');
            Route::delete('/zones/{id}', [$c, 'destroyZone'])->name('zones.destroy');
            Route::post('/racks', [$c, 'storeRack'])->name('racks.store');
            Route::put('/racks/{id}', [$c, 'updateRack'])->name('racks.update');
            Route::delete('/racks/{id}', [$c, 'destroyRack'])->name('racks.destroy');
            Route::post('/shelves', [$c, 'storeShelf'])->name('shelves.store');
            Route::put('/shelves/{id}', [$c, 'updateShelf'])->name('shelves.update');
            Route::delete('/shelves/{id}', [$c, 'destroyShelf'])->name('shelves.destroy');
            Route::post('/bins', [$c, 'storeBin'])->name('bins.store');
            Route::put('/bins/{id}', [$c, 'updateBin'])->name('bins.update');
            Route::delete('/bins/{id}', [$c, 'destroyBin'])->name('bins.destroy');
            Route::get('/zones-by-warehouse/{warehouseId}', [$c, 'zonesByWarehouse'])->name('zones.by-warehouse');
            Route::get('/racks-by-zone/{zoneId}', [$c, 'racksByZone'])->name('racks.by-zone');
            Route::get('/shelves-by-rack/{rackId}', [$c, 'shelvesByRack'])->name('shelves.by-rack');
            Route::get('/bins-by-shelf/{shelfId}', [$c, 'binsByShelf'])->name('bins.by-shelf');
            Route::get('/inventory-rows', [$c, 'inventoryRows'])->name('inventory.rows');
            Route::get('/movements', [$c, 'movements'])->name('movements');
            Route::get('/locate', [$c, 'locate'])->name('locate');
            Route::post('/stock/move', [$c, 'stockMove'])->name('stock.move');
            Route::post('/stock/lock', [$c, 'pickLock'])->name('stock.lock');
            Route::post('/stock/unlock', [$c, 'pickUnlock'])->name('stock.unlock');
            Route::get('/scan-lookup', [$c, 'scanLookup'])->name('scan.lookup');
        });
    });

    // =========================================================================
    // CRON MONITORING & HEALTH CHECK
    // =========================================================================
    Route::prefix('cron-monitor')->name('cron-monitor.')->group(function () {
        $c = \App\Http\Controllers\CronMonitor\CronMonitorDashboardController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/trend', [$c, 'trend'])->name('trend');
        Route::post('/unlock', [$c, 'unlock'])->name('unlock');
        Route::get('/{id}', [$c, 'show'])->name('show')->whereNumber('id');
        Route::get('/{id}/download', [$c, 'downloadLog'])->name('download')->whereNumber('id');
        Route::post('/{id}/retry', [$c, 'retryJob'])->name('retry')->whereNumber('id');
        Route::post('/{id}/resume', [$c, 'resumeJob'])->name('resume')->whereNumber('id');
        Route::post('/{id}/retry-failures', [$c, 'retryFailures'])->name('retry-failures')->whereNumber('id');
        Route::post('/{id}/cancel', [$c, 'cancelJob'])->name('cancel')->whereNumber('id');
        Route::post('/failures/{id}/resolve', [$c, 'resolveFailure'])->name('failures.resolve')->whereNumber('id');
    });

    // =========================================================================
    // REVIEW INTELLIGENCE MASTER SYSTEM
    // =========================================================================
    Route::prefix('reviews')->name('reviews.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Reviews\ReviewMasterController::class, 'index'])->name('index');
        Route::get('/data', [\App\Http\Controllers\Reviews\ReviewMasterController::class, 'getData'])->name('data');
        Route::get('/counts', [\App\Http\Controllers\Reviews\ReviewMasterController::class, 'counts'])->name('counts');
        Route::get('/sku/{sku}/detail', [\App\Http\Controllers\Reviews\ReviewMasterController::class, 'skuDetail'])->name('sku.detail');
        Route::get('/supplier-intelligence', [\App\Http\Controllers\Reviews\ReviewMasterController::class, 'supplierIntelligence'])->name('supplier-intelligence');
        Route::get('/ai-insights', [\App\Http\Controllers\Reviews\ReviewMasterController::class, 'aiInsights'])->name('ai-insights');
        Route::get('/alerts', [\App\Http\Controllers\Reviews\ReviewMasterController::class, 'alerts'])->name('alerts');
        Route::post('/alerts/{id}/resolve', [\App\Http\Controllers\Reviews\ReviewMasterController::class, 'resolveAlert'])->name('alerts.resolve');
        Route::post('/upload-csv', [\App\Http\Controllers\Reviews\ReviewMasterController::class, 'uploadCsv'])->name('upload-csv');
        Route::get('/column-visibility', [\App\Http\Controllers\Reviews\ReviewMasterController::class, 'getColumnVisibility'])->name('column-visibility.get');
        Route::post('/column-visibility', [\App\Http\Controllers\Reviews\ReviewMasterController::class, 'saveColumnVisibility'])->name('column-visibility.save');
        Route::post('/{id}/generate-reply', [\App\Http\Controllers\Reviews\ReviewMasterController::class, 'generateReply'])->name('generate-reply');
        Route::post('/trigger-fetch', [\App\Http\Controllers\Reviews\ReviewMasterController::class, 'triggerFetch'])->name('trigger-fetch');
        Route::post('/refresh-summary', [\App\Http\Controllers\Reviews\ReviewMasterController::class, 'refreshSummary'])->name('refresh-summary');
    });

    // =========================================================================
    // REVIEWS (all marketplaces except Shopify) + push to Shopify (Judge.me)
    // =========================================================================
    Route::prefix('marketplace-reviews')->name('mpreviews.')->group(function () {
        $c = \App\Http\Controllers\Reviews\MarketplaceReviewsController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/data', [$c, 'data'])->name('data');
        Route::get('/export', [$c, 'export'])->name('export');
        Route::post('/fetch', [$c, 'fetch'])->name('fetch');
        Route::post('/push', [$c, 'push'])->name('push');
        Route::post('/import', [$c, 'import'])->name('import');
        Route::post('/store', [$c, 'store'])->name('store');
        Route::delete('/{id}', [$c, 'destroy'])->whereNumber('id')->name('destroy');
    });
    Route::prefix('excel')->name('excel.')->group(function () {
        $excel = \App\Http\Controllers\ExcelImportController::class;
        Route::get('/', [$excel, 'index'])->name('index');
        Route::post('/import', [$excel, 'import'])->name('import');
        Route::get('/worksheets/{worksheet}', [$excel, 'worksheet'])->name('worksheets.show')->whereNumber('worksheet');
        Route::get('/worksheets/{worksheet}/data', [$excel, 'data'])->name('worksheets.data')->whereNumber('worksheet');
        Route::get('/worksheets/{worksheet}/export', [$excel, 'export'])->name('worksheets.export')->whereNumber('worksheet');
    });

    // Benchmarks: "More benchmarks" block of every category tab of the /excel eBay LQS workbook
    Route::get('/benchmarks', [\App\Http\Controllers\BenchmarksController::class, 'index'])->name('benchmarks.index');
    Route::get('/benchmarks/data', [\App\Http\Controllers\BenchmarksController::class, 'data'])->name('benchmarks.data');

    // eBay 2 and eBay 3: their own Listing Quality Report upload and Benchmarks (eBay 1 is /excel and /benchmarks).
    foreach (['ebay2', 'ebay3'] as $ebayAccount) {
        $excelController = \App\Http\Controllers\ExcelImportController::class;
        $benchmarksController = \App\Http\Controllers\BenchmarksController::class;
        Route::get('/'.$ebayAccount.'-excel', [$excelController, 'index'])->defaults('account', $ebayAccount)->name('excel.'.$ebayAccount.'.index');
        Route::post('/'.$ebayAccount.'-excel/import', [$excelController, 'import'])->defaults('account', $ebayAccount)->name('excel.'.$ebayAccount.'.import');
        Route::get('/'.$ebayAccount.'-benchmarks', [$benchmarksController, 'index'])->defaults('account', $ebayAccount)->name('benchmarks.'.$ebayAccount.'.index');
        Route::get('/'.$ebayAccount.'-benchmarks/data', [$benchmarksController, 'data'])->defaults('account', $ebayAccount)->name('benchmarks.'.$ebayAccount.'.data');
    }

    Route::get('', [RoutingController::class, 'index'])->name('root');
    Route::get('{first}/{second}', [RoutingController::class, 'secondLevel'])->name('second')->where('first', '^(?!\.well-known$).+');
    Route::get('{first}/{second}/{third}', [RoutingController::class, 'thirdLevel'])->name('third');
    Route::post('/ebay-product-price-update', [EbayDataUpdateController::class, 'updatePrice'])->name('ebay_product_price_update');

    // Amazon Competitor Search Routes

    Route::get('{any}', [RoutingController::class, 'root'])->name('any');

    // Route::post('/auto-stock-balance-store', [AutoStockBalanceController::class, 'store'])->name('autostock.balance.store');
    // Route::get('/auto-stock-balance-data-list', [AutoStockBalanceController::class, 'list']);

});



// Attendance Desktop Agent API — see routes/attendance-agent.php (registered in RouteServiceProvider)

// Shopify Meta Campaigns Routes (Facebook & Instagram)
Route::prefix('shopify/meta-campaigns')->middleware(['auth'])->group(function () {
    Route::get('/summary', [\App\Http\Controllers\ShopifyMetaCampaignController::class, 'summary'])->name('shopify.meta.campaigns.summary');
    Route::get('/compare/{campaignId}', [\App\Http\Controllers\ShopifyMetaCampaignController::class, 'compare'])->name('shopify.meta.campaigns.compare');
    Route::post('/fetch', [\App\Http\Controllers\ShopifyMetaCampaignController::class, 'fetch'])->name('shopify.meta.campaigns.fetch');
});

// =============================================================================
// STEP 6: STATIC ASSET ROUTES (so /js/* and /css/* never hit Shopify wildcard)
// =============================================================================
Route::get('/js/{path}', function (string $path) {
    $fullPath = public_path('js/'.$path);
    $realPath = $fullPath ? realpath($fullPath) : false;
    $publicRoot = realpath(public_path());
    if (! $realPath || ! is_file($realPath) || ! $publicRoot || ! str_starts_with($realPath, $publicRoot)) {
        abort(404);
    }

    return response()->file($realPath);
})->where('path', '[^/]+');

Route::get('/css/{path}', function (string $path) {
    $fullPath = public_path('css/'.$path);
    $realPath = $fullPath ? realpath($fullPath) : false;
    $publicRoot = realpath(public_path());
    if (! $realPath || ! is_file($realPath) || ! $publicRoot || ! str_starts_with($realPath, $publicRoot)) {
        abort(404);
    }

    return response()->file($realPath);
})->where('path', '[^/]+');

// =============================================================================
// STEP 7: SHOPIFY WILDCARD – MUST BE ABSOLUTELY LAST (catches /{first}/{second} only)
// =============================================================================
Route::get('/{first}/{second}', [ShopifyController::class, 'shopifyView'])
    ->where('first', '^(?!\.well-known$)(?!listing_temu$)(?!listing-temu$)(?!listing_temu2$)(?!listing-temu2$)(?!listing_temu3$)(?!listing-temu3$)(?!listing-common$)(?!listing_faire$)(?!listing-faire$).+');

// Temporary test route to debug On Sea Transit
Route::get('/test-on-sea', function() {
    $planning = \App\Models\OnSeaTransit::where('status', 'Planning')->count();
    $total = \App\Models\OnSeaTransit::count();
    $arrived = \App\Models\OnSeaTransit::where('status', 'Arrived')->count();
    $remaining = $total - ($arrived + $planning);
    $totalValue = \App\Models\OnSeaTransit::sum('invoice_value') ?? 0;
    $pending = \App\Models\OnSeaTransit::sum('balance') ?? 0;
    
    return response()->json([
        'total_records' => $total,
        'planning' => $planning,
        'arrived' => $arrived,
        'remaining' => $remaining,
        'total_value' => $totalValue,
        'pending' => $pending,
        'sample_record' => \App\Models\OnSeaTransit::first()
    ]);
});
