<?php

namespace Tests\Feature;

use App\Models\DrugCodeSetEditor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** docs/plans/pharmacist-review-tools.md, set 1: the small fixes to the overview page and the layout. */
class OverviewSmallFixesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = \Database\Seeders\RduIndicatorSeeder::class;

    // Not the factory: its Faker userName() fails without the intl extension (known baseline failure).
    private function user(string $username): User
    {
        return User::firstOrCreate(['username' => $username], [
            'name' => "User {$username}", 'email' => "{$username}@example.test", 'password' => 'password',
        ]);
    }

    public function test_the_sidebar_and_overview_links_keep_the_chosen_month(): void
    {
        $html = $this->actingAs($this->user('someone'))->get(route('dashboard', ['year' => 2569, 'month' => 11]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('/dashboard/kpi/KPI01?year=2569&amp;month=11', $html);
        $this->assertStringNotContainsString('/dashboard/kpi/KPI01"', $html);
    }

    public function test_a_quarter_is_kept_instead_of_the_month(): void
    {
        $html = $this->actingAs($this->user('someone'))->get(route('dashboard', ['year' => 2569, 'quarter' => 2]))
            ->assertOk()->assertSee('ไตรมาส 2')->getContent();

        $this->assertStringContainsString('/dashboard/kpi/KPI01?year=2569&amp;quarter=2', $html);
        $this->assertStringNotContainsString('month=', $html);
    }

    public function test_the_whole_year_adds_no_month_to_the_links(): void
    {
        $html = $this->actingAs($this->user('someone'))->get(route('dashboard', ['year' => 2569]))->assertOk()->getContent();

        $this->assertStringContainsString('/dashboard/kpi/KPI01?year=2569"', $html);
    }

    public function test_the_kpi_page_sidebar_keeps_the_period_too(): void
    {
        $html = $this->actingAs($this->user('someone'))->get(route('dashboard.kpi', ['code' => 'KPI01', 'year' => 2569, 'month' => 3]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('/dashboard/kpi/KPI04?year=2569&amp;month=3', $html);
    }

    public function test_a_hostile_period_in_the_url_is_not_echoed_into_links(): void
    {
        $html = $this->actingAs($this->user('someone'))->get(route('dashboard', ['year' => '2569"><script>x</script>', 'month' => 'abc']))
            ->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>x</script>', $html);
    }

    public function test_the_overview_filter_has_a_quarter_and_a_show_button_not_refresh(): void
    {
        $this->actingAs($this->user('someone'))->get(route('dashboard'))
            ->assertOk()
            ->assertSee('name="quarter"', false)
            ->assertSee('แสดงผล')
            ->assertDontSee('รีเฟรช');
    }

    public function test_the_header_has_no_dead_bell_button(): void
    {
        $this->actingAs($this->user('someone'))->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('การแจ้งเตือน');
    }

    public function test_the_header_names_the_users_real_role(): void
    {
        // The role sits in its own attribute: the words also appear elsewhere on a page (e.g. "แจ้งผู้ดูแลระบบ").
        $this->actingAs($this->user('nuttapong'))->get(route('dashboard'))->assertSee('data-user-role="ผู้ดูแลระบบ"', false);

        $editor = $this->user('pharmacist1');
        DrugCodeSetEditor::create(['user_id' => $editor->id]);
        $this->actingAs($editor)->get(route('dashboard'))->assertSee('data-user-role="ผู้ตั้งค่ารหัสยา"', false);

        $this->actingAs($this->user('plain'))->get(route('dashboard'))
            ->assertSee('data-user-role="ผู้ใช้งาน"', false)
            ->assertDontSee('เจ้าหน้าที่ระบบ');
    }
}
