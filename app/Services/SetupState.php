<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\SystemAdmin;
use Illuminate\Support\Facades\Hash;

/**
 * Whether the setup wizard (CONTEXT.md "ตัวช่วยติดตั้ง") is still open, who the system admins are, and the
 * one-time code that opens the wizard before any admin exists. ADR 0006.
 */
class SetupState
{
    private const COMPLETED_AT   = 'setup.completed_at';
    private const CODE_HASH      = 'setup.code_hash';
    private const LEGACY_DONE    = 'setup.legacy_imported';
    /** No 0/O/1/I/L: the code is read off a screen and typed. */
    private const CODE_ALPHABET  = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private ?bool $legacyChecked = null;

    public function isComplete(): bool
    {
        $this->importLegacyAdmins();

        return Setting::getValue(self::COMPLETED_AT) !== null;
    }

    public function markComplete(): void
    {
        Setting::putValue(self::COMPLETED_AT, now()->toIso8601String());
        $this->discardCode();
    }

    /** Opens the wizard again (e.g. nobody can sign in as admin). Returns the new setup code. */
    public function reopen(): string
    {
        $this->importLegacyAdmins();
        Setting::forgetKeys([self::COMPLETED_AT]);

        return $this->issueCode();
    }

    public function isAdmin(?string $username): bool
    {
        $this->importLegacyAdmins();

        return SystemAdmin::isAdmin($username);
    }

    // ---- The one-time setup code ----

    public function issueCode(): string
    {
        $chars = self::CODE_ALPHABET;
        $pick  = fn (int $n) => implode('', array_map(fn () => $chars[random_int(0, strlen($chars) - 1)], range(1, $n)));
        $code  = $pick(4).'-'.$pick(4);

        Setting::putValue(self::CODE_HASH, Hash::make($code));

        $path = $this->codeFile();
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        file_put_contents($path, $code.PHP_EOL);
        @chmod($path, 0600);

        return $code;
    }

    public function hasCode(): bool
    {
        return Setting::getValue(self::CODE_HASH) !== null;
    }

    public function verifyCode(string $input): bool
    {
        $hash  = Setting::getValue(self::CODE_HASH);
        $input = strtoupper(trim($input));

        return $hash !== null && $input !== '' && Hash::check($input, $hash);
    }

    public function codeFile(): string
    {
        return storage_path('app/private/config/setup-code.txt');
    }

    private function discardCode(): void
    {
        Setting::forgetKeys([self::CODE_HASH]);
        if (is_file($this->codeFile())) {
            @unlink($this->codeFile());
        }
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
            if ($legacy !== [] && Setting::getValue(self::COMPLETED_AT) === null) {
                Setting::putValue(self::COMPLETED_AT, now()->toIso8601String());
            }
            Setting::putValue(self::LEGACY_DONE, '1');
        }
        $this->legacyChecked = true;
    }
}
