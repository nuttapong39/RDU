<?php

namespace Tests\Feature;

use App\Models\RduIndicator;
use App\Services\CaseReviewService;
use App\Services\RduQueryService;
use Database\Seeders\RduIndicatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/plans/pharmacist-review-tools.md, set 3: which cases a KPI asks the pharmacist to look at.
 * One rule for every KPI (RduIndicator::receivingDrugIsGood()): where getting the drug is the bad outcome the cases
 * are the ones that got it (KPI04, and KPI03 whose numerator is the cases WITHOUT it); where it is the good outcome
 * (KPI08) the cases are the ones that did not. The patient's name never leaves the service.
 */
class CaseReviewServiceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RduIndicatorSeeder::class;

    private function row(array $over = []): array
    {
        return $over + [
            'HN' => '000111', 'VN' => '690101-0001', 'vstdate' => '2025-11-03', 'dx' => 'J069,R05',
            'fullname' => 'นายสมชาย xxxx', 'drugitems_name' => 'Amoxicillin 500 mg;Paracetamol',
            'doctor_code' => '1001', 'doctor' => 'นพ.ใจดี ทดสอบ', 'atb_cost' => 12.5, 'total_drug_items' => 4,
        ];
    }

    /** @param list<array<string, mixed>> $rows */
    private function details(array $rows): void
    {
        $this->partialMock(RduQueryService::class, function ($mock) use ($rows) {
            $mock->shouldReceive('getDetails')->andReturn(collect($rows));
            $mock->shouldReceive('getDetailsForQuarter')->andReturn(collect($rows));
        });
    }

    private function cases(string $code, int $month = 0, ?int $quarter = null): array
    {
        $indicator = RduIndicator::where('code', $code)->firstOrFail();

        return app(CaseReviewService::class)->cases($indicator, 2569, $month, $quarter)->all();
    }

    public function test_a_lower_is_better_kpi_lists_the_cases_that_got_the_drug(): void
    {
        $this->details([
            $this->row(['VN' => 'v1']),
            $this->row(['VN' => 'v2', 'drugitems_name' => null]),
            $this->row(['VN' => 'v3', 'drugitems_name' => '']),
        ]);

        $cases = $this->cases('KPI04');

        $this->assertSame(['v1'], array_column($cases, 'key'));
    }

    public function test_an_inverted_numerator_kpi_lists_the_cases_that_got_the_drug_too(): void
    {
        // KPI03's numerator is admissions WITHOUT an antibiotic (higher is better): the ones to look at got it.
        $this->details([
            $this->row(['VN' => null, 'AN' => 'a1']),
            $this->row(['VN' => null, 'AN' => 'a2', 'drugitems_name' => null]),
        ]);

        $this->assertSame(['a1'], array_column($this->cases('KPI03'), 'key'));
    }

    public function test_a_kpi_where_the_drug_is_the_good_outcome_lists_the_cases_without_it(): void
    {
        $this->details([
            $this->row(['VN' => 'p1', 'drugitems_name' => 'Salbutamol']),
            $this->row(['VN' => 'p2', 'drugitems_name' => null]),
        ]);

        $this->assertSame(['p2'], array_column($this->cases('KPI08'), 'key'));
    }

    public function test_a_case_carries_what_the_pharmacist_needs_and_never_the_patients_name(): void
    {
        $this->details([$this->row(['VN' => 'v1'])]);

        $case = $this->cases('KPI04')[0];

        $this->assertSame('000111', $case['hn']);
        $this->assertSame('2025-11-03', $case['date']);
        $this->assertSame(['J069', 'R05'], $case['dx']);
        $this->assertSame(['Amoxicillin 500 mg', 'Paracetamol'], $case['drugs']);
        $this->assertMatchesRegularExpression('/^แพทย์ \d+$/u', $case['doctor']);
        $this->assertSame('นพ.ใจดี ทดสอบ', $case['doctor_real']);
        $this->assertArrayNotHasKey('fullname', $case);
        $this->assertStringNotContainsString('สมชาย', json_encode($case, JSON_UNESCAPED_UNICODE));
    }

    public function test_an_admission_is_keyed_by_an_and_dated_by_discharge(): void
    {
        $this->details([$this->row(['VN' => null, 'AN' => '690000123', 'vstdate' => null, 'dchdate' => '2025-12-01'])]);

        $case = $this->cases('KPI03')[0];

        $this->assertSame('690000123', $case['key']);
        $this->assertSame('2025-12-01', $case['date']);
    }

    public function test_the_attending_doctor_wins_over_the_prescriber_where_a_kpi_has_both(): void
    {
        $this->details([$this->row(['VN' => 'v1', 'attending_doctor_code' => '2002', 'attending_doctor' => 'พญ.ตรวจ รักษา'])]);

        $this->assertSame('พญ.ตรวจ รักษา', $this->cases('KPI01')[0]['doctor_real']);
    }

    public function test_a_case_without_a_doctor_has_none(): void
    {
        $this->details([$this->row(['VN' => 'v1', 'doctor_code' => null, 'doctor' => null])]);

        $case = $this->cases('KPI04')[0];

        $this->assertNull($case['doctor']);
        $this->assertNull($case['doctor_real']);
    }

    public function test_a_quarter_is_read_over_its_whole_range(): void
    {
        $this->partialMock(RduQueryService::class, function ($mock) {
            $mock->shouldReceive('getDetailsForQuarter')->once()->with('KPI04', 2569, 2)->andReturn(collect([$this->row(['VN' => 'q1'])]));
            $mock->shouldNotReceive('getDetails');
        });

        $this->assertSame(['q1'], array_column($this->cases('KPI04', 0, 2), 'key'));
    }

    public function test_a_row_with_an_empty_vn_is_keyed_by_its_an_not_dropped(): void
    {
        $this->details([$this->row(['VN' => '', 'AN' => '690900001'])]);

        $this->assertSame(['690900001'], array_column($this->cases('KPI04'), 'key'));
    }
}
