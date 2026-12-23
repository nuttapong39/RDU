{{-- A table the read-only HOSxP user cannot read (docs/plans/update-flow.md). Admins only; it reads the kept answer and
     never blocks anything. It goes away by itself once the permission is there. --}}
@can('manage-settings')
    @php $accessProblems = app(\App\Services\HosxpAccessStatus::class)->currentProblems(); @endphp
    @if($accessProblems !== [] && ! request()->routeIs('admin.version.*'))
        <div data-access-notice class="mb-5 p-4 bg-amber-50 border border-amber-200 text-amber-900 rounded-lg text-sm flex flex-wrap items-center gap-3" role="status">
            <span class="msi text-[1.1rem]" aria-hidden="true">lock</span>
            <span><span class="font-semibold">สิทธิ์อ่านตาราง HOSxP ยังไม่ครบ {{ count($accessProblems) }} ตาราง</span> ส่วนที่ใช้ตารางเหล่านี้ (เช่น หน้าต่างรายละเอียดเคส) จะแสดงไม่ครบ ส่วนอื่นทำงานปกติ</span>
            <a href="{{ route('admin.version.show') }}" class="ml-auto font-medium underline underline-offset-2 cursor-pointer">ดูวิธีแก้</a>
        </div>
    @endif
@endcan
