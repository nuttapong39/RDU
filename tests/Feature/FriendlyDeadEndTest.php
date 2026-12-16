<?php

namespace Tests\Feature;

use App\Models\SystemAdmin;
use App\Models\User;
use App\Services\SetupState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** An installer must never be left on a bare "404 Not Found" or "419 Page Expired". */
class FriendlyDeadEndTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rdu.settings_admins' => []]);
    }

    public function test_a_finished_wizard_sends_visitors_to_sign_in_and_says_why(): void
    {
        app(SetupState::class)->markComplete();

        foreach (['setup.index', 'setup.admins', 'setup.permissions'] as $route) {
            $this->get(route($route))->assertRedirect(route('login'))->assertSessionHas('info');
        }
        $this->followingRedirects()->get(route('setup.index'))->assertSee('ตั้งค่าเสร็จแล้ว');
    }

    public function test_a_finished_wizard_sends_a_signed_in_user_to_the_dashboard(): void
    {
        app(SetupState::class)->markComplete();
        SystemAdmin::create(['username' => 'somchai']);

        $this->actingAs(User::factory()->create(['username' => 'somchai']))->get(route('setup.index'))->assertRedirect(route('dashboard'));
    }

    public function test_an_expired_form_goes_back_to_its_page_with_an_explanation(): void
    {
        Route::post('/_expired', fn () => throw new TokenMismatchException)->middleware('web');
        app(SetupState::class)->markComplete();

        $this->from(route('login'))->post('/_expired', ['password' => 'secret'])
            ->assertRedirect(route('login'))->assertSessionHas('info')->assertSessionMissing('_old_input');
        $this->followingRedirects()->from(route('login'))->post('/_expired')->assertSee('หน้านี้หมดอายุ');
    }

    public function test_the_explanation_survives_being_sent_on_to_the_first_page_of_the_wizard(): void
    {
        Route::post('/_expired', fn () => throw new TokenMismatchException)->middleware('web')->name('setup.expired');   // the unfinished system lets only setup.* through

        // The session is gone with the token, so the admin step bounces on to the code page.
        $this->followingRedirects()->from(route('setup.admins'))->post('/_expired')->assertSee('หน้านี้หมดอายุ');
    }

    public function test_a_script_still_gets_the_status_code(): void
    {
        Route::post('/_expired', fn () => throw new TokenMismatchException)->middleware('web');
        app(SetupState::class)->markComplete();

        $this->postJson('/_expired')->assertStatus(419);
    }
}
