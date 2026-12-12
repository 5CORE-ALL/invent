<?php

namespace Tests\Feature;

use App\Http\Controllers\Campaigns\EbayKwPromotedController;
use App\Support\AmazonAdsSbidRule;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EbayKwPromotedRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $this->withoutMiddleware();
        DB::statement('CREATE TABLE amazon_ads_sbid_rule_settings (id INTEGER PRIMARY KEY, rule TEXT)');
        DB::statement('CREATE TABLE amazon_ads_rules ("key" TEXT PRIMARY KEY, rule TEXT)');
        DB::statement('CREATE TABLE channel_tabulator_column_settings (channel_name TEXT, visibility TEXT)');
        DB::table('amazon_ads_sbid_rule_settings')->insert(['rule' => json_encode(['vlow_mult_l1' => 1.5])]);
        DB::table('amazon_ads_rules')->insert([
            'key' => 'acos',
            'rule' => json_encode(['bands' => [['acos_from' => 0, 'acos_to' => 100, 'sbgt' => 4]]]),
        ]);
        (require database_path('migrations/2026_12_12_063000_create_ebay_kw_promoted_rules_table.php'))->up();
    }

    public function test_accounts_start_with_a_snapshot_and_edits_are_independent(): void
    {
        $this->getJson('/ebay2/kw-promoted/sbid-rule')->assertOk()->assertJsonPath('rule.vlow_mult_l1', 1.5);
        $rule = ['vlow_mult_l1' => 2.5] + AmazonAdsSbidRule::defaults();
        $this->postJson('/ebay2/kw-promoted/sbid-rule', $rule)->assertOk();
        $this->getJson('/ebay/kw-promoted/sbid-rule')->assertOk()->assertJsonPath('rule.vlow_mult_l1', 1.5);
        $this->assertSame(1.5, AmazonAdsSbidRule::resolvedRule()['vlow_mult_l1']);

        $budget = [
            'acos' => ['bands' => [['acos_from' => 0, 'acos_to' => 100, 'sbgt' => 6]]],
            'cvr' => ['bands' => [['cvr_from' => 0, 'cvr_to' => 100, 'bgt' => 3]]],
            'dil' => ['bands' => [['dil_from' => 0, 'dil_to' => 100, 'bgt' => 2]]],
        ];
        $this->postJson('/ebay2/kw-promoted/bgt-rules', $budget)->assertOk();
        $this->getJson('/ebay/kw-promoted/bgt-rules')->assertOk()->assertJsonPath('rules.acos.bands.0.sbgt', 4);
        $this->assertSame(4, json_decode(DB::table('amazon_ads_rules')->value('rule'), true)['bands'][0]['sbgt']);

        // Neither the editors nor the grid should need Amazon's tables after migration.
        DB::statement('DROP TABLE amazon_ads_sbid_rule_settings');
        DB::statement('DROP TABLE amazon_ads_rules');
        $this->getJson('/ebay2/kw-promoted/sbid-rule')->assertOk()->assertJsonPath('rule.vlow_mult_l1', 2.5);
        $this->getJson('/ebay2/kw-promoted/bgt-rules')->assertOk()->assertJsonPath('rules.acos.bands.0.sbgt', 6);
        $controller = app(EbayKwPromotedController::class);
        $rows = (new \ReflectionMethod($controller, 'attachSuggested'))->invoke($controller, [[
            'daily_budget' => 20, 'inv' => 100, 'dil' => 20,
            'l1' => ['spend' => 0.50, 'cpc' => 0.50],
            'l7' => ['spend' => 0.50],
            'l30' => ['present' => true, 'acos' => 12, 'cvr' => 5],
        ]]);
        $this->assertSame(1.25, $rows[0]['sbid']);
        $this->assertSame(11, $rows[0]['sbgt']);
    }

    public function test_invalid_edits_cannot_reset_saved_settings(): void
    {
        $this->postJson('/ebay2/kw-promoted/sbid-rule', ['util_low' => 10] + AmazonAdsSbidRule::defaults())
            ->assertUnprocessable();
        $this->postJson('/ebay2/kw-promoted/sbid-rule', [])->assertUnprocessable();
        $budget = $this->getJson('/ebay2/kw-promoted/bgt-rules')->assertOk()->json('rules');
        $budget['acos']['bands'][0]['sbgt'] = 50;
        $budget['dil']['bands'][0]['dil_to'] = -1;
        $this->postJson('/ebay2/kw-promoted/bgt-rules', $budget)->assertUnprocessable();
        $this->getJson('/ebay2/kw-promoted/bgt-rules')->assertJsonPath('rules.acos.bands.0.sbgt', 4);
        $this->getJson('/ebay2/kw-promoted/sbid-rule')->assertJsonPath('rule.vlow_mult_l1', 1.5);
    }
}
