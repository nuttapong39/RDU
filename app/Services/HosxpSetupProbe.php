<?php

namespace App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * What the setup wizard looks at in the HOSxP database: whether the read-only user can SELECT every table the
 * KPIs read, and the officers an admin is chosen from. SELECT only, through the read-only connection.
 */
class HosxpSetupProbe
{
    private const OFFICER_LIMIT = 20;

    /** Set by probe(): the last failure was "cannot reach the server", not a refused table. */
    private bool $unreachable = false;

    /**
     * @return list<array{table: string, scope: string, status: 'ok'|'denied'|'missing'|'error'}>
     */
    public function tableAccess(): array
    {
        $result = [];
        $down   = false;
        foreach (config('rdu.hosxp_tables') as $table => $scope) {
            // Once the server itself cannot be reached, asking 21 more tables would only wait for 21 more time-outs.
            $status = $down ? 'error' : $this->probe($table);
            $down   = $down || $this->unreachable;
            $result[] = ['table' => $table, 'scope' => $scope, 'status' => $status];
        }

        return $result;
    }

    /** False when the core tables are not there at all, e.g. the wrong database was entered. */
    public function looksLikeHosxp(): bool
    {
        return $this->probe('ovst') !== 'missing' && $this->probe('patient') !== 'missing';
    }

    /**
     * Officers whose login name or name contains $term (never the whole staff list).
     *
     * @return list<array{username: string, name: string}>
     */
    public function officers(string $term): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }

        // The escape character is "!", never a backslash: PDO's PostgreSQL parser reads  '\'  as an escaped quote and then
        // loses the placeholders after it ("Invalid parameter number"). SQLite does not, so only a real HOSxP shows it.
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';

        $rows = DB::connection('rdu')->select(
            "SELECT officer_login_name, officer_name FROM officer
              WHERE officer_login_name IS NOT NULL AND officer_login_name <> ''
                AND (LOWER(officer_login_name) LIKE ? ESCAPE '!' OR LOWER(officer_name) LIKE ? ESCAPE '!')
              ORDER BY officer_name, officer_login_name LIMIT ".self::OFFICER_LIMIT,
            [$like, $like]
        );

        return array_map(fn ($r) => ['username' => (string) $r->officer_login_name, 'name' => (string) ($r->officer_name ?? '')], $rows);
    }

    /** One officer by exact login name (any case), or null. */
    public function officer(string $username): ?array
    {
        $row = DB::connection('rdu')->selectOne(
            'SELECT officer_login_name, officer_name FROM officer WHERE LOWER(officer_login_name) = ? LIMIT 1',
            [mb_strtolower(trim($username))]
        );

        return $row ? ['username' => (string) $row->officer_login_name, 'name' => (string) ($row->officer_name ?? '')] : null;
    }

    /**
     * The statements to hand the HOSxP database administrator so the read-only user can read $tables.
     * Names are checked, never quoted around: they end up in SQL someone else will run.
     *
     * @param  list<string>  $tables
     */
    public static function grantSql(array $tables, string $username, string $schema): string
    {
        if ($tables === []) {
            return '';
        }
        foreach ([...$tables, $username, $schema] as $name) {
            if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
                throw new \InvalidArgumentException('Not a plain SQL identifier.');
            }
        }
        sort($tables);

        // Schema-qualified, so it works whatever the DBA's own search_path is.
        $qualified = array_map(fn ($t) => "{$schema}.{$t}", $tables);

        return "GRANT USAGE ON SCHEMA {$schema} TO {$username};\n"
            .'GRANT SELECT ON '.implode(', ', $qualified)." TO {$username};";
    }

    public static function classify(\Throwable $e): string
    {
        $state = $e instanceof QueryException ? (string) ($e->errorInfo[0] ?? $e->getCode()) : '';
        $text  = strtolower($e->getMessage());

        return match (true) {
            $state === '42501' || str_contains($text, 'permission denied') => 'denied',
            $state === '42P01' || str_contains($text, 'does not exist') || str_contains($text, 'no such table') => 'missing',
            default => 'error',
        };
    }

    private function probe(string $table): string
    {
        $this->unreachable = false;
        try {
            // $table comes from config/rdu.php, never from a request.
            DB::connection('rdu')->select("SELECT 1 FROM {$table} LIMIT 0");

            return 'ok';
        } catch (\Throwable $e) {
            $status = self::classify($e);
            $state  = $e instanceof QueryException ? (string) ($e->errorInfo[0] ?? '') : '';
            $this->unreachable = $status === 'error'
                && (str_starts_with($state, '08') || preg_match('/could not (connect|translate)|connection (refused|timed out)|timeout expired|no route to host|server closed/i', $e->getMessage()) === 1);

            return $status;
        }
    }
}
