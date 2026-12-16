@extends('layouts.admin')

@section('title', 'ตัวช่วยติดตั้ง')

@section('content')
<div class="max-w-md mx-auto">
    <h1 class="text-xl font-bold text-slate-800">ตัวช่วยติดตั้ง</h1>
    <p class="text-slate-500 mt-1 mb-6 text-sm">ตั้งค่า RDU Dashboard ครั้งแรกสำหรับโรงพยาบาลนี้</p>

    <form id="facility-code-form" method="POST" action="{{ route('setup.code') }}" class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-4" novalidate>
        @csrf
        <input type="hidden" name="confirmed" value="0">
        <div>
            <label for="code" class="block text-sm font-medium text-slate-700 mb-1">รหัสสถานบริการ (5 หลัก)</label>
            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="off" maxlength="5" required autofocus
                   value="{{ old('code') }}" placeholder="เช่น 10000"
                   class="w-full rounded-md border border-slate-300 px-3 py-2 font-mono tracking-widest text-lg focus:outline-none focus:ring-2 focus:ring-indigo-500 @error('code') border-red-400 @enderror">
            @error('code') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
            <p class="text-xs text-slate-500 mt-2">รหัสหน่วยบริการของโรงพยาบาลตามกระทรวงสาธารณสุข</p>
        </div>
        <button type="submit" class="w-full rounded-md bg-indigo-700 text-white text-sm font-semibold py-2.5 hover:bg-indigo-800 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
            เริ่มตั้งค่า
        </button>
    </form>

    @if($found = session('foundFacility'))
        {{-- resources/js/setup-code.js shows this as a popup; "ถูกต้อง" sends the form again as confirmed --}}
        <div id="found-facility" data-found-facility="{{ json_encode($found, JSON_UNESCAPED_UNICODE) }}" hidden>
            {{ $found['name'] ?? 'ไม่พบชื่อสถานบริการ' }} {{ $found['provinceName'] ?? '' }}
        </div>
    @endif
</div>
@endsection

@push('scripts')
    @vite('resources/js/setup-code.js')
@endpush
