<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Services\MophAlertService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SendAlertCommand extends Command
{
    protected $signature = 'rdu:send-alert';

    protected $description = 'ส่งข้อความ MOPH ALERT รายเดือนเมื่อถึงวันและเวลาที่ตั้งไว้ (รันทุก 5 นาที ตัดสินเองว่าถึงเวลาหรือยัง)';

    public function handle(MophAlertService $alert): int
    {
        $now = CarbonImmutable::now();
        if ($alert->dueMonth($now) === null) {
            return self::SUCCESS;
        }

        // Two runs may overlap (a slow send, or both the cron and a manual run): only one sends.
        $lock = Cache::lock('rdu-send-alert', 300);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            $result = $alert->sendDue($now);
            AuditLog::record($result['ok'] ? 'moph_alert.sent' : 'moph_alert.failed', ['subject' => 'MOPH ALERT', 'new_value' => ['detail' => $result['detail']]]);
            $this->info($result['detail']);

            return $result['ok'] ? self::SUCCESS : self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
