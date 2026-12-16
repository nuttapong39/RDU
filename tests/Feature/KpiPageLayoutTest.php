<?php

namespace Tests\Feature;

use App\DataSources\MockRduDataSource;
use App\DataSources\RduDataSourceInterface;
use App\Models\RduIndicator;
use App\Services\RduCalculationService;
use Illuminate\Support\Collection;
use App\Models\RduDoctorAlias;
use App\Models\User;
use Database\Seeders\RduIndicatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The KPI page below and inside the hero (docs/mockups/kpi-page.html). Uses the mock data source. */
class KpiPageLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RduIndicatorSeeder::class;

    private function page(string $code, array $query = []): string
    {
        return $this->actingAs(User::factory()->create())
            ->get(route('dashboard.kpi', ['code' => $code] + $query))->assertOk()->getContent();
    }

    public function test_the_hero_puts_the_target_beside_the_result_and_says_what_to_change(): void
    {
        $html = $this->page('KPI01');   // mock: 340/399, target ≤ 40%

        $this->assertStringContainsString('data-kpi-target', $html);
        $this->assertStringContainsString('ได้ยาปฏิชีวนะไม่เกิน 159 จาก 399 ครั้ง', $html);
        $this->assertStringContainsString('ต้องลดครั้งที่ได้ยาปฏิชีวนะลงอีก 181 ครั้ง', $html);
    }

    public function test_the_repeated_cards_and_the_off_target_popup_are_gone(): void
    {
        $html = $this->page('KPI01');

        foreach (['id="quarterPieChart"', 'คำนิยามตัวชี้วัด', 'ส่วนต่างจากเป้า', 'ไม่ผ่านเกณฑ์ที่ตั้งไว้', '>ผลลัพธ์</div>'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }
    }

    public function test_doctors_and_drugs_come_before_coverage_and_departments(): void
    {
        $html = $this->page('KPI01');

        $order = array_map(fn ($part) => strpos($html, $part), ['สิ่งที่ปรับแก้ได้', 'อัตราการสั่งยาปฏิชีวนะรายแพทย์', 'สัดส่วนยาปฏิชีวนะที่สั่งจ่าย', 'ข้อมูลประกอบ', 'สิทธิ์การรักษา']);
        $this->assertNotContains(false, $order);
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order);
    }

    public function test_a_doctor_is_shown_as_a_thai_numbered_code(): void
    {
        $this->assertSame('แพทย์ 01', RduDoctorAlias::create(['doctor_code' => 'x1'])->code());
    }

    public function test_long_breakdowns_show_five_rows_then_the_rest_on_request(): void
    {
        $rows = collect(range(1, 8))->map(fn ($n) => ['label' => "แผนก {$n}", 'count' => 100 - $n]);

        $html = view('dashboard.partials.rank-list', ['rows' => $rows->all(), 'noun' => 'แผนก'])->render();

        [$top, $rest] = explode('<details', $html);
        $this->assertStringContainsString('แผนก 5', $top);
        $this->assertStringNotContainsString('แผนก 6', $top);
        $this->assertStringContainsString('อื่นๆ (3 แผนก)', $top);
        $this->assertStringContainsString('ดูทั้งหมด 8 แผนก', $rest);
        $this->assertStringContainsString('แผนก 8', $rest);
    }

    public function test_thai_words_are_spaced_from_an_english_drug_name(): void
    {
        $html = $this->page('KPI08');   // counts patients on ICS, higher is better

        $this->assertStringContainsString('ได้ ICS อย่างน้อย', $html);
        $this->assertStringNotContainsString('ICSอ', $html);
        // The average is over each patient's representative visit, not over everything the patient got.
        $this->assertStringContainsString('ยาเฉลี่ยต่อครั้งบริการ', $html);
    }

    public function test_the_year_to_date_line_stops_at_the_current_month(): void
    {
        $this->travelTo('2025-12-16');   // fiscal year 2569: October to December have started

        foreach (['KPI01', 'KPI08'] as $code) {   // counted in visits, counted in patients
            $trend = app(RduCalculationService::class)->getTrend(RduIndicator::where('code', $code)->firstOrFail(), 2569);

            $this->assertNotNull($trend[2]['cum_pct'], "$code December");
            $this->assertSame([null], array_values(array_unique(array_column(array_slice($trend, 3), 'cum_pct'))), "$code January onwards");
        }
    }

    public function test_diagnoses_outside_the_top_ten_are_a_note_not_a_bar(): void
    {
        $rows = collect(range(1, 40))->map(fn ($i) => [
            'HN' => "h$i", 'VN' => "v$i", 'vstdate' => '2025-10-10', 'dx' => sprintf('S%03d', $i % 20), 'fullname' => 'x',
            'drugitems_name' => null, 'atb_cost' => 0, 'total_drug_items' => 1, 'attending_doctor' => 'd', 'attending_doctor_code' => 'd1',
            'coverage' => 'c', 'department' => 'd', 'room' => 'r',
        ]);
        $this->app->instance(RduDataSourceInterface::class, new class($rows) extends MockRduDataSource {
            public function __construct(private Collection $rows) {}
            public function getDetails(string $kpiCode, int $year, int $month): Collection { return $this->rows; }
            public function getDetailsBetween(string $kpiCode, string $startDate, string $endDate): Collection { return $this->rows; }
        });

        $html = $this->page('KPI01');   // 20 codes, twice each: ten are charted, ten are not

        $this->assertStringContainsString('รหัสอื่นนอก 10 อันดับ: 20 ครั้ง (50%)', $html);
    }

    public function test_no_popup_repeats_that_there_is_no_data(): void
    {
        $this->assertStringNotContainsString('ไม่พบข้อมูล', $this->page('KPI03'));
    }
}
