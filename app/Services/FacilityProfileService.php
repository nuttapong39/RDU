<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * The hospital this install belongs to (CONTEXT.md: ข้อมูลสถานบริการ, ADR 0004): name, province, 5-digit hospcode,
 * logo and whom to contact about the system, kept in `settings`. Until a name is saved the app shows a neutral "RDU Dashboard" (no hospital named).
 */
class FacilityProfileService
{
    public const KEYS = [
        'facility.name', 'facility.short_name', 'facility.province_code', 'facility.hospcode', 'facility.logo',
        'facility.contact_unit', 'facility.contact_phone',
    ];

    public const LOGO_DIR = 'facility';

    public const LOGO_MIMES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    private ?array $profile = null;

    private static ?array $provinces = null;

    private static ?array $districts = null;

    /**
     * @return array{
     *     configured: bool, name: string, shortName: string, provinceCode: string, provinceName: string, hospcode: string,
     *     logo: ?string, title: string, shortTitle: string, hasHospcode: bool, contactUnit: string, contactPhone: string
     * }
     */
    public function profile(): array
    {
        return $this->profile ??= $this->load();
    }

    public function isConfigured(): bool
    {
        return $this->profile()['configured'];
    }

    /** The HDC hospital code, or '' when none is set (the HDC comparison is then hidden). */
    public function hospcode(): string
    {
        return $this->profile()['hospcode'];
    }

    public function provinceCode(): string
    {
        return $this->profile()['provinceCode'];
    }

    /** @return array<string, string> code => name, 77 provinces */
    public static function provinces(): array
    {
        return self::$provinces ??= require database_path('data/th-provinces.php');
    }

    /**
     * Who a 5-digit facility code belongs to, ready to prefill the facility page; null when the directory lacks it.
     *
     * @return array{hospcode: string, name: string, shortName: string, provinceCode: string, provinceName: string}|null
     */
    public static function lookup(string $hospcode): ?array
    {
        foreach (require database_path('data/facility-directory.php') as $province => $facilities) {
            if (isset($facilities[$hospcode])) {
                return [
                    'hospcode'     => $hospcode,
                    'name'         => $facilities[$hospcode],
                    'shortName'    => preg_replace('/^โรงพยาบาล/u', 'รพ.', $facilities[$hospcode]),
                    'provinceCode' => (string) $province,
                    'provinceName' => self::provinces()[(string) $province] ?? '',
                ];
            }
        }

        return null;
    }

    /** District name for an HDC `areacode`, or null when this province's districts are not in the data file. */
    public static function districtName(string $areacode): ?string
    {
        return (self::$districts ??= require database_path('data/th-districts.php'))[substr($areacode, 0, 4)] ?? null;
    }

    /**
     * Save the profile. `$logo` is validated by the caller (type, size); the file is re-checked here by content.
     *
     * @param  array{name: string, short_name: string, province_code: string, hospcode: ?string, contact_unit?: ?string, contact_phone?: ?string}  $data
     * @throws \InvalidArgumentException when the logo is not a PNG/JPEG/WebP image
     * @throws \RuntimeException when the logo cannot be written to the storage folder (nothing is saved then)
     */
    public function save(array $data, ?UploadedFile $logo = null): void
    {
        $logoPath = $logo ? $this->storeLogo($logo) : null;

        // All or nothing: a half-saved profile (new name, old hospcode) must not be left behind.
        DB::transaction(function () use ($data, $logoPath) {
            Setting::putValue('facility.name', trim($data['name']));
            Setting::putValue('facility.short_name', trim($data['short_name']));
            Setting::putValue('facility.province_code', $data['province_code']);
            // putValue skips null, so an emptied hospcode is stored as an empty string
            Setting::putValue('facility.hospcode', (string) ($data['hospcode'] ?? ''));
            Setting::putValue('facility.contact_unit', trim((string) ($data['contact_unit'] ?? '')));
            Setting::putValue('facility.contact_phone', trim((string) ($data['contact_phone'] ?? '')));
            if ($logoPath !== null) {
                Setting::putValue('facility.logo', $logoPath);
            }
        });

        $this->flush();
    }

    /** Copy an existing image file in as the logo (used by the one-time import). */
    public function importLogoFile(string $absolutePath): void
    {
        $this->setLogoFromContents((string) file_get_contents($absolutePath));
    }

    /** Where the stored logo lives on the private disk, or null when none (or the file is gone). */
    public function logoPath(): ?string
    {
        $path = $this->profile()['logo'];

        return $path !== null && Storage::disk('local')->exists($path) ? $path : null;
    }

    public function flush(): void
    {
        $this->profile = null;
    }

    private function load(): array
    {
        $values = [];
        try {
            $values = Setting::whereIn('key', self::KEYS)->pluck('value', 'key')->all();
        } catch (Throwable $e) {
            // The page must still render if the settings table cannot be read (first install, DB down).
            Log::warning('Facility profile unreadable', ['error' => get_class($e)]);
        }

        $name         = trim((string) ($values['facility.name'] ?? ''));
        $short        = trim((string) ($values['facility.short_name'] ?? ''));
        $provinceCode = (string) ($values['facility.province_code'] ?? '');
        $province     = self::provinces()[$provinceCode] ?? '';
        $hospcode     = preg_match('/^\d{5}$/', (string) ($values['facility.hospcode'] ?? '')) ? $values['facility.hospcode'] : '';
        $configured   = $name !== '';

        return [
            'configured'   => $configured,
            'name'         => $name,
            'shortName'    => $short !== '' ? $short : $name,
            'provinceCode' => $provinceCode,
            'provinceName' => $province,
            'hospcode'     => $hospcode,
            'hasHospcode'  => $hospcode !== '',
            'logo'         => ($values['facility.logo'] ?? '') !== '' ? $values['facility.logo'] : null,
            'title'        => $configured ? trim($name.' '.$this->provincePhrase($provinceCode, $province, false)) : 'RDU Dashboard',
            'shortTitle'   => $configured ? trim(($short !== '' ? $short : $name).' '.$this->provincePhrase($provinceCode, $province, true)) : '',
            'contactUnit'  => trim((string) ($values['facility.contact_unit'] ?? '')),
            'contactPhone' => trim((string) ($values['facility.contact_phone'] ?? '')),
        ];
    }

    /** "จังหวัดน่าน" / "จ.น่าน"; Bangkok is not a "จังหวัด". */
    private function provincePhrase(string $code, string $province, bool $short): string
    {
        if ($province === '') {
            return '';
        }

        return $code === '10' ? $province : ($short ? 'จ.' : 'จังหวัด').$province;
    }

    private function storeLogo(UploadedFile $file): string
    {
        return $this->setLogoFromContents((string) file_get_contents($file->getRealPath()), persist: false);
    }

    /** Check the bytes really are PNG/JPEG/WebP (not trusting the name or declared type), then keep them under a random name. */
    private function setLogoFromContents(string $bytes, bool $persist = true): string
    {
        $info = @getimagesizefromstring($bytes);
        $ext  = $info !== false ? (self::LOGO_MIMES[$info['mime']] ?? null) : null;

        if ($ext === null) {
            throw new \InvalidArgumentException('Logo must be a PNG, JPEG or WebP image.');
        }

        $path = self::LOGO_DIR.'/'.Str::random(40).'.'.$ext;
        // The private disk is set not to throw, so a folder the web server cannot write to shows up only as `false`.
        if (! Storage::disk('local')->put($path, $bytes)) {
            Log::warning('Facility logo could not be written', ['path' => $path]);

            throw new \RuntimeException('Logo could not be written to storage.');
        }

        if ($persist) {
            Setting::putValue('facility.logo', $path);
            $this->flush();
        }

        return $path;
    }
}
