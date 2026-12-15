<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * First step of the Windows installer (ADR 0005): writes the install's .env into its data folder and creates the
 * empty SQLite file. It never touches an existing .env, because APP_KEY must not change (it decrypts the saved
 * HOSxP password), so an upgrade just runs it again and nothing happens. The installer then runs migrate, the
 * indicator seeder and rdu:setup-code as separate processes, which read the new .env.
 */
class InitEnvCommand extends Command
{
    protected $signature = 'rdu:init-env {--url=http://localhost : Address people will open in the browser}';

    protected $description = 'สร้างไฟล์ .env และฐานข้อมูล SQLite ว่างของการติดตั้งแบบแพ็กเกจ (ไม่ทับของเดิม)';

    public function handle(): int
    {
        $url = rtrim((string) $this->option('url'), '/');
        if (! preg_match('#^https?://[A-Za-z0-9._\-]+(:\d{1,5})?$#', $url)) {
            $this->error('--url ต้องเป็น http:// หรือ https:// ตามด้วยชื่อเครื่อง/ไอพีและพอร์ต (ถ้ามี)');

            return self::FAILURE;
        }

        $dir     = $this->laravel->environmentPath();
        $envFile = $dir.DIRECTORY_SEPARATOR.'.env';

        $this->ensureStorageFolders($dir);

        if (is_file($envFile)) {
            $this->info("มี .env อยู่แล้วที่ {$envFile} — ใช้ของเดิม (APP_KEY ไม่เปลี่ยน)");

            return self::SUCCESS;
        }

        $database = $dir.DIRECTORY_SEPARATOR.'rdu.sqlite';
        if (! is_file($database)) {
            touch($database);
        }

        $key = 'base64:'.base64_encode(random_bytes(32));
        file_put_contents($envFile, <<<ENV
        APP_NAME="RDU Dashboard"
        APP_ENV=production
        APP_DEBUG=false
        APP_KEY={$key}
        APP_URL={$url}
        APP_LOCALE=th

        LOG_CHANNEL=daily
        LOG_LEVEL=warning

        # Application database (not HOSxP: that one is configured in the setup wizard)
        DB_CONNECTION=sqlite
        DB_DATABASE={$database}

        SESSION_DRIVER=file
        CACHE_STORE=file
        QUEUE_CONNECTION=sync

        # Admins are chosen in the setup wizard; keep EMPTY (ADR 0006)
        SETTINGS_ADMIN_USERNAMES=
        ENV);
        // Heredoc keeps the closing marker's indentation out of the lines (PHP 7.3+), so the file is flush-left.

        $this->info("สร้าง .env แล้วที่ {$envFile}");
        $this->warn('สำรองไฟล์นี้ไว้ — ถ้า APP_KEY หาย รหัสผ่าน HOSxP ที่บันทึกไว้จะถอดรหัสไม่ได้');

        return self::SUCCESS;
    }

    /** Laravel does not create these itself; a missing one is a 500 on the first page. Needed on every run, upgrades too. */
    private function ensureStorageFolders(string $dir): void
    {
        foreach (['storage/app/private/config', 'storage/app/public', 'storage/framework/cache/data',
            'storage/framework/sessions', 'storage/framework/views', 'storage/logs'] as $sub) {
            $path = $dir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $sub);
            if (! is_dir($path)) {
                mkdir($path, 0700, true);
            }
        }
    }
}
