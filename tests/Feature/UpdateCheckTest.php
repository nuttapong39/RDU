<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UpdateCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UpdateCheckTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'api.github.com/repos/nuttapong39/RDU/releases/latest';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['rdu.version' => '1.0.0', 'rdu.update_check.enabled' => true]);
    }

    private function release(string $tag, string $url = 'https://github.com/nuttapong39/RDU/releases/tag/x'): void
    {
        Http::fake([self::API => Http::response(['tag_name' => $tag, 'html_url' => $url, 'draft' => false, 'prerelease' => false])]);
    }

    public function test_a_newer_release_is_reported(): void
    {
        $this->release('v1.2.0', 'https://github.com/nuttapong39/RDU/releases/tag/v1.2.0');

        $this->assertSame(
            ['version' => '1.2.0', 'url' => 'https://github.com/nuttapong39/RDU/releases/tag/v1.2.0'],
            app(UpdateCheckService::class)->available()
        );
    }

    public function test_the_same_or_an_older_release_is_not_reported(): void
    {
        $this->release('v1.0.0');
        $this->assertNull(app(UpdateCheckService::class)->available());

        Cache::flush();
        $this->release('v0.9.0');
        $this->assertNull(app(UpdateCheckService::class)->available());
    }

    public function test_versions_are_compared_as_numbers_not_text(): void
    {
        config(['rdu.version' => '1.9.0']);
        $this->release('v1.10.0');

        $this->assertSame('1.10.0', app(UpdateCheckService::class)->available()['version']);
    }

    public function test_nothing_is_checked_without_a_known_version(): void
    {
        config(['rdu.version' => '']);   // dev machine / Chiang Klang's git-based deploy
        Http::fake();

        $this->assertNull(app(UpdateCheckService::class)->available());
        Http::assertNothingSent();
    }

    public function test_nothing_is_checked_when_turned_off(): void
    {
        config(['rdu.update_check.enabled' => false]);
        Http::fake();

        $this->assertNull(app(UpdateCheckService::class)->available());
        Http::assertNothingSent();
    }

    public function test_being_offline_is_quiet_and_not_retried_on_every_page(): void
    {
        $attempts = 0;
        Http::fake([self::API => function () use (&$attempts) {
            $attempts++;
            throw new \Illuminate\Http\Client\ConnectionException('offline');
        }]);
        $service = app(UpdateCheckService::class);

        $this->assertNull($service->available());
        $this->assertNull($service->available());
        $this->assertSame(1, $attempts);
    }

    public function test_a_bad_answer_from_github_is_ignored(): void
    {
        Http::fake([self::API => Http::response(['message' => 'rate limited'], 403)]);
        $this->assertNull(app(UpdateCheckService::class)->available());

        Cache::flush();
        Http::fake([self::API => Http::response(['tag_name' => 'nightly', 'html_url' => 'https://x'])]);
        $this->assertNull(app(UpdateCheckService::class)->available());
    }

    public function test_the_request_carries_nothing_about_the_hospital(): void
    {
        $this->release('v1.1.0');
        app(UpdateCheckService::class)->available();

        Http::assertSent(function (Request $request) {
            return $request->method() === 'GET'
                && $request->data() === []
                && $request->header('User-Agent') === ['rdu-dashboard-update-check'];
        });
    }

    public function test_only_admins_see_the_notice(): void
    {
        $this->release('v1.2.0');
        $admin = User::factory()->create(['username' => 'nuttapong']);
        $other = User::factory()->create(['username' => 'someone']);

        $this->actingAs($admin)->get(route('dashboard'))->assertSee('มีรุ่นใหม่ 1.2.0');
        $this->actingAs($other)->get(route('dashboard'))->assertDontSee('มีรุ่นใหม่');
    }

    public function test_the_status_is_latest_when_the_newest_release_is_the_one_running(): void
    {
        $this->release('v1.0.0');

        $this->assertSame('latest', app(UpdateCheckService::class)->status()['state']);
    }

    public function test_the_status_is_new_with_the_release_when_a_newer_one_exists(): void
    {
        $this->release('v1.1.0');

        $status = app(UpdateCheckService::class)->status();

        $this->assertSame('new', $status['state']);
        $this->assertSame('1.1.0', $status['latest']['version']);
    }

    public function test_the_status_is_unknown_when_github_cannot_be_asked(): void
    {
        Http::fake([self::API => Http::response('', 500)]);

        $this->assertSame('unknown', app(UpdateCheckService::class)->status()['state']);
    }

    public function test_the_status_is_disabled_without_a_version_or_when_the_check_is_off(): void
    {
        config(['rdu.version' => '']);
        $this->assertSame('disabled', app(UpdateCheckService::class)->status()['state']);

        config(['rdu.version' => '1.0.0', 'rdu.update_check.enabled' => false]);
        $this->assertSame('disabled', app(UpdateCheckService::class)->status()['state']);
    }
}
