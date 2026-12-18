<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * /new-temuone Sugg Rec B Prc: copy Rec Recom (Recom B Prc on the Price scale) into S PRC
 * for the ticked SKUs, same idea as Sugg Amz Prc on Macy's / Best Buy.
 *
 * The live page loads Temu ads / shipping slabs and can exceed PHPUnit's default memory,
 * so this checks the blade that /new-temuone renders.
 *
 * Run: php artisan test tests/Feature/NewTemuoneSuggestRecBprcTest.php
 */
class NewTemuoneSuggestRecBprcTest extends TestCase
{
    public function test_guest_is_redirected(): void
    {
        $this->get('/new-temuone')->assertRedirect();
    }

    public function test_blade_includes_sugg_rec_bprc_button_and_apply_script(): void
    {
        $html = file_get_contents(resource_path('views/market-places/new_temuone_tabulator_view.blade.php'));

        $this->assertNotFalse($html);
        $this->assertStringContainsString('id="nto-sugg-rec-bprc-btn"', $html);
        $this->assertStringContainsString('Sugg Rec B Prc', $html);
        $this->assertStringContainsString('function ntoSuggRecBprcApply()', $html);
        $this->assertStringContainsString('function ntoSuggRecRecomPrice(', $html);
        $this->assertStringContainsString('ntoSaveSpriceChunks(items.map(function(it)', $html);
        $this->assertStringContainsString('manual: true', $html);
        $this->assertStringContainsString("\$(document).on('click', '#nto-sugg-rec-bprc-btn'", $html);
    }
}
