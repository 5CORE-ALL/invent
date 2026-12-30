<?php

namespace Tests\Unit;

use App\Models\DobaMetric;
use PHPUnit\Framework\TestCase;

class DobaMetricListedTest extends TestCase
{
    private function metric(string $sku, ?string $itemId): DobaMetric
    {
        return (new DobaMetric)->setRawAttributes(['sku' => $sku, 'item_id' => $itemId]);
    }

    public function test_only_rows_with_an_item_id_are_listed(): void
    {
        $this->assertTrue($this->metric('A', 'D01027EQDPP')->isListed());
        $this->assertFalse($this->metric('A', null)->isListed());
        $this->assertFalse($this->metric('A', ' ')->isListed());
    }

    public function test_listed_row_wins_over_unlisted_duplicate(): void
    {
        $listed = $this->metric('ss tri base', 'D1');
        $stale = $this->metric('SS TRI BASE ', null);

        $this->assertSame($listed, DobaMetric::mapBySku([$listed, $stale])['SS TRI BASE']);
        $this->assertSame($listed, DobaMetric::mapBySku([$stale, $listed])['SS TRI BASE']);
        $this->assertSame($stale, DobaMetric::mapBySku([$stale])['SS TRI BASE']);
    }
}
