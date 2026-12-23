<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DatabaseConfigService;
use App\Services\HosxpAccessStatus;
use App\Services\HosxpSetupProbe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** /admin/version: what runs, what changed, and what the hospital still has to do after an update (docs/plans/update-flow.md). */
class VersionPageTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'api.github.com/repos/nuttapong39/RDU/releases/latest';

    private string $releases;

    /** What GitHub answers as the newest tag; null = it does not answer (offline). */
    private ?string $latestTag = 'v0.2.0';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->releases = storage_path('framework/testing/releases-'.uniqid());
        mkdir($this->releases, 0777, true);
        file_put_contents($this->releases.'/0.2.0.md', "---\ndate: 2026-12-23\nsummary: ชุดเครื่องมือเภสัชกร\n---\n## สิ่งใหม่\n- **รายละเอียดเคส** ดูข้อมูลรายวิสิตได้\n\n## ต้องทำหลังอัปเดต\n1. ให้สิทธิ์อ่านตาราง HOSxP เพิ่ม\n");
        config(['rdu.version' => '0.2.0', 'rdu.releases_path' => $this->releases, 'rdu.update_check.enabled' => true]);
        $this->release('v0.2.0');
        $this->hosxpConfigured();
    }

    private function admin(): User
    {
        return User::firstOrCreate(['username' => 'nuttapong'], ['name' => 'Admin', 'email' => 'a@example.test', 'password' => 'password']);
    }

    private function staff(): User
    {
        return User::firstOrCreate(['username' => 'staff'], ['name' => 'Staff', 'email' => 's@example.test', 'password' => 'password']);
    }

    /** One stub for the whole test; later calls only change what it answers (a second Http::fake would never be reached). */
    private function release(?string $tag): void
    {
        $this->latestTag = $tag;
        Cache::forget('rdu.update_check');
        Http::fake([self::API => fn () => $this->latestTag === null
            ? Http::response('', 500)
            : Http::response(['tag_name' => $this->latestTag, 'html_url' => 'https://github.com/nuttapong39/RDU/releases/tag/'.$this->latestTag])]);
    }

    private function hosxpConfigured(): void
    {
        app(DatabaseConfigService::class)->save([
            'host' => '10.0.0.5', 'port' => 5432, 'database' => 'hosxp', 'schema' => 'public',
            'username' => 'rdu_readonly', 'password' => 'secret',
        ]);
    }

    /** @param array<string, string> $tables table => status, answered to every probe */
    private function probe(array $tables, ?int $times = null): void
    {
        $rows = [];
        foreach ($tables as $table => $status) {
            $rows[] = ['table' => $table, 'scope' => 'รายละเอียดเคส', 'status' => $status];
        }
        $this->mock(HosxpSetupProbe::class, function ($mock) use ($rows, $times) {
            $expect = $mock->shouldReceive('tableAccess')->andReturn($rows);
            if ($times !== null) {
                $expect->times($times);
            }
        });
    }

    // ---- who may open it ----

    public function test_only_an_admin_opens_it_and_only_an_admin_can_ask_for_a_new_check(): void
    {
        $this->probe(['patient' => 'ok']);

        $this->get(route('admin.version.show'))->assertRedirect(route('login'));
        $this->post(route('admin.version.recheck'))->assertRedirect(route('login'));
        $this->actingAs($this->staff())->get(route('admin.version.show'))->assertForbidden();
        $this->actingAs($this->staff())->post(route('admin.version.recheck'))->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.version.show'))->assertOk()->assertSee('รุ่นของระบบ');
    }

    // ---- the release ----

    public function test_it_shows_the_running_version_and_the_notes_that_shipped_with_it(): void
    {
        $this->probe(['patient' => 'ok']);

        $html = $this->actingAs($this->admin())->get(route('admin.version.show'))->getContent();

        $this->assertStringContainsString('0.2.0', $html);
        $this->assertStringContainsString('หมายเหตุรุ่น 0.2.0', $html);
        $this->assertStringContainsString('<strong>รายละเอียดเคส</strong>', $html);
        $this->assertMatchesRegularExpression('/data-todo[^>]*>.*ให้สิทธิ์อ่านตาราง HOSxP เพิ่ม/su', $html);
        $this->assertStringContainsString('เป็นรุ่นล่าสุด', $html);
        $this->assertStringNotContainsString('มีรุ่นใหม่', $html);
    }

    public function test_a_newer_release_shows_the_steps_and_a_link_but_no_button_that_updates(): void
    {
        $this->probe(['patient' => 'ok']);
        $this->release('v0.2.1');

        $html = $this->actingAs($this->admin())->get(route('admin.version.show'))->getContent();

        $this->assertStringContainsString('มีรุ่นใหม่ 0.2.1', $html);
        $this->assertStringContainsString('https://github.com/nuttapong39/RDU/releases/tag/v0.2.1', $html);
        $this->assertStringContainsString('SHA-256', $html);
        $this->assertStringNotContainsString('data-update-notice', $html, 'the page itself says it; no second banner on top');
        $this->assertStringNotContainsString('อัปเดตเลย', $html);
        $this->actingAs($this->admin())->get(route('dashboard'))->assertSee('data-update-notice', false);
        $this->assertDoesNotMatchRegularExpression('/<form[^>]*update/i', $html);
    }

    public function test_an_install_that_cannot_reach_github_says_so_quietly_and_still_opens(): void
    {
        $this->probe(['patient' => 'ok']);
        $this->release(null);

        $this->actingAs($this->admin())->get(route('admin.version.show'))
            ->assertOk()->assertSee('ตรวจรุ่นใหม่ไม่ได้')->assertDontSee('เป็นรุ่นล่าสุด');
    }

    public function test_without_a_known_version_it_says_so_and_does_not_look_for_releases(): void
    {
        config(['rdu.version' => '']);
        $this->probe(['patient' => 'ok']);
        Http::preventStrayRequests();

        $this->actingAs($this->admin())->get(route('admin.version.show'))
            ->assertOk()->assertSee('ไม่ทราบรุ่น');
    }

    public function test_it_lists_earlier_releases_only_when_the_package_has_their_notes(): void
    {
        $this->probe(['patient' => 'ok']);
        $page = $this->actingAs($this->admin());
        $this->assertStringNotContainsString('data-earlier-releases', $page->get(route('admin.version.show'))->getContent());

        file_put_contents($this->releases.'/0.1.13.md', "---\ndate: 2026-12-16\nsummary: รายงานตัวไปยังทะเบียน\n---\n## สิ่งใหม่\n- x\n");

        $page->get(route('admin.version.show'))->assertSee('data-earlier-releases', false)->assertSee('0.1.13')->assertSee('รายงานตัวไปยังทะเบียน');
    }

    // ---- install facts ----

    public function test_it_shows_where_the_install_came_from_and_the_latest_backup(): void
    {
        $this->probe(['patient' => 'ok']);
        $data = storage_path('framework/testing/data-'.uniqid());
        mkdir($data.'/backups', 0777, true);
        file_put_contents($data.'/install.json', '{"port":8080,"url":"http://dashboard-pc:8080","installed_at":"2026-12-10T09:00:00","version":"0.2.0","previous_version":"0.1.13","updated_at":"2026-12-23T08:50:00"}');
        file_put_contents($data.'/backups/rdu-0.1.13-20261223-0850.sqlite', 'x');
        app()->useEnvironmentPath($data);

        $html = $this->actingAs($this->admin())->get(route('admin.version.show'))->getContent();

        $this->assertStringContainsString('http://dashboard-pc:8080', $html);
        $this->assertMatchesRegularExpression('/อัปเดตมาจากรุ่น.*0\.1\.13.*23 ธ\.ค\. 2569 08:50 น\./su', $html, 'the installer wrote the PC clock; it is shown as it was, not shifted from UTC');
        $this->assertStringContainsString('rdu-0.1.13-20261223-0850.sqlite', $html);
    }

    public function test_a_broken_install_file_does_not_break_the_page(): void
    {
        $this->probe(['patient' => 'ok']);
        $data = storage_path('framework/testing/data-'.uniqid());
        mkdir($data, 0777, true);
        file_put_contents($data.'/install.json', '{not json');
        app()->useEnvironmentPath($data);

        $this->actingAs($this->admin())->get(route('admin.version.show'))->assertOk();
    }

    // ---- HOSxP permissions ----

    public function test_a_table_that_cannot_be_read_is_listed_with_what_it_affects_and_the_grant_to_hand_the_dba(): void
    {
        $this->probe(['patient' => 'ok', 'opdscreen' => 'denied', 'drugusage' => 'denied']);

        $html = $this->actingAs($this->admin())->get(route('admin.version.show'))->getContent();

        $this->assertStringContainsString('ขาด 2 จาก 3 ตาราง', $html);
        $this->assertStringContainsString('opdscreen', $html);
        $this->assertStringContainsString('รายละเอียดเคส', $html);
        $this->assertStringContainsString('GRANT SELECT ON public.drugusage, public.opdscreen TO rdu_readonly;', $html);
        $this->assertStringNotContainsString('public.patient', $html);
    }

    public function test_a_table_that_is_not_there_is_listed_but_is_not_part_of_the_grant(): void
    {
        $this->probe(['patient' => 'ok', 'opdscreen' => 'denied', 'drugusage' => 'missing']);

        $html = $this->actingAs($this->admin())->get(route('admin.version.show'))->getContent();

        $this->assertStringContainsString('ไม่พบตาราง', $html);
        $this->assertStringContainsString('GRANT SELECT ON public.opdscreen TO rdu_readonly;', $html);
        $this->assertStringNotContainsString('public.drugusage', $html, 'a GRANT on a table that does not exist would fail for the DBA');
    }

    public function test_when_every_table_can_be_read_it_says_so_and_offers_no_grant(): void
    {
        $this->probe(['patient' => 'ok', 'opdscreen' => 'ok']);

        $html = $this->actingAs($this->admin())->get(route('admin.version.show'))->getContent();

        $this->assertStringContainsString('ครบทั้ง 2 ตาราง', $html);
        $this->assertStringNotContainsString('GRANT SELECT', $html);
    }

    public function test_an_unreachable_hosxp_is_not_called_a_missing_permission(): void
    {
        $this->probe(['patient' => 'error', 'opdscreen' => 'error']);

        $html = $this->actingAs($this->admin())->get(route('admin.version.show'))->getContent();

        $this->assertStringContainsString('เชื่อมต่อ HOSxP ไม่ได้', $html);
        $this->assertStringNotContainsString('GRANT SELECT', $html);
    }

    public function test_before_hosxp_is_set_up_it_points_to_the_setting_and_asks_nothing(): void
    {
        @unlink(storage_path('app/private/config/rdu_database.json'));
        $this->mock(HosxpSetupProbe::class)->shouldNotReceive('tableAccess');

        $this->actingAs($this->admin())->get(route('admin.version.show'))
            ->assertOk()->assertSee('ยังไม่ได้ตั้งค่าการเชื่อมต่อ HOSxP');
    }

    public function test_opening_the_page_reuses_an_answer_under_ten_minutes_old_and_the_button_forces_a_new_one(): void
    {
        $this->probe(['patient' => 'ok'], times: 2);   // first open + the button; the second open reuses the first answer
        $admin = $this->actingAs($this->admin());

        $admin->get(route('admin.version.show'))->assertOk();
        $admin->get(route('admin.version.show'))->assertOk();
        $admin->post(route('admin.version.recheck'))->assertRedirect(route('admin.version.show'));
    }

    // ---- the banner and the menu ----

    public function test_an_admin_sees_a_banner_on_other_pages_when_a_table_cannot_be_read_and_other_users_do_not(): void
    {
        $this->probe(['patient' => 'ok', 'opdscreen' => 'denied']);

        $this->actingAs($this->admin())->get(route('dashboard'))
            ->assertOk()->assertSee('data-access-notice', false)->assertSee(route('admin.version.show'), false);
        $this->actingAs($this->staff())->get(route('dashboard'))->assertOk()->assertDontSee('data-access-notice', false);
    }

    public function test_the_banner_asks_hosxp_only_once_and_then_reads_the_kept_answer(): void
    {
        $this->probe(['opdscreen' => 'denied'], times: 1);
        $admin = $this->actingAs($this->admin());

        $admin->get(route('dashboard'))->assertSee('data-access-notice', false);
        $admin->get(route('dashboard'))->assertSee('data-access-notice', false);
        $admin->get(route('dashboard.counting-methods'))->assertSee('data-access-notice', false);
    }

    public function test_there_is_no_banner_when_every_table_can_be_read(): void
    {
        $this->probe(['patient' => 'ok', 'opdscreen' => 'ok']);

        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()->assertDontSee('data-access-notice', false);
    }

    public function test_an_install_without_a_known_version_never_probes_from_a_banner(): void
    {
        config(['rdu.version' => '']);
        $this->mock(HosxpSetupProbe::class)->shouldNotReceive('tableAccess');

        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()->assertDontSee('data-access-notice', false);
    }

    public function test_the_menu_has_the_page_for_admins_with_a_badge_only_while_something_needs_doing(): void
    {
        $this->probe(['opdscreen' => 'denied']);
        $admin = $this->actingAs($this->admin());

        $admin->get(route('dashboard'))->assertSee(route('admin.version.show'), false)->assertSee('data-version-badge', false);
        $this->actingAs($this->staff())->get(route('dashboard'))->assertDontSee(route('admin.version.show'), false);

        $this->probe(['opdscreen' => 'ok']);
        app(HosxpAccessStatus::class)->refresh();
        $this->actingAs($this->admin())->get(route('dashboard'))->assertSee(route('admin.version.show'), false)->assertDontSee('data-version-badge', false);
    }

    public function test_the_menu_badge_also_counts_a_newer_release(): void
    {
        $this->probe(['opdscreen' => 'ok']);
        $this->release('v0.3.0');

        $this->actingAs($this->admin())->get(route('dashboard'))->assertSee('data-version-badge', false);
    }
}
