<?php

namespace App\Services;

use App\Database\RduDatabaseConnectionFactory;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class HisAuthService
{
    public function __construct(
        private DatabaseConfigService $configService,
        private RduDatabaseConnectionFactory $connectionFactory
    ) {}

    /**
     * Authenticate against HOSxP's officer table.
     * On success, creates/syncs a local User record for Laravel's session.
     * Returns null on failure (wrong credentials or HOSxP unavailable).
     */
    public function attempt(string $username, string $password): ?User
    {
        if (! $this->isAvailable()) {
            return null;
        }

        try {
            $connection = $this->connectionFactory->make();

            $officer = $connection->table('officer')
                ->where('officer_login_name', $username)
                ->select(['officer_login_name', 'officer_login_password_md5', 'officer_login_password', 'officer_name', 'officer_active'])
                ->first();
        } catch (\Exception $e) {
            return null;
        }

        // A switched-off account gets the same answer as a wrong password, so nothing is learned from it.
        if (! $officer || ! $this->isInUse($officer) || ! $this->verifyPassword($password, $officer)) {
            return null;
        }

        return $this->syncLocalUser($username, $officer->officer_name ?? null);
    }

    /**
     * The accounts in use whose owner's ID number has this SHA-256 (Provider ID's hash_cid, ADR 0008). The number is the
     * officer's own, or the doctor record's when the officer has none. Compared here, not in SQL: sha256() needs
     * PostgreSQL 11 and many hospitals run an older one. HOSxP's own officer_cid_hash256 is not read: it is filled in
     * only beside officer_cid.
     *
     * @return list<array{username: string, name: string}>
     */
    public function accountsByIdHash(#[\SensitiveParameter] string $hash): array
    {
        $officers = $this->connectionFactory->make()->select(
            'SELECT o.officer_login_name, o.officer_name, o.officer_active, o.officer_cid, d.cid AS doctor_cid
               FROM officer o LEFT JOIN doctor d ON d.code = o.officer_doctor_code
              WHERE TRIM(o.officer_login_name) <> \'\''
        );

        $accounts = [];
        foreach ($officers as $officer) {
            $number = $this->idNumber($officer->officer_cid) ?? $this->idNumber($officer->doctor_cid);
            if ($number !== null && $this->isInUse($officer) && hash_equals(hash('sha256', $number), $hash)) {
                $username = (string) $officer->officer_login_name;
                $accounts[$username] = ['username' => $username, 'name' => (string) ($officer->officer_name ?? '')];
            }
        }

        return array_values($accounts);
    }

    /** The 13 digits of a Thai ID number, however it was typed; null when there are not 13. */
    private function idNumber(mixed $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return strlen($digits) === 13 ? $digits : null;
    }

    /**
     * HOSxP officer → local users table (Laravel auth needs a local record).
     *
     * The local password is a random, unknowable value set ONCE, when the account is first taken over from HOSxP
     * (login always goes through HOSxP). It must not change on later logins: Laravel's "remember me" cookie is tied
     * to the current password hash, so re-randomising it on every login signed the user out of every other browser.
     */
    public function syncLocalUser(string $username, ?string $name): User
    {
        $user = User::firstOrNew(['username' => $username]);
        $user->name = $name ?: $username;

        $syncedEmail = $username . '@rdu.local';
        if ($user->email !== $syncedEmail) {
            // New account, or a local one (known password) being taken over by HOSxP — first time only.
            $user->email    = $syncedEmail;
            $user->password = Hash::make(uniqid('', true));
        }

        $user->save();

        return $user;
    }

    public function isAvailable(): bool
    {
        return $this->configService->hasConfig();
    }

    /** HOSxP switches an account off with officer_active = 'N'; one that was never filled in still works in HOSxP. */
    private function isInUse(object $officer): bool
    {
        return strtoupper(trim((string) ($officer->officer_active ?? ''))) !== 'N';
    }

    private function verifyPassword(string $input, object $officer): bool
    {
        // HOSxP stores MD5 in officer_login_password_md5 (primary)
        if (! empty($officer->officer_login_password_md5)) {
            return hash_equals(
                strtolower((string) $officer->officer_login_password_md5),
                md5($input)
            );
        }

        // Fallback: some versions store in officer_login_password (plain or MD5)
        if (! empty($officer->officer_login_password)) {
            // Try MD5 match first, then plain text
            return hash_equals(md5($input), strtolower((string) $officer->officer_login_password))
                || hash_equals((string) $officer->officer_login_password, $input);
        }

        return false;
    }
}
