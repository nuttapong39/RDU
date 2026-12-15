<?php

namespace Tests\Feature;

use App\Models\RduIndicator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The packaged install keeps the application database in a SQLite file (ADR 0005). This builds a fresh file the way
 * the installer will: every migration, then the indicator seeder. It only ever touches a temp file.
 */
class SqliteInstallTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'rdu-install-'.uniqid().'.sqlite';
        touch($this->file);
        config(['database.connections.install' => array_merge(config('database.connections.sqlite'), ['database' => $this->file])]);
    }

    protected function tearDown(): void
    {
        DB::purge('install');
        foreach ([$this->file, $this->file.'-wal', $this->file.'-shm'] as $f) {
            if (str_starts_with(basename($f), 'rdu-install-') && is_file($f)) {
                @unlink($f);   // our own temp file, created in setUp
            }
        }
        parent::tearDown();
    }

    public function test_a_fresh_sqlite_file_migrates_and_seeds_the_indicators(): void
    {
        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'install', '--force' => true]), Artisan::output());
        $this->assertSame(0, Artisan::call('db:seed', ['--database' => 'install', '--class' => 'RduIndicatorSeeder', '--force' => true]), Artisan::output());

        $codes = RduIndicator::on('install')->active()->orderBy('code')->pluck('code')->all();
        $this->assertCount(12, $codes);
        $this->assertNotContains('KPI06', $codes);
        $this->assertTrue(DB::connection('install')->getSchemaBuilder()->hasTable('system_admins'));
    }

    public function test_the_sqlite_file_uses_wal_so_readers_do_not_block_a_save(): void
    {
        $this->assertSame('wal', strtolower((string) DB::connection('install')->selectOne('PRAGMA journal_mode')->journal_mode));
        $this->assertSame(5000, (int) DB::connection('install')->selectOne('PRAGMA busy_timeout')->timeout);
    }

    public function test_sessions_and_cache_need_no_database_by_default(): void
    {
        // Config defaults when .env says nothing; phpunit.xml overrides the live values, so read the file defaults.
        $this->assertStringContainsString("env('SESSION_DRIVER', 'file')", file_get_contents(config_path('session.php')));
        $this->assertStringContainsString("env('CACHE_STORE', 'file')", file_get_contents(config_path('cache.php')));
    }
}
