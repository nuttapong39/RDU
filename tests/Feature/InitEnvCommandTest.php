<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** rdu:init-env is run by the Windows installer (ADR 0005) to write the install's .env in its data folder. */
class InitEnvCommandTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'rdu-initenv-'.uniqid();
        mkdir($this->dir, 0700, true);
        $this->app->useEnvironmentPath($this->dir);
    }

    protected function tearDown(): void
    {
        // Only what this test created, inside its own uniquely named temp folder.
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function env(): array
    {
        $out = [];
        foreach (file($this->dir.DIRECTORY_SEPARATOR.'.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (str_contains($line, '=') && $line[0] !== '#') {
                [$k, $v] = explode('=', $line, 2);
                $out[$k] = $v;
            }
        }

        return $out;
    }

    public function test_it_writes_a_production_env_with_a_sqlite_database_in_the_data_folder(): void
    {
        $this->assertSame(0, Artisan::call('rdu:init-env', ['--url' => 'http://rdu-pc:8080']), Artisan::output());
        $env = $this->env();

        $this->assertSame('production', $env['APP_ENV']);
        $this->assertSame('false', $env['APP_DEBUG']);
        $this->assertSame('http://rdu-pc:8080', $env['APP_URL']);
        $this->assertSame('sqlite', $env['DB_CONNECTION']);
        $this->assertSame($this->dir.DIRECTORY_SEPARATOR.'rdu.sqlite', $env['DB_DATABASE']);
        $this->assertFileExists($env['DB_DATABASE']);
        $this->assertSame('file', $env['SESSION_DRIVER']);
        $this->assertSame('', $env['SETTINGS_ADMIN_USERNAMES']);   // admins are chosen in the wizard
        $this->assertMatchesRegularExpression('/^base64:[A-Za-z0-9+\/]{43}=$/', $env['APP_KEY']);
    }

    public function test_it_never_overwrites_an_existing_env_so_an_upgrade_keeps_the_app_key(): void
    {
        Artisan::call('rdu:init-env');
        $first = file_get_contents($this->dir.DIRECTORY_SEPARATOR.'.env');

        $this->assertSame(0, Artisan::call('rdu:init-env', ['--url' => 'http://other']));

        $this->assertSame($first, file_get_contents($this->dir.DIRECTORY_SEPARATOR.'.env'));
        $this->assertStringContainsString('ใช้ของเดิม', Artisan::output());
    }

    public function test_it_creates_the_storage_folders_laravel_needs_even_when_the_env_exists(): void
    {
        Artisan::call('rdu:init-env');
        $views = $this->dir.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'views';
        $this->assertDirectoryExists($views);

        rmdir($views);   // an upgrade that finds one missing puts it back
        Artisan::call('rdu:init-env');
        $this->assertDirectoryExists($views);
    }

    public function test_each_install_gets_its_own_key(): void
    {
        Artisan::call('rdu:init-env');
        $a = $this->env()['APP_KEY'];
        unlink($this->dir.DIRECTORY_SEPARATOR.'.env');
        Artisan::call('rdu:init-env');

        $this->assertNotSame($a, $this->env()['APP_KEY']);
    }

    public function test_the_url_must_be_http_or_https(): void
    {
        $this->assertSame(1, Artisan::call('rdu:init-env', ['--url' => 'javascript:alert(1)']));
        $this->assertFileDoesNotExist($this->dir.DIRECTORY_SEPARATOR.'.env');
    }
}
