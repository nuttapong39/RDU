<?php

namespace Tests\Feature;

use App\Services\SetupState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The setup commands run on the server itself (ADR 0006). */
class SetupCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rdu.settings_admins' => []]);
    }

    public function test_the_old_setup_code_command_points_to_the_facility_code(): void
    {
        $this->artisan('rdu:setup-code')->assertSuccessful()->expectsOutputToContain('รหัสสถานบริการ');
    }

    public function test_reopen_makes_a_finished_install_open_the_wizard_again(): void
    {
        app(SetupState::class)->markComplete();

        $this->artisan('rdu:setup-reopen --force')->assertSuccessful();

        $this->assertFalse(app(SetupState::class)->isComplete());
    }

    public function test_reopen_asks_first_and_does_nothing_when_declined(): void
    {
        app(SetupState::class)->markComplete();

        $this->artisan('rdu:setup-reopen')->expectsConfirmation('เปิดตัวช่วยติดตั้งใหม่?', 'no')->assertFailed();

        $this->assertTrue(app(SetupState::class)->isComplete());
    }
}
