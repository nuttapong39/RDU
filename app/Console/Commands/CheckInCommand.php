<?php

namespace App\Console\Commands;

use App\Services\InstallationRegistryService;
use Illuminate\Console\Command;

class CheckInCommand extends Command
{
    protected $signature = 'rdu:check-in';

    protected $description = 'รายงานตัวเข้าทะเบียนการติดตั้ง (รัน ทุก 2 ชั่วโมง)';

    public function handle(InstallationRegistryService $registry): int
    {
        $this->info($registry->checkIn() ? 'รายงานตัวแล้ว' : 'ไม่ได้ส่ง (ปิดอยู่ ยังตั้งค่าไม่ครบ หรือติดต่อไม่ได้)');

        return self::SUCCESS;
    }
}
