<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaseReview;
use App\Models\CaseReviewer;
use App\Models\User;
use App\Services\DrugCodeSetService;
use App\Services\RduQueryService;
use Database\Seeders\RduIndicatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/plans/case-detail-modal.md (docs/adr/0009, update 2026-12-22): pressing a case opens the whole visit — who the
 * patient is, what they came with, what was found, every drug given with the KPI's own drug picked out — read from
 * HOSxP when it is opened. Everyone signed in sees the full name; only a case on the KPI's list can be opened; every
 * opening is logged without the HN or the name; a part HOSxP will not give up says so and leaves the rest alone.
 */
class CaseDetailTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RduIndicatorSeeder::class;

    private const VN = '690101-0001';

    private ?array $visit = null;

    /** @var list<array<string, mixed>> the case rows HOSxP's KPI query returns */
    private array $rows = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->visit = $this->fullVisit();
        $this->rows = [
            ['HN' => '000111', 'VN' => self::VN, 'vstdate' => '2025-11-03', 'dx' => 'J069,R05', 'fullname' => 'นายสมชาย xxxx',
             'drugitems_name' => 'Amoxicillin 500 mg;Paracetamol 500 mg', 'doctor_code' => '1001', 'doctor' => 'นพ.ใจดี ทดสอบ'],
            ['HN' => '000222', 'VN' => '690101-0002', 'vstdate' => '2025-11-04', 'dx' => 'J040', 'fullname' => 'นางสมหญิง xxxx',
             'drugitems_name' => null, 'doctor_code' => '1001', 'doctor' => 'นพ.ใจดี ทดสอบ'],
        ];
        $this->partialMock(RduQueryService::class, function ($mock) {
            $mock->shouldReceive('getDetails')->andReturnUsing(fn () => collect($this->rows));
            $mock->shouldReceive('getDetailsForQuarter')->andReturnUsing(fn () => collect($this->rows));
            $mock->shouldReceive('getNumerator')->andReturn(1);
            $mock->shouldReceive('getDenominator')->andReturn(2);
            $mock->shouldReceive('getVisitDetail')->andReturnUsing(fn () => $this->visit);
            $mock->shouldReceive('getVisitNotes')->andReturn([]);   // the criteria have their own test (CaseCriteriaTest)
        });

        $sets = app(DrugCodeSetService::class);
        $sets->save('antibiotic', [['code' => '1000001', 'attribute' => null]], $sets->version('antibiotic'), null);
    }

    private function fullVisit(): array
    {
        return [
            'patient'   => ['hn' => '000111', 'name' => 'นายสมชาย ใจดีมาก', 'age' => '34 ปี', 'sex' => 'ชาย', 'visit_date' => '2025-11-03',
                            'pttype' => 'ประกันสังคม', 'department' => 'ห้องตรวจโรคทั่วไป'],
            'allergies' => [['agent' => 'Penicillin', 'symptom' => 'ผื่นลมพิษ']],
            'history'   => ['cc' => 'ไข้ ไอ 2 วัน', 'hpi' => 'ไข้ต่ำ ๆ น้ำมูกใส'],
            'exam'      => ['pmh' => 'ความดันโลหิตสูง', 'bps' => 128, 'bpd' => 82, 'pulse' => 88, 'rr' => 20, 'temperature' => 37.8,
                            'bw' => 62.5, 'height' => 170, 'bmi' => 21.6, 'spo2' => 98, 'pe' => 'คอแดง ทอนซิลโต'],
            'diagnoses' => [
                ['code' => 'J069', 'name' => 'Acute upper respiratory infection', 'principal' => true],
                ['code' => 'R05', 'name' => 'Cough', 'principal' => false],
            ],
            'drugs'     => [
                ['icode' => '1000001', 'name' => 'Amoxicillin', 'strength' => '500 mg', 'units' => 'CAP', 'qty' => 21, 'usage' => 'วันละ 3 ครั้ง หลังอาหาร'],
                ['icode' => '1000002', 'name' => 'Paracetamol', 'strength' => '500 mg', 'units' => 'TAB', 'qty' => 10, 'usage' => 'เมื่อมีไข้'],
            ],
        ];
    }

    private function user(string $username = 'staff'): User
    {
        return User::firstOrCreate(['username' => $username], ['name' => "User $username", 'email' => "$username@example.test", 'password' => 'password']);
    }

    private function open(?User $user = null, string $key = self::VN, array $query = [])
    {
        return $this->actingAs($user ?? $this->user())->get(route('cases.detail', ['code' => 'KPI04', 'key' => $key] + $query));
    }

    // ---- who may open what ----

    public function test_a_guest_is_sent_to_the_login(): void
    {
        $this->get(route('cases.detail', ['code' => 'KPI04', 'key' => self::VN]))->assertRedirect(route('login'));
    }

    public function test_a_visit_that_is_not_on_the_kpis_list_cannot_be_opened(): void
    {
        $this->open(null, '690101-0002')->assertNotFound();   // that visit got no antibiotic, so it is not a KPI04 case
        $this->open(null, '999999-9999')->assertNotFound();
    }

    public function test_an_unknown_kpi_is_a_404(): void
    {
        $this->actingAs($this->user())->get(route('cases.detail', ['code' => 'KPI99', 'key' => self::VN]))->assertNotFound();
    }

    // ---- what is shown ----

    public function test_anyone_signed_in_sees_the_patient_with_the_full_name(): void
    {
        $this->open()->assertOk()
            ->assertSee('000111')
            ->assertSee('นายสมชาย ใจดีมาก')
            ->assertSee('34 ปี')->assertSee('ชาย')
            ->assertSee('2025-11-03')
            ->assertSee('ประกันสังคม')->assertSee('ห้องตรวจโรคทั่วไป');
    }

    public function test_it_shows_what_the_patient_came_with_and_what_was_found(): void
    {
        $this->open()->assertOk()
            ->assertSee('ไข้ ไอ 2 วัน')->assertSee('ไข้ต่ำ ๆ น้ำมูกใส')->assertSee('ความดันโลหิตสูง')
            ->assertSee('128/82')->assertSee('37.8')->assertSee('62.5')->assertSee('คอแดง ทอนซิลโต');
    }

    public function test_it_shows_each_diagnosis_with_its_name_and_marks_the_principal_one(): void
    {
        $html = $this->open()->assertOk()->assertSee('J069')->assertSee('Acute upper respiratory infection')->assertSee('Cough')->getContent();

        $this->assertSame(1, substr_count($html, 'data-principal'), 'exactly one diagnosis is the principal one');
    }

    public function test_an_allergy_is_a_warning_at_the_top(): void
    {
        $html = $this->open()->assertOk()->getContent();

        $this->assertStringContainsString('data-allergy', $html);
        $this->assertStringContainsString('Penicillin', $html);
        $this->assertStringContainsString('ผื่นลมพิษ', $html);
    }

    public function test_every_drug_of_the_visit_is_listed_and_the_kpis_own_drug_stands_out(): void
    {
        $html = $this->open()->assertOk()->assertSee('วันละ 3 ครั้ง หลังอาหาร')->assertSee('เมื่อมีไข้')->getContent();

        $this->assertMatchesRegularExpression('~data-drug-highlight[^>]*>(?:(?!</tr>).)*Amoxicillin~s', $html, 'the antibiotic is the drug that made this a KPI04 case');
        $this->assertSame(1, substr_count($html, 'data-drug-highlight'), 'the paracetamol is shown but not picked out');
        $this->assertStringContainsString('Paracetamol', $html);
    }

    public function test_the_doctor_is_an_alias_that_can_be_revealed(): void
    {
        $html = $this->open()->getContent();

        $this->assertMatchesRegularExpression('~class="doctor-alias[^"]*"[^>]*data-code="แพทย์ \d+"[^>]*data-real="นพ\.ใจดี ทดสอบ"~u', $html);
    }

    public function test_the_hn_and_the_name_are_in_no_url(): void
    {
        $url = route('cases.detail', ['code' => 'KPI04', 'key' => self::VN]);

        $this->assertStringNotContainsString('000111', $url);
        $this->assertStringNotContainsString('สมชาย', urldecode($url));
    }

    // ---- a part that cannot be read ----

    public function test_a_part_hosxp_will_not_give_up_says_so_and_leaves_the_rest(): void
    {
        $this->visit['exam'] = null;       // e.g. no SELECT on opdscreen yet
        $this->visit['allergies'] = null;

        $html = $this->open()->assertOk()->assertSee('นายสมชาย ใจดีมาก')->assertSee('Amoxicillin')->assertSee('J069')->getContent();

        $this->assertSame(2, substr_count($html, 'data-unreadable'), 'one notice for each part that could not be read');
        $this->assertStringNotContainsString('data-allergy', $html);
    }

    public function test_no_allergy_on_record_is_said_plainly(): void
    {
        $this->visit['allergies'] = [];

        $this->open()->assertOk()->assertSee('ไม่มีประวัติแพ้ยา')->assertDontSee('data-allergy', false);
    }

    public function test_a_visit_hosxp_does_not_know_says_so(): void
    {
        $this->visit = [];

        $this->open()->assertOk()->assertSee('ไม่พบข้อมูล visit นี้ใน HOSxP');
    }

    // ---- the log ----

    public function test_each_opening_is_logged_with_who_and_which_visit_but_no_patient(): void
    {
        $user = $this->user();
        $this->open($user, self::VN, ['year' => 2569, 'month' => 11])->assertOk();

        $log = AuditLog::where('action', 'case.view')->firstOrFail();
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('KPI04', $log->subject);
        $this->assertSame(['case_key' => self::VN, 'year' => 2569, 'month' => 11, 'quarter' => null], $log->new_value);
        $logged = json_encode($log->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('000111', $logged);
        $this->assertStringNotContainsString('สมชาย', $logged);
    }

    // ---- the verdict, from inside the window ----

    public function test_the_earlier_verdict_is_shown_with_who_and_when(): void
    {
        $reviewer = $this->user('reviewer');
        CaseReviewer::firstOrCreate(['user_id' => $reviewer->id]);
        CaseReview::create(['kpi_code' => 'KPI04', 'case_key' => self::VN, 'result' => 'unreasonable', 'note' => 'ไม่มีไข้', 'user_id' => $reviewer->id]);

        $this->open()->assertOk()->assertSee('ไม่สมเหตุผล')->assertSee('ไม่มีไข้')->assertSee('User reviewer');
    }

    public function test_only_a_reviewer_gets_the_form_to_record_a_verdict(): void
    {
        $this->assertStringNotContainsString('data-review-form', $this->open()->getContent());

        $reviewer = $this->user('reviewer');
        CaseReviewer::firstOrCreate(['user_id' => $reviewer->id]);
        $this->assertStringContainsString('data-review-form', $this->open($reviewer)->getContent());
    }

    // ---- opening it from the list ----

    private function list(?User $user = null, string $code = 'KPI04', array $query = [])
    {
        return $this->actingAs($user ?? $this->user())->get(route('cases.show', ['code' => $code] + $query));
    }

    public function test_each_case_of_the_list_can_be_opened_and_the_address_carries_the_period_but_no_patient(): void
    {
        $html = $this->list(null, 'KPI04', ['year' => 2569, 'month' => 11])->assertOk()->getContent();

        $this->assertStringContainsString('data-case-dialog', $html);
        $this->assertMatchesRegularExpression('~data-case-open[^>]*data-url="[^"]*/dashboard/cases/KPI04/visit/690101-0001\?year=2569&amp;month=11"~', $html);
        preg_match_all('~data-url="([^"]*)"~', $html, $urls);
        foreach ($urls[1] as $url) {
            $this->assertStringNotContainsString('000111', $url);
        }
    }

    public function test_an_admission_stays_in_the_list_but_cannot_be_opened(): void
    {
        $this->rows = [['HN' => '000333', 'AN' => '690000123', 'dchdate' => '2025-11-05', 'dx' => 'O80', 'fullname' => 'นางสาวก xxxx',
                        'drugitems_name' => 'Cloxacillin', 'doctor_code' => '1001', 'doctor' => 'นพ.ใจดี ทดสอบ']];

        $html = $this->list(null, 'KPI03')->assertOk()->assertSee('000333')->getContent();

        $this->assertDoesNotMatchRegularExpression('~<button[^>]*data-case-open~', $html);   // the script names the attribute; only a button is a way in
        $this->assertStringContainsString('ผู้ป่วยใน', $html);
        $this->actingAs($this->user())->get(route('cases.detail', ['code' => 'KPI03', 'key' => '690000123']))->assertNotFound();
    }

    public function test_a_reviewer_gets_the_verdict_form_in_the_list_and_in_the_window(): void
    {
        $reviewer = $this->user('reviewer');
        CaseReviewer::firstOrCreate(['user_id' => $reviewer->id]);

        $this->assertMatchesRegularExpression('~<div data-review-form~', $this->open($reviewer)->getContent());
        $this->assertMatchesRegularExpression('~<div data-review-form~', $this->list($reviewer)->getContent());
        $this->assertStringContainsString('<dialog data-case-dialog', $this->list($reviewer)->getContent());
    }

    public function test_what_hosxp_says_about_a_patient_is_never_kept_in_the_cache(): void
    {
        $source = \Mockery::mock(\App\DataSources\RduDataSourceInterface::class);
        $source->shouldReceive('getVisitDetail')->twice()->with(self::VN)->andReturn($this->fullVisit());
        $service = new RduQueryService($source);

        $service->getVisitDetail(self::VN);
        $service->getVisitDetail(self::VN);   // read from HOSxP again, not from a stored copy

        $this->assertNull(\Illuminate\Support\Facades\Cache::get('rdu.visit-detail.'.sha1(self::VN)));
    }

    // ---- the look (docs/plans/case-detail-modal.md, "ปรับหน้าตา") ----

    public function test_the_case_drug_is_named_in_words_not_only_marked_by_colour(): void
    {
        $html = $this->open()->assertOk()->getContent();

        $this->assertMatchesRegularExpression('~data-drug-highlight[^>]*>(?:(?!</tr>).)*ยาที่เป็นเคส~su', $html);
        $this->assertSame(1, substr_count($html, 'data-drug-highlight'), 'only the drug that made the case is marked');
    }

    public function test_the_pe_is_the_emphasised_card_and_comes_before_the_history(): void
    {
        $html = $this->open()->assertOk()->getContent();

        $this->assertMatchesRegularExpression('~<section[^>]*data-exam-pe[^>]*>(?:(?!</section>).)*คอแดง ทอนซิลโต~su', $html);
        $this->assertLessThan(strpos($html, 'CC · อาการสำคัญ'), strpos($html, 'data-exam-pe'), 'PE is the reason a case is reviewed, so it is read first');
    }

    public function test_the_verdict_form_travels_in_its_own_footer_block_so_the_window_can_pin_it(): void
    {
        $reviewer = $this->user('reviewer');
        CaseReviewer::firstOrCreate(['user_id' => $reviewer->id]);

        $this->assertMatchesRegularExpression('~<div data-case-foot>\s*<div data-review-form~', $this->open($reviewer)->getContent());
        $this->assertStringNotContainsString('data-case-foot', $this->open()->getContent());   // nobody else has anything to pin
    }

    public function test_the_window_has_step_buttons_with_icons_and_a_place_for_the_pinned_form(): void
    {
        $html = $this->list()->assertOk()->getContent();

        $this->assertMatchesRegularExpression('~<button[^>]*data-case-prev[^>]*>.*?chevron_left~s', $html);
        $this->assertMatchesRegularExpression('~<button[^>]*data-case-next[^>]*>.*?chevron_right~s', $html);
        $this->assertMatchesRegularExpression('~<div[^>]*data-case-foot-slot~', $html);
    }

    public function test_the_patient_header_carries_an_illustration_that_screen_readers_skip(): void
    {
        $html = $this->open()->assertOk()->getContent();

        $this->assertMatchesRegularExpression('~<svg[^>]*data-patient-art[^>]*aria-hidden="true"~', $html);
    }
}
