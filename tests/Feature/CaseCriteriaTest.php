<?php

namespace Tests\Feature;

use App\DataSources\RduDataSourceInterface;
use App\Models\User;
use App\Services\DrugCodeSetService;
use App\Services\RduQueryService;
use Database\Seeders\RduIndicatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * docs/plans/kpi04-criteria-assessment.md on the pages: each KPI04 case carries what the criteria say of it, in the list
 * and in its window; the list still holds every case; and nothing a doctor wrote is stored, cached or logged.
 */
class CaseCriteriaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RduIndicatorSeeder::class;

    private const AMOXI = '1000001';
    private const DROP  = '1000009';

    /** @var list<array<string, mixed>> */
    private array $rows = [];

    /** What RduQueryService::getVisitNotes() gives; [] = HOSxP would not give anything. */
    private array $notes = [];

    protected function setUp(): void
    {
        parent::setUp();

        // in date order, as HOSxP gives them; the list has to reorder them by result
        $this->add('V-MEETS', '000001', '2025-11-01', ['H669'], ['pe' => 'otoscope : bulging TM left']);
        $this->add('V-DROP', '000002', '2025-11-02', ['H669'], ['pe' => 'otoscope : pus in the ear canal'], self::DROP);
        $this->add('V-MISSING', '000003', '2025-11-03', ['J029'], ['temperature' => 38.4, 'hpi' => 'มีไข้ ไอมีเสมหะ 2 วัน', 'pe' => 'HEENT: seen exudative tonsillitis']);
        $this->add('V-RISK', '000004', '2025-11-04', ['J00'], ['past_dx' => ['J00', 'E119']]);
        $this->add('V-NOT', '000005', '2025-11-05', ['J209'], ['hpi' => 'ไอมีเสมหะ 3 วัน']);

        $this->partialMock(RduQueryService::class, function ($mock) {
            $mock->shouldReceive('getDetails')->andReturnUsing(fn () => collect($this->rows));
            $mock->shouldReceive('getDetailsForQuarter')->andReturnUsing(fn () => collect($this->rows));
            $mock->shouldReceive('getNumerator')->andReturn(5);
            $mock->shouldReceive('getDenominator')->andReturn(10);
            $mock->shouldReceive('getVisitDetail')->andReturn(['patient' => null, 'allergies' => [], 'history' => null, 'exam' => null, 'diagnoses' => [], 'drugs' => []]);
            $mock->shouldReceive('getVisitNotes')->andReturnUsing(fn (array $vns) => $this->notes === [] ? [] : [
                'visits' => array_intersect_key($this->notes['visits'], array_flip($vns)), 'unreadable' => $this->notes['unreadable'],
            ]);
        });

        $sets = app(DrugCodeSetService::class);
        $sets->save('antibiotic', [['code' => self::AMOXI, 'attribute' => null], ['code' => self::DROP, 'attribute' => null]], $sets->version('antibiotic'), null);
    }

    private function add(string $vn, string $hn, string $date, array $dx, array $note, string $icode = self::AMOXI): void
    {
        $name = $icode === self::DROP ? '(หู) CHLORAMPHENICOL ear drop' : 'AMOXICILLIN';
        $this->rows[] = ['HN' => $hn, 'VN' => $vn, 'vstdate' => $date, 'dx' => implode(',', $dx), 'fullname' => 'นายก xxxx',
            'drugitems_name' => $name, 'doctor_code' => '1001', 'doctor' => 'นพ.ใจดี ทดสอบ'];
        $this->notes['unreadable'] = [];
        $this->notes['visits'][$vn] = $note + ['age_days' => 12000, 'dx' => $dx, 'past_dx' => $dx, 'cc' => null, 'hpi' => null, 'pmh' => null, 'pe' => null,
            'temperature' => 37.0, 'rr' => 18, 'spo2' => 98, 'bps' => 120, 'admitted' => false, 'allergies' => [],
            'drugs' => [['icode' => $icode, 'name' => $name, 'units' => 'แค็บซูล', 'qty' => 20.0, 'usage' => 'ครั้งละ 1 เม็ด วันละ 3 ครั้ง']]];
    }

    private function user(): User
    {
        return User::firstOrCreate(['username' => 'staff'], ['name' => 'User', 'email' => 'staff@example.test', 'password' => 'password']);
    }

    private function list(array $query = [], string $code = 'KPI04')
    {
        return $this->actingAs($this->user())->get(route('cases.show', ['code' => $code] + $query))->assertOk();
    }

    private function open(string $vn, string $code = 'KPI04')
    {
        return $this->actingAs($this->user())->get(route('cases.detail', ['code' => $code, 'key' => $vn]))->assertOk();
    }

    /** @return array<string, string> case key => result, in the order of the page */
    private function results(string $html): array
    {
        preg_match_all('~<tr[^>]*data-case="([^"]+)".*?data-criteria-result="([^"]+)"~s', $html, $m);

        return array_combine($m[1], $m[2]);
    }

    // ---- the list ----

    public function test_every_case_is_listed_with_its_result_the_ones_to_look_at_first(): void
    {
        $this->assertSame(
            ['V-NOT' => 'not_met', 'V-RISK' => 'borderline', 'V-MISSING' => 'insufficient', 'V-MEETS' => 'meets', 'V-DROP' => 'not_assessed'],
            $this->results($this->list()->getContent())
        );
    }

    public function test_the_result_is_said_in_words_with_a_short_reason(): void
    {
        $this->list()->assertSee('ผลประเมินตามเกณฑ์')->assertSee('ไม่เข้าเกณฑ์')->assertSee('ก้ำกึ่ง')->assertSee('ข้อมูลไม่พอ')
            ->assertSee('Centor 2–3')->assertSee('ไม่ใช่ยาปฏิชีวนะชนิดกิน/ฉีด');
    }

    public function test_the_counts_filter_the_list_and_keep_the_period(): void
    {
        $html = $this->list(['year' => 2569, 'month' => 11])->getContent();
        $this->assertMatchesRegularExpression('~<a[^>]*href="[^"]*year=2569&amp;month=11&amp;criteria=not_met"[^>]*data-criteria-filter="not_met"~', $html);

        $this->assertSame(['V-NOT' => 'not_met'], $this->results($this->list(['criteria' => 'not_met'])->getContent()));
    }

    public function test_a_disease_group_filters_the_list_and_its_counts(): void
    {
        $html = $this->list(['group' => 'ear'])->getContent();

        $this->assertSame(['V-MEETS' => 'meets'], $this->results($html));
        $this->assertMatchesRegularExpression('~data-criteria-filter="not_met"[^>]*>(?:(?!</a>).)*>0<~s', $html);
        $this->assertMatchesRegularExpression('~data-criteria-filter="meets"[^>]*>(?:(?!</a>).)*>1<~s', $html);
    }

    public function test_an_unknown_filter_is_ignored(): void
    {
        $this->assertCount(5, $this->results($this->list(['criteria' => 'x', 'group' => ['a']])->getContent()));
    }

    public function test_the_filter_stays_when_the_page_changes(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->add("V-N{$i}", "1000{$i}", '2025-12-01', ['J209'], []);
        }

        $html = $this->list(['criteria' => 'not_met', 'group' => 'lung'])->getContent();
        $this->assertCount(50, $this->results($html));
        $this->assertMatchesRegularExpression('~data-next-page="[^"]*criteria=not_met[^"]*group=lung[^"]*page=2"~', $html);
        $this->assertCount(11, $this->results($this->list(['criteria' => 'not_met', 'group' => 'lung', 'page' => 2])->getContent()));
    }

    // ---- the window ----

    public function test_the_window_shows_each_item_with_the_words_it_was_read_from(): void
    {
        $html = $this->open('V-MISSING')->assertSee('Centor 2–3')->assertSee('seen exudative tonsillitis')->assertSee('ไอมีเสมหะ 2 วัน')
            ->assertSee('ไม่ได้บันทึก')->assertSee('6.7 วัน')->getContent();

        $this->assertStringContainsString('data-criteria-result="insufficient"', $html);
        $this->assertMatchesRegularExpression('~<svg[^>]*data-criteria-art[^>]*aria-hidden="true"~', $html);
        $this->assertGreaterThan(strpos($html, 'data-no-allergy'), strpos($html, 'data-criteria-card'));
        $this->assertLessThan(strpos($html, 'aria-label="โรค"'), strpos($html, 'data-criteria-card'));
    }

    public function test_the_window_and_the_list_agree(): void
    {
        foreach ($this->results($this->list()->getContent()) as $vn => $result) {
            $this->assertStringContainsString('data-criteria-result="'.$result.'"', $this->open($vn)->getContent(), $vn);
        }
    }

    public function test_a_visit_with_two_disease_groups_shows_the_deciding_one_and_folds_the_other(): void
    {
        $this->add('V-TWO', '000006', '2025-11-06', ['J209', 'H669'], ['pe' => 'bulging TM left']);

        $html = $this->open('V-TWO')->getContent();
        $this->assertMatchesRegularExpression('~data-criteria-result="meets".*<details[^>]*data-criteria-other.*หลอดลมอักเสบเฉียบพลัน~s', $html);
    }

    // ---- a draft until someone approves it ----

    public function test_the_criteria_are_called_a_draft_until_an_approval_date_is_set(): void
    {
        $this->list()->assertSee('เกณฑ์ฉบับร่าง');
        $this->open('V-NOT')->assertSee('เกณฑ์ฉบับร่าง');

        config(['rdu.criteria.KPI04.approved_on' => 'ยังไม่รับรอง']);   // not a date, so nobody approved anything
        $this->list()->assertSee('เกณฑ์ฉบับร่าง');

        config(['rdu.criteria.KPI04.approved_on' => '2027-01-15']);
        $this->list()->assertDontSee('เกณฑ์ฉบับร่าง')->assertSee('2027-01-15');
        $this->open('V-NOT')->assertDontSee('เกณฑ์ฉบับร่าง');
    }

    // ---- the other KPIs, and HOSxP saying no ----

    public function test_a_kpi_without_criteria_looks_as_it_did(): void
    {
        $this->assertStringNotContainsString('data-criteria', $this->list([], 'KPI05')->getContent());
        $this->assertStringNotContainsString('data-criteria', $this->open('V-NOT', 'KPI05')->getContent());
    }

    public function test_the_list_stays_whole_when_the_notes_cannot_be_read(): void
    {
        $this->notes = [];

        $html = $this->list()->assertSee('ประเมินไม่ได้')->assertSee('อ่านบันทึกของแพทย์จาก HOSxP ไม่ได้')->getContent();
        $this->assertSame(['V-MEETS', 'V-DROP', 'V-MISSING', 'V-RISK', 'V-NOT'], array_keys($this->results($html)));
        $this->open('V-NOT')->assertSee('ประเมินไม่ได้');
    }

    public function test_a_filter_in_the_address_does_not_empty_the_list_when_the_notes_cannot_be_read(): void
    {
        $this->notes = [];

        foreach ([['criteria' => 'not_met'], ['group' => 'ear']] as $query) {
            $html = $this->list($query)->assertSee('อ่านบันทึกของแพทย์จาก HOSxP ไม่ได้')->getContent();
            $this->assertCount(5, $this->results($html));
        }
    }

    public function test_a_part_that_cannot_be_read_is_named(): void
    {
        $this->notes['unreadable'] = ['ผลตรวจร่างกาย'];

        $this->list()->assertSee('อ่านไม่ได้บางส่วน')->assertSee('ผลตรวจร่างกาย');
    }

    // ---- what a doctor wrote stays in HOSxP ----

    public function test_nothing_written_in_the_notes_is_cached_logged_or_stored(): void
    {
        Log::spy();
        $this->notes['visits']['V-NOT']['pe'] = 'ข้อความลับเฉพาะ seen exudative tonsillitis';
        $this->list();
        $this->open('V-NOT');

        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('error');
        $this->assertStringNotContainsString('ข้อความลับเฉพาะ', json_encode(\DB::table('audit_logs')->get(), JSON_UNESCAPED_UNICODE));
        $store = (new \ReflectionProperty(Cache::getStore(), 'storage'))->getValue(Cache::getStore());
        $this->assertStringNotContainsString('ข้อความลับเฉพาะ', serialize($store));
    }

    public function test_the_notes_are_read_from_hosxp_each_time_in_one_call(): void
    {
        $source = \Mockery::mock(RduDataSourceInterface::class);
        $source->shouldReceive('getVisitNotes')->twice()->with(['A', 'B'])->andReturn(['visits' => [], 'unreadable' => []]);
        $service = new RduQueryService($source);

        $service->getVisitNotes(['A', 'B', 'A']);
        $service->getVisitNotes(['A', 'B']);
        $this->assertSame([], $service->getVisitNotes([]), 'an empty list asks HOSxP nothing');
    }
}
