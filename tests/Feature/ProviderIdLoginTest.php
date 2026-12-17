<?php

namespace Tests\Feature;

use App\Database\RduDatabaseConnectionFactory;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\DatabaseConfigService;
use App\Services\ProviderIdSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** การเข้าสู่ระบบด้วย Provider ID (CONTEXT.md, ADR 0008), against stand-ins for Health ID, Provider ID and HOSxP. */
class ProviderIdLoginTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedDrugCodeSets = false;

    private const CID = ['doctor1' => '1100000000001', 'nurse1' => '1100000000002', 'twice_a' => '1100000000003',
        'twice_b' => '1100000000003', 'left' => '1100000000004', 'stranger' => '1100000000009'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        config(['database.connections.fake_hosxp' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'rdu.update_check.enabled' => false]);
        $hosxp = DB::connection('fake_hosxp');
        $hosxp->statement('CREATE TABLE officer (officer_login_name TEXT, officer_login_password_md5 TEXT, officer_login_password TEXT,
            officer_name TEXT, officer_active TEXT, officer_cid TEXT, officer_doctor_code TEXT)');
        $hosxp->statement('CREATE TABLE doctor (code TEXT, cid TEXT)');
        $hosxp->table('doctor')->insert([['code' => '001', 'cid' => '1-1000-00000-00-1'], ['code' => '002', 'cid' => '9999999999999']]);
        foreach ([
            ['doctor1', 'Doctor One', 'Y', '', '001'],                  // known only through the doctor table, with dashes
            ['nurse1', 'Nurse One', 'Y', self::CID['nurse1'], '002'],   // its own number wins over the doctor table's
            ['twice_a', 'Twice, ward', 'Y', self::CID['twice_a'], null],
            ['twice_b', 'Twice, OPD', 'Y', self::CID['twice_b'], null],
            ['left', 'Left', 'N', self::CID['left'], null],
            ['no_number', 'No number', 'Y', null, null],
        ] as [$login, $name, $active, $cid, $doctor]) {
            $hosxp->table('officer')->insert(['officer_login_name' => $login, 'officer_name' => $name, 'officer_active' => $active,
                'officer_cid' => $cid, 'officer_doctor_code' => $doctor, 'officer_login_password_md5' => md5('pass')]);
        }
        $this->mock(DatabaseConfigService::class, fn ($m) => $m->shouldReceive('hasConfig')->andReturnTrue()
            ->shouldReceive('getSafeConfig')->andReturn(null));
        $this->mock(RduDatabaseConnectionFactory::class, fn ($m) => $m->shouldReceive('make')->andReturn($hosxp));
    }

    // ---- helpers ----

    private function form(array $override = []): array
    {
        $set = fn (string $env) => ['redirect_uri' => 'http://localhost/login/provider-id/callback', 'health_client_id' => "{$env}-health-id",
            'health_client_secret' => "{$env}-health-secret", 'provider_client_id' => "{$env}-provider-id", 'provider_secret_key' => "{$env}-provider-secret"];

        return array_replace_recursive(['enabled' => '1', 'prd' => $set('prd'), 'uat' => $set('uat')], $override);
    }

    private function configure(array $override = []): void
    {
        app(ProviderIdSettings::class)->save($this->form($override));
    }

    private function admin(): User
    {
        return User::firstOrCreate(['username' => 'nuttapong'], ['name' => 'Admin', 'email' => 'a@example.test', 'password' => 'x']);
    }

    /** The two services, answering for the holder of $cid. */
    private function services(string $cid, string $health = 'https://moph.id.th', string $provider = 'https://provider.id.th'): void
    {
        Http::fake([
            "{$health}/api/v1/token"             => Http::response(['status' => 'success', 'data' => ['access_token' => 'health-token']]),
            "{$provider}/api/v1/services/token"   => Http::response(['status' => 200, 'data' => ['access_token' => 'provider-token']]),
            "{$provider}/api/v1/services/profile" => Http::response(['status' => 200, 'data' => ['hash_cid' => strtoupper(hash('sha256', $cid)), 'name_th' => 'ชื่อ ทดสอบ']]),
        ]);
    }

    /** Presses the button and comes back from Health ID with a code. */
    private function signIn(): TestResponse
    {
        $query = $this->authorizeQuery($this->get('/login/provider-id'));

        return $this->get('/login/provider-id/callback?'.http_build_query(['code' => 'the-code', 'state' => $query['state']]));
    }

    private function authorizeQuery(TestResponse $response): array
    {
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query;
    }

    // ---- the login page ----

    public function test_the_button_is_there_only_when_switched_on_and_hosxp_sign_in_stays(): void
    {
        $this->get('/login')->assertDontSee('Provider ID')->assertSee('name="password"', false);

        $this->configure(['enabled' => '0']);
        $this->get('/login')->assertDontSee('Provider ID');
        $this->get('/login/provider-id')->assertRedirect('/login');

        $this->configure();
        $this->get('/login')->assertSee('เข้าสู่ระบบด้วย Provider ID')->assertSee('name="password"', false);
    }

    public function test_the_button_needs_a_complete_production_set(): void
    {
        $this->configure(['prd' => ['health_client_id' => '']]);   // UAT alone is complete

        $this->get('/login')->assertDontSee('Provider ID');
    }

    // ---- signing in ----

    public function test_the_browser_is_sent_to_health_id_with_the_registered_address_and_a_state(): void
    {
        $this->configure();

        $response = $this->get('/login/provider-id');

        $this->assertStringStartsWith('https://moph.id.th/oauth/redirect?', $response->headers->get('Location'));
        $query = $this->authorizeQuery($response);
        $this->assertSame(['prd-health-id', 'http://localhost/login/provider-id/callback', 'code'],
            [$query['client_id'], $query['redirect_uri'], $query['response_type']]);
        $this->assertGreaterThanOrEqual(32, strlen($query['state']));
    }

    public function test_someone_known_to_hosxp_is_signed_in_as_their_hosxp_account(): void
    {
        $this->configure();
        $this->services(self::CID['doctor1']);

        $this->signIn()->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
        $this->assertSame('doctor1', auth()->user()->username);
        $this->assertSame('Doctor One', auth()->user()->name);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://moph.id.th/api/v1/token' && $r->isForm()
            && $r['grant_type'] === 'authorization_code' && $r['code'] === 'the-code' && $r['client_secret'] === 'prd-health-secret'
            && $r['redirect_uri'] === 'http://localhost/login/provider-id/callback');
        Http::assertSent(fn (Request $r) => $r->url() === 'https://provider.id.th/api/v1/services/token'
            && $r['token_by'] === 'Health ID' && $r['token'] === 'health-token' && $r['secret_key'] === 'prd-provider-secret');
        Http::assertSent(fn (Request $r) => $r->url() === 'https://provider.id.th/api/v1/services/profile'
            && $r->hasHeader('Authorization', 'Bearer provider-token') && $r->hasHeader('client-id', 'prd-provider-id') && $r->hasHeader('secret-key', 'prd-provider-secret'));
    }

    public function test_the_officer_s_own_id_number_is_used_before_the_doctor_table_s(): void
    {
        $this->configure();
        $this->services(self::CID['nurse1']);

        $this->signIn();

        $this->assertSame('nurse1', auth()->user()?->username);
    }

    public function test_nobody_else_gets_in(): void
    {
        foreach (['stranger', 'left'] as $who) {
            $this->configure();
            $this->services(self::CID[$who]);

            $this->followRedirects($this->signIn())->assertSee('ไม่พบบัญชี HOSxP ที่ใช้งานอยู่');
            $this->assertGuest();
        }
        $this->assertSame(0, User::count());
    }

    public function test_officers_without_an_id_number_never_match(): void
    {
        $this->configure();
        $this->services('');   // a profile hashed from nothing

        $this->signIn();

        $this->assertGuest();
    }

    public function test_the_owner_of_two_accounts_picks_one_of_them_and_nothing_else(): void
    {
        $this->configure();
        $this->services(self::CID['twice_a']);

        $this->signIn()->assertRedirect(route('provider-id.choose'));
        $this->assertGuest();
        $this->get(route('provider-id.choose'))->assertOk()->assertSee('Twice, ward')->assertSee('Twice, OPD')->assertDontSee('Doctor One');

        $this->post(route('provider-id.choose'), ['username' => 'doctor1'])->assertSessionHasErrors();
        $this->assertGuest();

        $this->post(route('provider-id.choose'), ['username' => 'twice_b'])->assertRedirect(route('dashboard'));
        $this->assertSame('twice_b', auth()->user()->username);
    }

    public function test_the_choice_cannot_be_reached_without_signing_in_and_runs_out(): void
    {
        $this->get(route('provider-id.choose'))->assertRedirect('/login');
        $this->post(route('provider-id.choose'), ['username' => 'twice_b'])->assertRedirect('/login');

        $this->configure();
        $this->services(self::CID['twice_a']);
        $this->signIn();
        $this->travel(6)->minutes();
        $this->post(route('provider-id.choose'), ['username' => 'twice_b'])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_the_choice_is_gone_once_the_owner_goes_back_or_starts_again(): void
    {
        $this->configure();
        $this->services(self::CID['twice_a']);

        foreach (['/login', '/login/provider-id'] as $leaving) {   // the next person at a shared PC
            $this->signIn()->assertRedirect(route('provider-id.choose'));
            $this->get($leaving);
            $this->post(route('provider-id.choose'), ['username' => 'twice_b'])->assertRedirect('/login');
            $this->assertGuest();
        }
    }

    public function test_the_choice_is_kept_in_a_fresh_session(): void
    {
        $this->configure();
        $this->services(self::CID['twice_a']);
        $state = $this->authorizeQuery($this->get('/login/provider-id'))['state'];
        $before = session()->getId();

        $this->withCookie(config('session.cookie'), $before)
            ->get("/login/provider-id/callback?code=x&state={$state}")->assertRedirect(route('provider-id.choose'));

        $this->assertNotSame($before, session()->getId());
    }

    public function test_an_officer_without_a_login_name_is_no_account(): void
    {
        DB::connection('fake_hosxp')->table('officer')->insert(['officer_login_name' => ' ', 'officer_name' => 'Blank', 'officer_active' => 'Y', 'officer_cid' => self::CID['stranger']]);
        $this->configure();
        $this->services(self::CID['stranger']);

        $this->signIn()->assertRedirect('/login');

        $this->assertGuest();
    }

    // ---- what can go wrong on the way ----

    public function test_a_hosxp_failure_does_not_log_the_hashed_id_number(): void
    {
        ini_set('zend.exception_ignore_args', '0');
        $this->configure();
        $this->services(self::CID['doctor1']);
        Exceptions::fake();
        $this->mock(RduDatabaseConnectionFactory::class, fn ($m) => $m->shouldReceive('make')->andReturnUsing(fn () => throw new \RuntimeException('HOSxP is down')));

        $this->followRedirects($this->signIn())->assertSee('อ่านรายชื่อเจ้าหน้าที่จาก HOSxP ไม่ได้');

        Exceptions::assertReported(fn (\RuntimeException $e) => ! str_contains($e->getTraceAsString(), substr(hash('sha256', self::CID['doctor1']), 0, 10)));
    }

    public function test_an_answer_that_was_not_asked_for_is_refused(): void
    {
        $this->configure();
        $this->services(self::CID['doctor1']);

        $this->get('/login/provider-id/callback?code=x&state=made-up')->assertRedirect('/login');
        $this->get('/login/provider-id');
        $this->get('/login/provider-id/callback?code=x&state=made-up')->assertRedirect('/login');
        $this->get('/login/provider-id');
        $this->get('/login/provider-id/callback?code=x')->assertRedirect('/login');

        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_an_answer_works_once(): void
    {
        $this->configure();
        $this->services(self::CID['stranger']);
        $state = $this->authorizeQuery($this->get('/login/provider-id'))['state'];

        $this->get("/login/provider-id/callback?code=x&state={$state}");
        $sent = count(Http::recorded());
        $this->get("/login/provider-id/callback?code=x&state={$state}");

        $this->assertCount($sent, Http::recorded());
    }

    public function test_each_failure_says_what_to_do(): void
    {
        $this->configure();

        $cases = [
            'ไม่มี Provider ID'     => ['https://moph.id.th/*' => Http::response(['data' => ['access_token' => 't']]),
                'https://provider.id.th/*' => Http::response(['status' => 400, 'message' => 'This user has not provider id'], 400)],
            'ท่านไม่มี Provider ID' => ['https://moph.id.th/*' => Http::response(['data' => ['access_token' => 't']]),
                'https://provider.id.th/api/v1/services/token' => Http::response(['data' => ['access_token' => 't']]),
                'https://provider.id.th/api/v1/services/profile' => Http::response(['status' => 404, 'message' => 'Not Found'], 404)],
            'ติดต่อระบบ Provider ID ไม่ได้' => ['*' => Http::failedConnection()],
            'ยืนยันตัวตนไม่สำเร็จ'   => ['https://moph.id.th/*' => Http::response(['message' => 'Code has been expired'], 422)],
        ];
        foreach ($cases as $message => $fake) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake($fake);
            $this->followRedirects($this->signIn())->assertSee($message)->assertSee('name="password"', false);
            $this->assertGuest();
        }
    }

    public function test_cancelling_at_health_id_goes_back_to_the_login_page(): void
    {
        $this->configure();
        $state = $this->authorizeQuery($this->get('/login/provider-id'))['state'];

        $this->get("/login/provider-id/callback?error=access_denied&state={$state}")->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_a_visitor_on_another_address_is_moved_to_the_registered_one_first(): void
    {
        $this->configure(['prd' => ['redirect_uri' => 'http://rdu.example.test/login/provider-id/callback']]);

        // The session cookie belongs to one host, so the state must be made on the host Health ID answers to.
        $this->get('http://localhost/login/provider-id')->assertRedirect('http://rdu.example.test/login/provider-id?moved=1');
        $this->assertStringStartsWith('https://moph.id.th/', $this->get('http://rdu.example.test/login/provider-id?moved=1')->headers->get('Location'));
        // Behind a proxy that hides the address this must not go round in circles.
        $this->assertStringStartsWith('https://moph.id.th/', $this->get('http://localhost/login/provider-id?moved=1')->headers->get('Location'));
    }

    // ---- settings ----

    public function test_only_admins_reach_the_settings(): void
    {
        $this->get('/admin/provider-id')->assertRedirect('/login');
        $other = User::firstOrCreate(['username' => 'other'], ['name' => 'o', 'email' => 'o@example.test', 'password' => 'x']);

        $this->actingAs($other)->get('/admin/provider-id')->assertForbidden();
        $this->actingAs($other)->post('/admin/provider-id', $this->form())->assertForbidden();
        $this->actingAs($other)->post('/admin/provider-id/test', ['environment' => 'uat'])->assertForbidden();
        $this->actingAs($this->admin())->get('/dashboard/counting-methods')->assertSee(route('admin.provider-id.show'));
    }

    public function test_secrets_are_stored_encrypted_and_never_shown_or_logged(): void
    {
        $this->actingAs($this->admin())->post('/admin/provider-id', $this->form())->assertSessionHasNoErrors()->assertSessionHas('success');

        $stored = Setting::pluck('value')->implode('|').AuditLog::all()->toJson();
        foreach (['prd-health-secret', 'prd-provider-secret', 'uat-health-secret', 'uat-provider-secret'] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
            $this->get('/admin/provider-id')->assertDontSee($secret);
        }
        $this->get('/admin/provider-id')->assertSee('prd-health-id');
        $this->assertSame(1, AuditLog::where('action', 'provider_id.update')->count());

        // Replacing one secret leaves nothing else different, so the log names it.
        $this->post('/admin/provider-id', $this->form(['prd' => ['health_client_secret' => '', 'provider_secret_key' => 'another-one'], 'uat' => ['health_client_secret' => '', 'provider_secret_key' => '']]));
        $this->assertSame(['prd.provider_secret_key'], AuditLog::where('action', 'provider_id.update')->latest('id')->first()->new_value['secrets_replaced']);
    }

    public function test_a_secret_left_empty_keeps_the_one_already_saved(): void
    {
        $this->configure();
        $this->actingAs($this->admin())->post('/admin/provider-id', $this->form(['prd' => ['health_client_secret' => '', 'provider_secret_key' => '', 'health_client_id' => 'new-id']]))
            ->assertSessionHasNoErrors();

        $saved = app(ProviderIdSettings::class)->credentials('prd');
        $this->assertSame(['new-id', 'prd-health-secret', 'prd-provider-secret'], [$saved['health_client_id'], $saved['health_client_secret'], $saved['provider_secret_key']]);
    }

    public function test_it_cannot_be_switched_on_before_the_production_set_is_complete(): void
    {
        $form = $this->form(['prd' => ['health_client_secret' => '']]);

        $this->followRedirects($this->actingAs($this->admin())->post('/admin/provider-id', $form))
            ->assertSee('ยังขาด Health ID: client_secret')->assertDontSee('prd-provider-secret');
        $this->assertFalse(app(ProviderIdSettings::class)->switchedOn());

        // What was typed is kept, so only the missing box has to be filled in before trying again.
        $retry = $this->form(['prd' => ['provider_secret_key' => ''], 'uat' => ['health_client_secret' => '', 'provider_secret_key' => '']]);
        $this->post('/admin/provider-id', $retry)->assertSessionHasNoErrors();
        $this->assertTrue(app(ProviderIdSettings::class)->enabled());
        $this->assertSame('prd-provider-secret', app(ProviderIdSettings::class)->credentials('prd')['provider_secret_key']);
    }

    public function test_a_rejected_form_drops_the_secrets_and_says_so(): void
    {
        $response = $this->actingAs($this->admin())->from('/admin/provider-id')->post('/admin/provider-id', $this->form(['prd' => ['redirect_uri' => 'http://localhost/elsewhere']]));

        $this->assertStringNotContainsString('secret', json_encode(session()->getOldInput()));
        $this->followRedirects($response)->assertSee('กรุณากรอกรหัสลับอีกครั้ง');
    }

    public function test_the_registered_address_must_lead_back_to_this_system(): void
    {
        foreach (['ftp://x/login/provider-id/callback', 'http://x/?a=/login/provider-id/callback', 'http://x/#/login/provider-id/callback', 'http://localhost/somewhere-else', 'not a url'] as $uri) {
            $this->actingAs($this->admin())->post('/admin/provider-id', $this->form(['prd' => ['redirect_uri' => $uri]]))
                ->assertSessionHasErrors('prd.redirect_uri');
        }
    }

    // ---- the test button ----

    private function runTest(string $environment): TestResponse
    {
        $this->actingAs($this->admin());
        $query = $this->authorizeQuery($this->post('/admin/provider-id/test', ['environment' => $environment]));

        return $this->get('/login/provider-id/callback?'.http_build_query(['code' => 'c', 'state' => $query['state'] ?? '']));
    }

    public function test_the_test_reports_the_account_without_signing_anyone_in(): void
    {
        $this->configure(['enabled' => '0']);
        $this->services(self::CID['doctor1'], 'https://uat-moph.id.th', 'https://uat-provider.id.th');

        $this->followRedirects($this->runTest('uat'))->assertSee('ทดสอบผ่าน')->assertSee('doctor1');

        $this->assertSame('nuttapong', auth()->user()->username);
    }

    public function test_the_test_says_which_step_failed(): void
    {
        $this->configure();
        Http::fake(['https://uat-moph.id.th/*' => Http::response(['data' => ['access_token' => 't']]),
            'https://uat-provider.id.th/*' => Http::response(['status' => 401, 'message' => 'Authentication is required to access this resource',
                'message_th' => 'Client Id หรือ Secret Key ไม่ตรงตามที่ได้ลงทะเบียนไว้'], 401)]);

        $this->followRedirects($this->runTest('uat'))->assertSee('ขั้นที่ 2')->assertSee('Secret Key ไม่ตรงตามที่ได้ลงทะเบียนไว้');
    }

    public function test_an_environment_that_is_not_filled_in_is_not_tested(): void
    {
        $this->configure(['uat' => ['provider_client_id' => '']]);

        $this->actingAs($this->admin())->from('/admin/provider-id')->post('/admin/provider-id/test', ['environment' => 'uat'])
            ->assertRedirect('/admin/provider-id')->assertSessionHas('error');
    }

    public function test_an_answer_without_its_state_is_reported_to_the_admin(): void
    {
        $this->configure();
        $this->actingAs($this->admin())->post('/admin/provider-id/test', ['environment' => 'uat']);

        $this->get('/login/provider-id/callback?code=c')->assertRedirect(route('admin.provider-id.show'))->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_a_test_answer_never_signs_in_a_guest(): void
    {
        $this->configure();
        $this->services(self::CID['doctor1'], 'https://uat-moph.id.th', 'https://uat-provider.id.th');
        $this->actingAs($this->admin());
        $state = $this->authorizeQuery($this->post('/admin/provider-id/test', ['environment' => 'uat']))['state'];
        auth()->logout();

        $this->get("/login/provider-id/callback?code=c&state={$state}")->assertRedirect('/login');

        $this->assertGuest();
        Http::assertNothingSent();
    }
}
