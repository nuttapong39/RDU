<?php

namespace Tests\Feature;

use App\Services\HosxpSetupProbe;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;
use Tests\TestCase;

/** The setup wizard's look at the HOSxP database: which tables the read-only user can read, and who the officers are. */
class SetupHosxpAccessTest extends TestCase
{
    /** An in-memory stand-in for HOSxP. The read-only guard stops statements, so tables are made through the PDO. */
    private function fakeHosxp(array $tables): void
    {
        config(['database.connections.rdu' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('rdu');
        $pdo = DB::connection('rdu')->getPdo();
        foreach ($tables as $table => $ddl) {
            $pdo->exec("CREATE TABLE {$table} ({$ddl})");
        }
    }

    private function everyTable(): array
    {
        return array_fill_keys(array_keys(config('rdu.hosxp_tables')), 'x INTEGER');
    }

    // ---- Does the list of tables match the SQL? ----

    public function test_the_table_list_is_exactly_the_tables_the_queries_read(): void
    {
        $sql = '';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Queries'))) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $sql .= file_get_contents($file->getPathname())."\n";
            }
        }
        $sql .= file_get_contents(app_path('DataSources/HosxpRduDataSource.php'))."\n";
        $sql .= file_get_contents(app_path('Services/HisAuthService.php'))."\n";

        preg_match_all('/\b(?:FROM|JOIN)\s+([a-z_][a-z0-9_]*)\b/', $sql, $from);
        preg_match_all('/\b([a-z_][a-z0-9_]*)\s+AS\s*\(/', $sql, $ctes);
        $read = array_diff(array_unique($from[1]), $ctes[1]);
        $read[] = 'officer';   // HisAuthService reads it through the query builder, not raw SQL

        $listed = array_keys(config('rdu.hosxp_tables'));

        $this->assertEqualsCanonicalizing(array_unique($read), $listed, 'config/rdu.php hosxp_tables is out of step with the SQL in app/Queries');
    }

    // ---- Table access ----

    public function test_it_reports_which_tables_can_be_read_and_which_are_missing(): void
    {
        $tables = $this->everyTable();
        unset($tables['ward']);
        $this->fakeHosxp($tables);

        $access = collect(app(HosxpSetupProbe::class)->tableAccess())->keyBy('table');

        $this->assertSame('ok', $access['patient']['status']);
        $this->assertSame('missing', $access['ward']['status']);
        $this->assertSame('KPI03 (หอผู้ป่วย)', $access['ward']['scope']);
    }

    public function test_the_errors_of_postgresql_are_told_apart(): void
    {
        $denied  = new QueryException('rdu', 'select', [], tap(new PDOException('SQLSTATE[42501]: Insufficient privilege: permission denied for table opdconfig'), fn ($e) => $e->errorInfo = ['42501', 7, 'permission denied']));
        $missing = new QueryException('rdu', 'select', [], tap(new PDOException('SQLSTATE[42P01]: Undefined table'), fn ($e) => $e->errorInfo = ['42P01', 7, 'relation does not exist']));

        $this->assertSame('denied', HosxpSetupProbe::classify($denied));
        $this->assertSame('missing', HosxpSetupProbe::classify($missing));
        $this->assertSame('error', HosxpSetupProbe::classify(new \RuntimeException('connection refused')));
    }

    public function test_a_database_without_ovst_or_patient_is_not_hosxp(): void
    {
        $this->fakeHosxp(['something_else' => 'x INTEGER']);

        $this->assertFalse(app(HosxpSetupProbe::class)->looksLikeHosxp());
    }

    public function test_a_database_with_the_core_tables_is_hosxp(): void
    {
        $this->fakeHosxp($this->everyTable());

        $this->assertTrue(app(HosxpSetupProbe::class)->looksLikeHosxp());
    }

    public function test_the_grant_statement_names_only_the_unreadable_tables_for_the_dba(): void
    {
        $sql = HosxpSetupProbe::grantSql(['ward', 'lab_order'], 'rdu_readonly', 'public');

        $this->assertStringContainsString('GRANT USAGE ON SCHEMA public TO rdu_readonly;', $sql);
        $this->assertStringContainsString('GRANT SELECT ON public.lab_order, public.ward TO rdu_readonly;', $sql);   // sorted
        $this->assertStringNotContainsString('INSERT', $sql);
        $this->assertSame('', HosxpSetupProbe::grantSql([], 'rdu_readonly', 'public'));
    }

    public function test_grant_statement_refuses_names_that_are_not_plain_identifiers(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        HosxpSetupProbe::grantSql(['ward'], 'x; DROP TABLE patient', 'public');
    }

    // ---- Officers ----

    public function test_officers_are_found_by_login_name_or_by_name_and_capped(): void
    {
        $this->fakeHosxp(['officer' => 'officer_login_name TEXT, officer_name TEXT']);
        $pdo = DB::connection('rdu')->getPdo();
        $pdo->exec("INSERT INTO officer VALUES ('somchai', 'สมชาย ใจดี'), ('PHARMA01', 'เภสัช หนึ่ง'), ('nurse1', 'พยาบาล')");
        for ($i = 0; $i < 40; $i++) {
            $pdo->exec("INSERT INTO officer VALUES ('bulk{$i}', 'ผู้ใช้ {$i}')");
        }

        $probe = app(HosxpSetupProbe::class);

        $this->assertSame(['somchai'], array_column($probe->officers('somch'), 'username'));
        $this->assertSame(['PHARMA01'], array_column($probe->officers('เภสัช'), 'username'));
        $this->assertSame(['pharma01'], array_map('strtolower', array_column($probe->officers('pharma'), 'username')));
        $this->assertCount(20, $probe->officers('bulk'));
        $this->assertSame([], $probe->officers(''));   // never the whole staff list
    }

    public function test_wildcard_characters_typed_in_the_search_are_taken_literally(): void
    {
        $this->fakeHosxp(['officer' => 'officer_login_name TEXT, officer_name TEXT']);
        DB::connection('rdu')->getPdo()->exec("INSERT INTO officer VALUES ('somchai', 'a'), ('a_b', 'x'), ('50%off', 'y'), ('bang!', 'z')");
        $probe = app(HosxpSetupProbe::class);

        $this->assertSame(['a_b'], array_column($probe->officers('a_b'), 'username'));   // not "a" + any character
        $this->assertSame(['50%off'], array_column($probe->officers('50%'), 'username'));
        $this->assertSame([], $probe->officers('%%%%'));                                  // not "everything"
        $this->assertSame(['bang!'], array_column($probe->officers('bang!'), 'username'));
    }

    /** PDO's PostgreSQL parser misreads a backslash inside a quoted ESCAPE clause and drops the placeholders after it. */
    public function test_the_officer_query_has_no_backslash_that_postgresql_pdo_would_misread(): void
    {
        $this->fakeHosxp(['officer' => 'officer_login_name TEXT, officer_name TEXT']);
        $connection = DB::connection('rdu');
        $connection->enableQueryLog();

        app(HosxpSetupProbe::class)->officers('som');

        $sql = $connection->getQueryLog()[0]['query'];
        $this->assertStringNotContainsString('\\', $sql);
        $this->assertSame(2, substr_count($sql, '?'));
    }
}
