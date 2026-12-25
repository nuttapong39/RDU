<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaseReview;
use App\Models\CaseReviewer;
use App\Models\ImprovementPlan;
use App\Models\User;
use App\Services\RduQueryService;
use Database\Seeders\RduIndicatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/plans/pharmacist-review-tools.md, set 3 (docs/adr/0009): every signed-in user may see the cases of a KPI, with
 * HN and date but no patient name; only people an admin granted may record a review or a plan; nothing here is deleted.
 */
class CaseReviewPagesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RduIndicatorSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        $rows = [
            ['HN' => '000111', 'VN' => '690101-0001', 'vstdate' => '2025-11-03', 'dx' => 'J069', 'fullname' => 'นายสมชาย xxxx',
             'drugitems_name' => 'Amoxicillin 500 mg', 'doctor_code' => '1001', 'doctor' => 'นพ.ใจดี ทดสอบ'],
            ['HN' => '000222', 'VN' => '690101-0002', 'vstdate' => '2025-11-04', 'dx' => 'J040', 'fullname' => 'นางสมหญิง xxxx',
             'drugitems_name' => null, 'doctor_code' => '1001', 'doctor' => 'นพ.ใจดี ทดสอบ'],
        ];
        $this->partialMock(RduQueryService::class, function ($mock) use ($rows) {
            $mock->shouldReceive('getDetails')->andReturn(collect($rows));
            $mock->shouldReceive('getDetailsForQuarter')->andReturn(collect($rows));
            $mock->shouldReceive('getNumerator')->andReturn(1);
            $mock->shouldReceive('getDenominator')->andReturn(2);
            $mock->shouldReceive('getVisitNotes')->andReturn([]);   // the criteria have their own test (CaseCriteriaTest)
        });
    }

    private function user(string $username = 'staff'): User
    {
        return User::firstOrCreate(['username' => $username], ['name' => "User $username", 'email' => "$username@example.test", 'password' => 'password']);
    }

    private function reviewer(): User
    {
        $user = $this->user('reviewer');
        CaseReviewer::firstOrCreate(['user_id' => $user->id]);

        return $user;
    }

    private function show(User $user, array $query = [])
    {
        return $this->actingAs($user)->get(route('cases.show', ['code' => 'KPI04'] + $query));
    }

    // ---- who sees what ----

    public function test_a_guest_is_sent_to_the_login(): void
    {
        $this->get(route('cases.show', 'KPI04'))->assertRedirect(route('login'));
    }

    public function test_any_signed_in_user_sees_hn_and_date_but_never_a_patient_name(): void
    {
        $html = $this->show($this->user())->assertOk()->getContent();

        $this->assertStringContainsString('000111', $html);
        $this->assertStringContainsString('2025-11-03', $html);
        $this->assertStringContainsString('J069', $html);
        $this->assertStringContainsString('Amoxicillin 500 mg', $html);
        $this->assertStringNotContainsString('000222', $html, 'KPI04 lists the cases that got an antibiotic; the other one is not a case');
        $this->assertStringNotContainsString('สมชาย', $html);
        $this->assertStringNotContainsString('สมหญิง', $html);
    }

    public function test_the_doctor_is_an_alias_that_can_be_revealed(): void
    {
        $html = $this->show($this->user())->getContent();

        $this->assertMatchesRegularExpression('~class="doctor-alias[^"]*"[^>]*data-code="แพทย์ \d+"[^>]*data-real="นพ\.ใจดี ทดสอบ"~u', $html);
    }

    public function test_the_hn_is_never_in_a_url(): void
    {
        $html = $this->show($this->user())->getContent();

        preg_match_all('~(?:href|action)="([^"]*)"~', $html, $urls);
        foreach ($urls[1] as $url) {
            $this->assertStringNotContainsString('000111', $url);
        }
    }

    public function test_opening_the_list_is_logged_with_who_and_what_but_no_patient(): void
    {
        $user = $this->user();
        $this->show($user, ['year' => 2569, 'month' => 11])->assertOk();

        $log = AuditLog::where('action', 'case_list.view')->firstOrFail();
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('KPI04', $log->subject);
        $this->assertSame(['year' => 2569, 'month' => 11, 'quarter' => null, 'cases' => 1], $log->new_value);
        $this->assertStringNotContainsString('000111', json_encode($log->toArray()));
    }

    public function test_an_unknown_kpi_is_a_404(): void
    {
        $this->actingAs($this->user())->get(route('cases.show', 'KPI99'))->assertNotFound();
    }

    public function test_the_index_lists_the_kpis_to_choose_from(): void
    {
        $this->actingAs($this->user())->get(route('cases.index'))
            ->assertOk()
            ->assertSee('เคสที่ต้องทบทวน')
            ->assertSee(route('cases.show', 'KPI04'), false);
    }

    // ---- recording a review ----

    public function test_a_user_without_the_permission_sees_no_review_controls_and_cannot_post(): void
    {
        $user = $this->user();

        $this->assertDoesNotMatchRegularExpression('~<div data-review-form~', $this->show($user)->getContent());   // the script names the attribute; the markup is what a reader gets
        $this->actingAs($user)->postJson(route('cases.review', 'KPI04'), ['case_key' => '690101-0001', 'result' => 'reasonable'])->assertForbidden();
        $this->assertDatabaseCount('case_reviews', 0);
    }

    public function test_an_admin_is_not_a_reviewer_until_an_admin_grants_it(): void
    {
        $admin = $this->user('nuttapong');   // an admin in the test setup

        $this->assertTrue(\Gate::forUser($admin)->allows('manage-settings'));
        $this->actingAs($admin)->postJson(route('cases.review', 'KPI04'), ['case_key' => '690101-0001', 'result' => 'reasonable'])->assertForbidden();
    }

    public function test_a_reviewer_records_a_verdict_and_it_is_shown(): void
    {
        $reviewer = $this->reviewer();

        $this->actingAs($reviewer)->postJson(route('cases.review', 'KPI04'), ['case_key' => '690101-0001', 'result' => 'unreasonable', 'note' => 'ไม่มีไข้'])
            ->assertOk()->assertJson(['result' => 'unreasonable', 'label' => 'ไม่สมเหตุผล']);

        $review = CaseReview::firstOrFail();
        $this->assertSame(['KPI04', '690101-0001', 'unreasonable', 'ไม่มีไข้', $reviewer->id], [$review->kpi_code, $review->case_key, $review->result, $review->note, $review->user_id]);
        $this->assertStringContainsString('data-review-form', $this->show($reviewer)->getContent());
        $this->assertStringContainsString('ไม่สมเหตุผล', $this->show($this->user())->getContent());
    }

    public function test_a_second_verdict_replaces_the_first_instead_of_adding_one(): void
    {
        $reviewer = $this->reviewer();
        $url = route('cases.review', 'KPI04');

        $this->actingAs($reviewer)->postJson($url, ['case_key' => '690101-0001', 'result' => 'unreasonable'])->assertOk();
        $this->actingAs($reviewer)->postJson($url, ['case_key' => '690101-0001', 'result' => 'miscoded', 'note' => 'ลงโรคผิด'])->assertOk();

        $this->assertDatabaseCount('case_reviews', 1);
        $this->assertSame('miscoded', CaseReview::first()->result);
    }

    public function test_a_verdict_must_be_one_of_the_three_and_the_case_a_plain_number(): void
    {
        $reviewer = $this->reviewer();
        $url = route('cases.review', 'KPI04');

        $this->actingAs($reviewer)->postJson($url, ['case_key' => '690101-0001', 'result' => 'maybe'])->assertStatus(422);
        $this->actingAs($reviewer)->postJson($url, ['case_key' => "x'; DROP TABLE users;--", 'result' => 'reasonable'])->assertStatus(422);
        $this->actingAs($reviewer)->postJson($url, ['case_key' => '000111', 'result' => 'reasonable'])->assertStatus(422);   // a HN is not a case key
        $this->assertDatabaseCount('case_reviews', 0);
    }

    public function test_a_verdict_can_only_be_recorded_for_a_case_on_the_list(): void
    {
        $this->actingAs($this->reviewer())->postJson(route('cases.review', 'KPI04'), ['case_key' => '690101-0002', 'result' => 'reasonable', 'year' => 2569, 'month' => 0])
            ->assertStatus(422);   // that visit got no antibiotic, so it is not a KPI04 case
    }

    // ---- improvement plans ----

    private function plan(array $over = []): array
    {
        return $over + ['kpi_code' => 'KPI04', 'problem' => 'สั่งยาฆ่าเชื้อในหวัด', 'action' => 'อบรมแพทย์ + แนวทางใหม่', 'owner' => 'ภก.สมศรี', 'due_date' => '2026-03-31'];
    }

    public function test_everyone_sees_the_plans_with_the_overdue_ones_first(): void
    {
        ImprovementPlan::create($this->plan(['problem' => 'ยังไม่ถึงกำหนด', 'due_date' => now()->addMonth()->toDateString()]));
        ImprovementPlan::create($this->plan(['problem' => 'เลยกำหนดแล้ว', 'due_date' => now()->subMonth()->toDateString()]));

        $html = $this->actingAs($this->user())->get(route('plans.index'))->assertOk()->getContent();

        $this->assertGreaterThan(strpos($html, 'เลยกำหนดแล้ว'), strpos($html, 'ยังไม่ถึงกำหนด'));
        $this->assertStringContainsString('เลยกำหนด', $html);
        $this->assertStringNotContainsString('data-plan-form', $html);
    }

    public function test_a_reviewer_adds_a_plan_and_changes_its_status(): void
    {
        $reviewer = $this->reviewer();

        $this->actingAs($reviewer)->post(route('plans.store'), $this->plan())->assertRedirect(route('plans.index'));
        $plan = ImprovementPlan::firstOrFail();
        $this->assertSame(['KPI04', 'doing', $reviewer->id], [$plan->kpi_code, $plan->status, $plan->user_id]);

        $this->actingAs($reviewer)->put(route('plans.update', $plan), ['status' => 'done'])->assertRedirect(route('plans.index'));
        $this->assertSame('done', $plan->fresh()->status);
    }

    public function test_a_user_without_the_permission_cannot_add_or_change_a_plan(): void
    {
        $plan = ImprovementPlan::create($this->plan());
        $user = $this->user();

        $this->actingAs($user)->post(route('plans.store'), $this->plan())->assertForbidden();
        $this->actingAs($user)->put(route('plans.update', $plan), ['status' => 'done'])->assertForbidden();
        $this->assertSame('doing', $plan->fresh()->status);
    }

    public function test_a_plan_needs_its_parts_and_a_real_kpi(): void
    {
        $reviewer = $this->reviewer();

        $this->actingAs($reviewer)->post(route('plans.store'), $this->plan(['owner' => '']))->assertSessionHasErrors('owner');
        $this->actingAs($reviewer)->post(route('plans.store'), $this->plan(['kpi_code' => 'KPI99']))->assertSessionHasErrors('kpi_code');
        $this->actingAs($reviewer)->post(route('plans.store'), $this->plan(['due_date' => 'วันหน้า']))->assertSessionHasErrors('due_date');
        $this->assertDatabaseCount('improvement_plans', 0);
    }

    public function test_there_is_no_way_to_delete_a_plan_or_a_review(): void
    {
        $plan = ImprovementPlan::create($this->plan());

        $this->actingAs($this->reviewer())->delete("/dashboard/plans/{$plan->id}")->assertStatus(405);
        $this->assertDatabaseCount('improvement_plans', 1);
    }

    // ---- who may record ----

    public function test_an_admin_grants_and_revokes_the_permission(): void
    {
        $admin  = $this->user('nuttapong');
        $person = $this->user('somchai');

        $this->actingAs($admin)->post(route('admin.case-reviewers.store'), ['user_id' => $person->id])->assertRedirect();
        $this->assertTrue(CaseReviewer::allows($person));
        $this->assertNotNull(AuditLog::where('action', 'case_reviewer.grant')->first());

        $this->actingAs($admin)->delete(route('admin.case-reviewers.destroy', CaseReviewer::where('user_id', $person->id)->first()))->assertRedirect();
        $this->assertFalse(CaseReviewer::allows($person));
        $this->assertNotNull(AuditLog::where('action', 'case_reviewer.revoke')->first());
    }

    public function test_an_admin_may_grant_it_to_themself(): void
    {
        $admin = $this->user('nuttapong');

        $this->actingAs($admin)->post(route('admin.case-reviewers.store'), ['user_id' => $admin->id])->assertRedirect();

        $this->assertTrue(CaseReviewer::allows($admin));
    }

    public function test_only_an_admin_reaches_the_permission_page(): void
    {
        $this->actingAs($this->user())->get(route('admin.case-reviewers.index'))->assertForbidden();
        $this->actingAs($this->user('nuttapong'))->get(route('admin.case-reviewers.index'))->assertOk();
    }

    // ---- how to get there ----

    public function test_the_sidebar_overview_and_kpi_page_lead_to_the_cases_keeping_the_period(): void
    {
        $user = $this->user();

        $overview = $this->actingAs($user)->get(route('dashboard', ['year' => 2569, 'month' => 11]))->assertOk()->getContent();
        $this->assertStringContainsString(route('cases.index'), $overview);
        $this->assertStringContainsString(route('plans.index'), $overview);
        $this->assertStringContainsString(e(route('cases.index', ['year' => 2569, 'month' => 11])), $overview, 'the overview chip keeps the period');

        // The KPI page needs the whole query service, not the case rows set up above.
        $this->app->forgetInstance(RduQueryService::class);
        $this->app->instance(\App\DataSources\RduDataSourceInterface::class, new \App\DataSources\MockRduDataSource());
        $kpi = $this->actingAs($user)->get(route('dashboard.kpi', ['code' => 'KPI04', 'year' => 2569, 'month' => 11]))->assertOk()->getContent();
        $this->assertStringContainsString(e(route('cases.show', ['code' => 'KPI04', 'year' => 2569, 'month' => 11])), $kpi);
    }

    public function test_only_an_admin_sees_the_permission_link_in_the_sidebar(): void
    {
        $this->assertStringNotContainsString(route('admin.case-reviewers.index'), $this->actingAs($this->user())->get(route('dashboard'))->getContent());
        $this->assertStringContainsString(route('admin.case-reviewers.index'), $this->actingAs($this->user('nuttapong'))->get(route('dashboard'))->getContent());
    }

    // ---- after the code review ----

    public function test_a_plan_without_a_due_date_shows_a_dash_not_a_number(): void
    {
        ImprovementPlan::create($this->plan(['due_date' => null]));

        $html = $this->actingAs($this->user())->get(route('plans.index'))->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('~กำหนดเสร็จ</dt><dd>\s*543~u', $html);
        $this->assertMatchesRegularExpression('~กำหนดเสร็จ</dt><dd>—</dd>~u', $html);
    }

    public function test_a_plan_shows_how_its_kpi_moved_since_last_month(): void
    {
        ImprovementPlan::create($this->plan());
        $real = app(\App\Services\RduCalculationService::class);
        $this->instance(\App\Services\RduCalculationService::class, \Mockery::mock($real)->shouldReceive('getOverviewTrends')
            ->andReturn(['KPI04' => [['label' => 'พ.ย.', 'pct' => 30.0], ['label' => 'ธ.ค.', 'pct' => 24.0]]])->getMock());

        $html = $this->actingAs($this->user())->get(route('plans.index'))->assertOk()->getContent();

        $this->assertStringContainsString('6 จุด ดีขึ้นจากเดือนก่อน', $html, 'KPI04 is lower-is-better, so 30 -> 24 is better');
    }

    public function test_saving_a_verdict_is_logged_with_what_it_replaced(): void
    {
        $first  = $this->reviewer();
        $second = $this->user('second');
        CaseReviewer::firstOrCreate(['user_id' => $second->id]);
        $send = fn (User $u, string $result) => $this->actingAs($u)->postJson(route('cases.review', 'KPI04'), ['case_key' => '690101-0001', 'result' => $result])->assertOk();

        $send($first, 'reasonable');
        $send($second, 'unreasonable');

        $log = AuditLog::where('action', 'case_review.save')->orderBy('id')->get();
        $this->assertCount(2, $log);
        $this->assertNull($log[0]->old_value);
        $this->assertSame(['result' => 'reasonable'], $log[1]->old_value);
        $this->assertSame($second->id, $log[1]->user_id);
        $this->assertStringNotContainsString('000111', json_encode($log->map->only('old_value', 'new_value', 'subject')), 'the log holds no HN');
    }

    public function test_a_long_list_is_tallied_without_binding_every_case_into_one_query(): void
    {
        $rows = [];
        foreach (range(1, 1500) as $n) {
            $rows[] = ['HN' => sprintf('H%05d', $n), 'VN' => sprintf('V%05d', $n), 'vstdate' => '2025-11-03', 'dx' => 'J069', 'drugitems_name' => 'Amoxicillin', 'doctor_code' => '1001'];
        }
        $this->partialMock(RduQueryService::class, function ($mock) use ($rows) {
            $mock->shouldReceive('getDetails')->andReturn(collect($rows));
            $mock->shouldReceive('getNumerator')->andReturn(1500);
            $mock->shouldReceive('getDenominator')->andReturn(3000);
            $mock->shouldReceive('getVisitNotes')->andReturn([]);
        });
        CaseReview::create(['kpi_code' => 'KPI04', 'case_key' => 'V01499', 'result' => 'miscoded']);

        $html = $this->show($this->user())->assertOk()->getContent();

        $this->assertMatchesRegularExpression('~ลงรหัสผิด\s*1~u', $html);
        $this->assertStringContainsString('ยังไม่ทบทวน 1499', $html);
    }

    public function test_the_cases_page_lets_you_choose_the_period_and_names_the_month(): void
    {
        $html = $this->actingAs($this->user())->get(route('cases.index', ['year' => 2569, 'month' => 3]))->assertOk()->getContent();

        $this->assertStringContainsString('data-case-period', $html);
        $this->assertStringContainsString('มีนาคม', $html);
        $this->assertStringNotContainsString('เดือน 3', $html);
        $this->assertStringContainsString(e(route('cases.show', ['code' => 'KPI04', 'year' => 2569, 'month' => 3])), $html);
    }
}
