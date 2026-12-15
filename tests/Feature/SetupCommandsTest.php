<?php

namespace Tests\Feature;

use App\Services\SetupState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The two commands run on the server itself: they are how the wizard is opened (ADR 0006). */
class SetupCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rdu.settings_admins' => []]);
    }

    public function test_setup_code_prints_a_code_that_opens_the_wizard(): void
    {
        $this->artisan('rdu:setup-code')->assertSuccessful()->expectsOutputToContain('รหัสติดตั้ง');

        $this->assertTrue(app(SetupState::class)->hasCode());
        $code = trim(file_get_contents(app(SetupState::class)->codeFile()));
        $this->assertTrue(app(SetupState::class)->verifyCode($code));
    }

    public function test_setup_code_refuses_once_the_setup_is_finished(): void
    {
        app(SetupState::class)->markComplete();

        $this->artisan('rdu:setup-code')->assertFailed()->expectsOutputToContain('rdu:setup-reopen');
        $this->assertFalse(app(SetupState::class)->hasCode());
    }

    public function test_reopen_makes_a_finished_install_open_the_wizard_again(): void
    {
        app(SetupState::class)->markComplete();

        $this->artisan('rdu:setup-reopen --force')->assertSuccessful();

        $this->assertFalse(app(SetupState::class)->isComplete());
        $this->assertTrue(app(SetupState::class)->hasCode());
    }

    public function test_reopen_asks_first_and_does_nothing_when_declined(): void
    {
        app(SetupState::class)->markComplete();

        $this->artisan('rdu:setup-reopen')->expectsConfirmation('เปิดตัวช่วยติดตั้งใหม่?', 'no')->assertFailed();

        $this->assertTrue(app(SetupState::class)->isComplete());
    }
}
