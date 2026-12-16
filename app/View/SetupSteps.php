<?php

namespace App\View;

use App\Models\RduIndicator;
use App\Services\DatabaseConfigService;
use App\Services\DrugCodeSetService;
use App\Services\FacilityProfileService;
use App\Services\SetupState;
use Illuminate\Support\Facades\Gate;

/**
 * Steps 1–5 of the setup wizard (CONTEXT.md: ตัวช่วยติดตั้ง), for the hub and the step list beside every wizard page.
 * Step 6 (finish) is a button on the hub, not a page.
 */
class SetupSteps
{
    public function __construct(
        private DatabaseConfigService $database,
        private DrugCodeSetService $sets,
        private FacilityProfileService $facility,
        private SetupState $setup,
    ) {}

    public function signedInAdmin(): bool
    {
        $user = auth()->user();

        return $user !== null && Gate::forUser($user)->allows('manage-settings');
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $signedInAdmin = $this->signedInAdmin();
        $hasDb         = $this->database->hasConfig();
        $kpiCodes      = RduIndicator::active()->pluck('code');
        $configured    = $kpiCodes->filter(fn ($code) => $this->sets->isKpiConfigured($code))->count();

        return [
            ['n' => 1, 'title' => 'เชื่อมฐานข้อมูล HOSxP', 'route' => 'admin.database.*', 'done' => $hasDb, 'enabled' => true,
             'href' => route('admin.database.show'), 'note' => 'ผู้ใช้ฐานข้อมูลต้องมีสิทธิ์ SELECT อย่างเดียว'],
            ['n' => 2, 'title' => 'ตรวจสิทธิ์ตาราง', 'route' => 'setup.permissions', 'done' => $hasDb && $this->setup->tablesChecked(), 'enabled' => $hasDb,
             'href' => route('setup.permissions'), 'note' => 'ตรวจว่าอ่านทุกตารางที่ตัวชี้วัดใช้ได้ พร้อมคำสั่ง GRANT ให้ผู้ดูแลฐานข้อมูล'],
            ['n' => 3, 'title' => 'เลือกผู้ดูแลระบบ', 'route' => 'setup.admins', 'done' => $signedInAdmin, 'enabled' => $hasDb,
             'href' => route('setup.admins'), 'note' => 'เลือกจากรายชื่อเจ้าหน้าที่ใน HOSxP แล้วยืนยันตัวตนด้วยรหัสผ่านของคนแรก'],
            ['n' => 4, 'title' => 'ข้อมูลสถานบริการ', 'route' => 'admin.facility.*', 'done' => $this->facility->isConfigured(), 'enabled' => $signedInAdmin,
             'href' => route('admin.facility.show'), 'note' => 'ชื่อ จังหวัด รหัสหน่วยบริการ และโลโก้'],
            ['n' => 5, 'title' => 'ชุดรหัสยา', 'route' => 'admin.drug-code-editors.*', 'done' => $kpiCodes->isNotEmpty() && $configured === $kpiCodes->count(), 'enabled' => $signedInAdmin,
             'href' => route('drug-code-sets.index'), 'note' => "ตั้งแล้ว {$configured}/{$kpiCodes->count()} ตัวชี้วัด — ตัวที่ยังไม่ตั้งแสดง \"ยังไม่ตั้งค่า\" และกลับมาตั้งภายหลังได้",
             'extra' => ['href' => route('admin.drug-code-editors.index'), 'label' => 'กำหนดผู้ตั้งค่ารหัสยา (เภสัชกร)']],
        ];
    }
}
