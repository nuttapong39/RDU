<?php

namespace App\Console\Commands;

use App\Services\SetupState;
use Illuminate\Console\Command;

/** Opens the setup wizard again, e.g. when nobody can sign in as an admin. It deletes nothing. */
class SetupReopenCommand extends Command
{
    protected $signature = 'rdu:setup-reopen {--force : ไม่ถามยืนยัน}';

    protected $description = 'เปิดตัวช่วยติดตั้งใหม่ (กู้ผู้ดูแลระบบ) — ค่าที่ตั้งไว้เดิมยังอยู่ครบ';

    public function handle(SetupState $setup): int
    {
        if (! $this->option('force') && ! $this->confirm('เปิดตัวช่วยติดตั้งใหม่?')) {
            return self::FAILURE;
        }

        $setup->reopen();

        $this->info('เปิดตัวช่วยติดตั้งแล้ว กรอกรหัสสถานบริการของโรงพยาบาลในหน้า /setup');
        $this->line('ระหว่างนี้ผู้ที่ไม่ใช่ผู้ดูแลระบบจะเข้าใช้งานไม่ได้จนกว่าจะตั้งค่าเสร็จอีกครั้ง');

        return self::SUCCESS;
    }
}
