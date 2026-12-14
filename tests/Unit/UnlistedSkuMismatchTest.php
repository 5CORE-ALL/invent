<?php

namespace Tests\Unit;

use App\Services\MarketplaceManager\MarketplacePortalStatusTabs;
use PHPUnit\Framework\TestCase;

class UnlistedSkuMismatchTest extends TestCase
{
    private function liveRows(int $n): array
    {
        $rows = [];
        for ($i = 1; $i <= $n; $i++) {
            $rows[] = ['sku' => 'LIVE-'.$i, 'state' => 'active'];
        }

        return $rows;
    }

    public function test_sku_with_no_live_row_is_dropped(): void
    {
        $out = MarketplacePortalStatusTabs::withoutUnlistedSkus(['LIVE-3', 'GONE-1'], $this->liveRows(30));

        $this->assertSame(['LIVE-3'], $out);
    }

    public function test_match_ignores_case(): void
    {
        $out = MarketplacePortalStatusTabs::withoutUnlistedSkus(['live-5'], $this->liveRows(30));

        $this->assertSame(['live-5'], $out);
    }

    public function test_tiny_or_missing_live_list_changes_nothing(): void
    {
        $this->assertSame(['A', 'B'], MarketplacePortalStatusTabs::withoutUnlistedSkus(['A', 'B'], null));
        $this->assertSame(['A', 'B'], MarketplacePortalStatusTabs::withoutUnlistedSkus(['A', 'B'], []));
        $this->assertSame(['A', 'B'], MarketplacePortalStatusTabs::withoutUnlistedSkus(['A', 'B'], $this->liveRows(5)));
    }
}
