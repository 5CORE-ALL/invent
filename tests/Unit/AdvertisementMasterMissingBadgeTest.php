<?php

namespace Tests\Unit;

use App\Http\Controllers\AdvertisementMaster\AdvertisementMasterController;
use ReflectionMethod;
use Tests\TestCase;

class AdvertisementMasterMissingBadgeTest extends TestCase
{
    public function test_missing_badge_canonical_covers_required_leaf_channels(): void
    {
        $this->assertSame('amazonhl', $this->canonical('Amazon · HL'));
        $this->assertSame('amazonhl', $this->canonical('amazonhl'));
        $this->assertSame('tiktok2', $this->canonical('TikTok 2'));
        $this->assertSame('tiktok2', $this->canonical('default-type:tiktok2'));
        $this->assertSame('walmart', $this->canonical('walmart'));
        $this->assertSame('wayfair', $this->canonical('default-type:wayfair'));
        $this->assertSame('wayfair', $this->canonical('Wayfair'));
        $this->assertNull($this->canonical('Wayfair Total'));
    }

    private function canonical(string $channel): ?string
    {
        $controller = new AdvertisementMasterController;
        $ref = new ReflectionMethod($controller, 'missingBadgeCanonical');
        $ref->setAccessible(true);

        return $ref->invoke($controller, $channel);
    }
}
