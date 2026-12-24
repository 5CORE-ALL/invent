<?php

namespace Tests\Unit;

use App\Support\DarL30Metrics;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class DarL30MetricsTest extends TestCase
{
    public function test_percent_is_submitted_days_over_target_of_25(): void
    {
        $this->assertSame(0, DarL30Metrics::percent(0));
        $this->assertSame(80, DarL30Metrics::percent(20));
        $this->assertSame(92, DarL30Metrics::percent(23));
        $this->assertSame(100, DarL30Metrics::percent(25));
        $this->assertSame(120, DarL30Metrics::percent(30));
    }

    public function test_band_matches_requested_thresholds(): void
    {
        $this->assertSame('low', DarL30Metrics::band(0));
        $this->assertSame('low', DarL30Metrics::band(79));
        $this->assertSame('mid', DarL30Metrics::band(80));
        $this->assertSame('mid', DarL30Metrics::band(90));
        $this->assertSame('high', DarL30Metrics::band(91));
        $this->assertSame('high', DarL30Metrics::band(120));
    }

    public function test_score_covers_current_month_and_counts_unique_dates(): void
    {
        $end = Carbon::parse('2026-09-06'); // Sunday; September started on Tuesday
        $metrics = DarL30Metrics::forUser([
            '2026-09-06',
            '2026-09-06',
            '2026-09-05',
            '2026-08-07',
            '2026-08-06',
        ], $end);

        $this->assertCount(6, $metrics['dar_l30_series']);
        $this->assertSame('2026-09-01', $metrics['dar_l30_series'][0]['date']);
        $this->assertSame('2026-09-06', $metrics['dar_l30_series'][5]['date']);
        $this->assertSame(2, $metrics['dar_l30_count']);
        $this->assertSame(25, $metrics['dar_l30_target']);
        $this->assertSame(8, $metrics['dar_l30_pct']);
        $this->assertSame('low', $metrics['dar_l30_band']);
        $this->assertSame(1, $metrics['dar_l30_series'][4]['submitted']);
        $this->assertSame(1, $metrics['dar_l30_series'][5]['submitted']);
        $this->assertTrue($metrics['dar_l30_series'][5]['sunday']);
    }

    public function test_sunday_counts_when_logged_in_and_worked(): void
    {
        $end = Carbon::parse('2026-09-08'); // Tuesday
        $metrics = DarL30Metrics::forUser([
            '2026-09-08',
            '2026-09-07',
            '2026-09-06', // Sunday
            '2026-09-04',
        ], $end, [
            '2026-09-08',
            '2026-09-07',
            '2026-09-06',
            '2026-09-04',
        ]);

        $byDate = [];
        foreach ($metrics['dar_l30_series'] as $pt) {
            $byDate[$pt['date']] = $pt;
        }

        $this->assertSame(1, $byDate['2026-09-08']['submitted']);
        $this->assertSame(1, $byDate['2026-09-07']['submitted']);
        $this->assertSame(1, $byDate['2026-09-06']['submitted']);
        $this->assertSame(1, $byDate['2026-09-04']['submitted']);
        $this->assertFalse($byDate['2026-09-05']['logged_in']);
        $this->assertSame(4, $metrics['dar_l30_count']);
        $this->assertSame(25, $metrics['dar_l30_target']);
        $this->assertSame(16, $metrics['dar_l30_pct']);
    }

    public function test_filing_without_work_does_not_count_even_on_a_weekday(): void
    {
        $end = Carbon::parse('2026-09-08');
        $metrics = DarL30Metrics::forUser([
            '2026-09-08',
            '2026-09-07',
            '2026-09-05', // Saturday filing, no work
        ], $end, [
            '2026-09-08',
        ]);

        $byDate = [];
        foreach ($metrics['dar_l30_series'] as $pt) {
            $byDate[$pt['date']] = $pt;
        }

        $this->assertSame(1, $byDate['2026-09-08']['submitted']);
        $this->assertSame(0, $byDate['2026-09-07']['submitted']);
        $this->assertSame(0, $byDate['2026-09-05']['submitted']);
        $this->assertFalse($byDate['2026-09-07']['logged_in']);
        $this->assertSame(1, $metrics['dar_l30_count']);
    }

    public function test_saturday_counts_when_the_user_worked(): void
    {
        $end = Carbon::parse('2026-09-08');
        $metrics = DarL30Metrics::forUser([
            '2026-09-05',
        ], $end, [
            '2026-09-05',
        ]);

        $this->assertSame(1, $metrics['dar_l30_count']);
        $this->assertSame(4, $metrics['dar_l30_pct']);
    }

    public function test_sunday_filing_without_login_and_work_does_not_count(): void
    {
        $end = Carbon::parse('2026-09-08');
        $metrics = DarL30Metrics::forUser([
            '2026-09-08',
            '2026-09-06', // Sunday filing, no login or work
        ], $end, [
            '2026-09-08',
        ]);

        $byDate = [];
        foreach ($metrics['dar_l30_series'] as $pt) {
            $byDate[$pt['date']] = $pt;
        }

        $this->assertSame(0, $byDate['2026-09-06']['submitted']);
        $this->assertFalse($byDate['2026-09-06']['logged_in']);
        $this->assertSame(1, $metrics['dar_l30_count']);
        $this->assertSame(4, $metrics['dar_l30_pct']);
    }

    public function test_current_month_ignores_previous_month_and_uses_expected_days(): void
    {
        $end = Carbon::parse('2026-12-24'); // Thursday; December started on a Tuesday
        $metrics = DarL30Metrics::forUserMonth([
            '2026-11-30',
            '2026-12-01',
            '2026-12-20', // Sunday
            '2026-12-24',
        ], $end);

        // November does not count. A Sunday filing counts when the day is treated as worked.
        $this->assertSame(3, $metrics['dar_count']);
        $this->assertSame(25, $metrics['dar_target']);
        $this->assertSame(12, $metrics['dar_pct']);
        $this->assertSame('low', $metrics['dar_band']);
    }

    public function test_current_month_target_stays_25(): void
    {
        $end = Carbon::parse('2026-12-03'); // Thursday
        $metrics = DarL30Metrics::forUserMonth([
            '2026-12-01',
            '2026-12-03',
        ], $end, [
            '2026-12-01',
            '2026-12-03',
        ]);

        // A missed day does not shrink the 25-day target.
        $this->assertSame(2, $metrics['dar_count']);
        $this->assertSame(25, $metrics['dar_target']);
        $this->assertSame(8, $metrics['dar_pct']);
        $this->assertSame('low', $metrics['dar_band']);
    }

    public function test_sparkline_renders_one_bar_per_day(): void
    {
        $series = DarL30Metrics::series(['2026-09-06'], Carbon::parse('2026-09-06'));
        $svg = DarL30Metrics::sparklineSvg($series);

        $this->assertStringContainsString('<svg', $svg);
        $this->assertSame(30, substr_count($svg, '<rect'));
    }
}
