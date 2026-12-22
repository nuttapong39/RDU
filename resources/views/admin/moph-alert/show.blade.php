@extends('layouts.dashboard')

@section('title', 'MOPH ALERT')

@php
    $input = 'w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $months = \App\Services\RduCalculationService::thaiMonths();
    $when = fn (\Carbon\CarbonImmutable $d) => $d->day.' '.$months[$d->month].' '.($d->year + 543).' เวลา '.$d->format('H:i').' น.';
    $lastSentText = $lastSent ? $months[(int) substr($lastSent, 5, 2)].' '.((int) substr($lastSent, 0, 4) + 543) : null;
@endphp

@section('content')
<div class="max-w-3xl">
    <h1 class="text-xl font-bold text-slate-800 mb-1">MOPH ALERT</h1>
    <p class="text-sm text-slate-600 mb-5">
        ส่งข้อความสรุปตัวชี้วัดเข้ากลุ่มของโรงพยาบาลเดือนละครั้งตามวันและเวลาที่ตั้งไว้ ข้อความมีแต่จำนวนตัวชี้วัดแต่ละสถานะและชื่อตัวชี้วัดที่ไม่ผ่านเกณฑ์
        ไม่มีข้อมูลผู้ป่วย ไม่มีชื่อแพทย์ และไม่มีตัวเลขรายตัวชี้วัด
    </p>

    @if($test)
        <div class="mb-5 rounded-2xl border p-5 text-sm {{ $test['ok'] ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-red-200 bg-red-50 text-red-900' }}" role="status" data-moph-test>
            <p class="font-semibold">{{ $test['ok'] ? 'ส่งข้อความทดสอบแล้ว' : 'ส่งข้อความทดสอบไม่สำเร็จ' }}</p>
            <p class="mt-1 break-words">{{ $test['detail'] }}</p>
            @if($test['ok'])<p class="mt-1">ตรวจว่าข้อความเข้ากลุ่มที่ต้องการ ถ้าเข้าผิดกลุ่ม แปลว่ากุญแจสองตัวนี้ผูกกับกลุ่มอื่น</p>@endif
        </div>
    @endif

    <form method="POST" action="{{ route('admin.moph-alert.update') }}" class="space-y-5" autocomplete="off" novalidate>
        @csrf

        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
            <input type="hidden" name="enabled" value="0">
            <label class="flex items-start gap-3 cursor-pointer">
                <input type="checkbox" name="enabled" value="1" class="mt-1 h-4 w-4 accent-indigo-600" @checked(old('enabled', $switchedOn ? '1' : '0') === '1')>
                <span class="text-sm text-slate-700"><b class="text-slate-800">ส่งข้อความรายเดือนอัตโนมัติ</b>
                    <span class="block text-xs text-slate-500 mt-0.5">ต้องกรอกกุญแจให้ครบก่อน แนะนำให้กดส่งทดสอบให้ผ่านก่อนเปิดใช้</span></span>
            </label>
            @error('enabled') <p class="text-red-600 text-xs mt-2">{{ $message }}</p> @enderror
            <p class="text-xs text-slate-500 mt-3">
                @if($switchedOn)ครั้งถัดไป: <b>{{ $when($next) }}</b>@else ปิดอยู่ ยังไม่ส่งอะไร @endif
                @if($lastSentText) · ส่งครั้งล่าสุดสำหรับเดือน {{ $lastSentText }}@endif
            </p>
        </div>

        <fieldset class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
            <legend class="text-sm font-bold text-slate-800 px-1">กุญแจของโรงพยาบาล</legend>
            <p class="text-xs text-slate-500 mb-3">ขอจาก MOPH ALERT ของโรงพยาบาลเอง กุญแจเก็บแบบเข้ารหัส ไม่แสดงกลับ ช่องที่เว้นว่างจะคงค่าที่บันทึกไว้</p>
            @foreach(\App\Services\MophAlertSettings::LABELS as $name => $label)
                <label class="block text-sm font-medium text-slate-700 mb-3" for="moph-{{ $name }}">{{ $label }}
                    @if($saved[$name])<span class="ml-2 text-xs font-normal text-emerald-700" data-key-saved>บันทึกไว้แล้ว</span>@endif
                    <input id="moph-{{ $name }}" type="password" name="{{ $name }}" class="{{ $input }} mt-1 font-mono" maxlength="300" autocomplete="new-password"
                           placeholder="{{ $saved[$name] ? 'เว้นว่างเพื่อใช้ค่าเดิม' : 'วางกุญแจที่นี่' }}">
                    @error($name) <span class="block text-red-600 text-xs mt-1">{{ $message }}</span> @enderror
                </label>
            @endforeach
        </fieldset>

        <fieldset class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
            <legend class="text-sm font-bold text-slate-800 px-1">วันและเวลาที่ส่ง (เวลาไทย)</legend>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block text-sm font-medium text-slate-700" for="moph-day">วันที่ของเดือน
                    <select id="moph-day" name="day" class="{{ $input }} mt-1">
                        @foreach(range(1, 28) as $d)<option value="{{ $d }}" @selected((string) old('day', $day) === (string) $d)>{{ $d }}</option>@endforeach
                        <option value="last" @selected(old('day', $day) === 'last')>วันสุดท้ายของเดือน</option>
                    </select>
                    @error('day') <span class="block text-red-600 text-xs mt-1">{{ $message }}</span> @enderror
                </label>
                <label class="block text-sm font-medium text-slate-700" for="moph-time">เวลา
                    <input id="moph-time" type="time" name="time" value="{{ old('time', $time) }}" class="{{ $input }} mt-1" required>
                    @error('time') <span class="block text-red-600 text-xs mt-1">{{ $message }}</span> @enderror
                </label>
            </div>
            <p class="text-xs text-slate-500 mt-3">ถ้าเครื่องปิดตอนถึงเวลา ระบบจะส่งให้เมื่อเปิดเครื่องภายใน {{ \App\Services\MophAlertService::GRACE_HOURS }} ชั่วโมง เกินนั้นข้ามเดือนนั้นไป</p>
        </fieldset>

        <fieldset class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
            <legend class="text-sm font-bold text-slate-800 px-1">โลโก้ในการ์ดข้อความ (ไม่บังคับ)</legend>
            <label class="block text-sm font-medium text-slate-700" for="moph-logo">ที่อยู่รูป (https)
                <input id="moph-logo" type="url" name="logo_url" value="{{ old('logo_url', $logoUrl) }}" maxlength="1990" class="{{ $input }} mt-1" placeholder="https://เว็บของโรงพยาบาล/logo.png" data-moph-logo>
                @error('logo_url') <span class="block text-red-600 text-xs mt-1">{{ $message }}</span> @enderror
            </label>
            <p class="text-xs text-slate-500 mt-2">LINE ดึงรูปเอง จึงต้องเป็นที่อยู่ https ที่เปิดได้จากอินเทอร์เน็ต เป็นไฟล์ PNG หรือ JPEG ถ้าเว้นว่าง การ์ดจะไม่มีรูป ระบบไม่ส่งรูปจากเซิร์ฟเวอร์นี้</p>
        </fieldset>

        <button type="submit" class="px-5 py-2.5 rounded-lg bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">บันทึก</button>
    </form>

    <section class="mt-6 bg-white rounded-2xl shadow-sm border border-slate-200 p-5" data-moph-preview>
        <h2 class="text-sm font-bold text-slate-800 mb-2">ตัวอย่างข้อความ</h2>
        @if($preview)
            @php
                $tones = \App\Services\MophAlertService::TONES;
                // The same four symbols the card draws with text, as SVG here so they stay sharp on any screen.
                $paths = ['pass' => 'M7 12.5l3.2 3.2L17 8.8', 'warning' => 'M12 7v6M12 16.6v.1', 'fail' => 'M8 8l8 8M16 8l-8 8', 'na' => 'M8 12h8'];
            @endphp
            <div class="rounded-2xl overflow-hidden border border-slate-200 bg-white max-w-sm shadow-sm" data-moph-card>
                <div class="px-5 py-4 text-white" style="background:linear-gradient(135deg,#5b2fc0,#8b5cf6)">
                    <p class="font-bold text-lg leading-tight">{{ $preview['title'] }}</p>
                    <div class="flex items-end gap-3 mt-3">
                        <p class="flex-1 min-w-0 text-xs" style="color:#ddd6fe">{{ $preview['heading'] }}</p>
                        <span class="grid h-[52px] w-[52px] shrink-0 place-items-center rounded-full text-[28px] leading-none" style="background:rgba(255,255,255,.2)" aria-hidden="true" data-moph-capsule>{{ \App\Services\MophAlertService::CAPSULE }}</span>
                    </div>
                </div>
                <div class="px-5 pt-4 pb-5">
                    <p class="flex items-baseline gap-2"><span class="text-4xl font-bold" style="color:#4c2a9c" data-moph-pass>{{ $preview['pass'] }}</span>
                        <span class="text-sm text-slate-500">/ {{ $preview['all'] }} ตัวชี้วัดผ่านเกณฑ์</span></p>
                    <div class="flex gap-1 h-2 mt-3" aria-hidden="true">
                        @foreach($preview['rows'] as $row)@if($row['count'] > 0)<span class="rounded-full" style="flex:{{ $row['count'] }};background:{{ $tones[$row['status']]['color'] }}"></span>@endif @endforeach
                    </div>
                    @foreach($preview['rows'] as $row)
                        <div class="flex items-center gap-3 rounded-xl px-3 py-2.5 mt-2" style="background:{{ $tones[$row['status']]['tint'] }}" data-moph-row="{{ $row['status'] }}">
                            <svg viewBox="0 0 24 24" class="h-7 w-7 shrink-0" aria-hidden="true"><circle cx="12" cy="12" r="12" fill="{{ $tones[$row['status']]['color'] }}"/><path d="{{ $paths[$row['status']] }}" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            <span class="flex-1 text-sm text-slate-700">{{ $row['label'] }}</span>
                            <b class="text-lg" style="color:{{ $tones[$row['status']]['color'] }}">{{ $row['count'] }}</b>
                        </div>
                    @endforeach
                    @if($preview['attention'])
                        <div class="mt-4 pt-3 border-t" style="border-color:#ede9fe" data-moph-attention>
                            <p class="text-sm font-bold" style="color:#b91c1c">ต้องดูก่อน</p>
                            <ul class="mt-1 space-y-1 text-xs text-slate-600">
                                @foreach($preview['attention'] as $name)<li>• {{ $name }}</li>@endforeach
                            </ul>
                            @if($preview['attention_more'])<p class="text-xs text-slate-400 mt-1">และอีก {{ $preview['attention_more'] }} ตัวชี้วัด</p>@endif
                        </div>
                    @endif
                </div>
                <div class="px-5 py-3 text-center" style="background:#f5f2ff">
                    <p class="text-xs text-slate-500">{{ $preview['footer'] }}</p>
                    <p class="text-[10px] text-slate-400 mt-0.5">{{ $preview['updated'] }}</p>
                </div>
            </div>
            <p class="text-xs text-slate-500 mt-2">ตัวอย่างนี้จำลองการ์ดที่ส่งจริง ฟอนต์ ขนาด และหน้าตาของแคปซูลอิโมจิใน LINE ขึ้นกับมือถือของผู้รับ{{ $logoUrl ? ' โลโก้จะขึ้นที่มุมหัวการ์ดใน LINE (ตัวอย่างนี้ไม่โหลดรูปจากภายนอก)' : '' }}</p>
        @else
            <p class="text-sm text-slate-500">ยังคำนวณตัวอย่างไม่ได้ (ตรวจการเชื่อมต่อฐานข้อมูล HOSxP)</p>
        @endif

        <form method="POST" action="{{ route('admin.moph-alert.test') }}" class="mt-4">
            @csrf
            <button type="submit" class="px-4 py-2 rounded-lg border border-slate-300 text-sm font-semibold text-slate-700 hover:bg-slate-50" data-moph-test-button
                    @disabled(! $saved['client_key'] || ! $saved['secret_key'])>ส่งข้อความทดสอบเข้ากลุ่มตอนนี้</button>
            <span class="block text-xs text-slate-500 mt-1">ส่งการ์ดจริง 1 ใบ มีคำว่า [ทดสอบ] ที่หัวการ์ด ไปยังกลุ่มที่ผูกกับกุญแจที่บันทึกไว้ ไม่นับเป็นการส่งประจำเดือน</span>
        </form>
    </section>
</div>
@endsection
