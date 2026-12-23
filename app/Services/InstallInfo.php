<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Facts the Windows installer leaves in the data folder: install.json (address, versions, dates) and the backups it
 * makes before an update. A dev machine or a git-based deploy has neither, and every method then answers "nothing".
 */
class InstallInfo
{
    /** @return array{url: ?string, installed_at: ?CarbonImmutable, updated_at: ?CarbonImmutable, version: ?string, previous_version: ?string} */
    public function read(): array
    {
        $data = [];
        $file = $this->directory().DIRECTORY_SEPARATOR.'install.json';
        if (is_file($file)) {
            $decoded = json_decode((string) file_get_contents($file), true);
            $data    = is_array($decoded) ? $decoded : [];
        }

        return [
            'url'              => $this->text($data['url'] ?? null),
            'installed_at'     => $this->date($data['installed_at'] ?? null),
            'updated_at'       => $this->date($data['updated_at'] ?? null),
            'version'          => $this->text($data['version'] ?? null),
            'previous_version' => $this->text($data['previous_version'] ?? null),
        ];
    }

    /** The data folder, when this is a packaged install (the installer's service sets RDU_DATA_DIR); null otherwise. */
    public function dataDirectory(): ?string
    {
        $dir = getenv('RDU_DATA_DIR');

        return ($dir !== false && $dir !== '') ? $dir : null;
    }

    /** @return array{name: string, at: CarbonImmutable}|null the newest database backup the installer made */
    public function latestBackup(): ?array
    {
        $newest = null;
        foreach (glob($this->directory().DIRECTORY_SEPARATOR.'backups'.DIRECTORY_SEPARATOR.'rdu-*.sqlite') ?: [] as $path) {
            $time = (int) @filemtime($path);
            if ($newest === null || $time > $newest['time']) {
                $newest = ['name' => basename($path), 'time' => $time];
            }
        }

        return $newest ? ['name' => $newest['name'], 'at' => CarbonImmutable::createFromTimestamp($newest['time'])] : null;
    }

    /** Size in bytes of the application's SQLite file, or null for any other database. */
    public function sqliteSize(): ?int
    {
        if (config('database.default') !== 'sqlite') {
            return null;
        }
        $path = (string) config('database.connections.sqlite.database');

        return ($path !== '' && $path !== ':memory:' && is_file($path)) ? (int) filesize($path) : null;
    }

    private function directory(): string
    {
        return rtrim(app()->environmentPath(), '\\/');
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        try {
            // post-install.ps1 writes the PC's own clock without a zone; every PC running this is in Thailand.
            return is_string($value) && $value !== '' ? CarbonImmutable::parse($value, 'Asia/Bangkok') : null;
        } catch (Throwable) {
            return null;
        }
    }
}
