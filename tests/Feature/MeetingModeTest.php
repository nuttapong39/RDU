<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RduIndicatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Meeting mode (CONTEXT.md: การประชุม PCT): the page is projected, so the menu goes and the text grows.
 * It hides nothing else — HN and doctor names stay as they are (Q17, everyone in the room is staff).
 * The switch itself lives in the browser; the server only has to offer the button and the script.
 */
class MeetingModeTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RduIndicatorSeeder::class;

    private function page(string $route = 'dashboard'): string
    {
        $user = User::firstOrCreate(['username' => 'staff'], ['name' => 'Staff', 'email' => 'staff@rdu.local', 'password' => bcrypt('x')]);

        return $this->actingAs($user)->get(route($route))->assertOk()->getContent();
    }

    public function test_every_dashboard_page_offers_the_meeting_button(): void
    {
        foreach (['dashboard', 'dashboard.counting-methods'] as $route) {
            $html = $this->page($route);

            $this->assertMatchesRegularExpression('~<button[^>]*data-meeting-toggle[^>]*aria-pressed="false"~', $html, $route);
            $this->assertStringContainsString('โหมดประชุม', $html, $route);
        }
    }

    public function test_the_script_remembers_the_choice_and_leaves_on_escape(): void
    {
        $html = $this->page();

        $this->assertStringContainsString("localStorage", $html);
        $this->assertStringContainsString("'Escape'", $html);
        $this->assertStringContainsString('meeting-mode', $html);
    }

    public function test_the_mode_is_applied_before_the_page_paints(): void
    {
        $html = $this->page();

        // An inline script in <head>, so a reload in meeting mode does not flash the menu.
        $head = substr($html, 0, strpos($html, '</head>'));
        $this->assertStringContainsString('meeting-mode', $head);
    }

    public function test_meeting_mode_hides_the_menu_and_nothing_else_by_css(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression('~html\.meeting-mode[^{]*\[data-sidebar\][^{]*\{[^}]*display:\s*none~', $css);
        $this->assertStringNotContainsString('hn-hidden', $css, 'no hiding of patient identifiers');
    }
}
