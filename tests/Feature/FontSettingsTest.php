<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\FontService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FontSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['username' => 'nuttapong']);
    }

    private function member(): User
    {
        return User::factory()->create(['username' => 'someone_else']);
    }

    public function test_settings_pages_are_forbidden_for_non_admin_users(): void
    {
        $member = $this->member();

        $this->actingAs($member)->get(route('admin.database.show'))->assertForbidden();
        $this->actingAs($member)
            ->post(route('admin.fonts.update'), ['font_sans' => 'Sarabun', 'font_mono' => 'Fira Code', 'font_scale' => '100'])
            ->assertForbidden();
    }

    public function test_settings_admin_sees_font_card_and_sidebar_link_is_hidden_from_others(): void
    {
        $this->actingAs($this->admin())->get(route('admin.database.show'))
            ->assertOk()->assertSee('id="fontForm"', false);

        $this->actingAs($this->member())->get(route('dashboard'))
            ->assertOk()->assertDontSee('ตั้งค่าฐานข้อมูล HOSxP');
    }

    public function test_admin_can_save_fonts_and_layouts_use_them(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.fonts.update'), ['font_sans' => 'Noto Sans Thai', 'font_mono' => 'JetBrains Mono', 'font_scale' => '112.5'])
            ->assertRedirect();

        $this->assertSame('Noto Sans Thai', Setting::getValue('font_sans'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'font_config.update']);

        $this->get(route('dashboard'))
            ->assertSee("--font-sans:'Noto Sans Thai'", false)
            ->assertSee('html{font-size:112.5%;}', false);
    }

    public function test_unknown_font_names_are_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.fonts.update'), ['font_sans' => 'Evil"; } body{display:none', 'font_mono' => 'Fira Code', 'font_scale' => '100'])
            ->assertSessionHasErrors('font_sans');

        $this->assertNull(Setting::getValue('font_sans'));
    }

    public function test_reset_restores_default_fonts(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.fonts.update'), ['font_sans' => 'Noto Sans Thai', 'font_mono' => 'JetBrains Mono', 'font_scale' => '112.5']);
        $this->post(route('admin.fonts.reset'))->assertRedirect();

        $this->assertSame(
            ['sans' => FontService::DEFAULT_SANS, 'mono' => FontService::DEFAULT_MONO],
            app(FontService::class)->current()
        );
        $this->assertSame(2, AuditLog::where('action', 'font_config.update')->count());
    }

    // ---- weight (บาง / ปกติ / หนา) ----

    public function test_a_heavier_weight_moves_every_step_of_the_scale_up_one(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.fonts.update'), ['font_sans' => 'Sarabun', 'font_mono' => 'Fira Code', 'font_scale' => '100', 'font_weight' => 'bold'])
            ->assertRedirect();

        $this->assertSame('bold', Setting::getValue('font_weight'));
        $this->assertSame('bold', AuditLog::where('action', 'font_config.update')->latest('id')->first()->new_value['weight']);

        $this->get(route('dashboard'))
            ->assertSee('--font-weight-normal:500;', false)
            ->assertSee('--font-weight-medium:600;', false)
            ->assertSee('--font-weight-semibold:700;', false)
            ->assertSee('--font-weight-bold:800;', false)
            ->assertSee('body{font-weight:var(--font-weight-normal)}', false);
    }

    public function test_a_lighter_weight_moves_every_step_down_one_but_never_below_what_is_loaded(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.fonts.update'), ['font_sans' => 'Sarabun', 'font_mono' => 'Fira Code', 'font_scale' => '100', 'font_weight' => 'light']);

        $this->get(route('dashboard'))
            ->assertSee('--font-weight-light:300;', false)    // 300 is the lightest weight the page loads
            ->assertSee('--font-weight-normal:300;', false)
            ->assertSee('--font-weight-bold:600;', false);
    }

    public function test_the_normal_weight_adds_nothing_to_the_page(): void
    {
        $this->actingAs($this->admin())->get(route('dashboard'))->assertDontSee('--font-weight-', false);
    }

    public function test_an_unknown_weight_is_rejected_and_an_omitted_one_keeps_the_current(): void
    {
        $admin = $this->admin();
        $base = ['font_sans' => 'Sarabun', 'font_mono' => 'Fira Code', 'font_scale' => '100'];

        $this->actingAs($admin)->post(route('admin.fonts.update'), $base + ['font_weight' => 'heavy'])->assertSessionHasErrors('font_weight');
        $this->assertNull(Setting::getValue('font_weight'));

        $this->post(route('admin.fonts.update'), $base + ['font_weight' => 'bold']);
        $this->post(route('admin.fonts.update'), $base);   // an older form that does not send the weight
        $this->assertSame('bold', app(FontService::class)->weight());
    }

    public function test_reset_also_returns_the_weight_to_normal(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.fonts.update'), ['font_sans' => 'Sarabun', 'font_mono' => 'Fira Code', 'font_scale' => '100', 'font_weight' => 'bold']);
        $this->post(route('admin.fonts.reset'))->assertRedirect();

        $this->assertSame('normal', app(FontService::class)->weight());
    }

    public function test_the_settings_page_offers_the_three_weights(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.database.show'))->assertOk()->getContent();

        foreach (['light', 'normal', 'bold'] as $value) {
            $this->assertMatchesRegularExpression('~<input type="radio" name="font_weight" value="'.$value.'"~', $html);
        }
    }
}
