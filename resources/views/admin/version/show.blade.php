@extends('layouts.dashboard')

@section('title', 'รุ่นของระบบ')

@php
    $months = \App\Services\RduCalculationService::thaiMonthsShort();
    $thaiDate = function ($d) use ($months) {
        $d = $d?->setTimezone('Asia/Bangkok');

        return $d ? $d->day.' '.$months[$d->month].' '.($d->year + 543) : '';
    };
    $thaiTime = fn ($d) => $d ? $thaiDate($d).' '.$d->setTimezone('Asia/Bangkok')->format('H:i').' น.' : '';
    $state = $update['state'];
    $btn = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-white text-sm font-semibold text-indigo-700 hover:bg-indigo-50 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500';
@endphp

@section('content')
<div class="max-w-5xl space-y-4">
    <div>
        <h1 class="text-xl font-bold text-slate-800 mb-1 flex items-center gap-2"><span class="msi text-indigo-600" aria-hidden="true">system_update_alt</span>รุ่นของระบบ</h1>
        <p class="text-sm text-slate-600">ดูอย่างเดียว ไม่เปลี่ยนอะไรในระบบ การอัปเดตทำโดยรันตัวติดตั้งรุ่นใหม่ทับรุ่นเดิม ข้อมูลและการตั้งค่าไม่หาย</p>
    </div>

    {{-- Where this install stands against the newest release --}}
    @if($state === 'latest')
        <div data-update-state="latest" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 flex items-center gap-2" role="status">
            <span class="msi text-[1.1rem]" aria-hidden="true">check_circle</span>
            <span>ใช้รุ่นล่าสุดแล้ว</span>
        </div>
    @elseif($state === 'new')
        <div data-update-state="new" class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900 flex flex-wrap items-center gap-2" role="status">
            <span class="msi text-[1.1rem]" aria-hidden="true">new_releases</span>
            <span><b>มีรุ่นใหม่ {{ $update['latest']['version'] }}</b> ดูขั้นตอนอัปเดตด้านล่าง</span>
            <a href="#update" class="ml-auto font-semibold underline underline-offset-2">ไปที่ขั้นตอน</a>
        </div>
    @elseif($state === 'unknown')
        <div data-update-state="unknown" class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700 flex flex-wrap items-start gap-2" role="status">
            <span class="msi text-[1.1rem]" aria-hidden="true">cloud_off</span>
            <span><b>ตรวจรุ่นใหม่ไม่ได้</b> เครื่องนี้ต่อ internet ไม่ได้หรือ GitHub ไม่ตอบ ระบบทำงานได้ตามปกติ จะลองใหม่ภายใน 1 ชั่วโมง
                หรือดูรุ่นล่าสุดเองที่หน้า Release ของโครงการ</span>
            <a href="https://github.com/{{ config('rdu.update_check.repo') }}/releases" target="_blank" rel="noopener noreferrer" class="ml-auto font-semibold underline underline-offset-2 whitespace-nowrap">เปิดหน้า Release</a>
        </div>
    @else
        <div data-update-state="disabled" class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700 flex items-start gap-2" role="status">
            <span class="msi text-[1.1rem]" aria-hidden="true">info</span>
            <span>@if($version === '')ไม่ทราบรุ่นของระบบนี้ (ติดตั้งแบบ git หรือเครื่องพัฒนา ไม่มีไฟล์ VERSION) จึงไม่ตรวจรุ่นใหม่@else ปิดการตรวจรุ่นใหม่ไว้ (RDU_UPDATE_CHECK=false)@endif</span>
        </div>
    @endif

    {{-- The version and where it came from --}}
    <section class="rounded-2xl border border-indigo-100 bg-gradient-to-r from-white via-indigo-50/60 to-orange-50/60 p-5 flex flex-wrap items-center gap-x-8 gap-y-4" aria-label="รุ่นที่ใช้อยู่">
        <div class="flex items-center gap-4">
            <div class="w-16 h-16 rounded-2xl bg-indigo-600 text-white grid place-items-center flex-none"><span class="msi text-[2rem]" aria-hidden="true">deployed_code</span></div>
            <div>
                <div class="text-xs text-slate-500">รุ่นที่ใช้อยู่</div>
                <div data-current-version class="text-3xl font-bold leading-tight text-slate-900">{{ $version !== '' ? $version : 'ไม่ทราบรุ่น' }}</div>
                @if($state === 'latest')
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200">เป็นรุ่นล่าสุด</span>
                @elseif($state === 'new')
                    <span class="inline-flex items-center gap-1 rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-800 ring-1 ring-indigo-200">มีรุ่น {{ $update['latest']['version'] }}</span>
                @elseif($state === 'unknown')
                    <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-slate-200">ยังไม่ทราบว่ามีรุ่นใหม่หรือไม่</span>
                @endif
            </div>
        </div>
        <dl class="grid gap-x-8 gap-y-3 sm:grid-cols-2 flex-1 min-w-[16rem] text-sm">
            @if($install['previous_version'])
                <div><dt class="text-xs text-slate-500">อัปเดตมาจากรุ่น</dt><dd class="font-semibold">{{ $install['previous_version'] }}@if($install['updated_at']) <span class="font-normal text-slate-500">เมื่อ {{ $thaiTime($install['updated_at']) }}</span>@endif</dd></div>
            @elseif($install['installed_at'])
                <div><dt class="text-xs text-slate-500">ติดตั้งเมื่อ</dt><dd class="font-semibold">{{ $thaiTime($install['installed_at']) }}</dd></div>
            @endif
            @if($install['url'])
                <div><dt class="text-xs text-slate-500">ที่อยู่ของระบบ</dt><dd class="font-semibold break-all">{{ $install['url'] }}</dd></div>
            @endif
            <div><dt class="text-xs text-slate-500">ฐานข้อมูลของแอป</dt><dd class="font-semibold">{{ $dbDriver }}@if($dbSize) <span class="font-normal text-slate-500">{{ number_format($dbSize / 1048576, 1) }} MB</span>@endif</dd></div>
            @if($dataDir)
                <div><dt class="text-xs text-slate-500">โฟลเดอร์ข้อมูล</dt><dd class="font-semibold break-all text-[13px]">{{ $dataDir }}</dd></div>
            @endif
            @if($backup)
                <div class="sm:col-span-2"><dt class="text-xs text-slate-500">ไฟล์สำรองล่าสุดของตัวติดตั้ง</dt><dd data-latest-backup class="font-semibold break-all text-[13px]">{{ $backup['name'] }} <span class="font-normal text-slate-500">({{ $thaiTime($backup['at']) }})</span></dd></div>
            @endif
        </dl>
    </section>

    {{-- Can the read-only HOSxP user read every table this release needs? --}}
    <section data-access-card class="rounded-2xl border bg-white p-5 {{ $problems !== [] ? 'border-amber-300' : 'border-slate-200' }}" aria-labelledby="access-h">
        <div class="flex flex-wrap items-center gap-2 mb-2">
            <h2 id="access-h" class="font-bold text-slate-800 flex items-center gap-2"><span class="msi text-indigo-600" aria-hidden="true">{{ $problems !== [] ? 'lock_person' : 'lock_open' }}</span>สิทธิ์อ่านตาราง HOSxP ที่ระบบต้องใช้</h2>
            @if($access && $access['reachable'] && $problems !== [])
                <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">ขาด {{ count($problems) }} จาก {{ count($access['tables']) }} ตาราง</span>
            @elseif($access && $access['reachable'])
                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200">ครบทั้ง {{ count($access['tables']) }} ตาราง</span>
            @endif
            @if($configured)
                <form method="POST" action="{{ route('admin.version.recheck') }}" class="ml-auto">
                    @csrf
                    <button type="submit" class="{{ $btn }}"><span class="msi text-[1.1rem]" aria-hidden="true">refresh</span>ตรวจใหม่</button>
                </form>
            @endif
        </div>

        @if(! $configured)
            <p class="text-sm text-slate-600">ยังไม่ได้ตั้งค่าการเชื่อมต่อ HOSxP <a href="{{ route('admin.database.show') }}" class="font-semibold text-indigo-700 underline underline-offset-2">ไปตั้งค่า</a></p>
        @elseif($access && ! $access['reachable'])
            <p class="text-sm text-slate-700">เชื่อมต่อ HOSxP ไม่ได้ในการตรวจครั้งล่าสุด ({{ $thaiTime($access['checked_at']) }}) จึงยังไม่ทราบว่าสิทธิ์ครบหรือไม่ ตรวจการเชื่อมต่อที่หน้า "ฐานข้อมูล HOSxP" แล้วกด "ตรวจใหม่"</p>
        @elseif($access)
            <p class="text-sm text-slate-500 mb-2">ตรวจเมื่อ {{ $thaiTime($access['checked_at']) }} (ผลที่ตรวจแล้วเก็บไว้ 10 นาที)</p>
            @if($problems !== [])
                <p class="text-sm text-slate-700 mb-3">ตารางที่อ่านไม่ได้ทำให้ส่วนที่เกี่ยวข้องแสดงไม่ครบ ส่วนอื่นของระบบทำงานปกติ</p>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-left text-slate-500"><tr><th class="py-1.5 pr-4 font-medium">ตาราง</th><th class="py-1.5 pr-4 font-medium">ใช้กับ</th><th class="py-1.5 font-medium">สถานะ</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($problems as $row)
                                <tr>
                                    <td class="py-2 pr-4"><code class="rounded bg-slate-100 px-1.5 py-0.5 text-[13px]">{{ $row['table'] }}</code></td>
                                    <td class="py-2 pr-4 text-slate-700">{{ $row['scope'] }}</td>
                                    <td class="py-2"><span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-red-200">{{ $row['status'] === 'missing' ? 'ไม่พบตาราง' : 'อ่านไม่ได้' }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($grantSql !== '')
                    <p class="text-sm text-slate-700 mt-4 mb-2"><b>วิธีแก้:</b> ให้ผู้ดูแลฐานข้อมูล HOSxP รันคำสั่งนี้ด้วยผู้ใช้ที่เป็นเจ้าของตาราง (ระบบนี้อ่านได้อย่างเดียว ไม่ขอสิทธิ์เขียน) แล้วกด "ตรวจใหม่"</p>
                    <div class="relative">
                        <textarea readonly rows="3" data-grant-sql aria-label="คำสั่ง GRANT" class="w-full rounded-xl bg-slate-900 text-slate-100 font-mono text-[13px] px-3.5 py-3 resize-y">{{ $grantSql }}</textarea>
                        <button type="button" data-copy-grant class="absolute right-2 top-2 {{ $btn }}"><span class="msi text-[1.1rem]" aria-hidden="true">content_copy</span><span data-copy-label>คัดลอก</span></button>
                    </div>
                @endif
            @endif
        @endif
    </section>

    {{-- A newer release: steps, and a link. Nothing here updates the system by itself. --}}
    @if($state === 'new')
        <section id="update" class="rounded-2xl border border-indigo-200 bg-white p-5" aria-labelledby="update-h">
            <div class="flex flex-wrap items-center gap-2 mb-3">
                <h2 id="update-h" class="font-bold text-slate-800 flex items-center gap-2"><span class="msi text-indigo-600" aria-hidden="true">new_releases</span>มีรุ่นใหม่ {{ $update['latest']['version'] }}</h2>
                <a href="{{ $update['latest']['url'] }}" target="_blank" rel="noopener noreferrer" class="ml-auto inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2"><span class="msi text-[1.1rem]" aria-hidden="true">download</span>ไปหน้าดาวน์โหลดบน GitHub</a>
            </div>
            <p class="text-sm text-slate-600 mb-3">สิ่งที่เปลี่ยนในรุ่นนี้และสิ่งที่ต้องทำหลังอัปเดต อ่านได้ที่หน้า Release ใช้เวลารวมประมาณ 3–5 นาที โดยระบบหยุดให้บริการประมาณ 1–2 นาที</p>
            <ol class="space-y-3 text-sm text-slate-700">
                <li class="flex gap-3"><span class="flex-none w-6 h-6 rounded-full bg-indigo-100 text-indigo-800 grid place-items-center text-xs font-bold mt-0.5">1</span>
                    <div><b>ดาวน์โหลดตัวติดตั้ง</b> (ไฟล์ <code class="rounded bg-slate-100 px-1.5 text-[13px]">RDU-Setup-{{ $update['latest']['version'] }}.exe</code>) จากหน้า Release แล้วตรวจค่า SHA-256 ให้ตรงกับที่ประกาศไว้ในหน้านั้น
                        <div class="text-slate-500">เครื่องที่ไม่มี internet: ดาวน์โหลดจากเครื่องอื่นแล้วคัดลอกมา</div></div></li>
                <li class="flex gap-3"><span class="flex-none w-6 h-6 rounded-full bg-indigo-100 text-indigo-800 grid place-items-center text-xs font-bold mt-0.5">2</span>
                    <div><b>เปิดตัวติดตั้งด้วยสิทธิ์ผู้ดูแลเครื่อง</b> (ดับเบิลคลิก) ถ้า Windows ขึ้น SmartScreen ให้กด "ข้อมูลเพิ่มเติม" แล้ว "เรียกใช้งานต่อไป" จากนั้นกด Next ตามขั้นตอน ไม่ต้องเปลี่ยนค่าใดๆ</div></li>
                <li class="flex gap-3"><span class="flex-none w-6 h-6 rounded-full bg-indigo-100 text-indigo-800 grid place-items-center text-xs font-bold mt-0.5">3</span>
                    <div><b>ตัวติดตั้งสำรองฐานข้อมูลให้เอง</b> ก่อนเปลี่ยนไฟล์ ข้อมูล การตั้งค่า และการเชื่อม HOSxP เดิมไม่หาย</div></li>
                <li class="flex gap-3"><span class="flex-none w-6 h-6 rounded-full bg-indigo-100 text-indigo-800 grid place-items-center text-xs font-bold mt-0.5">4</span>
                    <div><b>กลับมาที่หน้านี้</b> ตรวจว่าเลขรุ่นเปลี่ยนแล้วและสิทธิ์ตารางยังครบ</div></li>
            </ol>
        </section>
    @endif

    {{-- What the running version changed, and what to do after updating to it --}}
    @if($notes)
        <section class="rounded-2xl border border-slate-200 bg-white p-5" aria-labelledby="notes-h">
            <h2 id="notes-h" class="font-bold text-slate-800 flex flex-wrap items-baseline gap-x-2 mb-2"><span class="msi text-indigo-600 self-center" aria-hidden="true">auto_awesome</span>หมายเหตุรุ่น {{ $notes['version'] }}@if($notes['date'])<span class="text-sm font-normal text-slate-500">ออกเมื่อ {{ $thaiDate($notes['date']) }}</span>@endif</h2>
            @foreach($notes['sections'] as $section)
                @if($section['todo'])
                    <div data-todo class="mt-3 rounded-xl border border-orange-200 bg-orange-50 px-4 py-3">
                        <h3 class="font-semibold text-orange-900 flex items-center gap-1.5 mb-1"><span class="msi text-[1.1rem]" aria-hidden="true">assignment_late</span>{{ $section['title'] }}</h3>
                        <div class="note-body text-sm text-slate-700">{!! $section['html'] !!}</div>
                    </div>
                @else
                    <h3 class="font-semibold text-slate-800 mt-3 mb-1">{{ $section['title'] }}</h3>
                    <div class="note-body text-sm text-slate-700">{!! $section['html'] !!}</div>
                @endif
            @endforeach
        </section>
    @endif

    <section class="rounded-2xl border border-slate-200 bg-white px-5 py-2">
        @if($earlier !== [])
            <details data-earlier-releases class="py-3 border-b border-slate-100">
                <summary class="cursor-pointer font-semibold text-slate-800">รุ่นก่อนหน้า</summary>
                <dl class="mt-2 grid grid-cols-[5rem_8rem_1fr] gap-x-4 gap-y-1.5 text-sm">
                    @foreach($earlier as $row)
                        <dt class="font-semibold">{{ $row['version'] }}</dt><dd class="text-slate-500">{{ $thaiDate($row['date']) }}</dd><dd class="text-slate-700">{{ $row['summary'] }}</dd>
                    @endforeach
                </dl>
            </details>
        @endif
        <details class="py-3">
            <summary class="cursor-pointer font-semibold text-slate-800">ถ้าอัปเดตแล้วมีปัญหา</summary>
            <ul class="mt-2 ml-5 list-disc space-y-1.5 text-sm text-slate-700">
                <li>ตัวติดตั้งแจ้งว่าอัปเดตไม่สำเร็จ: ระบบ<b>กู้ฐานเดิมกลับให้เอง</b> แต่ไฟล์โปรแกรมเป็นรุ่นใหม่แล้ว ให้รันตัวติดตั้ง<b>รุ่นก่อนหน้า</b>ทับอีกครั้ง (ตัวติดตั้งจะถามยืนยันเพราะเป็นการย้อนรุ่น)</li>
                <li>ไฟล์สำรองอยู่ในโฟลเดอร์ <code class="rounded bg-slate-100 px-1.5 text-[13px]">backups</code> ของโฟลเดอร์ข้อมูล เก็บ 5 ชุดล่าสุด ชื่อไฟล์บอกรุ่นและเวลา</li>
                <li>บันทึกการติดตั้งอยู่ที่ <code class="rounded bg-slate-100 px-1.5 text-[13px]">logs\install.log</code> ในโฟลเดอร์ข้อมูล</li>
            </ul>
        </details>
    </section>
</div>

<style>
    .note-body ul, .note-body ol { margin: .25rem 0 .25rem 1.25rem; }
    .note-body ul { list-style: disc; } .note-body ol { list-style: decimal; }
    .note-body li { margin: .15rem 0; }
    .note-body code { background: #f1f5f9; border-radius: .25rem; padding: 0 .35rem; font-size: 13px; }
</style>
<script>
    document.querySelector('[data-copy-grant]')?.addEventListener('click', function () {
        const box = document.querySelector('[data-grant-sql]'), label = this.querySelector('[data-copy-label]');
        const done = () => { label.textContent = 'คัดลอกแล้ว'; setTimeout(() => { label.textContent = 'คัดลอก'; }, 2000); };
        box.select();
        (navigator.clipboard ? navigator.clipboard.writeText(box.value) : Promise.reject()).then(done, () => { document.execCommand('copy'); done(); });
    });
</script>
@endsection
