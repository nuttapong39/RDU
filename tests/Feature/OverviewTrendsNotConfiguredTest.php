<?php

namespace Tests\Feature;

use App\Models\RduIndicator;
use App\Services\RduCalculationService;
use Carbon\Carbon;
use Database\Seeders\RduIndicatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A KPI whose drug code sets are empty has no figures to chart (CONTEXT.md: ยังไม่ตั้งค่า). */
class OverviewTrendsNotConfiguredTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RduIndicatorSeeder::class;
    protected bool $seedDrugCodeSets = false;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_kpi_without_drug_code_sets_has_no_series(): void
    {
        Carbon::setTestNow('2026-12-15 10:00:00');

        $trends = app(RduCalculationService::class)->getOverviewTrends(RduIndicator::active()->ordered()->get(), 2570);

        $this->assertSame(12, count($trends));
        foreach ($trends as $code => $series) {
            $this->assertNull($series, "{$code} is not configured, so it has no monthly figures");
        }
    }
}
