{{-- A newer release exists (ADR 0005). Admins only; it never blocks anything. --}}
@can('manage-settings')
    {{-- The version page says all of this itself, so it does not get the banner on top. --}}
    @php $update = request()->routeIs('admin.version.*') ? null : app(\App\Services\UpdateCheckService::class)->available(); @endphp
    @if($update)
        <div data-update-notice class="mb-5 p-4 bg-blue-50 border border-blue-200 text-blue-900 rounded-lg text-sm flex flex-wrap items-center gap-3" role="status">
            <span class="font-semibold">มีรุ่นใหม่ {{ $update['version'] }}</span>
            <span>ใช้รุ่น {{ config('rdu.version') }} อยู่ — อัปเดตโดยรันตัวติดตั้งรุ่นใหม่ทับ ข้อมูลและการตั้งค่าไม่หาย</span>
            <a href="{{ $update['url'] }}" target="_blank" rel="noopener noreferrer" class="ml-auto font-medium underline underline-offset-2 cursor-pointer">ดูรายละเอียดรุ่น</a>
        </div>
    @endif
@endcan
