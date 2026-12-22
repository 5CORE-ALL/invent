<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Smoke tests for Ready to Ship table and Forecast Analysis search UI.
 *
 * Run: php artisan test tests/Feature/ReadyToShipAndForecastSearchPagesTest.php
 */
class ReadyToShipAndForecastSearchPagesTest extends TestCase
{
    use DatabaseTransactions;

    private function actingUser(): User
    {
        $user = User::query()->first();
        if ($user) {
            return $user;
        }

        return User::factory()->create();
    }

    public function test_guest_is_redirected_from_ready_to_ship(): void
    {
        $response = $this->get('/ready-to-ship');

        $response->assertRedirect();
    }

    public function test_ready_to_ship_page_includes_table_and_row_filter(): void
    {
        $this->actingAs($this->actingUser());

        $response = $this->get('/ready-to-ship');

        $response->assertOk();
        $response->assertSee('id="readyToShipTable"', false);
        $response->assertSee('function filterByR2SStage()', false);
        $response->assertSee('window.filterByR2SStage', false);
        $response->assertSee('r2s-row-checkbox', false);
    }

    public function test_guest_is_redirected_from_forecast_analysis(): void
    {
        $response = $this->get('/forecast.analysis');

        $response->assertRedirect();
    }

    public function test_forecast_analysis_page_includes_tabulator_sku_header_filter(): void
    {
        $this->actingAs($this->actingUser());

        $response = $this->get('/forecast.analysis');

        $response->assertOk();
        $response->assertSee('field: "SKU"', false);
        $response->assertSee('field: "Parent"', false);
        $response->assertSee('title: "Rank"', false);
        $response->assertSee('field: "rank"', false);
        $response->assertSee('headerFilterPlaceholder: "Rank"', false);
    }

    public function test_forecast_ate_columns_include_rank(): void
    {
        $this->actingAs($this->actingUser());

        $page = \App\Support\Ace\AcePages::pageKey('forecast.analysis');
        $response = $this->get('/ace/meta?page='.urlencode($page).'&source='.urlencode('/forecast-analysis-data-view'));

        $response->assertOk();
        $keys = collect($response->json('columns'))->pluck('key');
        $this->assertTrue($keys->contains('rank'), 'ATE columns should include Rank.');

        $rows = \App\Support\Ace\AcePages::rows($page, '/forecast-analysis-data-view', $this->actingUser()->id);
        $this->assertNotEmpty($rows);
        $this->assertArrayHasKey('rank', $rows[0]);

        $rankingPage = \App\Support\Ace\AcePages::pageKey('product.ranking');
        $rankingMeta = $this->get('/ace/meta?page='.urlencode($rankingPage).'&source='.urlencode('/forecast-analysis-data-view'));
        $rankingMeta->assertOk();
        $this->assertTrue(collect($rankingMeta->json('columns'))->pluck('key')->contains('rank'));
    }

    public function test_guest_is_redirected_from_product_ranking(): void
    {
        $response = $this->get('/product.ranking');

        $response->assertRedirect();
    }

    public function test_product_ranking_page_includes_forecast_columns(): void
    {
        $this->actingAs($this->actingUser());

        $response = $this->get('/product.ranking');

        $response->assertOk();
        $response->assertSee('Product Ranking', false);
        $response->assertSee('id="product-ranking-table"', false);
        $response->assertSee("title: '#'", false);
        $response->assertSee("title: 'Parent'", false);
        $response->assertSee("title: 'SKU'", false);
        $response->assertSee("title: 'Rank'", false);
        $response->assertSee("title: 'Points'", false);
        $response->assertSee('Rank Rules', false);
        $response->assertSee('id="prRankRulesModal"', false);
        $response->assertSee('pr-rule-add', false);
        $response->assertSee('pr-rule-edit', false);
        $response->assertSee('pr-rule-delete', false);
        $response->assertSee('pr-rule-column-delete', false);
        $response->assertSee('pr-rule-column-restore', false);
        $response->assertSee('pr-rule-table', false);
        $response->assertSee('fas fa-plus', false);
        $response->assertSee('fas fa-trash', false);
        $response->assertSee('Rank 1 is the SKU with the highest points.', false);
        $response->assertSee('id="pr-edit-nrp"', false);
        $response->assertSee('id="pr-row-filter"', false);
        $response->assertSee('id="pr-nrp-filter-btn"', false);
        $response->assertSee('id="pr-column-visibility"', false);
        $response->assertSee('id="pr-column-dropdown-menu"', false);
        $response->assertSee('product_ranking', false);
        $response->assertSee('class="form-check-input pr-nrp-ms" value="REQ"', false);
        $response->assertSee('class="form-check-input pr-nrp-ms" value="NR"', false);
        $response->assertSee('class="form-check-input pr-nrp-ms" value="LATER"', false);
        $response->assertSee('<option value="parent">Parent</option>', false);
        $response->assertSee('<option value="sku" selected>SKU</option>', false);
        $response->assertSee('<option value="both">Both</option>', false);
        $response->assertSee('id="prNrpEditModal"', false);
        $response->assertSee("title: 'Multi'", false);
        $response->assertSee('name="pr-multi-value"', false);
        $response->assertSee('MULTI_SAVE_URL', false);
        $response->assertSee('/update-forecast-data', false);
        $response->assertSee("title: 'Alert'", false);
        $response->assertSee("title: 'INV'", false);
        $response->assertSee("title: 'l30'", false);
        $response->assertSee("title: 'DIL'", false);
        $response->assertSee("title: 'Return Rate'", false);
        $response->assertSee("title: 'Days'", false);
        $response->assertSee("title: 'Monthly Sale'", false);
        $response->assertSee("title: 'MSL'", false);
        $response->assertSee("title: 'MOQ'", false);
        $response->assertSee("title: 'NRP'", false);
        $response->assertSee("title: 'Rat'", false);
        $response->assertSee("title: 'TAT'", false);
        $response->assertSee("title: 'Avg NROI'", false);
        $response->assertSee("title: 'Avg NPFT'", false);
        $response->assertSee("title: 'PKG/QC'", false);
        $response->assertSee("title: 'Edit'", false);
        $response->assertSee("field: 'row_edit'", false);
        $response->assertSee('/forecast-analysis-data-view', false);
    }
}
