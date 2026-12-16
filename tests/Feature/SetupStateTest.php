<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\SystemAdmin;
use App\Models\User;
use App\Services\SetupState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/** ADR 0006: who the system admins are, and whether the setup wizard is still open. */
class SetupStateTest extends TestCase
{
    use RefreshDatabase;

    private function state(): SetupState
    {
        return app(SetupState::class);
    }

    // ---- Is the setup finished? ----

    private function hosxpConfigFile(): string
    {
        return storage_path('app/private/config/rdu_database.json');
    }

    public function test_a_new_install_with_no_admins_is_not_set_up(): void
    {
        config(['rdu.settings_admins' => []]);
        $this->assertStringContainsString(sys_get_temp_dir(), $this->hosxpConfigFile());   // tests never touch the real storage
        @unlink($this->hosxpConfigFile());

        $this->assertFalse($this->state()->isComplete());
    }

    public function test_an_existing_install_with_env_admins_counts_as_set_up_and_its_admins_are_imported_once(): void
    {
        config(['rdu.settings_admins' => ['nuttapong', 'Pharma01']]);

        $this->assertTrue($this->state()->isComplete());
        $this->assertEqualsCanonicalizing(['nuttapong', 'pharma01'], SystemAdmin::pluck('username')->all());

        // Once imported the env list is history: removing an admin in the database sticks.
        SystemAdmin::where('username', 'pharma01')->delete();
        $this->app->forgetInstance(SetupState::class);

        $this->assertFalse(Gate::forUser(User::factory()->create(['username' => 'pharma01']))->allows('manage-settings'));
        $this->assertSame(['nuttapong'], SystemAdmin::pluck('username')->all());
    }

    public function test_an_install_that_already_has_a_hosxp_connection_counts_as_set_up_even_without_env_admins(): void
    {
        config(['rdu.settings_admins' => []]);
        $this->assertStringContainsString(sys_get_temp_dir(), $this->hosxpConfigFile());
        @mkdir(dirname($this->hosxpConfigFile()), 0700, true);
        file_put_contents($this->hosxpConfigFile(), '{}');

        try {
            $this->assertTrue($this->state()->isComplete());   // otherwise its existing users would be locked out by the wizard
        } finally {
            @unlink($this->hosxpConfigFile());
        }
    }

    public function test_a_connection_saved_by_the_wizard_does_not_close_it(): void
    {
        config(['rdu.settings_admins' => []]);
        $this->assertStringContainsString(sys_get_temp_dir(), $this->hosxpConfigFile());
        @unlink($this->hosxpConfigFile());
        $this->assertFalse($this->state()->isComplete());   // first look: nothing there, so it is a new install

        @mkdir(dirname($this->hosxpConfigFile()), 0700, true);
        file_put_contents($this->hosxpConfigFile(), '{}');
        $this->app->forgetInstance(SetupState::class);

        try {
            $this->assertFalse($this->state()->isComplete());   // the "legacy" look happens once only
        } finally {
            @unlink($this->hosxpConfigFile());
        }
    }

    public function test_reopening_the_wizard_ends_sessions_that_entered_before(): void
    {
        config(['rdu.settings_admins' => []]);
        $session = $this->app['session.store'];
        $this->state()->authorizeSession($session);
        $this->assertTrue($this->state()->sessionAuthorized($session));

        $this->state()->markComplete();
        $this->state()->reopen();

        $this->assertFalse($this->state()->sessionAuthorized($session));
    }

    public function test_marking_it_complete_and_reopening_it(): void
    {
        config(['rdu.settings_admins' => []]);

        $this->state()->markComplete();
        $this->assertTrue($this->state()->isComplete());

        $this->state()->reopen();
        $this->assertFalse($this->state()->isComplete());
    }

    // ---- The manage-settings gate ----

    public function test_a_database_admin_may_manage_settings_whatever_the_case_of_the_name(): void
    {
        config(['rdu.settings_admins' => []]);
        SystemAdmin::create(['username' => 'somchai']);

        $this->assertTrue(Gate::forUser(User::factory()->create(['username' => 'SomChai']))->allows('manage-settings'));
        $this->assertFalse(Gate::forUser(User::factory()->create(['username' => 'someone_else']))->allows('manage-settings'));
    }

    // ---- What opens the wizard: the facility's 5-digit code ----

    public function test_any_five_digit_code_opens_a_new_install(): void
    {
        Setting::forgetKeys(['facility.hospcode']);   // TestCase's drug code import also names a facility

        $this->assertTrue($this->state()->acceptsHospcode(' 11179 '));
        foreach (['', '1117', '111790', 'ABCDE', '11 79'] as $bad) {
            $this->assertFalse($this->state()->acceptsHospcode($bad), "'{$bad}'");
        }
    }

    public function test_once_a_facility_code_is_saved_only_that_one_is_accepted(): void
    {
        Setting::putValue('facility.hospcode', '11179');

        $this->assertTrue($this->state()->acceptsHospcode('11179'));
        $this->assertFalse($this->state()->acceptsHospcode('10716'));
    }

    public function test_reopening_asks_for_the_same_code_even_if_the_facility_page_has_none(): void
    {
        config(['rdu.settings_admins' => []]);
        Setting::forgetKeys(['facility.hospcode']);
        $this->state()->authorizeSession($this->app['session.store'], '11179');
        $this->state()->markComplete();   // finished without filling in the facility step

        $this->state()->reopen();

        $this->assertTrue($this->state()->acceptsHospcode('11179'));
        $this->assertFalse($this->state()->acceptsHospcode('10716'));
    }
}
