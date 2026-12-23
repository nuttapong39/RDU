<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Whether the read-only HOSxP user can SELECT every table this release reads. The setup wizard asks once and then
 * closes for good, but an update can add tables (0.2.0 reads opdscreen, opd_allergy, drugusage), so the answer is kept
 * here and shown to admins (docs/plans/update-flow.md section 1).
 *
 * Pages and banners only ever read the kept answer; probing is limited to: the first admin page view after an update
 * ({@see self::ensure()}), opening the version page when the answer is old ({@see self::refreshIfStale()}) and the
 * "ตรวจใหม่" button ({@see self::refresh()}). So an ordinary page view never queries HOSxP.
 */
class HosxpAccessStatus
{
    private const KEY = 'rdu.hosxp_access';

    /** Seconds a kept answer counts as fresh when the version page is opened. */
    public const FRESH_SECONDS = 600;

    public function __construct(
        private HosxpSetupProbe $probe,
        private DatabaseConfigService $database,
    ) {}

    /** @return array{checked_at: CarbonImmutable, version: string, reachable: bool, tables: list<array{table: string, scope: string, status: string}>}|null */
    public function last(): ?array
    {
        $kept = Cache::get(self::KEY);
        if (! is_array($kept) || ! isset($kept['checked_at'], $kept['tables'])) {
            return null;
        }

        return [
            'checked_at' => CarbonImmutable::createFromTimestamp((int) $kept['checked_at']),
            'version'    => (string) ($kept['version'] ?? ''),
            'reachable'  => (bool) ($kept['reachable'] ?? true),
            'tables'     => $kept['tables'],
        ];
    }

    /** The kept answer; probes once when there is none yet or it was made by another version (never without a known version). Null before HOSxP is set up. */
    public function ensure(): ?array
    {
        if (! $this->database->hasConfig()) {
            return null;
        }
        $last    = $this->last();
        $version = (string) config('rdu.version');

        // A checkout with no version (a dev machine, a git-based deploy) has no installer update to follow up.
        if ($version === '') {
            return $last;
        }

        return ($last === null || $last['version'] !== $version) ? $this->refresh() : $last;
    }

    /** For the version page, which is an explicit look: probes when there is no answer, it is from another version, or it is ten minutes old. */
    public function refreshIfStale(): ?array
    {
        if (! $this->database->hasConfig()) {
            return null;
        }
        $last = $this->last();

        $stale = $last === null
            || $last['version'] !== (string) config('rdu.version')
            || $last['checked_at']->addSeconds(self::FRESH_SECONDS)->isPast();

        return $stale ? $this->refresh() : $last;
    }

    /** Probes now and keeps the answer. Null before HOSxP is set up. */
    public function refresh(): ?array
    {
        if (! $this->database->hasConfig()) {
            return null;
        }

        $tables = $this->probe->tableAccess();
        // When every table failed for a reason other than permission, HOSxP could not be reached at all: say that,
        // never "permission missing".
        $reachable = $tables === [] || collect($tables)->contains(fn ($row) => $row['status'] !== 'error');

        Cache::forever(self::KEY, [
            'checked_at' => now()->getTimestamp(),
            'version'    => (string) config('rdu.version'),
            'reachable'  => $reachable,
            'tables'     => $tables,
        ]);

        return $this->last();
    }

    /** What the banner and the menu badge show: the kept answer (probing once after an update), reduced to its problems. */
    public function currentProblems(): array
    {
        return $this->problems($this->ensure());
    }

    /**
     * The tables the user may not read (permission refused, or not there).
     *
     * @return list<array{table: string, scope: string, status: string}>
     */
    public function problems(?array $status): array
    {
        if ($status === null || ! $status['reachable']) {
            return [];
        }

        return array_values(array_filter($status['tables'], fn ($row) => in_array($row['status'], ['denied', 'missing'], true)));
    }
}
