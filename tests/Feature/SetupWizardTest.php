<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\SystemAdmin;
use App\Models\User;
use App\Services\DatabaseConfigService;
use App\Services\FacilityProfileService;
use App\Services\HisAuthService;
use App\Services\HosxpSetupProbe;
use App\Services\SetupState;
use App\View\SetupSteps;
use Database\Seeders\RduIndicatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The setup wizard from the facility code to the last step (ADR 0006, CONTEXT.md "ตัวช่วยติดตั้ง"). */
class SetupWizardTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RduIndicatorSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rdu.settings_admins' => []]);          // a brand-new install
        Setting::forgetKeys(FacilityProfileService::KEYS);   // TestCase's drug code import also names a facility
        app(FacilityProfileService::class)->flush();

        $path = storage_path('app/private/config/rdu_database.json');
        if (file_exists($path)) {
            unlink($path);                              // the temp test storage, never the real one
        }
        $this->assertFalse(app(SetupState::class)->isComplete());   // the first look, as on a real first visit
    }

    private function enterWithCode(): static
    {
        $this->post(route('setup.code'), ['code' => '11179', 'confirmed' => '1'])->assertRedirect(route('setup.index'));

        return $this;
    }

    private function hosxpConfigured(): void
    {
        app(DatabaseConfigService::class)->save([
            'host' => '10.0.0.5', 'port' => 5432, 'database' => 'hosxp', 'schema' => 'public',
            'username' => 'rdu_readonly', 'password' => 'secret',
        ]);
    }

    private function fakeProbe(array $access = [], array $officers = []): void
    {
        $this->mock(HosxpSetupProbe::class, function ($mock) use ($access, $officers) {
            $mock->shouldReceive('tableAccess')->andReturn($access);
            $mock->shouldReceive('looksLikeHosxp')->andReturn(true);
            $mock->shouldReceive('officers')->andReturnUsing(fn ($q) => array_values(array_filter($officers, fn ($o) => stripos($o['username'].$o['name'], $q) !== false)));
            $mock->shouldReceive('officer')->andReturnUsing(fn ($u) => collect($officers)->first(fn ($o) => strtolower($o['username']) === strtolower($u)));
        });
    }

    /** The first admin signs in with their HOSxP password. */
    private function hosxpLogin(string $username, string $password, ?User $as = null): void
    {
        $user = $as ?? User::factory()->create(['username' => $username]);
        $this->mock(HisAuthService::class, function ($mock) use ($username, $password, $user) {
            $mock->shouldReceive('isAvailable')->andReturn(true);
            $mock->shouldReceive('attempt')->andReturnUsing(fn ($u, $p) => (strtolower($u) === strtolower($username) && $p === $password) ? $user : null);
        });
    }

    // ---- Before the code ----

    public function test_a_guest_is_sent_to_the_wizard_until_the_setup_is_finished(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('setup.index'));
        $this->get('/')->assertRedirect();
        $this->get(route('login'))->assertOk();
    }

    public function test_the_login_page_still_opens_when_the_app_database_cannot_be_read(): void
    {
        \Illuminate\Support\Facades\Schema::drop('settings');

        $this->get(route('login'))->assertOk();
    }

    public function test_the_wizard_asks_for_the_facility_code(): void
    {
        $this->get(route('setup.index'))->assertOk()->assertSee('รหัสสถานบริการ')->assertDontSee('รหัสติดตั้ง');
    }

    public function test_a_code_is_first_answered_with_the_facility_name_to_confirm(): void
    {
        $this->from(route('setup.index'))->post(route('setup.code'), ['code' => '11179'])
            ->assertRedirect(route('setup.index'))->assertSessionHas('foundFacility');

        $this->get(route('setup.index'))->assertSee('data-found-facility', false)->assertSee('โรงพยาบาลเชียงกลาง')->assertSee('น่าน');
        // Nothing is opened until it is confirmed.
        $this->get(route('setup.permissions'))->assertRedirect(route('setup.index'));
    }

    public function test_a_code_that_is_not_in_the_list_can_still_be_confirmed(): void
    {
        $this->from(route('setup.index'))->followingRedirects()->post(route('setup.code'), ['code' => '99999'])
            ->assertSee('ไม่พบชื่อสถานบริการ');

        $this->post(route('setup.code'), ['code' => '99999', 'confirmed' => '1'])->assertRedirect(route('setup.index'));
        $this->get(route('setup.index'))->assertSee('เชื่อมฐานข้อมูล HOSxP');
    }

    public function test_something_that_is_not_a_facility_code_opens_nothing(): void
    {
        foreach (['', 'AAAA-AAAA', '123'] as $code) {
            $this->from(route('setup.index'))->post(route('setup.code'), ['code' => $code, 'confirmed' => '1'])->assertSessionHasErrors('code');
        }

        $this->get(route('setup.permissions'))->assertRedirect(route('setup.index'));
        $this->get(route('admin.database.show'))->assertRedirect(route('setup.index'));   // closed until a code is entered
    }

    public function test_the_facility_step_is_already_filled_in_from_the_code(): void
    {
        $this->enterWithCode();
        $this->hosxpConfigured();
        SystemAdmin::create(['username' => 'somchai']);

        $this->actingAs(User::factory()->create(['username' => 'somchai']))->get(route('admin.facility.show'))->assertOk()
            ->assertSee('value="โรงพยาบาลเชียงกลาง"', false)->assertSee('value="รพ.เชียงกลาง"', false)
            ->assertSee('value="11179"', false)->assertSee('<option value="55" selected', false);
    }

    public function test_the_drug_code_step_points_to_choosing_who_may_set_the_codes(): void
    {
        $this->hosxpConfigured();
        $admin = User::factory()->create(['username' => 'somchai']);
        SystemAdmin::create(['username' => 'somchai']);

        $this->actingAs($admin)->get(route('setup.index'))->assertSee(route('admin.drug-code-editors.index'), false);
    }

    public function test_choosing_admins_is_rate_limited_because_it_checks_a_password(): void
    {
        $this->hosxpConfigured();
        $this->enterWithCode();
        $this->fakeProbe();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('setup.admins.save'), ['admins' => ['nobody'], 'password' => 'x'])->assertStatus(302);
        }
        $this->post(route('setup.admins.save'), ['admins' => ['nobody'], 'password' => 'x'])->assertStatus(429);
    }

    public function test_codes_are_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('setup.code'), ['code' => '1']);
        }

        $this->post(route('setup.code'), ['code' => '11179', 'confirmed' => '1'])->assertStatus(429);
    }

    // ---- With the code ----

    public function test_the_right_code_shows_the_steps(): void
    {
        $this->enterWithCode()->get(route('setup.index'))->assertOk()
            ->assertSee('เชื่อมฐานข้อมูล HOSxP')->assertSee('ตรวจสิทธิ์ตาราง')->assertSee('ผู้ดูแลระบบ')
            ->assertSee('ข้อมูลสถานบริการ')->assertSee('ชุดรหัสยา');
    }

    public function test_the_database_step_works_with_the_code_and_returns_to_the_wizard(): void
    {
        $this->enterWithCode();

        $this->get(route('admin.database.show'))->assertOk();
        $this->post(route('admin.database.update'), [
            'host' => '10.0.0.5', 'port' => 5432, 'database' => 'hosxp', 'schema' => 'public',
            'username' => 'rdu_readonly', 'password' => 'secret',
        ])->assertRedirect(route('setup.index'));

        $this->assertTrue(app(DatabaseConfigService::class)->hasConfig());
    }

    public function test_the_permission_step_needs_the_database_first(): void
    {
        $this->enterWithCode()->get(route('setup.permissions'))->assertRedirect(route('admin.database.show'));
    }

    public function test_the_permission_step_lists_what_is_missing_and_the_grant_for_the_dba(): void
    {
        $this->hosxpConfigured();
        $this->fakeProbe([
            ['table' => 'patient', 'scope' => 'ตัวชี้วัดทุกตัว', 'status' => 'ok'],
            ['table' => 'ward', 'scope' => 'KPI03 (หอผู้ป่วย)', 'status' => 'denied'],
            ['table' => 'lab_order', 'scope' => 'KPI10 (ผล eGFR)', 'status' => 'missing'],
        ]);

        $this->enterWithCode()->get(route('setup.permissions'))->assertOk()
            ->assertSee('KPI03 (หอผู้ป่วย)')
            ->assertSee('GRANT SELECT ON public.lab_order, public.ward TO rdu_readonly;', false)
            ->assertDontSee('secret');
    }

    public function test_the_permission_step_says_so_when_the_database_is_not_hosxp(): void
    {
        $this->hosxpConfigured();
        $this->mock(HosxpSetupProbe::class, function ($mock) {
            $mock->shouldReceive('tableAccess')->andReturn([['table' => 'patient', 'scope' => 'x', 'status' => 'missing']]);
            $mock->shouldReceive('looksLikeHosxp')->andReturn(false);
        });

        $this->enterWithCode()->get(route('setup.permissions'))->assertOk()->assertSee('ไม่ใช่ฐานข้อมูล HOSxP');
    }

    // ---- Admins ----

    public function test_an_officer_search_that_cannot_read_hosxp_says_why_instead_of_failing_silently(): void
    {
        $this->hosxpConfigured();
        $this->mock(HosxpSetupProbe::class, function ($mock) {
            $mock->shouldReceive('officers')->andThrow(new \RuntimeException('SQLSTATE[42501]: permission denied for table officer'));
        });

        $response = $this->enterWithCode()->getJson(route('setup.officers', ['q' => 'som']));

        $response->assertStatus(503)->assertJsonPath('error', fn ($m) => str_contains($m, 'officer') && ! str_contains($m, 'SQLSTATE'));
    }

    public function test_an_unrecognised_officer_search_failure_carries_its_technical_reason(): void
    {
        $this->hosxpConfigured();
        $this->mock(HosxpSetupProbe::class, function ($mock) {
            $mock->shouldReceive('officers')->andThrow(new \RuntimeException('SQLSTATE[HY093]: Invalid parameter number'));
        });

        $this->enterWithCode()->getJson(route('setup.officers', ['q' => 'som']))
            ->assertStatus(503)->assertJsonPath('error', fn ($m) => str_contains($m, 'Invalid parameter number') && ! str_contains($m, 'ตรวจการตั้งค่าที่ขั้นที่ 1'));
    }

    public function test_saving_admins_when_the_officer_table_cannot_be_read_shows_a_message_not_a_500(): void
    {
        $this->hosxpConfigured();
        $this->mock(HosxpSetupProbe::class, function ($mock) {
            $mock->shouldReceive('officer')->andThrow(new \RuntimeException('permission denied'));
        });

        $this->enterWithCode()->from(route('setup.admins'))
            ->post(route('setup.admins.save'), ['admins' => ['somchai'], 'password' => 'x'])
            ->assertRedirect(route('setup.admins'))->assertSessionHasErrors('admins');
    }

    public function test_officers_are_searched_by_term(): void
    {
        $this->hosxpConfigured();
        $this->fakeProbe(officers: [['username' => 'somchai', 'name' => 'สมชาย ใจดี'], ['username' => 'nurse1', 'name' => 'พยาบาล']]);

        $this->enterWithCode()->getJson(route('setup.officers', ['q' => 'somch']))
            ->assertOk()->assertExactJson([['username' => 'somchai', 'name' => 'สมชาย ใจดี']]);
    }

    public function test_choosing_admins_needs_the_first_admin_to_prove_their_password(): void
    {
        $this->hosxpConfigured();
        $this->fakeProbe(officers: [['username' => 'somchai', 'name' => 'สมชาย'], ['username' => 'pharma1', 'name' => 'เภสัช']]);
        $this->hosxpLogin('somchai', 'right-password');

        $this->enterWithCode()->post(route('setup.admins.save'), ['admins' => ['somchai', 'pharma1'], 'password' => 'wrong'])
            ->assertSessionHasErrors('password');

        $this->assertSame(0, SystemAdmin::count());
        $this->assertGuest();
    }

    public function test_the_first_admin_is_signed_in_and_the_chosen_admins_are_saved(): void
    {
        $this->hosxpConfigured();
        $this->fakeProbe(officers: [['username' => 'somchai', 'name' => 'สมชาย'], ['username' => 'Pharma1', 'name' => 'เภสัช']]);
        $this->hosxpLogin('somchai', 'right-password');

        $this->enterWithCode()->post(route('setup.admins.save'), ['admins' => ['somchai', 'Pharma1'], 'password' => 'right-password'])
            ->assertRedirect(route('setup.index'));

        $this->assertEqualsCanonicalizing(['somchai', 'pharma1'], SystemAdmin::pluck('username')->all());
        $this->assertAuthenticated();
        $this->assertSame('somchai', auth()->user()->username);
    }

    public function test_an_unknown_officer_and_an_empty_choice_are_refused(): void
    {
        $this->hosxpConfigured();
        $this->fakeProbe(officers: [['username' => 'somchai', 'name' => 'สมชาย']]);
        $this->hosxpLogin('somchai', 'pw');
        $this->enterWithCode();

        $this->post(route('setup.admins.save'), ['admins' => [], 'password' => 'pw'])->assertSessionHasErrors('admins');
        $this->post(route('setup.admins.save'), ['admins' => ['somchai', 'ghost'], 'password' => 'pw'])->assertSessionHasErrors('admins.1');

        $this->assertSame(0, SystemAdmin::count());
    }

    // ---- While it is open ----

    public function test_a_signed_in_admin_can_use_the_wizard_without_the_code_and_the_other_admin_pages(): void
    {
        SystemAdmin::create(['username' => 'somchai']);
        $admin = User::factory()->create(['username' => 'somchai']);

        $this->actingAs($admin)->get(route('setup.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.facility.show'))->assertOk();
        $this->actingAs($admin)->get(route('drug-code-sets.index'))->assertOk();
    }

    public function test_a_signed_in_user_who_is_not_an_admin_is_told_the_system_is_being_set_up(): void
    {
        SystemAdmin::create(['username' => 'somchai']);

        $this->actingAs(User::factory()->create(['username' => 'someone']))->get(route('dashboard'))
            ->assertStatus(503)->assertSee('กำลังตั้งค่า');
    }

    public function test_an_admin_who_signs_in_while_the_wizard_is_open_goes_back_to_it(): void
    {
        SystemAdmin::create(['username' => 'somchai']);
        User::factory()->create(['username' => 'somchai', 'password' => 'pw-12345']);

        $this->post(route('login'), ['username' => 'somchai', 'password' => 'pw-12345'])->assertRedirect(route('setup.index'));
    }

    // ---- Finishing ----

    public function test_the_wizard_cannot_be_finished_without_an_admin_signed_in(): void
    {
        $this->enterWithCode()->post(route('setup.finish'))->assertRedirect(route('setup.index'))->assertSessionHasErrors('finish');

        $this->assertFalse(app(SetupState::class)->isComplete());
    }

    public function test_finishing_closes_the_wizard_for_good_and_opens_the_dashboard(): void
    {
        SystemAdmin::create(['username' => 'somchai']);
        $admin = User::factory()->create(['username' => 'somchai']);

        $this->actingAs($admin)->post(route('setup.finish'))->assertRedirect(route('dashboard'));

        $this->assertTrue(app(SetupState::class)->isComplete());
        $this->actingAs($admin)->get(route('setup.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->actingAs(User::factory()->create(['username' => 'someone']))->get(route('dashboard'))->assertOk();
    }

    public function test_once_finished_the_code_no_longer_opens_anything(): void
    {
        app(SetupState::class)->markComplete();

        $this->post(route('setup.code'), ['code' => '11179'])->assertNotFound();
        $this->get(route('admin.database.show'))->assertRedirect(route('login'));
    }

    // ---- the step list beside every wizard page (docs/mockups/setup-wizard.html, design b) ----

    public function test_wizard_pages_show_the_steps_and_mark_the_current_one(): void
    {
        $html = $this->enterWithCode()->get(route('admin.database.show'))->assertOk()
            ->assertSee('data-setup-steps', false)->getContent();

        $this->assertSame(1, substr_count($html, 'aria-current="step"'));
        $this->assertMatchesRegularExpression('#aria-current="step"[^>]*>\s*<b[^>]*>1</b>#', $html);
    }

    public function test_the_code_page_shows_the_steps_without_links_or_progress(): void
    {
        $this->get(route('setup.index'))->assertOk()
            ->assertSee('data-setup-steps', false)
            ->assertDontSee('href="'.route('admin.database.show').'"', false)
            ->assertDontSee('aria-current="step"', false);
    }

    // ---- Step 2 is ticked once every table reads ----

    private function tablesStep(): array
    {
        return app(SetupSteps::class)->all()[1];
    }

    public function test_the_permission_step_is_ticked_once_every_table_reads(): void
    {
        $this->hosxpConfigured();
        $this->fakeProbe([['table' => 'patient', 'scope' => 'x', 'status' => 'ok']]);
        $this->enterWithCode();
        $this->assertFalse($this->tablesStep()['done'], 'not looked at yet');

        $html = $this->get(route('setup.permissions'))->assertOk()->getContent();

        $this->assertTrue($this->tablesStep()['done']);
        $this->assertStringContainsString('ตรวจสิทธิ์ตาราง<span class="sr-only"> เสร็จแล้ว', $html);
        $this->assertStringContainsString('✓', $this->get(route('setup.index'))->getContent());
    }

    public function test_the_tick_goes_when_a_table_stops_reading_or_the_connection_changes(): void
    {
        $this->hosxpConfigured();
        $this->enterWithCode();
        // One probe for the whole test (the route keeps its controller): readable first, refused the second time.
        $this->mock(HosxpSetupProbe::class, function ($mock) {
            $row = ['table' => 'patient', 'scope' => 'x'];
            $mock->shouldReceive('tableAccess')->andReturn([$row + ['status' => 'ok']], [$row + ['status' => 'denied']]);
            $mock->shouldReceive('looksLikeHosxp')->andReturn(true);
        });
        $this->get(route('setup.permissions'));

        app(DatabaseConfigService::class)->save([
            'host' => '10.0.0.9', 'port' => 5432, 'database' => 'hosxp', 'schema' => 'public',
            'username' => 'rdu_readonly', 'password' => 'secret',
        ]);
        $this->assertFalse($this->tablesStep()['done'], 'another server has not been checked');

        $this->get(route('setup.permissions'));
        $this->assertFalse($this->tablesStep()['done']);
    }
}
