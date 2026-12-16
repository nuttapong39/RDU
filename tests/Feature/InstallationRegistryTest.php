<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\FacilityProfileService;
use App\Services\InstallationRegistryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** ทะเบียนการติดตั้ง / การรายงานตัว (CONTEXT.md, ADR 0007). */
class InstallationRegistryTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedDrugCodeSets = false;

    private const URL = 'https://registry.example.test/rdu-registry.php';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['rdu.version' => '1.2.3', 'rdu.registry.url' => self::URL, 'rdu.registry.read_key' => '',
            'rdu.update_check.enabled' => false]);
        app(FacilityProfileService::class)->flush();
    }

    private function facility(string $hospcode = '11179'): void
    {
        Setting::putValue('facility.name', 'โรงพยาบาลตัวอย่าง');
        Setting::putValue('facility.short_name', 'รพ.ตัวอย่าง');
        Setting::putValue('facility.province_code', '55');
        Setting::putValue('facility.hospcode', $hospcode);
        app(FacilityProfileService::class)->flush();
    }

    private function user(string $username = 'nuttapong'): User
    {
        return User::firstOrCreate(['username' => $username], [
            'name' => "User {$username}", 'email' => "{$username}@example.test", 'password' => 'password',
        ]);
    }

    private function row(string $hospcode, string $lastSeen): array
    {
        return ['hospcode' => $hospcode, 'name' => "รพ.{$hospcode}", 'province' => '55', 'version' => '1.2.3',
            'first_seen' => $lastSeen, 'last_seen' => $lastSeen, 'last_login_on' => '2026-12-01'];
    }

    public function test_check_in_sends_only_the_agreed_fields(): void
    {
        $this->facility();
        Auth::login($this->user());
        Http::fake([self::URL => Http::response(['ok' => true])]);

        $this->artisan('rdu:check-in')->assertSuccessful();

        Http::assertSent(function (Request $request) {
            $this->assertSame(['hospcode', 'name', 'province', 'version', 'last_login_on'], array_keys($request->data()));

            return $request->url() === self::URL && $request['hospcode'] === '11179'
                && $request['last_login_on'] === now('Asia/Bangkok')->toDateString();
        });
    }

    public function test_nothing_is_sent_when_switched_off_unconfigured_or_without_an_address(): void
    {
        Http::fake();

        $this->artisan('rdu:check-in')->assertSuccessful();   // no facility yet

        $this->facility();
        Setting::putValue('registry.enabled', '0');
        $this->artisan('rdu:check-in')->assertSuccessful();

        Setting::putValue('registry.enabled', '1');
        config(['rdu.registry.url' => '']);
        $this->artisan('rdu:check-in')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_an_unreachable_registry_is_not_an_error(): void
    {
        $this->facility();
        Http::fake([self::URL => Http::response('down', 500)]);

        $this->artisan('rdu:check-in')->assertSuccessful();
    }

    public function test_the_facility_page_switches_check_in_off_and_on(): void
    {
        $this->facility();
        $form = ['name' => 'โรงพยาบาลตัวอย่าง', 'short_name' => 'รพ.ตัวอย่าง', 'province_code' => '55', 'hospcode' => '11179'];

        $this->actingAs($this->user())->get('/admin/facility')->assertSee('name="registry_enabled"', false);
        $this->actingAs($this->user())->post('/admin/facility', $form + ['registry_enabled' => '0']);
        $this->assertFalse(app(InstallationRegistryService::class)->enabled());

        $this->actingAs($this->user())->post('/admin/facility', $form + ['registry_enabled' => '1']);
        $this->assertTrue(app(InstallationRegistryService::class)->enabled());
    }

    public function test_the_list_exists_only_where_the_read_key_is_set_and_only_for_admins(): void
    {
        $this->actingAs($this->user())->get('/admin/installations')->assertForbidden();

        config(['rdu.registry.read_key' => 'secret-key']);
        $this->actingAs($this->user('someone'))->get('/admin/installations')->assertForbidden();
    }

    public function test_the_list_shows_active_and_inactive_hospitals_and_hides_rows(): void
    {
        config(['rdu.registry.read_key' => 'secret-key']);
        Http::fake([self::URL => Http::response(['rows' => [
            $this->row('99901', now()->subHours(3)->toIso8601String()),
            $this->row('99902', now()->subHours(30)->toIso8601String()),
        ]])]);

        $this->actingAs($this->user())->get('/admin/installations')->assertOk()
            ->assertSeeInOrder(['99901', 'Active', '99902', 'Inactive'])
            ->assertDontSee('secret-key');
        Http::assertSent(fn (Request $r) => $r->hasHeader('X-Registry-Key', 'secret-key'));

        // Read again within two hours: the cached answer is used.
        $this->actingAs($this->user())->get('/admin/installations')->assertOk();
        Http::assertSentCount(1);

        $this->actingAs($this->user())->post('/admin/installations/visibility', ['hospcode' => '99902', 'hidden' => '1']);
        $this->actingAs($this->user())->get('/admin/installations')->assertDontSee('รพ.99902');
        $this->actingAs($this->user())->get('/admin/installations?hidden=1')->assertSee('รพ.99902');
    }

    public function test_times_are_shown_in_thai_time(): void
    {
        config(['rdu.registry.read_key' => 'secret-key']);
        $this->travelTo('2026-12-16 13:00:00');
        Http::fake([self::URL => Http::response(['rows' => [$this->row('99901', '2026-12-16T12:16:00+00:00')]])]);

        $this->actingAs($this->user())->get('/admin/installations')->assertSee('16/12/2026 19:16')->assertSee('01/12/2026');
    }

    public function test_the_last_list_is_kept_when_the_registry_cannot_be_reached(): void
    {
        config(['rdu.registry.read_key' => 'secret-key']);
        Http::fakeSequence()->push(['rows' => [$this->row('99901', now()->toIso8601String())]])->push('down', 500);

        $this->actingAs($this->user())->get('/admin/installations')->assertSee('99901');
        $this->actingAs($this->user())->get('/admin/installations?refresh=1')
            ->assertSee('99901')->assertSee('ดึงข้อมูลใหม่ไม่สำเร็จ');
    }

    public function test_the_receiver_stores_check_ins_and_lists_them_to_the_key_holder_only(): void
    {
        defined('RDU_REGISTRY_LIB') || define('RDU_REGISTRY_LIB', true);
        require_once base_path('docs/registry-receiver/rdu-registry.php');

        $file = tempnam(sys_get_temp_dir(), 'reg').'.php';
        $send = fn (array $body) => rdu_registry_handle('POST', json_encode($body), '', 'k3y', $file);
        $checkIn = ['hospcode' => '11179', 'name' => 'โรงพยาบาลเชียงกลาง', 'province' => '55', 'version' => '0.1.12', 'last_login_on' => '2026-12-16'];

        $this->assertSame(200, $send($checkIn)[0]);
        $this->assertSame(200, $send(['version' => '0.1.13'] + $checkIn)[0]);
        $this->assertSame(422, $send(['hospcode' => 'abc'] + $checkIn)[0]);
        $this->assertSame(422, rdu_registry_handle('POST', str_repeat('x', 5000), '', 'k3y', $file)[0]);
        $this->assertSame(403, rdu_registry_handle('GET', '', 'wrong', 'k3y', $file)[0]);
        $this->assertSame(403, rdu_registry_handle('GET', '', '', '', $file)[0]);

        [$status, $body] = rdu_registry_handle('GET', '', 'k3y', 'k3y', $file);
        $this->assertSame(200, $status);
        $this->assertCount(1, $body['rows']);
        $this->assertSame('0.1.13', $body['rows'][0]['version']);
        $this->assertArrayHasKey('first_seen', $body['rows'][0]);

        // The data file answers nothing when a browser asks for it: PHP exits before the JSON.
        $this->assertStringStartsWith('<?php exit; ?>', file_get_contents($file));
    }
}
