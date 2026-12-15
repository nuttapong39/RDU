<?php

namespace Tests\Feature;

use App\DataSources\MockRduDataSource;
use App\DataSources\RduDataSourceInterface;
use App\Models\RduIndicator;
use App\Models\RduIndicatorResult;
use App\Services\RduCalculationService;
use Carbon\Carbon;
use Database\Seeders\RduIndicatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * RduCalculationService::getOverviewTrends() — the month-by-month figures behind the overview's trend chart,
 * sparklines and heatmap, for every KPI at once (getTrend() works one KPI at a time and recounts live).
 */
class OverviewTrendsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RduIndicatorSeeder::class;

    /** Fiscal year 2570 = Oct 2026 – Sep 2027, and "today" is in December 2026: three months have started. */
    private const FY = 2570;

    /** @var list<array{0: string, 1: int, 2: int}> [kpi, year, month] of every live count the data source was asked for */
    private array $liveCalls = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-15 10:00:00');
        Cache::flush();
        $this->liveCalls = [];

        $calls = &$this->liveCalls;
        $this->app->instance(RduDataSourceInterface::class, new class($calls) extends MockRduDataSource {
            public function __construct(private array &$calls) {}
            public function getNumerator(string $kpiCode, int $year, int $month): int
            {
                $this->calls[] = [$kpiCode, $year, $month];

                return parent::getNumerator($kpiCode, $year, $month);
            }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function trends(): array
    {
        return app(RduCalculationService::class)->getOverviewTrends(RduIndicator::active()->ordered()->get(), self::FY);
    }

    public function test_every_configured_kpi_gets_twelve_fiscal_months_starting_in_october(): void
    {
        $trends = $this->trends();

        $this->assertCount(12, $trends);
        $this->assertCount(12, $trends['KPI01']);
        $this->assertSame('ต.ค.', $trends['KPI01'][0]['label']);
        $this->assertSame('ธ.ค.', $trends['KPI01'][2]['label']);
        $this->assertSame('ก.ย.', $trends['KPI01'][11]['label']);
    }

    public function test_months_that_have_started_are_counted_and_judged(): void
    {
        $dec = $this->trends()['KPI01'][2];

        $this->assertSame(340, $dec['num']);
        $this->assertSame(399, $dec['den']);
        $this->assertEqualsWithDelta(85.2, $dec['pct'], 0.05);
        $this->assertSame('fail', $dec['status']);          // 85% against a ≤ 40% target
    }

    public function test_months_that_have_not_started_are_empty_and_are_never_queried(): void
    {
        $trends = $this->trends();

        $jan = $trends['KPI01'][3];
        $this->assertNull($jan['pct']);
        $this->assertSame(0, $jan['den']);
        $this->assertSame('na', $jan['status']);
        $this->assertFalse($jan['started']);
        $this->assertTrue($trends['KPI01'][2]['started']);

        $future = array_filter($this->liveCalls, fn ($c) => $c[1] === self::FY && $c[2] >= 1 && $c[2] <= 9);
        $this->assertSame([], array_values($future), 'no HOSxP count for a month that is still ahead');
    }

    public function test_stored_results_are_read_in_one_query_and_not_counted_again(): void
    {
        $kpi01 = RduIndicator::where('code', 'KPI01')->first();
        RduIndicatorResult::factory()->create([
            'indicator_id' => $kpi01->id, 'year' => self::FY, 'month' => 11,
            'numerator' => 10, 'denominator' => 40, 'result' => 25.0, 'status' => 'warning', 'calculated_at' => now(),
        ]);

        DB::enableQueryLog();
        $trends = $this->trends();
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $stored = array_filter($log, fn ($q) => str_contains($q['query'], 'rdu_indicator_results'));
        $this->assertCount(1, $stored, 'one batch SELECT for all KPIs, not one per KPI');

        $nov = $trends['KPI01'][1];
        $this->assertSame(10, $nov['num']);
        $this->assertSame(40, $nov['den']);
        $this->assertEqualsWithDelta(25.0, $nov['pct'], 0.001);

        $this->assertNotContains(['KPI01', self::FY, 11], $this->liveCalls, 'the stored month is not counted again');
    }

    public function test_year_to_date_is_a_running_total_for_visit_kpis_only(): void
    {
        $trends = $this->trends();

        // KPI01 counts visits: ต.ค.+พ.ย. = (2 × 340) / (2 × 399), which is the same 85.2% as one month at the mock's flat rate
        $this->assertSame(680, $trends['KPI01'][1]['cum_num']);
        $this->assertSame(798, $trends['KPI01'][1]['cum_den']);
        $this->assertEqualsWithDelta(85.2, $trends['KPI01'][1]['cum_pct'], 0.05);
        $this->assertNull($trends['KPI01'][3]['cum_pct'], 'a month that has not started has no year-to-date point');

        // KPI08 counts patients: one patient seen in two months must not be added twice, so there is no running figure.
        $this->assertNull($trends['KPI08'][2]['cum_pct']);
    }

    public function test_a_kpi_whose_query_fails_has_empty_months_and_the_others_are_unaffected(): void
    {
        // e.g. "permission denied for table lab_order" before a GRANT: that KPI is "ไม่มีข้อมูล", not a 500 for the page.
        $this->app->instance(RduDataSourceInterface::class, new class extends MockRduDataSource {
            public function getNumerator(string $kpiCode, int $year, int $month): int
            {
                if ($kpiCode === 'KPI10') {
                    throw new \Illuminate\Database\QueryException('rdu', 'select … from lab_order', [], new \PDOException('SQLSTATE[42501]: permission denied'));
                }

                return parent::getNumerator($kpiCode, $year, $month);
            }
        });

        $trends = $this->trends();

        $this->assertSame(0, $trends['KPI10'][2]['den']);
        $this->assertNull($trends['KPI10'][2]['pct']);
        $this->assertSame('na', $trends['KPI10'][2]['status']);
        $this->assertSame(399, $trends['KPI01'][2]['den']);
    }
}
