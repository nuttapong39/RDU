{{-- Shown to a signed-in admin on every page while the setup wizard is still open (ADR 0006). --}}
@if(auth()->check() && ! app(\App\Services\SetupState::class)->isComplete() && ! request()->routeIs('setup.*'))
    <div class="mb-5 p-4 bg-amber-50 border border-amber-200 text-amber-900 rounded-lg text-sm flex flex-wrap items-center gap-3" role="status">
        <span class="font-semibold">อยู่ระหว่างตั้งค่าครั้งแรก</span>
        <span>เมื่อทำเสร็จแล้วให้กลับไปกด "ตั้งค่าเสร็จแล้ว เริ่มใช้งาน"</span>
        <a href="{{ route('setup.index') }}" class="ml-auto font-medium underline underline-offset-2 cursor-pointer">กลับตัวช่วยติดตั้ง</a>
    </div>
@endif
