<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Tells admins when a newer GitHub Release exists (ADR 0005). It only reports; updating is re-running the installer.
 * An offline hospital is the normal case, so every failure is silent and is not retried on each page view.
 */
class UpdateCheckService
{
    private const CACHE_KEY = 'rdu.update_check';

    /** @return array{version: string, url: string}|null */
    public function available(): ?array
    {
        $status = $this->status();

        return $status['state'] === 'new' ? $status['latest'] : null;
    }

    /**
     * Where this install stands against the newest release:
     * `disabled` (no known version, or the check is off), `latest`, `new` (with `latest`) or `unknown` (offline).
     *
     * @return array{state: 'disabled'|'latest'|'new'|'unknown', latest: array{version: string, url: string}|null}
     */
    public function status(): array
    {
        $current = $this->normalize((string) config('rdu.version'));
        if ($current === null || ! config('rdu.update_check.enabled')) {
            return ['state' => 'disabled', 'latest' => null];
        }

        $latest = Cache::get(self::CACHE_KEY);
        if ($latest === null) {
            $latest = $this->fetch() ?? false;
            Cache::put(self::CACHE_KEY, $latest, $latest === false ? config('rdu.update_check.retry_ttl') : config('rdu.update_check.ttl'));
        }

        if ($latest === false) {
            return ['state' => 'unknown', 'latest' => null];
        }

        return version_compare($latest['version'], $current, '>')
            ? ['state' => 'new', 'latest' => $latest]
            : ['state' => 'latest', 'latest' => $latest];
    }

    /** @return array{version: string, url: string}|null */
    private function fetch(): ?array
    {
        try {
            $response = Http::withUserAgent('rdu-dashboard-update-check')
                ->accept('application/vnd.github+json')
                ->connectTimeout(2)->timeout(3)
                ->get('https://api.github.com/repos/'.config('rdu.update_check.repo').'/releases/latest');
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $version = $this->normalize((string) $response->json('tag_name'));
        $url     = (string) $response->json('html_url');
        if ($version === null || ! str_starts_with($url, 'https://github.com/')) {
            return null;
        }

        return ['version' => $version, 'url' => $url];
    }

    /** "v1.2.0" → "1.2.0"; anything that is not a plain dotted number is not a version we can compare. */
    private function normalize(string $tag): ?string
    {
        $tag = ltrim(trim($tag), 'vV');

        return preg_match('/^\d+(\.\d+){0,3}$/', $tag) ? $tag : null;
    }
}
