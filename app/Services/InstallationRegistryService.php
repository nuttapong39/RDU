<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * ทะเบียนการติดตั้ง (CONTEXT.md, ADR 0007). A hospital's install reports itself (การรายงานตัว) to the receiver on a
 * public website; the distributor's install, the one holding the read key, lists what arrived there.
 */
class InstallationRegistryService
{
    private const ENABLED = 'registry.enabled';

    private const HIDDEN = 'registry.hidden';

    public const LAST_LOGIN = 'usage.last_login_on';

    private const CACHE_KEY = 'rdu.registry.rows';

    // The app stores UTC; dates people read are the hospital's.
    private const DISPLAY_TIMEZONE = 'Asia/Bangkok';

    public function __construct(private FacilityProfileService $facility) {}

    public function enabled(): bool
    {
        return Setting::getValue(self::ENABLED) !== '0';
    }

    public function setEnabled(bool $enabled): void
    {
        Setting::putValue(self::ENABLED, $enabled ? '1' : '0', 'ส่งการรายงานตัวเข้าทะเบียนการติดตั้ง');
    }

    public function recordLogin(): void
    {
        $today = now(self::DISPLAY_TIMEZONE)->toDateString();
        if (Setting::getValue(self::LAST_LOGIN) !== $today) {
            Setting::putValue(self::LAST_LOGIN, $today, 'วันที่เข้าใช้ล่าสุด');
        }
    }

    /** False when nothing was sent or the receiver did not take it; an offline hospital is not an error. */
    public function checkIn(): bool
    {
        $facility = $this->facility->profile();
        if ($this->url() === '' || ! $this->enabled() || ! $facility['configured'] || $facility['hospcode'] === '') {
            return false;
        }

        try {
            // These fields and nothing else: no patient data, figures, user names or HOSxP settings.
            return $this->http()->post($this->url(), [
                'hospcode'      => $facility['hospcode'],
                'name'          => $facility['name'],
                'province'      => $facility['provinceCode'],
                'version'       => (string) config('rdu.version'),
                'last_login_on' => Setting::getValue(self::LAST_LOGIN),
            ])->successful();
        } catch (Throwable) {
            return false;
        }
    }

    /** This install shows the list only when it holds the receiver's read key. */
    public function canList(): bool
    {
        return $this->url() !== '' && (string) config('rdu.registry.read_key') !== '';
    }

    /**
     * The hospitals in the registry, asked for again at most every `cache_ttl` seconds. When the receiver cannot be
     * reached the last answer is returned with `failed` set.
     *
     * @return array{rows: list<array<string, mixed>>, fetchedAt: ?Carbon, failed: bool}
     */
    public function hospitals(bool $refresh = false): array
    {
        $cached = Cache::get(self::CACHE_KEY);
        $failed = false;

        if ($refresh || $cached === null || now()->timestamp - $cached['at'] >= config('rdu.registry.cache_ttl')) {
            $rows = $this->fetch();
            if ($rows === null) {
                $failed = true;
            } else {
                $cached = ['rows' => $rows, 'at' => now()->timestamp];
                Cache::forever(self::CACHE_KEY, $cached);
            }
        }

        $hidden = $this->hidden();
        $rows = collect($cached['rows'] ?? [])->map(function (array $row) use ($hidden) {
            $seen = rescue(fn () => Carbon::parse($row['last_seen'])->setTimezone(self::DISPLAY_TIMEZONE), null, false);

            return [
                'hospcode'    => (string) $row['hospcode'],
                // The directory's spelling when it knows the code; what the install calls itself otherwise.
                'name'        => FacilityProfileService::lookup((string) $row['hospcode'])['name'] ?? (string) ($row['name'] ?? ''),
                'version'     => (string) ($row['version'] ?? ''),
                'firstSeen'   => rescue(fn () => Carbon::parse($row['first_seen'])->setTimezone(self::DISPLAY_TIMEZONE), null, false),
                'lastSeen'    => $seen,
                'lastLoginOn' => rescue(fn () => ($row['last_login_on'] ?? '') === '' ? '' : Carbon::parse($row['last_login_on'])->format('d/m/Y'), '', false),
                'active'      => $seen !== null && $seen->gte(now()->subHours(config('rdu.registry.active_hours'))),
                'hidden'      => in_array((string) $row['hospcode'], $hidden, true),
            ];
        })->sortBy('hospcode')->values()->all();

        return [
            'rows'      => $rows,
            'fetchedAt' => $cached ? Carbon::createFromTimestamp($cached['at'], self::DISPLAY_TIMEZONE) : null,
            'failed'    => $failed,
        ];
    }

    public function setHidden(string $hospcode, bool $hidden): void
    {
        $codes = array_values(array_diff($this->hidden(), [$hospcode]));
        if ($hidden) {
            $codes[] = $hospcode;
        }
        Setting::putValue(self::HIDDEN, json_encode($codes), 'แถวที่ซ่อนในทะเบียนการติดตั้ง');
    }

    /** @return list<string> */
    private function hidden(): array
    {
        return array_map('strval', json_decode((string) Setting::getValue(self::HIDDEN, '[]'), true) ?: []);
    }

    private function url(): string
    {
        $url = (string) config('rdu.registry.url');

        return str_starts_with($url, 'https://') ? $url : '';
    }

    private function http(): PendingRequest
    {
        return Http::withUserAgent('rdu-dashboard')->acceptJson()->connectTimeout(5)->timeout(10);
    }

    /** @return list<array<string, mixed>>|null */
    private function fetch(): ?array
    {
        try {
            $response = $this->http()->withHeaders(['X-Registry-Key' => (string) config('rdu.registry.read_key')])->get($this->url());
        } catch (Throwable) {
            return null;
        }

        $rows = $response->successful() ? $response->json('rows') : null;
        if (! is_array($rows)) {
            return null;
        }

        return array_values(array_filter($rows, fn ($row) => is_array($row)
            && preg_match('/^\d{5}$/', (string) ($row['hospcode'] ?? '')) && isset($row['last_seen'])));
    }
}
