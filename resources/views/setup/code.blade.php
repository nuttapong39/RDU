@extends('layouts.admin')

@section('title', 'ตัวช่วยติดตั้ง')

@section('content')
<div class="max-w-md mx-auto">
    <h1 class="text-xl font-bold text-slate-800">ตัวช่วยติดตั้ง</h1>
    <p class="text-slate-500 mt-1 mb-6 text-sm">ตั้งค่า RDU Dashboard ครั้งแรกสำหรับโรงพยาบาลนี้</p>

    @if($hasCode)
        <form method="POST" action="{{ route('setup.code') }}" class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-4" novalidate>
            @csrf
            <div>
                <label for="code" class="block text-sm font-medium text-slate-700 mb-1">รหัสติดตั้ง</label>
                <input id="code" name="code" type="text" inputmode="text" autocomplete="off" autocapitalize="characters" spellcheck="false"
                       maxlength="20" required autofocus placeholder="XXXX-XXXX"
                       class="w-full rounded-md border border-slate-300 px-3 py-2 font-mono tracking-widest text-lg uppercase focus:outline-none focus:ring-2 focus:ring-indigo-500 @error('code') border-red-400 @enderror">
                @error('code') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                <p class="text-xs text-slate-500 mt-2">รหัสแสดงตอนติดตั้งเสร็จ และเก็บไว้ในไฟล์ <code class="font-mono">storage/app/private/config/setup-code.txt</code> บนเครื่องเซิร์ฟเวอร์</p>
            </div>
            <button type="submit" class="w-full rounded-md bg-indigo-700 text-white text-sm font-semibold py-2.5 hover:bg-indigo-800 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                เริ่มตั้งค่า
            </button>
        </form>
    @else
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-5 text-sm text-amber-900" role="status">
            <p class="font-semibold mb-1">ยังไม่มีรหัสติดตั้ง</p>
            <p>เปิดหน้าต่างคำสั่งบนเครื่องเซิร์ฟเวอร์ แล้วรัน</p>
            <pre class="mt-2 mb-2 bg-white border border-amber-200 rounded p-2 font-mono text-xs">php artisan rdu:setup-code</pre>
            <p>จะได้รหัสสำหรับกรอกในหน้านี้ (หน้านี้ไม่เปิดให้ผู้ที่ไม่ได้อยู่ที่เครื่องเซิร์ฟเวอร์)</p>
        </div>
    @endif
</div>
@endsection
