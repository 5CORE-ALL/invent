<?php

namespace Tests\Unit;

use App\Support\Marketplace\AmmColumnHistory;
use App\Support\Marketplace\InvBandMargins;
use PHPUnit\Framework\TestCase;

class InvBandMarginsTest extends TestCase
{
    public function test_margins_are_weighted_by_each_periods_sales(): void
    {
        $m = new InvBandMargins;
        $m->add(['today' => 100, 'yesterday' => 0, 'l7' => 700], ['gpft' => 40.0, 'nroi' => -10.0]);
        $m->add(['today' => 300, 'yesterday' => 50, 'l7' => 700], ['gpft' => 20.0]);

        $out = $m->result();

        $this->assertSame(['pct' => 25.0, 'sales' => 400.0], $out['tgpft']);
        $this->assertSame(['pct' => -10.0, 'sales' => 100.0], $out['tnroi']);
        $this->assertSame(['pct' => 20.0, 'sales' => 50.0], $out['ygpft']);
        $this->assertSame(['pct' => 30.0, 'sales' => 6000.0], $out['pgpft']);
        $this->assertArrayNotHasKey('ynroi', $out);
    }

    public function test_empty_snapshot_pairs_are_unknown(): void
    {
        $rates = InvBandMargins::ratesFromSnapshot((object) ['avg_gpft' => '12.5', 'avg_pft' => '0.00', 'avg_roi' => '0.00', 'avg_nroi' => null]);

        $this->assertSame(['gpft' => 12.5, 'npft' => 0.0], $rates);
    }

    public function test_every_margin_key_has_history(): void
    {
        foreach (InvBandMargins::keys() as $k) {
            $this->assertTrue(AmmColumnHistory::isField('inv_'.$k.'_red1'));
        }
        $this->assertFalse(AmmColumnHistory::isField('inv_tgpft_other'));
    }
}
