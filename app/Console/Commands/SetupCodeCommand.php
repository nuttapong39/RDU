<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Kept so older instructions and scripts still work: the wizard no longer has a random code (ADR 0006). */
class SetupCodeCommand extends Command
{
    protected $signature = 'rdu:setup-code';

    protected $description = 'เลิกใช้แล้ว — ตัวช่วยติดตั้งเปิดด้วยรหัสสถานบริการ';

    public function handle(): int
    {
        $this->info('ไม่ใช้รหัสติดตั้งแล้ว ให้กรอกรหัสสถานบริการ 5 หลักในหน้า /setup');

        return self::SUCCESS;
    }
}
