<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\FacilityProfileService;
use App\Services\InstallationRegistryService;
use App\Services\SetupState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin page for the hospital's name, province, hospcode, logo and contact details (CONTEXT.md: ข้อมูลสถานบริการ). */
class FacilityController extends Controller
{
    public function __construct(private FacilityProfileService $facility) {}

    public function show(SetupState $setup, InstallationRegistryService $registry): View
    {
        // Not set up yet: start from the facility code typed into the setup wizard. Nothing is saved until the form is.
        $prefill = [];
        if (! $this->facility->isConfigured() && ($code = $setup->enteredHospcode()) !== '') {
            $prefill = FacilityProfileService::lookup($code) ?? ['hospcode' => $code];
        }

        return view('admin.facility.index', ['provinces' => FacilityProfileService::provinces(), 'prefill' => $prefill,
            'registryEnabled' => $registry->enabled()]);
    }

    public function update(Request $request, InstallationRegistryService $registry): RedirectResponse
    {
        $data = $request->validate([
            'name'          => ['required', 'string', 'max:120'],
            'short_name'    => ['required', 'string', 'max:40'],
            'province_code' => ['required', Rule::in(array_keys(FacilityProfileService::provinces()))],
            'hospcode'      => ['nullable', 'regex:/^\d{5}$/'],
            // Shown on the login page, to people who have not signed in.
            'contact_unit'  => ['nullable', 'string', 'max:80'],
            'contact_phone' => ['nullable', 'string', 'max:60'],
            'registry_enabled' => ['sometimes', 'boolean'],
            // PNG/JPEG/WebP only — never SVG, which can carry script. The bytes are checked again on save.
            'logo'          => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=4000,max_height=4000'],
        ], [
            'hospcode.regex' => 'รหัสหน่วยบริการต้องเป็นตัวเลข 5 หลัก',
            'logo.mimes'     => 'โลโก้ต้องเป็นไฟล์ PNG, JPG หรือ WebP',
            'logo.max'       => 'โลโก้ต้องมีขนาดไม่เกิน 1 MB',
            'contact_unit.max'  => 'ชื่อหน่วยงานต้องไม่เกิน 80 ตัวอักษร',
            'contact_phone.max' => 'เบอร์ติดต่อต้องไม่เกิน 60 ตัวอักษร',
        ]);

        $old = $this->facility->profile();

        try {
            $this->facility->save($data, $request->file('logo'));
        } catch (\InvalidArgumentException) {
            return back()->withInput()->withErrors(['logo' => 'ไฟล์นี้ไม่ใช่รูปภาพ PNG, JPG หรือ WebP']);
        } catch (\RuntimeException) {
            return back()->withInput()->withErrors(['logo' => 'บันทึกโลโก้ไม่สำเร็จ เซิร์ฟเวอร์เขียนไฟล์ลงโฟลเดอร์ storage/app/private/facility ไม่ได้ กรุณาแจ้งผู้ดูแลเครื่องให้ตรวจสิทธิ์โฟลเดอร์']);
        }

        if (array_key_exists('registry_enabled', $data)) {
            $registry->setEnabled((bool) $data['registry_enabled']);
        }

        $new = $this->facility->profile();
        AuditLog::record('facility.update', [
            'subject'   => 'facility',
            'old_value' => $this->audited($old),
            'new_value' => $this->audited($new) + ['logo_changed' => $request->hasFile('logo'), 'registry_enabled' => $registry->enabled()],
        ]);

        return back()->with('success', 'บันทึกข้อมูลสถานบริการแล้ว');
    }

    /** The parts of a profile worth keeping in the audit log. */
    private function audited(array $profile): array
    {
        return [
            'name'          => $profile['name'],
            'province'      => $profile['provinceCode'],
            'hospcode'      => $profile['hospcode'],
            'contact_unit'  => $profile['contactUnit'],
            'contact_phone' => $profile['contactPhone'],
        ];
    }
}
