<?php

namespace Tests\Feature;

use App\Services\DatabaseConfigService;
use App\Services\HosxpAccessStatus;
use App\Services\HosxpSetupProbe;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Whether the read-only HOSxP user can still SELECT every table this release reads, kept after the setup wizard has
 * closed for good (docs/plans/update-flow.md section 1).
 */
class HosxpAccessStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['rdu.version' => '0.2.0']);
        app(DatabaseConfigService::class)->save([
            'host' => '10.0.0.5', 'port' => 5432, 'database' => 'hosxp', 'schema' => 'public',
            'username' => 'rdu_readonly', 'password' => 'secret',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param list<string> $statuses one per call, applied to every table of that call */
    private function probeReturning(array ...$calls): \Mockery\MockInterface
    {
        return $this->mock(HosxpSetupProbe::class, function ($mock) use ($calls) {
            $results = array_map(fn (array $rows) => array_map(
                fn ($status, $table) => ['table' => $table, 'scope' => 'x', 'status' => $status],
                array_values($rows), array_keys($rows)
            ), $calls);
            $mock->shouldReceive('tableAccess')->andReturn(...$results);
        });
    }

    public function test_a_check_keeps_the_result_with_the_time_and_the_version(): void
    {
        Carbon::setTestNow('2026-12-23 09:00:00');
        $this->probeReturning(['patient' => 'ok', 'opdscreen' => 'denied']);

        $status = app(HosxpAccessStatus::class)->refresh();

        $this->assertSame('0.2.0', $status['version']);
        $this->assertSame('2026-12-23 09:00:00', $status['checked_at']->format('Y-m-d H:i:s'));
        $this->assertTrue($status['reachable']);
        $this->assertEquals($status, app(HosxpAccessStatus::class)->last());
    }

    public function test_problems_are_the_tables_that_cannot_be_read(): void
    {
        $this->probeReturning(['patient' => 'ok', 'opdscreen' => 'denied', 'drugusage' => 'missing']);
        $service = app(HosxpAccessStatus::class);

        $this->assertSame(['opdscreen', 'drugusage'], array_column($service->problems($service->refresh()), 'table'));
    }

    public function test_a_connection_that_cannot_be_made_is_not_reported_as_missing_permission(): void
    {
        $this->probeReturning(['patient' => 'error', 'opdscreen' => 'error']);
        $service = app(HosxpAccessStatus::class);

        $status = $service->refresh();

        $this->assertFalse($status['reachable']);
        $this->assertSame([], $service->problems($status));
    }

    public function test_nothing_is_probed_before_the_hosxp_connection_is_set_up(): void
    {
        $this->mock(HosxpSetupProbe::class)->shouldNotReceive('tableAccess');
        // a fresh install: no connection file yet
        @unlink(storage_path('app/private/config/rdu_database.json'));

        $this->assertNull(app(HosxpAccessStatus::class)->refresh());
        $this->assertNull(app(HosxpAccessStatus::class)->ensure());
    }

    public function test_ensure_probes_once_when_there_is_no_result_and_then_reads_the_kept_one(): void
    {
        $this->probeReturning(['patient' => 'ok']);   // a second call would exhaust the mock and repeat; counted below
        $service = app(HosxpAccessStatus::class);

        $first  = $service->ensure();
        $second = $service->ensure();

        $this->assertEquals($first, $second);
        $this->mock(HosxpSetupProbe::class)->shouldNotReceive('tableAccess');
        $this->assertNotNull(app(HosxpAccessStatus::class)->ensure());
    }

    public function test_a_result_from_an_older_version_is_checked_again(): void
    {
        $this->probeReturning(['opdscreen' => 'denied'], ['opdscreen' => 'ok']);
        $service = app(HosxpAccessStatus::class);
        $service->ensure();

        config(['rdu.version' => '0.2.1']);

        $this->assertSame('ok', app(HosxpAccessStatus::class)->ensure()['tables'][0]['status']);
    }

    public function test_opening_the_page_checks_again_only_when_the_result_is_ten_minutes_old(): void
    {
        Carbon::setTestNow('2026-12-23 09:00:00');
        $this->probeReturning(['opdscreen' => 'denied'], ['opdscreen' => 'ok']);
        $service = app(HosxpAccessStatus::class);
        $service->refresh();

        Carbon::setTestNow('2026-12-23 09:09:00');
        $this->assertSame('denied', $service->refreshIfStale()['tables'][0]['status']);

        Carbon::setTestNow('2026-12-23 09:11:00');
        $this->assertSame('ok', $service->refreshIfStale()['tables'][0]['status']);
    }

    public function test_without_a_known_version_nothing_is_probed_on_its_own(): void
    {
        config(['rdu.version' => '']);
        $this->mock(HosxpSetupProbe::class)->shouldNotReceive('tableAccess');

        $this->assertNull(app(HosxpAccessStatus::class)->ensure());
    }
}
