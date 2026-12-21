<?php

namespace Tests\Feature;

use App\DataSources\MockRduDataSource;
use App\DataSources\RduDataSourceInterface;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RduIndicatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The overview's table, monthly heatmap and trend chart. The summary counts, the "ต้องดูก่อน" list and the KPI rows'
 * hooks are covered by DashboardOverviewTest; this is what the executive layout adds on top.
 */
class DashboardOverviewLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RduIndicatorSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(): User
    {
        return User::create(['name' => 'Staff', 'username' => 'staff', 'email' => 'staff@rdu.local', 'password' => bcrypt('x')]);
    }

    private function overview(array $query = []): string
    {
        return $this->actingAs($this->user())->get(route('dashboard', $query + ['year' => 2569]))->assertOk()->getContent();
    }

    /** @param array<string, array{0: int, 1: int}> $counts */
    private function withCounts(array $counts): void
    {
        $this->app->instance(RduDataSourceInterface::class, new class($counts) extends MockRduDataSource {
            public function __construct(private array $counts) {}
            public function getNumerator(string $kpiCode, int $year, int $month): int { return $this->counts[$kpiCode][0] ?? parent::getNumerator($kpiCode, $year, $month); }
            public function getDenominator(string $kpiCode, int $year, int $month): int { return $this->counts[$kpiCode][1] ?? parent::getDenominator($kpiCode, $year, $month); }
        });
    }

    public function test_one_table_has_a_row_per_kpi_with_the_twelve_months_in_the_row(): void
    {
        $html = $this->overview();

        $this->assertSame(12, preg_match_all('/<a [^>]*class="ov-row"/', $html));
        $this->assertSame(12 * 12, preg_match_all('/<span class="ov-mc (pass|warning|fail|na|not_configured|future)"/', $html), 'twelve month cells per KPI');
        $this->assertStringNotContainsString('สถานะรายเดือนของทุกตัวชี้วัด', $html, 'no separate heatmap');
        $this->assertStringNotContainsString('class="ov-hm', $html);
    }

    public function test_a_month_cell_shows_the_months_result_coloured_by_its_status(): void
    {
        $this->withCounts(['KPI01' => [575, 1000]]);   // 57.5% against a ≤ 40% target

        $html = $this->overview();

        $this->assertMatchesRegularExpression('~<span class="ov-mc fail" title="KPI01 · ต\.ค\.: 57\.5% \(575/1,000 visit\) — ไม่ผ่านเกณฑ์">57\.5</span>~u', $html);
    }

    public function test_months_that_are_still_ahead_are_empty_cells(): void
    {
        Carbon::setTestNow('2026-12-15 10:00:00');   // fiscal year 2570 has run Oct–Dec only

        $html = $this->overview(['year' => 2570]);

        $this->assertSame(12 * 9, preg_match_all('/<span class="ov-mc future"/', $html), 'Jan–Sep of every KPI');
        $this->assertSame(12 * 3, preg_match_all('/<span class="ov-mc (pass|warning|fail|na)"/', $html), 'Oct–Dec of every KPI');
    }

    public function test_the_months_cover_the_whole_fiscal_year_whatever_month_is_chosen(): void
    {
        $this->assertSame(12 * 12, preg_match_all('/<span class="ov-mc [a-z_]+"/', $this->overview(['month' => 3])));
    }

    public function test_the_four_status_counts_are_buttons_that_filter_the_table(): void
    {
        $html = $this->overview();

        foreach (['fail', 'warning', 'pass', 'na'] as $status) {
            $this->assertMatchesRegularExpression('~<button type="button" class="ov-count"[^>]*data-ov-status="'.$status.'"[^>]*aria-pressed="false"~', $html);
            $this->assertStringContainsString('data-status-count="'.$status.'"', $html);
        }
        $this->assertSame(12, preg_match_all('/<a [^>]*class="ov-row"[^>]*data-status="/', $html), 'every row says its status, for the filter to read');
    }

    public function test_the_old_strip_donut_and_quick_menu_are_gone(): void
    {
        $html = $this->overview();

        foreach (['เมนูที่ใช้บ่อย', 'สัดส่วนสถานะ', 'ห่างเป้ามากสุด', 'เดือนล่าสุดที่มีข้อมูล'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }
    }

    public function test_a_kpi_that_needs_attention_says_how_many_cases_to_change_and_how_it_moved(): void
    {
        $this->withCounts(['KPI04' => [112, 500]]);   // 22.4% against ≤ 20% → 12 fewer to reach 100 of 500

        $html = $this->overview();

        preg_match('~<section[^>]*data-attention[^>]*>(.*?)</section>~s', $html, $bar);
        $this->assertNotEmpty($bar);
        $this->assertMatchesRegularExpression('~KPI04.*?ต้องลดอีก <b style="display:inline">12 visit</b>~su', $bar[1]);
    }

    public function test_the_trend_chart_shows_one_kpi_at_a_time_starting_with_the_one_furthest_from_target(): void
    {
        // Every KPI meets its target except KPI07: 30% against ≤ 5%.
        $this->withCounts([
            'KPI01' => [10, 100], 'KPI02' => [10, 100], 'KPI03' => [90, 100], 'KPI04' => [10, 100],
            'KPI05' => [10, 100], 'KPI07' => [30, 100], 'KPI08' => [90, 100], 'KPI09' => [1, 100],
            'KPI10' => [90, 100], 'KPI11' => [10, 100], 'KPI12' => [0, 100],  'KPI13' => [1, 100],
        ]);

        $html = $this->overview();

        $this->assertSame(1, preg_match_all('/<div data-trend-pane="KPI\d+" class="ov-trend-svg"\s*>/', $html), 'exactly one pane is visible');
        $this->assertMatchesRegularExpression('~<div data-trend-pane="KPI07" class="ov-trend-svg"\s*>~', $html);
        $this->assertMatchesRegularExpression('~<option value="KPI07" selected>~', $html);
    }

    public function test_a_kpi_counted_in_patients_has_no_cumulative_line_and_says_so(): void
    {
        $html = $this->overview();

        preg_match('~<div data-trend-pane="KPI08".*?</div>\s*<p class="ov-cap[^>]*>(.*?)</p>~s', $html, $pane);
        $this->assertNotEmpty($pane);
        $this->assertStringContainsString('ไม่มีเส้นสะสม', $pane[1]);
    }

    public function test_the_page_draws_its_charts_without_a_chart_library(): void
    {
        $html = $this->overview();

        $this->assertStringNotContainsString('chart.js', strtolower($html));
        $this->assertStringContainsString('<svg viewBox="0 0 640 270"', $html);   // a trend chart
    }
}
