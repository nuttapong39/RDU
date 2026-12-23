<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DatabaseConfigService;
use App\Services\HosxpAccessStatus;
use App\Services\HosxpSetupProbe;
use App\Services\InstallInfo;
use App\Services\ReleaseNotesService;
use App\Services\UpdateCheckService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * "รุ่นของระบบ": the running version, what it changed, whether a newer one exists and whether the read-only HOSxP user
 * can still read every table. Looking only: an update is done by running the newer installer (ADR 0005), never here.
 */
class VersionController extends Controller
{
    public function __construct(
        private ReleaseNotesService $notes,
        private UpdateCheckService $updates,
        private HosxpAccessStatus $access,
        private InstallInfo $install,
        private DatabaseConfigService $database,
    ) {}

    public function show(): View
    {
        $status  = $this->access->refreshIfStale();
        $problem = $this->access->problems($status);
        $config  = $this->database->getSafeConfig();

        return view('admin.version.show', [
            'version'    => (string) config('rdu.version'),
            'update'     => $this->updates->status(),
            'notes'      => $this->notes->current(),
            'earlier'    => $this->notes->earlier(),
            'install'    => $this->install->read(),
            'dataDir'    => $this->install->dataDirectory(),
            'backup'     => $this->install->latestBackup(),
            'dbSize'     => $this->install->sqliteSize(),
            'dbDriver'   => config('database.default') === 'sqlite' ? 'SQLite' : 'PostgreSQL',
            'access'     => $status,
            'problems'   => $problem,
            'configured' => $config !== null,
            // A table that is not there at all cannot be granted; it is listed, and the wrong database is the likelier cause.
            'grantSql'   => $this->grantFor($problem, $config),
        ]);
    }

    /** @param list<array{table: string, status: string}> $problems */
    private function grantFor(array $problems, ?array $config): string
    {
        $denied = array_column(array_filter($problems, fn ($row) => $row['status'] === 'denied'), 'table');

        return ($config !== null && $denied !== [])
            ? HosxpSetupProbe::grantSql($denied, $config['username'], $config['schema'])
            : '';
    }

    /** The "ตรวจใหม่" button: ask HOSxP now instead of reusing the kept answer. */
    public function recheck(): RedirectResponse
    {
        $this->access->refresh();

        return redirect()->route('admin.version.show');
    }
}
