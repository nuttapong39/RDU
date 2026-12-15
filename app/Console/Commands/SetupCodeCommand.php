<?php

namespace App\Console\Commands;

use App\Services\SetupState;
use Illuminate\Console\Command;

/** Run by the installer: the code that opens the setup wizard before any admin exists (ADR 0006). */
class SetupCodeCommand extends Command
{
    protected $signature = 'rdu:setup-code';

    protected $description = 'ออกรหัสติดตั้งครั้งเดียวสำหรับเปิดตัวช่วยติดตั้ง (ใช้ได้เมื่อยังตั้งค่าไม่เสร็จเท่านั้น)';

    public function handle(SetupState $setup): int
    {
        if ($setup->isComplete()) {
            $this->error('ระบบตั้งค่าเสร็จแล้ว ถ้าต้องการเปิดตัวช่วยติดตั้งใหม่ ให้รัน php artisan rdu:setup-reopen');

            return self::FAILURE;
        }

        $code = $setup->issueCode();

        $this->line('');
        $this->info("รหัสติดตั้ง: {$code}");
        $this->line('กรอกรหัสนี้ในหน้า "ตัวช่วยติดตั้ง" ของเว็บ (รหัสเก่าใช้ไม่ได้อีก และรหัสถูกเก็บไว้ที่ '.$setup->codeFile().')');

        return self::SUCCESS;
    }
}
