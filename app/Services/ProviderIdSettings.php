<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * This hospital's registration with Health ID and Provider ID (ADR 0008), kept encrypted in `settings`. Both the
 * production (`prd`) and the test (`uat`) set can be filled in; only `prd` ever signs anybody in.
 */
class ProviderIdSettings
{
    public const ENVIRONMENTS = ['prd', 'uat'];

    public const SECRETS = ['health_client_secret', 'provider_secret_key'];

    public const FIELDS = ['redirect_uri', 'health_client_id', 'health_client_secret', 'provider_client_id', 'provider_secret_key'];

    /** What the settings page calls them, in the ministry's own words. */
    public const LABELS = ['redirect_uri' => 'Redirect URI', 'health_client_id' => 'Health ID: client_id', 'health_client_secret' => 'Health ID: client_secret',
        'provider_client_id' => 'Provider ID: client_id', 'provider_secret_key' => 'Provider ID: secret_key'];

    /** Where Health ID sends the browser back to; whatever is registered must end with this. */
    public const CALLBACK_PATH = '/login/provider-id/callback';

    private const ENABLED = 'provider_id.enabled';

    /** The login page offers it: switched on and the production set is complete. */
    public function enabled(): bool
    {
        // The login page must open even when the app database cannot be read.
        return (bool) rescue(fn () => $this->switchedOn() && $this->isComplete($this->credentials('prd')), false, false);
    }

    public function switchedOn(): bool
    {
        return Setting::getValue(self::ENABLED) === '1';
    }

    /** @return array<string, string> every field, '' when not filled in; holds the secrets, so never hand it to a view */
    public function credentials(string $environment): array
    {
        $stored = Setting::getValue($this->key($environment));
        try {
            $saved = $stored === null ? [] : (json_decode(Crypt::decryptString($stored), true) ?: []);
        } catch (DecryptException) {
            $saved = [];   // the app key changed: it has to be filled in again
        }

        return array_map('strval', array_merge(array_fill_keys(self::FIELDS, ''), array_intersect_key($saved, array_flip(self::FIELDS))));
    }

    /** @return array<string, mixed> for the settings page: which secrets are saved, not what they are */
    public function safe(string $environment): array
    {
        $saved = $this->credentials($environment);
        foreach (self::SECRETS as $secret) {
            $saved['has_'.$secret] = $saved[$secret] !== '';
            unset($saved[$secret]);
        }

        return $saved;
    }

    /** What would be stored for $input: an empty secret keeps the saved one. */
    public function merged(string $environment, array $input): array
    {
        $result = $this->credentials($environment);
        foreach (self::FIELDS as $field) {
            $value = trim((string) ($input[$field] ?? ''));
            if ($value !== '' || ! in_array($field, self::SECRETS, true)) {
                $result[$field] = $value;
            }
        }

        return $result;
    }

    /** The host Health ID sends the browser back to. A session started on any other host is not there to meet it. */
    public function registeredHost(string $environment): string
    {
        return strtolower((string) parse_url($this->credentials($environment)['redirect_uri'], PHP_URL_HOST));
    }

    public function isComplete(array $credentials): bool
    {
        return ! in_array('', $credentials, true);
    }

    /** @return list<string> labels of the boxes not filled in yet */
    public function missing(string $environment): array
    {
        return array_values(array_intersect_key(self::LABELS, array_filter($this->credentials($environment), fn (string $value) => $value === '')));
    }

    public function save(array $input): void
    {
        foreach (self::ENVIRONMENTS as $environment) {
            Setting::putValue($this->key($environment),
                Crypt::encryptString(json_encode($this->merged($environment, $input[$environment] ?? []))),
                'Provider ID '.strtoupper($environment).' (เข้ารหัส)');
        }
        Setting::putValue(self::ENABLED, ($input['enabled'] ?? false) ? '1' : '0', 'ปุ่มเข้าสู่ระบบด้วย Provider ID');
    }

    private function key(string $environment): string
    {
        return 'provider_id.'.$environment;
    }
}
