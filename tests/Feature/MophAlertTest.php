<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\MophAlertService;
use App\Services\MophAlertSettings;
use App\Services\RduCalculationService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RduIndicatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * docs/plans/pharmacist-review-tools.md, set 4: the monthly MOPH ALERT message. Only totals leave the hospital, the keys
 * are kept encrypted and never shown again, and a month is never sent twice. Every request is faked: no test sends anything.
 */
class MophAlertTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RduIndicatorSeeder::class;

    private const CLIENT = 'client-key-AAAA1111';
    private const SECRET = 'secret-key-BBBB2222';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        // 12 indicators: 6 pass, 2 near, 3 fail, 1 without data.
        $statuses = array_merge(array_fill(0, 6, 'pass'), array_fill(0, 2, 'warning'), array_fill(0, 3, 'fail'), ['na']);
        $this->instance(RduCalculationService::class, \Mockery::mock(app(RduCalculationService::class))
            ->shouldReceive('getOrCalculateMany')->andReturn(collect(array_map(fn ($s) => ['status' => $s], $statuses)))->getMock());
    }

    private function admin(): User
    {
        return User::firstOrCreate(['username' => 'nuttapong'], ['name' => 'Admin', 'email' => 'a@example.test', 'password' => 'password']);
    }

    private function staff(): User
    {
        return User::firstOrCreate(['username' => 'staff'], ['name' => 'Staff', 'email' => 's@example.test', 'password' => 'password']);
    }

    private function configure(bool $on = true, string $day = '5', string $time = '08:30'): void
    {
        app(MophAlertSettings::class)->save($on, $day, $time, ['client_key' => self::CLIENT, 'secret_key' => self::SECRET]);
    }

    private function at(string $bangkok): void
    {
        $this->travelTo(Carbon::parse($bangkok, 'Asia/Bangkok'));
    }

    // ---- the page ----

    public function test_only_an_admin_opens_the_page(): void
    {
        $this->get(route('admin.moph-alert.show'))->assertRedirect(route('login'));
        $this->actingAs($this->staff())->get(route('admin.moph-alert.show'))->assertForbidden();
        $this->actingAs($this->staff())->post(route('admin.moph-alert.test'))->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.moph-alert.show'))->assertOk()->assertSee('MOPH ALERT');
    }

    public function test_the_page_previews_the_message_with_totals_only(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.moph-alert.show'))->getContent();

        $this->assertMatchesRegularExpression('~ผ่านเกณฑ์</span><b>6</b>~u', $html);
        $this->assertMatchesRegularExpression('~ไม่ผ่านเกณฑ์</span><b>3</b>~u', $html);
        $this->assertStringContainsString('รวม 12 ตัวชี้วัด', $html);
    }

    public function test_the_keys_are_stored_encrypted_and_never_shown_again(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.moph-alert.update'), [
            'enabled' => '1', 'day' => '5', 'time' => '08:30', 'client_key' => self::CLIENT, 'secret_key' => self::SECRET,
        ])->assertRedirect(route('admin.moph-alert.show'));

        $raw = Setting::where('key', 'like', 'moph_alert.%')->pluck('value')->implode('|');
        $this->assertStringNotContainsString(self::CLIENT, $raw);
        $this->assertStringNotContainsString(self::SECRET, $raw);

        $page = $this->actingAs($admin)->get(route('admin.moph-alert.show'))->getContent();
        $this->assertStringNotContainsString(self::CLIENT, $page);
        $this->assertStringNotContainsString(self::SECRET, $page);
        $this->assertStringContainsString('บันทึกไว้แล้ว', $page);

        $log = json_encode(AuditLog::where('action', 'moph_alert.update')->get()->map->only('old_value', 'new_value'));
        $this->assertStringNotContainsString(self::CLIENT, $log);
        $this->assertStringNotContainsString(self::SECRET, $log);
        $this->assertTrue(app(MophAlertSettings::class)->switchedOn());
    }

    public function test_an_empty_key_box_keeps_the_saved_key(): void
    {
        $this->configure(false);

        $this->actingAs($this->admin())->post(route('admin.moph-alert.update'), ['enabled' => '1', 'day' => 'last', 'time' => '09:00', 'client_key' => '', 'secret_key' => ''])
            ->assertSessionHasNoErrors();

        $this->assertSame(['client_key' => self::CLIENT, 'secret_key' => self::SECRET], app(MophAlertSettings::class)->keys());
        $this->assertSame(['last', '09:00', true], [app(MophAlertSettings::class)->day(), app(MophAlertSettings::class)->time(), app(MophAlertSettings::class)->switchedOn()]);
    }

    public function test_it_cannot_be_switched_on_without_both_keys(): void
    {
        $this->actingAs($this->admin())->post(route('admin.moph-alert.update'), ['enabled' => '1', 'day' => '5', 'time' => '08:30', 'client_key' => self::CLIENT])
            ->assertSessionHas('error');

        $this->assertFalse(app(MophAlertSettings::class)->switchedOn());
        $this->assertSame(['secret-key'], app(MophAlertSettings::class)->missing());
    }

    public function test_the_day_and_time_are_checked(): void
    {
        foreach ([['day' => '29', 'time' => '08:30'], ['day' => '5', 'time' => '25:00'], ['day' => '0', 'time' => '08:30']] as $bad) {
            $this->actingAs($this->admin())->post(route('admin.moph-alert.update'), $bad + ['enabled' => '0'])->assertSessionHasErrors();
        }
    }

    // ---- when it is due ----

    public function test_it_is_due_from_the_chosen_day_and_time_in_thai_time(): void
    {
        $this->configure(true, '5', '08:30');
        $alert = app(MophAlertService::class);

        $this->assertNull($alert->dueMonth(CarbonImmutable::parse('2026-12-05 08:29', 'Asia/Bangkok')));
        $this->assertSame('2026-12', $alert->dueMonth(CarbonImmutable::parse('2026-12-05 08:30', 'Asia/Bangkok')));
        // The same moment expressed in UTC (01:30) is the same answer: the schedule is Thai time whatever the server's clock says.
        $this->assertSame('2026-12', $alert->dueMonth(CarbonImmutable::parse('2026-12-05 01:30', 'UTC')));
        $this->assertNull($alert->dueMonth(CarbonImmutable::parse('2026-12-05 01:29', 'UTC')));
    }

    public function test_a_machine_that_was_off_still_sends_within_a_day_and_then_skips_the_month(): void
    {
        $this->configure(true, '5', '08:30');
        $alert = app(MophAlertService::class);

        $this->assertSame('2026-12', $alert->dueMonth(CarbonImmutable::parse('2026-12-06 08:29', 'Asia/Bangkok')));
        $this->assertNull($alert->dueMonth(CarbonImmutable::parse('2026-12-06 08:30', 'Asia/Bangkok')));
    }

    public function test_the_last_day_of_the_month_follows_the_month_and_may_cross_midnight(): void
    {
        $this->configure(true, 'last', '23:30');
        $alert = app(MophAlertService::class);

        $this->assertNull($alert->dueMonth(CarbonImmutable::parse('2027-02-27 23:45', 'Asia/Bangkok')));
        $this->assertSame('2027-02', $alert->dueMonth(CarbonImmutable::parse('2027-02-28 23:45', 'Asia/Bangkok')));
        $this->assertSame('2027-02', $alert->dueMonth(CarbonImmutable::parse('2027-03-01 00:10', 'Asia/Bangkok')), 'still February\'s message after midnight');
    }

    public function test_nothing_is_due_while_switched_off_or_without_keys(): void
    {
        $this->configure(false);
        $this->assertNull(app(MophAlertService::class)->dueMonth(CarbonImmutable::parse('2026-12-05 09:00', 'Asia/Bangkok')));

        Setting::forgetKeys(['moph_alert.keys']);
        app(MophAlertSettings::class)->save(true, '5', '08:30', []);
        $this->assertNull(app(MophAlertService::class)->dueMonth(CarbonImmutable::parse('2026-12-05 09:00', 'Asia/Bangkok')));
    }

    // ---- sending ----

    public function test_the_command_sends_once_with_only_totals_and_the_keys_in_the_headers(): void
    {
        $this->configure(true, '5', '08:30');
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);
        $this->at('2026-12-05 09:00');

        Artisan::call('rdu:send-alert');
        Artisan::call('rdu:send-alert');   // the cron runs every five minutes

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $body = json_encode($request->data(), JSON_UNESCAPED_UNICODE);
            $this->assertSame(MophAlertService::ENDPOINT, $request->url());
            $this->assertSame([self::CLIENT], $request->header('client-key'));
            $this->assertSame([self::SECRET], $request->header('secret-key'));
            $this->assertStringNotContainsString(self::CLIENT, $body);
            $this->assertStringNotContainsString(self::SECRET, $body);
            $this->assertStringContainsString('ไม่ผ่านเกณฑ์', $body);
            $this->assertStringContainsString('รวม 12 ตัวชี้วัด', $body);
            $this->assertStringNotContainsString('http', preg_replace('~"https?://[^"]*moph[^"]*"~', '', $body), 'no picture or link from the web');
            foreach (['HN', 'fullname', 'doctor', 'KPI0'] as $never) {
                $this->assertStringNotContainsString($never, $body);
            }

            return true;
        });
        $this->assertSame('2026-12', app(MophAlertSettings::class)->lastSentFor());
        $this->assertSame(1, AuditLog::where('action', 'moph_alert.sent')->count());
    }

    public function test_a_refused_message_is_not_marked_sent_and_is_tried_again(): void
    {
        $this->configure(true, '5', '08:30');
        Http::fake(['*' => Http::sequence()->push('bad key', 401)->push(['ok' => true], 200)]);
        $this->at('2026-12-05 09:00');

        $this->assertSame(1, Artisan::call('rdu:send-alert'));
        $this->assertNull(app(MophAlertSettings::class)->lastSentFor());
        $this->assertSame(1, AuditLog::where('action', 'moph_alert.failed')->count());

        $this->at('2026-12-05 09:05');
        $this->assertSame(0, Artisan::call('rdu:send-alert'));
        $this->assertSame('2026-12', app(MophAlertSettings::class)->lastSentFor());
    }

    public function test_an_unreachable_server_is_reported_not_thrown(): void
    {
        $this->configure(true, '5', '08:30');
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 6: could not resolve host'));
        $this->at('2026-12-05 09:00');

        $this->assertSame(1, Artisan::call('rdu:send-alert'));
        $this->assertNull(app(MophAlertSettings::class)->lastSentFor());
    }

    public function test_nothing_is_sent_before_the_time(): void
    {
        $this->configure(true, '5', '08:30');
        Http::fake();
        $this->at('2026-12-05 08:00');

        Artisan::call('rdu:send-alert');

        Http::assertNothingSent();
    }

    // ---- the test button ----

    public function test_the_test_button_sends_a_marked_message_and_does_not_use_up_the_month(): void
    {
        $this->configure(false);
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

        $page = $this->actingAs($this->admin())->post(route('admin.moph-alert.test'))->assertRedirect(route('admin.moph-alert.show'));
        $html = $this->actingAs($this->admin())->get(route('admin.moph-alert.show'))->getContent();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => str_contains(json_encode($r->data(), JSON_UNESCAPED_UNICODE), '[ทดสอบ]'));
        $this->assertNull(app(MophAlertSettings::class)->lastSentFor());
        $this->assertStringContainsString('ส่งข้อความทดสอบแล้ว', $html);
        $this->assertSame(1, AuditLog::where('action', 'moph_alert.test')->count());
    }

    public function test_the_test_button_needs_saved_keys(): void
    {
        Http::fake();

        $this->actingAs($this->admin())->post(route('admin.moph-alert.test'))->assertSessionHas('error');

        Http::assertNothingSent();
    }

    public function test_a_refusal_is_shown_without_the_keys_even_if_the_server_echoes_them(): void
    {
        $this->configure(false);
        Http::fake(['*' => Http::response('invalid key '.self::SECRET.' / '.self::CLIENT, 403)]);

        $this->actingAs($this->admin())->post(route('admin.moph-alert.test'));
        $page = $this->actingAs($this->admin())->get(route('admin.moph-alert.show'))->getContent();
        $log = json_encode(AuditLog::where('action', 'moph_alert.test')->get()->map->only('new_value'));

        $this->assertStringContainsString('HTTP 403', $page);
        foreach ([$page, $log] as $where) {
            $this->assertStringNotContainsString(self::SECRET, $where);
            $this->assertStringNotContainsString(self::CLIENT, $where);
        }
    }
}
