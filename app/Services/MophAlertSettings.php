<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * This hospital's MOPH ALERT keys and the day and time of its monthly message, kept in `settings`. The two keys are
 * stored encrypted, like the Provider ID ones (ADR 0008), and are never handed to a view or a log.
 */
class MophAlertSettings
{
    public const TIMEZONE = 'Asia/Bangkok';

    public const KEYS = ['client_key', 'secret_key'];

    public const LABELS = ['client_key' => 'client-key', 'secret_key' => 'secret-key'];

    /** A month's last day is chosen as "last", because 29–31 do not exist in every month. */
    public const LAST_DAY = 'last';

    private const ENABLED = 'moph_alert.enabled';
    private const DAY = 'moph_alert.day';
    private const TIME = 'moph_alert.time';
    private const KEYS_SETTING = 'moph_alert.keys';
    private const LAST_SENT = 'moph_alert.last_sent';
    private const LOGO_URL = 'moph_alert.logo_url';
    private const FAILED_AT = 'moph_alert.failed_at';
    private const ARMED_AT = 'moph_alert.armed_at';

    public function switchedOn(): bool
    {
        return Setting::getValue(self::ENABLED) === '1';
    }

    /** @return array<string, string> '' when not filled in; holds the secrets, so never hand it to a view */
    public function keys(): array
    {
        $stored = Setting::getValue(self::KEYS_SETTING);
        try {
            $saved = $stored === null ? [] : (json_decode(Crypt::decryptString($stored), true) ?: []);
        } catch (DecryptException) {
            $saved = [];   // the app key changed: they have to be filled in again
        }

        return array_map('strval', array_merge(array_fill_keys(self::KEYS, ''), array_intersect_key($saved, array_flip(self::KEYS))));
    }

    public function hasKeys(): bool
    {
        return ! in_array('', $this->keys(), true);
    }

    /** @return array<string, bool> which keys are saved, not what they are */
    public function saved(): array
    {
        return array_map(fn (string $value) => $value !== '', $this->keys());
    }

    /** @return list<string> */
    public function missing(): array
    {
        return array_values(array_intersect_key(self::LABELS, array_filter($this->keys(), fn (string $value) => $value === '')));
    }

    /** '1'–'28' or "last" */
    public function day(): string
    {
        $day = Setting::getValue(self::DAY, '1');

        return $day === self::LAST_DAY || (ctype_digit($day) && $day >= 1 && $day <= 28) ? $day : '1';
    }

    /** HH:MM, Thai time */
    public function time(): string
    {
        $time = Setting::getValue(self::TIME, '08:00');

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time : '08:00';
    }

    /**
     * A picture for the card's header, optional. LINE fetches it itself, so it must be a public https address of a PNG or
     * JPEG: the hospital's own web site, not this server. '' when none is set or what is stored is not https.
     */
    public function logoUrl(): string
    {
        $url = trim((string) Setting::getValue(self::LOGO_URL, ''));

        return preg_match('~^https://\S{1,1990}$~', $url) ? $url : '';
    }

    public function saveLogoUrl(string $url): void
    {
        Setting::putValue(self::LOGO_URL, trim($url), 'MOPH ALERT: ที่อยู่รูปโลโก้ในการ์ด (https)');
    }

    /** The month ("2026-12") the last message was sent for, or null. */
    public function lastSentFor(): ?string
    {
        return Setting::getValue(self::LAST_SENT);
    }

    public function markSent(string $month): void
    {
        Setting::putValue(self::LAST_SENT, $month, 'MOPH ALERT: เดือนที่ส่งข้อความล่าสุด');
        Setting::putValue(self::FAILED_AT, '', 'MOPH ALERT: เวลาที่ส่งไม่สำเร็จล่าสุด');
    }

    /** A refused or unreachable send is not tried again at once: see MophAlertService::RETRY_AFTER_MINUTES. */
    public function markFailed(CarbonImmutable $at): void
    {
        Setting::putValue(self::FAILED_AT, $at->utc()->toIso8601String(), 'MOPH ALERT: เวลาที่ส่งไม่สำเร็จล่าสุด');
    }

    public function failedAt(): ?CarbonImmutable
    {
        $value = Setting::getValue(self::FAILED_AT, '');

        return $value === '' || $value === null ? null : CarbonImmutable::parse($value);
    }

    /**
     * Saving the settings page starts the schedule from that moment: a time that had already passed when it was saved is
     * not sent late, because saving is not a request to send.
     */
    public function arm(CarbonImmutable $at): void
    {
        Setting::putValue(self::ARMED_AT, $at->utc()->toIso8601String(), 'MOPH ALERT: เวลาที่บันทึกตั้งค่าล่าสุด');
    }

    public function armedAt(): ?CarbonImmutable
    {
        $value = Setting::getValue(self::ARMED_AT, '');

        return $value === '' || $value === null ? null : CarbonImmutable::parse($value);
    }

    /** An empty key keeps the one saved. */
    public function save(bool $enabled, string $day, string $time, array $input): void
    {
        $keys = $this->keys();
        foreach (self::KEYS as $key) {
            $value = trim((string) ($input[$key] ?? ''));
            if ($value !== '') {
                $keys[$key] = $value;
            }
        }
        Setting::putValue(self::KEYS_SETTING, Crypt::encryptString(json_encode($keys)), 'MOPH ALERT (เข้ารหัส)');
        Setting::putValue(self::ENABLED, $enabled ? '1' : '0', 'MOPH ALERT: เปิดส่งข้อความรายเดือน');
        Setting::putValue(self::DAY, $day, 'MOPH ALERT: วันที่ส่งในเดือน');
        Setting::putValue(self::TIME, $time, 'MOPH ALERT: เวลาที่ส่ง (เวลาไทย)');
    }

    /** When this month's message is meant to go out, in Thai time. */
    public function scheduledFor(CarbonImmutable $month): CarbonImmutable
    {
        $first = $month->setTimezone(self::TIMEZONE)->startOfMonth();
        $day = $this->day() === self::LAST_DAY ? $first->daysInMonth : (int) $this->day();
        [$hour, $minute] = array_map('intval', explode(':', $this->time()));

        return $first->setDay($day)->setTime($hour, $minute);
    }
}
