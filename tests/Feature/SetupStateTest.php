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

    private function codeFile(): string
    {
        return storage_path('app/private/config/setup-code.txt');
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

    public function test_a_session_that_entered_an_old_code_stops_working_when_a_new_code_is_issued(): void
    {
        $session = $this->app['session.store'];
        $this->state()->issueCode();
        $this->state()->authorizeSession($session);
        $this->assertTrue($this->state()->sessionAuthorized($session));

        $this->state()->issueCode();   // rdu:setup-reopen or rdu:setup-code again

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

    // ---- The one-time setup code ----

    public function test_issuing_a_code_stores_only_its_hash_and_a_copy_on_the_server(): void
    {
        $code = $this->state()->issueCode();

        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $code);
        $this->assertNotSame($code, Setting::getValue('setup.code_hash'));
        $this->assertStringNotContainsString($code, (string) Setting::getValue('setup.code_hash'));
        $this->assertFileExists($this->codeFile());
        $this->assertSame($code, trim(file_get_contents($this->codeFile())));
    }

    public function test_the_code_is_checked_ignoring_case_and_stray_spaces(): void
    {
        $code = $this->state()->issueCode();

        $this->assertTrue($this->state()->verifyCode(' '.strtolower($code).' '));
        $this->assertFalse($this->state()->verifyCode('AAAA-AAAA'));
        $this->assertFalse($this->state()->verifyCode(''));
    }

    public function test_without_an_issued_code_nothing_opens_the_wizard(): void
    {
        $this->assertFalse($this->state()->hasCode());
        $this->assertFalse($this->state()->verifyCode('AAAA-AAAA'));
        $this->assertFalse($this->state()->verifyCode(''));
    }

    public function test_finishing_the_setup_discards_the_code_and_its_file(): void
    {
        config(['rdu.settings_admins' => []]);
        $this->state()->issueCode();

        $this->state()->markComplete();

        $this->assertFalse($this->state()->hasCode());
        $this->assertFileDoesNotExist($this->codeFile());
    }

    public function test_reopening_issues_a_fresh_code(): void
    {
        config(['rdu.settings_admins' => []]);
        $old = $this->state()->issueCode();
        $this->state()->markComplete();

        $new = $this->state()->reopen();

        $this->assertTrue($this->state()->verifyCode($new));
        $this->assertFalse($this->state()->verifyCode($old));
    }
}
