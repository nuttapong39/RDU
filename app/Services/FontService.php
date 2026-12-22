<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class FontService
{
    public const DEFAULT_SANS = 'Sarabun';
    public const DEFAULT_MONO = 'Fira Code';

    private const KEY_SANS = 'font_sans';
    private const KEY_MONO = 'font_mono';
    private const KEY_SCALE = 'font_scale';
    private const KEY_WEIGHT = 'font_weight';

    public const DEFAULT_SCALE = '100';
    /** Root font-size presets in percent — Tailwind's rem-based sizes/spacing scale with them. */
    public const SCALES = ['90' => 'เล็ก', '100' => 'ปกติ', '112.5' => 'ใหญ่', '125' => 'ใหญ่มาก'];
    private const WEIGHTS  = [300, 400, 500, 600, 700, 800];

    public const DEFAULT_WEIGHT = 'normal';
    /** How heavy the writing looks: every weight step the pages use moves one step (some fonts are very thin at 400). */
    public const WEIGHT_LEVELS = ['light' => 'บาง', 'normal' => 'ปกติ', 'bold' => 'หนา'];
    private const WEIGHT_SHIFT = ['light' => -100, 'normal' => 0, 'bold' => 100];
    /** Tailwind's named weights (--font-weight-*) and their normal values. Moved results stay within the weights the pages load. */
    private const THEME_WEIGHTS = ['light' => 300, 'normal' => 400, 'medium' => 500, 'semibold' => 600, 'bold' => 700, 'extrabold' => 800];

    /** @var array<string, array{f:string,c:string,t:int,w:int[]}>|null */
    private ?array $catalog = null;

    public function catalogPath(): string
    {
        return database_path('data/google-fonts.json');
    }

    /** @return array<string, array{f:string,c:string,t:int,w:int[]}> keyed by family name */
    public function catalog(): array
    {
        if ($this->catalog === null) {
            $this->catalog = [];
            if (is_file($this->catalogPath())) {
                $data = json_decode((string) file_get_contents($this->catalogPath()), true);
                foreach ($data['fonts'] ?? [] as $font) {
                    $this->catalog[$font['f']] = $font;
                }
            }
        }

        return $this->catalog;
    }

    public function exists(string $family): bool
    {
        return isset($this->catalog()[$family]);
    }

    /** @return array{sans:string,mono:string} */
    public function current(): array
    {
        $rows = $this->settings();
        $sans = $rows[self::KEY_SANS] ?? null;
        $mono = $rows[self::KEY_MONO] ?? null;

        return [
            'sans' => $sans && $this->exists($sans) ? $sans : self::DEFAULT_SANS,
            'mono' => $mono && $this->exists($mono) ? $mono : self::DEFAULT_MONO,
        ];
    }

    public function isCustomized(): bool
    {
        $current = $this->current();

        return $current['sans'] !== self::DEFAULT_SANS || $current['mono'] !== self::DEFAULT_MONO;
    }

    /** Root font-size in percent, as a key of SCALES. */
    public function scale(): string
    {
        $value = $this->settings()[self::KEY_SCALE] ?? self::DEFAULT_SCALE;

        return array_key_exists($value, self::SCALES) ? $value : self::DEFAULT_SCALE;
    }

    /** Weight level, as a key of WEIGHT_LEVELS. */
    public function weight(): string
    {
        $value = $this->settings()[self::KEY_WEIGHT] ?? self::DEFAULT_WEIGHT;

        return array_key_exists($value, self::WEIGHT_LEVELS) ? $value : self::DEFAULT_WEIGHT;
    }

    /** CSS that moves every Tailwind weight step by the chosen level; empty at the normal level so the page carries nothing extra. */
    public function weightCss(): string
    {
        $shift = self::WEIGHT_SHIFT[$this->weight()];
        if ($shift === 0) {
            return '';
        }

        $vars = '';
        foreach (self::THEME_WEIGHTS as $name => $base) {
            $vars .= '--font-weight-'.$name.':'.max(min(self::WEIGHTS), min(max(self::WEIGHTS), $base + $shift)).';';
        }

        return ':root{'.$vars.'}body{font-weight:var(--font-weight-normal)}';
    }

    public function save(string $sans, string $mono, string $scale = self::DEFAULT_SCALE, string $weight = self::DEFAULT_WEIGHT): void
    {
        Setting::putValue(self::KEY_SANS, $sans, 'ฟอนต์หลักของระบบ (Google Fonts)');
        Setting::putValue(self::KEY_MONO, $mono, 'ฟอนต์ monospace ของระบบ (Google Fonts)');
        Setting::putValue(self::KEY_SCALE, $scale, 'ขนาดตัวอักษรของระบบ (% ของค่ามาตรฐาน)');
        Setting::putValue(self::KEY_WEIGHT, $weight, 'ความหนาตัวอักษรของระบบ (บาง/ปกติ/หนา)');
        Cache::forget('rdu.fonts.settings');
    }

    public function reset(): void
    {
        Setting::forgetKeys([self::KEY_SANS, self::KEY_MONO, self::KEY_SCALE, self::KEY_WEIGHT]);
        Cache::forget('rdu.fonts.settings');
    }

    /** Google Fonts CSS2 URL for the given families, or null when none are known. */
    public function stylesheetUrl(array $families): ?string
    {
        $parts = [];
        foreach (array_unique($families) as $family) {
            $font = $this->catalog()[$family] ?? null;
            if (! $font) {
                continue;
            }
            $weights = array_values(array_intersect($font['w'], self::WEIGHTS)) ?: $font['w'];
            sort($weights);
            $parts[] = 'family=' . str_replace(' ', '+', $family) . ($weights ? ':wght@' . implode(';', $weights) : '');
        }

        return $parts ? 'https://fonts.googleapis.com/css2?' . implode('&', $parts) . '&display=swap' : null;
    }

    public function sansStack(string $family): string
    {
        return "'{$family}', ui-sans-serif, system-ui, sans-serif, 'Apple Color Emoji', 'Segoe UI Emoji', 'Segoe UI Symbol', 'Noto Color Emoji'";
    }

    public function monoStack(string $family): string
    {
        return "'{$family}', ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace";
    }

    /** @return array<string,string> */
    private function settings(): array
    {
        return Cache::remember('rdu.fonts.settings', 300, function () {
            try {
                return Setting::query()->whereIn('key', [self::KEY_SANS, self::KEY_MONO, self::KEY_SCALE, self::KEY_WEIGHT])->pluck('value', 'key')->all();
            } catch (\Throwable) {
                return [];
            }
        });
    }
}
