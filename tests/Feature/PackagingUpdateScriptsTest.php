<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The installer scripts are PowerShell and Inno Setup, which cannot run in this suite. These checks pin the order and
 * the safeguards the update flow depends on (docs/plans/update-flow.md section 2), so an edit that drops one is noticed.
 */
class PackagingUpdateScriptsTest extends TestCase
{
    private function script(string $path): string
    {
        return str_replace("\r\n", "\n", file_get_contents(base_path($path)));
    }

    public function test_the_database_is_backed_up_before_it_is_migrated_and_put_back_when_that_fails(): void
    {
        $post = $this->script('packaging/runtime/post-install.ps1');

        $backup  = strpos($post, '$backupCopy = Backup-AppData');
        $migrate = strpos($post, "Artisan @('migrate'");
        $this->assertNotFalse($backup);
        $this->assertNotFalse($migrate);
        $this->assertLessThan($migrate, $backup, 'the copy must be made before migrate runs');

        $afterMigrate = substr($post, $migrate, 400);
        $this->assertStringContainsString('Restore-AppData $backupCopy', $afterMigrate, 'a failed migrate puts the database back');
        $this->assertStringContainsString("db:seed", $post);
    }

    public function test_the_backup_is_taken_after_the_old_service_has_stopped(): void
    {
        $post = $this->script('packaging/runtime/post-install.ps1');

        $this->assertLessThan(strpos($post, '$backupCopy = Backup-AppData'), strpos($post, '& $svcExe stop'));
    }

    public function test_only_a_few_backups_are_kept_and_only_files_this_script_wrote_are_removed(): void
    {
        $post = $this->script('packaging/runtime/post-install.ps1');

        $this->assertStringContainsString('$keepBackups = 5', $post);
        $this->assertStringContainsString("'rdu-*.sqlite', 'env-*.bak'", $post);
    }

    public function test_compiled_pages_of_the_old_version_are_cleared_after_migrating(): void
    {
        $post = $this->script('packaging/runtime/post-install.ps1');

        $seed  = strpos($post, "'db:seed'");
        $clear = strpos($post, "'view:clear'");

        $this->assertNotFalse($clear, 'an update keeps storage\\framework\\views, and stale compiled pages caused a 500');
        $this->assertGreaterThan($seed, $clear);
    }

    public function test_a_backup_is_complete_and_stamped_with_the_time_it_was_made(): void
    {
        $post = $this->script('packaging/runtime/post-install.ps1');

        $this->assertStringContainsString('wal_checkpoint(TRUNCATE)', $post, 'the database runs in WAL mode');
        $this->assertStringContainsString('LastWriteTime = Get-Date', $post, 'Copy-Item would keep the source time and break "newest" and the pruning');
    }

    public function test_running_the_same_version_again_keeps_the_record_of_the_last_update(): void
    {
        $post = $this->script('packaging/runtime/post-install.ps1');

        $this->assertStringContainsString('$prevForRecord', $post);
        $this->assertMatchesRegularExpression('/A repair or re-run of the same version/', $post);
    }

    public function test_the_newest_backup_is_found_by_its_time_stamp_not_by_name(): void
    {
        $this->assertStringContainsString('function BackupStamp', $this->script('packaging/RDU.iss'));
    }

    public function test_install_json_records_the_versions_for_the_version_page(): void
    {
        $post = $this->script('packaging/runtime/post-install.ps1');

        foreach (['"version"', '"previous_version"', '"updated_at"', '"installed_at"'] as $key) {
            $this->assertStringContainsString($key, $post);
        }
        // the installer reads "port" back as the first key
        $this->assertMatchesRegularExpression('/\{\{"port":\{0\},/', $post);
    }

    public function test_the_installer_passes_the_old_version_to_post_install_and_asks_before_going_back_a_version(): void
    {
        $iss = $this->script('packaging/RDU.iss');

        $this->assertStringContainsString('-PreviousVersion', $iss);
        $this->assertStringContainsString('function IsDowngrade', $iss);
        $this->assertMatchesRegularExpression('/SuppressibleMsgBox\([^;]*MB_DEFBUTTON2, IDNO\)/s', $iss, 'a silent run answers No to a downgrade');
        $this->assertStringContainsString('/admin/version', $iss, 'an update ends on the version page');
    }

    public function test_building_a_version_requires_its_release_notes(): void
    {
        $this->assertStringContainsString('resources\\releases\\$Version.md', $this->script('packaging/build-package.ps1'));
        $this->assertFileExists(base_path('resources/releases/0.2.0.md'));
    }

    public function test_the_release_notes_are_inside_what_the_package_copies(): void
    {
        $this->assertStringContainsString("'resources'", $this->script('packaging/build-package.ps1'));
    }
}
