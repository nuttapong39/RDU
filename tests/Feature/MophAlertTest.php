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

    /** What the stubbed calculation returns for the year's indicators. */
    private \Illuminate\Support\Collection $rows;

    private bool $calcFails = false;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        // 12 indicators: 6 pass, 2 near, 3 fail, 1 without data.
        $statuses = array_merge(array_fill(0, 6, 'pass'), array_fill(0, 2, 'warning'), array_fill(0, 3, 'fail'), ['na']);
        $this->rows = collect(array_map(fn ($s) => ['status' => $s], $statuses));
        $this->instance(RduCalculationService::class, \Mockery::mock(app(RduCalculationService::class))
            ->shouldReceive('getOrCalculateMany')->andReturnUsing(fn () => $this->calcFails ? throw new \RuntimeException('hosxp down') : $this->rows)->getMock());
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

        $this->assertMatchesRegularExpression('~data-moph-row="pass".*?<b[^>]*>6</b>~su', $html);
        $this->assertMatchesRegularExpression('~data-moph-row="fail".*?<b[^>]*>3</b>~su', $html);
        $this->assertStringContainsString('รวม 12 ตัวชี้วัด', $html);
        $this->assertStringContainsString('<svg', $html, 'the status symbols are drawn as SVG on the page');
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

        // Not again at once: a wrong key would be sent every five minutes for a day. It waits an hour.
        $this->at('2026-12-05 09:05');
        $this->assertSame(0, Artisan::call('rdu:send-alert'));
        Http::assertSentCount(1);
        $this->assertSame(1, AuditLog::where('action', 'moph_alert.failed')->count());

        $this->at('2026-12-05 10:01');
        $this->assertSame(0, Artisan::call('rdu:send-alert'));
        $this->assertSame('2026-12', app(MophAlertSettings::class)->lastSentFor());
        Http::assertSentCount(2);
    }

    public function test_a_wrong_key_is_tried_once_an_hour_not_every_five_minutes(): void
    {
        $this->configure(true, '5', '08:30');
        Http::fake(['*' => Http::response('bad key', 401)]);

        foreach (range(0, 11) as $i) {   // a cron run every five minutes for an hour
            $this->at(Carbon::parse('2026-12-05 09:00', 'Asia/Bangkok')->addMinutes(5 * $i)->toDateTimeString());
            Artisan::call('rdu:send-alert');
        }

        Http::assertSentCount(1);
        $this->assertSame(1, AuditLog::where('action', 'moph_alert.failed')->count());
    }

    public function test_hosxp_being_down_is_a_failed_send_not_a_crash_and_nothing_is_sent(): void
    {
        $this->configure(true, '5', '08:30');
        Http::fake();
        $this->calcFails = true;
        $this->at('2026-12-05 09:00');

        $this->assertSame(1, Artisan::call('rdu:send-alert'));
        $this->assertNull(app(MophAlertSettings::class)->lastSentFor());
        $this->assertSame(1, AuditLog::where('action', 'moph_alert.failed')->count());

        $this->actingAs($this->admin())->post(route('admin.moph-alert.test'))->assertRedirect(route('admin.moph-alert.show'))
            ->assertSessionHas('moph_alert_test.ok', false);
        Http::assertNothingSent();
    }

    public function test_saving_the_settings_does_not_send_a_time_that_had_already_passed(): void
    {
        $this->configure(false, '5', '08:30');
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);
        $this->at('2026-12-05 09:00');   // inside the 24 hours after 08:30

        $this->actingAs($this->admin())->post(route('admin.moph-alert.update'), ['enabled' => '1', 'day' => '5', 'time' => '08:30']);
        Artisan::call('rdu:send-alert');
        Http::assertNothingSent();

        // The next month still goes out as scheduled.
        $this->at('2027-01-05 08:35');
        Artisan::call('rdu:send-alert');
        Http::assertSentCount(1);
        $this->assertSame('2027-01', app(MophAlertSettings::class)->lastSentFor());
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

    // ---- the card ----

    /** The one Flex message the command sends. */
    private function card(bool $test = false): array
    {
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);
        app(MophAlertService::class)->send($test);
        $sent = null;
        Http::assertSent(function (Request $request) use (&$sent) {
            $sent = $request->data();

            return true;
        });

        return $sent['messages'];
    }

    public function test_only_one_flex_card_is_sent_with_the_systems_colours(): void
    {
        $this->configure(false);

        $messages = $this->card();
        $json = json_encode($messages, JSON_UNESCAPED_UNICODE);

        $this->assertCount(1, $messages, 'no plain text message in front of the card');
        $this->assertSame('flex', $messages[0]['type']);
        $this->assertSame('ผ่านเกณฑ์ 6 จาก 12 ตัวชี้วัด', substr($messages[0]['altText'], -strlen('ผ่านเกณฑ์ 6 จาก 12 ตัวชี้วัด')));
        $this->assertSame('linearGradient', $messages[0]['contents']['header']['background']['type']);
        foreach (['#5b2fc0', '#059669', '#d97706', '#dc2626', '#94a3b8'] as $colour) {
            $this->assertStringContainsString($colour, $json);
        }
        $this->assertStringNotContainsString('"type":"image"', $json, 'no picture unless a logo address is saved');

        $rows = $messages[0]['contents']['header']['contents'];
        $this->assertCount(1, $rows[0]['contents'], 'top row: the hospital name only, no logo');
        $this->assertCount(2, $rows[1]['contents'], 'bottom row: the heading, then the capsule in the corner');
        $this->assertSame(0, $rows[1]['contents'][1]['flex']);
        $this->assertSame(MophAlertService::CAPSULE, $rows[1]['contents'][1]['contents'][0]['text']);
        $this->assertStringContainsString(MophAlertService::CAPSULE, json_encode($messages, JSON_UNESCAPED_UNICODE));
    }

    public function test_the_card_names_the_failing_indicators_but_no_figures_or_codes(): void
    {
        $this->configure(false);
        $indicators = \App\Models\RduIndicator::active()->ordered()->get();
        $this->rows = $indicators->map(fn ($ind, $i) => ['status' => $i < 4 ? 'fail' : 'pass', 'indicator' => $ind, 'percentage' => 12.3]);

        $json = json_encode($this->card(), JSON_UNESCAPED_UNICODE);

        foreach ($indicators->take(3) as $ind) {
            $this->assertStringContainsString($ind->shortName(), $json);
        }
        $this->assertStringNotContainsString($indicators[3]->shortName(), $json, 'only the first three are named');
        $this->assertStringContainsString('และอีก 1 ตัวชี้วัด', $json);
        $this->assertStringNotContainsString('12.3', $json);
        $this->assertStringNotContainsString('KPI0', $json);
    }

    public function test_the_card_has_no_failing_list_when_nothing_fails(): void
    {
        $this->configure(false);
        $this->rows = collect([['status' => 'pass'], ['status' => 'na']]);

        $this->assertStringNotContainsString('ต้องดูก่อน', json_encode($this->card(), JSON_UNESCAPED_UNICODE));
    }

    public function test_a_saved_https_logo_is_the_picture_in_the_header_and_http_is_refused(): void
    {
        $this->configure(false);
        $admin = $this->admin();
        $post = ['enabled' => '0', 'day' => '5', 'time' => '08:30'];

        $this->actingAs($admin)->post(route('admin.moph-alert.update'), $post + ['logo_url' => 'http://example.test/logo.png'])->assertSessionHasErrors('logo_url');
        $this->assertSame('', app(MophAlertSettings::class)->logoUrl());

        $this->actingAs($admin)->post(route('admin.moph-alert.update'), $post + ['logo_url' => 'https://example.test/logo.png'])->assertSessionHasNoErrors();
        $header = $this->card()[0]['contents']['header'];
        $this->assertSame('https://example.test/logo.png', $header['contents'][0]['contents'][0]['url']);
        $this->assertCount(2, $header['contents'][0]['contents'], 'top row: logo, then the name');

        $this->actingAs($admin)->post(route('admin.moph-alert.update'), $post + ['logo_url' => ''])->assertSessionHasNoErrors();
        $this->assertSame('', app(MophAlertSettings::class)->logoUrl());
    }

    public function test_a_test_card_is_marked_in_the_header_and_the_chat_list(): void
    {
        $this->configure(false);

        $card = $this->card(test: true)[0];

        $this->assertStringContainsString('[ทดสอบ]', $card['altText']);
        $this->assertStringContainsString('[ทดสอบ]', json_encode($card['contents']['header'], JSON_UNESCAPED_UNICODE));
    }
}
