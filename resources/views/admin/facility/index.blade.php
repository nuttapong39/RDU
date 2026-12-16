@extends($pageLayout)

@section('title', 'ข้อมูลสถานบริการ')

@section('content')
<div class="max-w-3xl">
    <h1 class="text-xl font-bold text-slate-800 mb-1">ข้อมูลสถานบริการ</h1>
    <p class="text-sm text-slate-600 mb-5">
        ชื่อ จังหวัด รหัสหน่วยบริการ โลโก้ และข้อมูลติดต่อของโรงพยาบาลนี้ ใช้แสดงในหน้าเข้าสู่ระบบ แถบด้านข้าง และหัวหน้าภาพรวม
        รหัสหน่วยบริการ 5 หลักใช้เทียบผลกับข้อมูลของโรงพยาบาลอื่นในจังหวัดจาก HDC (ถ้าไม่กรอก ระบบจะซ่อนการเทียบ HDC)
    </p>

    @unless($facility['configured'])
        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="status">
            ยังไม่ได้ตั้งค่าข้อมูลสถานบริการ ระบบจึงแสดงเพียงชื่อ “RDU Dashboard” กรอกข้อมูลด้านล่างแล้วบันทึก
        </div>
    @endunless

    <form method="POST" action="{{ route('admin.facility.update') }}" enctype="multipart/form-data"
          class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5 space-y-5" novalidate>
        @csrf

        <div>
            <label for="name" class="block text-sm font-medium text-slate-700 mb-1">ชื่อสถานบริการ (เต็ม)</label>
            <input id="name" name="name" type="text" maxlength="120" required value="{{ old('name', $prefill['name'] ?? $facility['name']) }}"
                   placeholder="เช่น โรงพยาบาลเชียงกลาง"
                   class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 @error('name') border-red-400 @enderror">
            @error('name') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            <div>
                <label for="short_name" class="block text-sm font-medium text-slate-700 mb-1">ชื่อย่อ</label>
                <input id="short_name" name="short_name" type="text" maxlength="40" required value="{{ old('short_name', $prefill['shortName'] ?? $facility['shortName']) }}"
                       placeholder="เช่น รพ.เชียงกลาง"
                       class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 @error('short_name') border-red-400 @enderror">
                @error('short_name') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="province_code" class="block text-sm font-medium text-slate-700 mb-1">จังหวัด</label>
                <select id="province_code" name="province_code" required
                        class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 @error('province_code') border-red-400 @enderror">
                    <option value="">เลือกจังหวัด</option>
                    @foreach($provinces as $code => $label)
                        <option value="{{ $code }}" @selected(old('province_code', $prefill['provinceCode'] ?? $facility['provinceCode']) === (string) $code)>{{ $label }} ({{ $code }})</option>
                    @endforeach
                </select>
                @error('province_code') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label for="hospcode" class="block text-sm font-medium text-slate-700 mb-1">รหัสหน่วยบริการ (5 หลัก)</label>
            <input id="hospcode" name="hospcode" type="text" inputmode="numeric" maxlength="5" pattern="\d{5}"
                   value="{{ old('hospcode', $prefill['hospcode'] ?? $facility['hospcode']) }}" placeholder="เช่น 11179"
                   class="w-40 rounded-md border border-slate-300 px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-500 @error('hospcode') border-red-400 @enderror">
            @error('hospcode') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <span class="block text-sm font-medium text-slate-700 mb-1">โลโก้</span>
            <div class="flex items-center gap-4">
                <div class="w-16 h-16 rounded-full ring-1 ring-slate-200 bg-white p-1 flex items-center justify-center overflow-hidden flex-shrink-0">
                    <x-facility-logo :facility="$facility" class="w-full h-full object-contain rounded-full" />
                </div>
                <div class="min-w-0">
                    <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp"
                           aria-describedby="logo-help"
                           class="block text-sm text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-indigo-600 file:px-3 file:py-1.5 file:text-white file:cursor-pointer hover:file:bg-indigo-700">
                    <p id="logo-help" class="text-xs text-slate-500 mt-1">PNG, JPG หรือ WebP ขนาดไม่เกิน 1 MB (ไม่รับ SVG) — ไม่เลือกไฟล์ = ใช้โลโก้เดิม</p>
                </div>
            </div>
            @error('logo') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
        </div>

        <fieldset class="pt-3 border-t border-slate-100">
            <legend class="text-sm font-medium text-slate-700">ข้อมูลติดต่อผู้ดูแลระบบ (ไม่บังคับ)</legend>
            <p class="text-xs text-slate-500 mt-1 mb-3">แสดงในหน้าเข้าสู่ระบบ ซึ่งผู้ที่ยังไม่ได้เข้าสู่ระบบก็เห็น</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            <div>
                <label for="contact_unit" class="block text-sm font-medium text-slate-700 mb-1">หน่วยงานผู้ดูแล</label>
                <input id="contact_unit" name="contact_unit" type="text" maxlength="80" value="{{ old('contact_unit', $facility['contactUnit']) }}"
                       placeholder="เช่น งานเทคโนโลยีสารสนเทศ"
                       class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 @error('contact_unit') border-red-400 @enderror">
                @error('contact_unit') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="contact_phone" class="block text-sm font-medium text-slate-700 mb-1">เบอร์ติดต่อ</label>
                <input id="contact_phone" name="contact_phone" type="text" maxlength="60" value="{{ old('contact_phone', $facility['contactPhone']) }}"
                       placeholder="เช่น 0-5400-0000 ต่อ 100"
                       class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 @error('contact_phone') border-red-400 @enderror">
                @error('contact_phone') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            </div>
        </fieldset>

        <fieldset class="pt-3 border-t border-slate-100">
            <legend class="text-sm font-medium text-slate-700">ทะเบียนการติดตั้ง</legend>
            <input type="hidden" name="registry_enabled" value="0">
            <label class="mt-2 flex items-start gap-2 text-sm text-slate-700 cursor-pointer">
                <input type="checkbox" name="registry_enabled" value="1" class="mt-1 h-4 w-4 accent-indigo-600"
                       @checked(old('registry_enabled', $registryEnabled ? '1' : '0') === '1')>
                <span>รายงานสถานะการใช้งานให้ผู้พัฒนาระบบทุก 2 ชั่วโมง
                    <span class="block text-xs text-slate-500 mt-0.5">ส่งเฉพาะรหัสหน่วยบริการ ชื่อโรงพยาบาล จังหวัด เลขรุ่น และวันที่เข้าใช้ล่าสุด ไม่ส่งข้อมูลผู้ป่วย ค่าตัวชี้วัด ชื่อผู้ใช้ หรือข้อมูลการเชื่อมต่อ HOSxP</span>
                </span>
            </label>
        </fieldset>

        <div class="flex justify-end pt-3 border-t border-slate-100">
            <button type="submit"
                    class="px-4 py-2 rounded-md bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
                บันทึก
            </button>
        </div>
    </form>
</div>
@endsection
