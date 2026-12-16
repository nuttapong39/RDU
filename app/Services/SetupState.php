<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\SystemAdmin;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Whether the setup wizard (CONTEXT.md "ตัวช่วยติดตั้ง") is still open, who the system admins are, and the
 * entry by facility code that opens the wizard before any admin exists. ADR 0006.
 */
class SetupState
{
    private const COMPLETED_AT   = 'setup.completed_at';
    /** A random mark for the current opening of the wizard: reopening it makes a new one. */
    private const ENTRY_KEY      = 'setup.entry_key';
    /** The facility code typed to enter, kept to prefill the facility page. */
    private const ENTERED_CODE   = 'setup.entered_hospcode';
    /** The code the finished setup belongs to, asked for again on reopening when the facility profile has none. */
    private const FINISHED_CODE  = 'setup.finished_hospcode';
    private const LEGACY_DONE    = 'setup.legacy_imported';
    /** The HOSxP connection for which step 2 last found every table readable. */
    private const TABLES_OK      = 'setup.tables_ok';
    private const SESSION_KEY    = 'setup_authorized';

    private ?bool $legacyChecked = null;

    public function isComplete(): bool
    {
        $this->importLegacyAdmins();

        return Setting::getValue(self::COMPLETED_AT) !== null;
    }

    public function markComplete(): void
    {
        Setting::putValue(self::COMPLETED_AT, now()->toIso8601String());
        if ($this->enteredHospcode() !== '') {
            Setting::putValue(self::FINISHED_CODE, $this->enteredHospcode());
        }
        Setting::forgetKeys([self::ENTRY_KEY, self::ENTERED_CODE]);
    }

    /** Opens the wizard again (e.g. nobody can sign in as admin). */
    public function reopen(): void
    {
        $this->importLegacyAdmins();
        Setting::forgetKeys([self::COMPLETED_AT, self::ENTRY_KEY]);
    }

    public function isAdmin(?string $username): bool
    {
        $this->importLegacyAdmins();

        return SystemAdmin::isAdmin($username);
    }

    // ---- Step 2: every table readable ----

    public function recordTableCheck(bool $allReadable): void
    {
        $allReadable
            ? Setting::putValue(self::TABLES_OK, $this->connectionMark())
            : Setting::forgetKeys([self::TABLES_OK]);
    }

    /** True only for the connection that was checked: saving another one asks for a new look. */
    public function tablesChecked(): bool
    {
        $mark = $this->connectionMark();

        return $mark !== null && Setting::getValue(self::TABLES_OK) === $mark;
    }

    private function connectionMark(): ?string
    {
        $config = app(DatabaseConfigService::class)->getSafeConfig();

        return $config === null ? null : hash('sha256', json_encode(
            array_intersect_key($config, array_flip(['host', 'port', 'database', 'schema', 'username']))
        ));
    }

    // ---- Who may use the wizard ----

    /** Authorizes this browser session until the wizard is finished or reopened. */
    public function authorizeSession(Session $session, ?string $hospcode = null): void
    {
        $key = Setting::getValue(self::ENTRY_KEY);
        if ($key === null) {
            $key = Str::random(40);
            Setting::putValue(self::ENTRY_KEY, $key);
        }
        if ($hospcode !== null) {
            Setting::putValue(self::ENTERED_CODE, $hospcode);
        }

        $session->put(self::SESSION_KEY, $key);
    }

    public function forgetSession(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
    }

    public function sessionAuthorized(Session $session): bool
    {
        $granted = $session->get(self::SESSION_KEY);
        $current = Setting::getValue(self::ENTRY_KEY);

        return is_string($granted) && $current !== null && hash_equals($current, $granted);
    }

    /** The facility code was entered in this session, or a system admin is signed in. */
    public function mayUseWizard(Request $request): bool
    {
        $user = $request->user();

        return $this->sessionAuthorized($request->session())
            || ($user !== null && Gate::forUser($user)->allows('manage-settings'));
    }

    // ---- The facility code ----

    /**
     * Any 5-digit facility code opens a new install; once the facility profile holds one (or a finished setup was
     * entered with one), only that one does.
     * The code is public, so this identifies the hospital and is no secret (ADR 0006, internal network only).
     */
    public function acceptsHospcode(string $input): bool
    {
        $input = trim($input);
        $saved = app(FacilityProfileService::class)->hospcode() ?: (string) Setting::getValue(self::FINISHED_CODE);

        return preg_match('/^\d{5}$/', $input) === 1 && ($saved === '' || $saved === $input);
    }

    public function enteredHospcode(): string
    {
        return (string) Setting::getValue(self::ENTERED_CODE);
    }

    // ---- Installs that predate the wizard (ADR 0006) ----

    /**
     * An install made before the wizard has its admins in .env (SETTINGS_ADMIN_USERNAMES). The first time the
     * database is asked, they move into system_admins and the install counts as set up. After that the env
     * list is ignored, so removing an admin in the database sticks.
     */
    private function importLegacyAdmins(): void
    {
        if ($this->legacyChecked) {
            return;
        }
        if (Setting::getValue(self::LEGACY_DONE) === null) {
            $legacy = array_filter((array) config('rdu.settings_admins', []));
            foreach ($legacy as $username) {
                SystemAdmin::firstOrCreate(['username' => SystemAdmin::normalize($username)]);
            }
            // Installed before the wizard: admins in .env, or a HOSxP connection already saved (ADR 0006).
            $installed = $legacy !== [] || app(DatabaseConfigService::class)->hasConfig();
            if ($installed && Setting::getValue(self::COMPLETED_AT) === null) {
                Setting::putValue(self::COMPLETED_AT, now()->toIso8601String());
            }
            Setting::putValue(self::LEGACY_DONE, '1');
        }
        $this->legacyChecked = true;
    }
}
