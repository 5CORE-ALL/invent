<?php

namespace Tests\Feature;

use App\Services\EbayPmtPushService;
use App\Services\ExcelCategoryLookupService;
use App\Support\PmtCategoryBidRule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** eBay 2 OPEN BOX ads must use the base SKU category and parent-family PMT bid. */
class Ebay2PmtOpenBoxCategoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        config(['cache.default' => 'array']);

        Schema::create('category_masters', function (Blueprint $t) {
            $t->id();
            $t->string('sku');
            $t->string('category_ebay')->nullable();
        });
        Schema::create('ebay_2_metrics', function (Blueprint $t) {
            $t->id();
            $t->string('item_id');
            $t->string('sku');
            $t->decimal('ebay_l30', 10, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('ebay2_campaign_ads', function (Blueprint $t) {
            $t->id();
            $t->string('listing_id')->nullable();
            $t->string('sku')->nullable();
            $t->decimal('suggested_bid', 6, 2)->nullable();
            $t->decimal('bid_percentage', 6, 2)->nullable();
            $t->timestamps();
        });
        Schema::create('product_master', function (Blueprint $t) {
            $t->id();
            $t->string('sku');
            $t->string('parent')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('shopify_skus', function (Blueprint $t) {
            $t->id();
            $t->string('sku');
            $t->integer('inv')->default(0);
            $t->integer('quantity')->default(0);
            $t->string('variant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('ebay_sbid_rules', function (Blueprint $t) {
            $t->string('key');
            $t->text('rule');
        });

        DB::table('category_masters')->insert([
            'sku' => 'SS ECO 1PK BLK WoB',
            'category_ebay' => 'Consumer Electronics > Speaker Mounts & Stands',
        ]);
        DB::table('product_master')->insert([
            'sku' => 'SS ECO 1PK BLK WoB',
            'parent' => 'SS ECO 1Pk WoB',
        ]);
        DB::table('ebay_2_metrics')->insert([
            ['item_id' => '1001', 'sku' => 'SS ECO 1PK BLK WoB', 'ebay_l30' => 2],
            ['item_id' => '1002', 'sku' => 'SS ECO 1PK BLK WoB OPEN BOX', 'ebay_l30' => 1],
        ]);
        DB::table('ebay2_campaign_ads')->insert([
            ['listing_id' => '1001', 'sku' => 'SS ECO 1PK BLK WoB', 'suggested_bid' => 14.2, 'bid_percentage' => 8],
            ['listing_id' => '1002', 'sku' => 'SS ECO 1PK BLK WoB OPEN BOX', 'suggested_bid' => 12.1, 'bid_percentage' => 8],
        ]);
        DB::table('shopify_skus')->insert([
            ['sku' => 'SS ECO 1PK BLK WoB', 'inv' => 37, 'quantity' => 10, 'variant_id' => 'v1'],
            ['sku' => 'SS ECO 1PK BLK WoB OPEN BOX', 'inv' => 3, 'quantity' => 2, 'variant_id' => 'v2'],
        ]);
        DB::table('ebay_sbid_rules')->insert([
            ['key' => PmtCategoryBidRule::keySwitch('ebay2'), 'rule' => json_encode(['enabled' => true])],
            ['key' => PmtCategoryBidRule::keyBids('ebay2'), 'rule' => json_encode([
                'Speaker Mounts & Stands' => ['highest' => 8, 'lowest' => 5],
            ])],
        ]);
    }

    public function test_open_box_sku_inherits_the_base_sku_category(): void
    {
        $bySku = app(ExcelCategoryLookupService::class)->categoryMasterBySku();

        $this->assertSame('Speaker Mounts & Stands', ExcelCategoryLookupService::categoryForSku($bySku, 'SS ECO 1PK BLK WoB'));
        $this->assertSame('Speaker Mounts & Stands', ExcelCategoryLookupService::categoryForSku($bySku, 'SS ECO 1PK BLK WoB OPEN BOX'));
        $this->assertSame('', ExcelCategoryLookupService::categoryForSku($bySku, 'UNKNOWN OPEN BOX'));
    }

    public function test_open_box_listing_gets_the_base_sku_category_on_the_map(): void
    {
        $map = app(ExcelCategoryLookupService::class)->map('ebay2');

        $this->assertSame('Speaker Mounts & Stands', $map['1001'] ?? null);
        $this->assertSame('Speaker Mounts & Stands', $map['1002'] ?? null);
    }

    public function test_open_box_listing_uses_the_parent_family_pmt_bid(): void
    {
        $svc = app(EbayPmtPushService::class);
        $inputs = $svc->pmtRowInputs('ebay2', ['1001', '1002']);
        $wanted = $svc->pmtWantedBids('ebay2', ['1001', '1002']);

        $this->assertSame('Speaker Mounts & Stands', $inputs['1002']['category'] ?? null);
        $this->assertSame($inputs['1001']['inv'], $inputs['1002']['inv']);
        $this->assertSame($inputs['1001']['sold'], $inputs['1002']['sold']);
        $this->assertSame('8.0', $wanted['1001']['bid'] ?? null);
        $this->assertSame('8.0', $wanted['1002']['bid'] ?? null);
        $this->assertSame('PMT rule 3: category Highest', $wanted['1002']['reason'] ?? null);
    }
}
