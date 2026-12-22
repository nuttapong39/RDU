<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditTrail;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** docs/plans/pharmacist-review-tools.md, set 5: /admin/history, a read-only page over `audit_logs` for admins. */
class AdminHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::firstOrCreate(['username' => 'nuttapong'], ['name' => 'Admin', 'email' => 'a@example.test', 'password' => 'password']);
    }

    private function staff(): User
    {
        return User::firstOrCreate(['username' => 'staff'], ['name' => 'Staff', 'email' => 's@example.test', 'password' => 'password']);
    }

    private function log(string $action, ?User $user = null, array $more = []): AuditLog
    {
        return AuditLog::create(array_merge(['action' => $action, 'user_id' => $user?->id, 'created_at' => now()], $more));
    }

    public function test_only_an_admin_opens_it_and_it_can_only_be_read(): void
    {
        $this->get(route('admin.history.index'))->assertRedirect(route('login'));
        $this->actingAs($this->staff())->get(route('admin.history.index'))->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.history.index'))->assertOk()->assertSee('ประวัติการแก้ไข');

        foreach (['post', 'put', 'patch', 'delete'] as $verb) {
            $this->actingAs($this->admin())->{$verb}('/admin/history')->assertStatus(405);
        }
    }

    public function test_it_shows_thai_labels_who_and_what_changed_with_a_missing_user_and_unknown_code_kept(): void
    {
        $admin = $this->admin();
        $this->log('moph_alert.update', $admin, ['subject' => 'MOPH ALERT',
            'old_value' => ['enabled' => false, 'time' => '08:00'], 'new_value' => ['enabled' => true, 'time' => '08:00']]);
        $this->log('something.new_in_future');

        $html = $this->actingAs($admin)->get(route('admin.history.index'))->getContent();

        $this->assertStringContainsString('แก้ตั้งค่า MOPH ALERT', $html);
        $this->assertStringContainsString('enabled: ไม่ใช่ → ใช่', $html);
        $this->assertStringContainsString('time: 08:00', $html);
        $this->assertStringContainsString('something.new_in_future', $html, 'an unknown code is shown as it is');
        $this->assertStringContainsString('ไม่ทราบผู้ใช้', $html);
    }

    public function test_a_secret_under_a_secret_looking_key_is_never_shown(): void
    {
        $this->log('db_config.update', $this->admin(), ['new_value' => ['host' => 'db.local', 'password' => 'Sup3rSecretPw', 'secret_key' => 'sk-123', 'keys_saved' => ['client_key' => true]]]);

        $html = $this->actingAs($this->admin())->get(route('admin.history.index'))->getContent();

        $this->assertStringContainsString('host: db.local', $html);
        $this->assertStringNotContainsString('Sup3rSecretPw', $html);
        $this->assertStringNotContainsString('sk-123', $html);
        $this->assertStringContainsString('password: •••', $html);
    }

    public function test_it_filters_by_topic_user_and_thai_day(): void
    {
        $admin = $this->admin();
        $staff = $this->staff();
        $this->log('case_review.save', $staff, ['created_at' => Carbon::parse('2026-12-10 12:00', 'Asia/Bangkok')]);
        $this->log('improvement_plan.create', $admin, ['created_at' => Carbon::parse('2026-12-11 12:00', 'Asia/Bangkok')]);
        // 00:30 Thai time on the 12th is still the 11th in UTC.
        $this->log('moph_alert.test', $admin, ['created_at' => Carbon::parse('2026-12-12 00:30', 'Asia/Bangkok')]);

        $rows = fn (array $query) => substr_count($this->actingAs($admin)->get(route('admin.history.index', $query))->getContent(), 'data-history-row');

        $this->assertSame(3, $rows([]));
        $this->assertSame(1, $rows(['topic' => 'cases']), 'case_list, case_review and case_reviewer are one topic');
        $this->assertSame(1, $rows(['topic' => 'plans']));
        $this->assertSame(2, $rows(['user' => $admin->id]));
        $this->assertSame(1, $rows(['from' => '2026-12-12', 'to' => '2026-12-12']), 'a whole day in Thai time');
        $this->assertSame(2, $rows(['from' => '2026-12-11']));
        $this->assertSame(0, $rows(['topic' => 'cases', 'user' => $admin->id]));
    }

    public function test_a_bad_filter_is_refused_and_a_topic_prefix_is_not_a_wildcard(): void
    {
        $this->log('caseXlist.view');   // "_" in "case_list" must not match this
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.history.index', ['topic' => 'nope']))->assertSessionHasErrors('topic');
        $this->actingAs($admin)->get(route('admin.history.index', ['from' => '22/12/2026']))->assertSessionHasErrors('from');
        $this->assertSame(0, substr_count($this->actingAs($admin)->get(route('admin.history.index', ['topic' => 'cases']))->getContent(), 'data-history-row'));
    }

    public function test_it_pages_by_fifty_and_newest_first(): void
    {
        foreach (range(1, 55) as $i) {
            $this->log('kpi.active', null, ['subject' => "kpi:N{$i}", 'created_at' => now()->subMinutes(100 - $i)]);
        }

        $first = $this->actingAs($this->admin())->get(route('admin.history.index'))->getContent();
        $second = $this->actingAs($this->admin())->get(route('admin.history.index', ['page' => 2]))->getContent();

        $this->assertSame(50, substr_count($first, 'data-history-row'));
        $this->assertSame(5, substr_count($second, 'data-history-row'));
        $this->assertStringContainsString('kpi:N55', $first);
        $this->assertStringContainsString('55 รายการ', $first);
    }

    public function test_every_action_the_app_records_has_a_thai_label_and_a_topic(): void
    {
        $recorded = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                preg_match_all("/AuditLog::record\(\s*'([a-z_.]+)'/", file_get_contents($file->getPathname()), $m);
                $recorded = array_merge($recorded, $m[1]);
            }
        }
        // moph_alert.sent / .failed are recorded from the command through a variable.
        $recorded = array_unique(array_merge($recorded, ['moph_alert.sent', 'moph_alert.failed']));

        $this->assertNotEmpty($recorded);
        foreach ($recorded as $action) {
            $this->assertArrayHasKey($action, AuditTrail::ACTIONS, "{$action} needs a Thai label in AuditTrail::ACTIONS");
            $this->assertNotSame(strstr($action, '.', true), AuditTrail::topicLabel($action), "{$action} needs a topic in AuditTrail::TOPICS");
        }
    }

    public function test_the_system_filter_finds_what_was_recorded_without_a_user_and_a_bad_range_or_user_is_refused(): void
    {
        $admin = $this->admin();
        $this->log('moph_alert.sent');                 // the monthly command: nobody signed in
        $this->log('moph_alert.test', $admin);

        $rows = fn (array $q) => substr_count($this->actingAs($admin)->get(route('admin.history.index', $q))->getContent(), 'data-history-row');

        $this->assertSame(1, $rows(['user' => 'system']));
        $this->actingAs($admin)->get(route('admin.history.index', ['user' => '99999']))->assertSessionHasErrors('user');
        $this->actingAs($admin)->get(route('admin.history.index', ['from' => '2026-12-10', 'to' => '2026-12-01']))->assertSessionHasErrors('to');
    }
}
