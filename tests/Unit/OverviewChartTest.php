<?php

namespace Tests\Unit;

use App\Support\OverviewChart;
use PHPUnit\Framework\TestCase;

/**
 * Geometry for the overview page's server-rendered SVG charts (the page loads no chart library).
 * Pure functions — no framework, no database.
 */
class OverviewChartTest extends TestCase
{
    // ---- gap to target ----

    public function test_gap_is_positive_when_a_lower_is_better_kpi_is_above_its_target(): void
    {
        $this->assertEqualsWithDelta(6.8, OverviewChart::gap(46.8, 40, 'lower'), 0.001);
        $this->assertEqualsWithDelta(-0.6, OverviewChart::gap(39.4, 40, 'lower'), 0.001);
    }

    public function test_gap_is_positive_when_a_higher_is_better_kpi_is_below_its_target(): void
    {
        $this->assertEqualsWithDelta(18.1, OverviewChart::gap(61.9, 80, 'higher'), 0.001);
        $this->assertEqualsWithDelta(-12.8, OverviewChart::gap(92.8, 80, 'higher'), 0.001);
    }

    public function test_gap_text_names_the_side_of_the_target(): void
    {
        $this->assertSame('เกินเป้า 6.8 จุด', OverviewChart::gapText(46.8, 40, 'lower'));
        $this->assertSame('ดีกว่าเป้า 0.6 จุด', OverviewChart::gapText(39.4, 40, 'lower'));
        $this->assertSame('ต่ำกว่าเป้า 18.1 จุด', OverviewChart::gapText(61.9, 80, 'higher'));
        $this->assertSame('ดีกว่าเป้า 12.8 จุด', OverviewChart::gapText(92.8, 80, 'higher'));
        $this->assertSame('พอดีเป้า', OverviewChart::gapText(40.0, 40, 'lower'));
        $this->assertSame('ยังไม่มีข้อมูลในช่วงนี้', OverviewChart::gapText(null, 40, 'lower'));
    }

    // ---- change from the month before ----

    private function point(?float $pct, string $label = 'x'): array
    {
        return ['label' => $label, 'pct' => $pct, 'num' => 1, 'den' => 2, 'started' => true, 'status' => 'pass'];
    }

    public function test_month_change_compares_the_last_two_months_that_have_a_result(): void
    {
        $series = [$this->point(50.0, 'ต.ค.'), $this->point(46.1, 'พ.ย.'), $this->point(44.8, 'ธ.ค.'), $this->point(null, 'ม.ค.')];

        $change = OverviewChart::monthChange($series, 'lower');

        $this->assertEqualsWithDelta(1.3, $change['points'], 0.001);
        $this->assertTrue($change['good'], 'a lower-is-better KPI went down');
        $this->assertSame('ธ.ค.', $change['label']);
    }

    public function test_month_change_is_good_when_a_higher_is_better_kpi_goes_up_and_bad_when_it_goes_down(): void
    {
        $this->assertTrue(OverviewChart::monthChange([$this->point(60.0), $this->point(71.4)], 'higher')['good']);
        $this->assertFalse(OverviewChart::monthChange([$this->point(71.4), $this->point(60.0)], 'higher')['good']);
        $this->assertFalse(OverviewChart::monthChange([$this->point(18.9), $this->point(25.5)], 'lower')['good']);
    }

    public function test_month_change_needs_two_months_with_a_result(): void
    {
        $this->assertNull(OverviewChart::monthChange([$this->point(50.0), $this->point(null)], 'lower'));
        $this->assertNull(OverviewChart::monthChange([], 'lower'));
        $this->assertNull(OverviewChart::monthChange(null, 'lower'));
    }

    public function test_month_change_of_zero_is_no_change(): void
    {
        $this->assertSame(0.0, OverviewChart::monthChange([$this->point(20.0), $this->point(20.0)], 'lower')['points']);
    }

    // ---- donut ----

    public function test_donut_segments_share_the_circumference_in_proportion(): void
    {
        $segments = OverviewChart::donut(['pass' => 6, 'warning' => 1, 'fail' => 4, 'na' => 1], 60.0);

        $this->assertSame(['pass', 'warning', 'fail', 'na'], array_column($segments, 'key'));
        $circumference = 2 * M_PI * 60.0;
        $this->assertEqualsWithDelta($circumference, $segments[0]['circumference'], 0.001);
        $this->assertEqualsWithDelta(0.5, $segments[0]['share'], 0.0001);                 // 6 of 12
        $this->assertEqualsWithDelta($circumference * 0.5, $segments[0]['length'], 0.001);
        $this->assertEqualsWithDelta(0.0, $segments[0]['offset'], 0.001);
        $this->assertEqualsWithDelta($circumference * 0.5, $segments[1]['offset'], 0.001); // starts where pass ends
    }

    public function test_donut_skips_empty_statuses_and_survives_a_total_of_zero(): void
    {
        $segments = OverviewChart::donut(['pass' => 0, 'warning' => 0, 'fail' => 3, 'na' => 0], 60.0);
        $this->assertSame(['fail'], array_column($segments, 'key'));

        $this->assertSame([], OverviewChart::donut(['pass' => 0, 'warning' => 0, 'fail' => 0, 'na' => 0], 60.0));
    }

    // ---- sparkline ----

    public function test_sparkline_plots_only_months_with_a_result(): void
    {
        $series = [
            ['label' => 'ต.ค.', 'pct' => 40.0, 'den' => 10],
            ['label' => 'พ.ย.', 'pct' => null, 'den' => 0],
            ['label' => 'ธ.ค.', 'pct' => 20.0, 'den' => 10],
        ];

        $spark = OverviewChart::sparkline($series, 30.0, 100, 30);

        $this->assertNotNull($spark);
        $this->assertCount(2, $spark['points']);
        $this->assertEqualsWithDelta(3.0, $spark['points'][0]['x'], 0.001);   // first month at the left edge (3px pad)
        $this->assertEqualsWithDelta(97.0, $spark['points'][1]['x'], 0.001);  // third month at the right edge
        $this->assertLessThan($spark['points'][1]['y'], $spark['points'][0]['y'], 'a higher % sits higher on the chart');
        $this->assertSame($spark['points'][1], $spark['last']);
    }

    public function test_sparkline_is_null_without_any_result(): void
    {
        $this->assertNull(OverviewChart::sparkline([['label' => 'ต.ค.', 'pct' => null, 'den' => 0]], 30.0));
        $this->assertNull(OverviewChart::sparkline([], 30.0));
    }

    // ---- monthly trend chart ----

    private function series(): array
    {
        return [
            ['label' => 'ต.ค.', 'pct' => 49.7, 'num' => 81, 'den' => 163, 'cum_pct' => 49.7],
            ['label' => 'พ.ย.', 'pct' => 43.6, 'num' => 71, 'den' => 163, 'cum_pct' => 46.6],
            ['label' => 'ธ.ค.', 'pct' => null, 'num' => 0, 'den' => 0, 'cum_pct' => null],
        ];
    }

    public function test_trend_chart_draws_a_bar_per_month_with_a_result_and_a_label_per_month(): void
    {
        $chart = OverviewChart::trend($this->series(), 40.0);

        $this->assertCount(2, $chart['bars']);
        $this->assertSame(['ต.ค.', 'พ.ย.', 'ธ.ค.'], array_column($chart['months'], 'label'));
        $this->assertSame([true, true, false], array_column($chart['months'], 'hasData'));
        $this->assertGreaterThan($chart['bars'][1]['height'], $chart['bars'][0]['height'], '49.7% is taller than 43.6%');
        $this->assertCount(2, $chart['line']);
    }

    public function test_trend_chart_scales_so_the_target_line_and_every_bar_fit(): void
    {
        $chart = OverviewChart::trend($this->series(), 80.0, 640, 270);

        $this->assertGreaterThanOrEqual(80.0, $chart['max']);
        $this->assertGreaterThan(0.0, $chart['targetY']);
        $this->assertLessThan(270.0, $chart['targetY']);
        foreach ($chart['bars'] as $bar) {
            $this->assertGreaterThanOrEqual(0.0, $bar['y']);
            $this->assertLessThanOrEqual(270.0, $bar['y'] + $bar['height']);
        }
    }

    public function test_trend_chart_has_no_cumulative_line_when_the_kpi_has_none(): void
    {
        $series = array_map(fn ($p) => ['cum_pct' => null] + $p, $this->series());

        $this->assertNull(OverviewChart::trend($series, 40.0)['line']);
    }

    public function test_trend_chart_of_a_kpi_without_any_result_has_no_bars(): void
    {
        $series = array_map(fn ($p) => ['pct' => null, 'num' => 0, 'den' => 0, 'cum_pct' => null] + $p, $this->series());
        $chart  = OverviewChart::trend($series, 40.0);

        $this->assertSame([], $chart['bars']);
        $this->assertGreaterThanOrEqual(40.0, $chart['max']);
    }
}
