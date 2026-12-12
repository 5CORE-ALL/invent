<?php

namespace Tests\Unit;

use App\Support\AteTaskLinks;
use PHPUnit\Framework\TestCase;

class AteTaskLinksTest extends TestCase
{
    public function test_same_burst_matches_another_executive_copy(): void
    {
        $seed = [
            'created_at' => '2026-12-13 10:00:00',
            'group' => 'Ops',
            'description' => 'Check the listing',
            'title' => 'Review listing',
            'assignor' => 'Lead@example.com',
        ];
        $copy = $seed;
        $copy['created_at'] = '2026-12-13 10:00:04';
        $copy['assignor'] = 'lead@example.com';

        $this->assertTrue(AteTaskLinks::sameBurst($copy, $seed));
    }

    public function test_same_burst_matches_another_title_when_description_is_empty(): void
    {
        $seed = [
            'created_at' => '2026-12-13 10:00:00',
            'group' => 'Ops',
            'description' => '',
            'title' => 'First title',
            'assignor' => 'lead@example.com',
        ];
        $otherTitle = $seed;
        $otherTitle['title'] = 'Second title';
        $otherTitle['created_at'] = '2026-12-13 10:00:01';

        $this->assertTrue(AteTaskLinks::sameBurst($otherTitle, $seed));
    }

    public function test_same_burst_rejects_a_later_split_and_a_different_group(): void
    {
        $seed = [
            'created_at' => '2026-12-13 10:00:00',
            'group' => 'Ops',
            'description' => 'Check the listing',
            'title' => 'Review listing',
            'assignor' => 'lead@example.com',
        ];
        $late = $seed;
        $late['created_at'] = '2026-12-13 10:00:12';
        $this->assertFalse(AteTaskLinks::sameBurst($late, $seed));

        $otherGroup = $seed;
        $otherGroup['group'] = 'Finance';
        $this->assertFalse(AteTaskLinks::sameBurst($otherGroup, $seed));
    }

    public function test_auto_title_marker(): void
    {
        $this->assertTrue(AteTaskLinks::titleLooksAutomated('Do thing [Auto: 13-Dec-26]'));
        $this->assertTrue(AteTaskLinks::titleLooksAutomated('Do thing [Auto: 3-Jan-26] extra'));
        $this->assertFalse(AteTaskLinks::titleLooksAutomated('Manual task'));
        $this->assertFalse(AteTaskLinks::titleLooksAutomated('[Auto: 13-December-26]'));
    }
}
