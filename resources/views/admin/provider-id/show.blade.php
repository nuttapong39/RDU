@extends('layouts.dashboard')

@section('title', 'Provider ID')

@php
    $input = 'w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $titles = [
        'prd' => ['ใช้งานจริง (PROD)', 'ใช้กับปุ่มในหน้าเข้าสู่ระบบ'],
        'uat' => ['ทดสอบ (UAT)', 'ใช้กับปุ่มทดสอบในหน้านี้เท่านั้น เข้าสู่ระบบจริงไม่ได้ เพราะตัวตนในระบบทดสอบอาจไม่ใช่บุคคลจริง'],
    ];
    $steps = [1 => 'ยืนยันตัวตนกับ Health ID', 2 => 'ตรวจว่ามี Provider ID', 3 => 'อ่านข้อมูลจาก Provider ID', 4 => 'ค้นหาบัญชีใน HOSxP'];
@endphp

@section('content')
<div class="max-w-3xl">
    <h1 class="text-xl font-bold text-slate-800 mb-1">เข้าสู่ระบบด้วย Provider ID</h1>
    <p class="text-sm text-slate-600 mb-5">
        เพิ่มปุ่ม Provider ID ใต้การเข้าสู่ระบบด้วย HOSxP ซึ่งยังใช้ได้ตามเดิม ผู้ที่เข้าได้ต้องมีบัญชี HOSxP ที่ใช้งานอยู่และมีเลขบัตรประชาชนใน HOSxP
    </p>

    @if($test)
        <div class="mb-5 rounded-2xl border p-5 text-sm {{ $test['ok'] ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-red-200 bg-red-50 text-red-900' }}" role="status">
            <p class="font-semibold">{{ $test['ok'] ? 'ทดสอบผ่าน' : 'ทดสอบไม่ผ่าน' }} — {{ $titles[$test['environment']][0] }}</p>
            <ol class="mt-2 space-y-1">
                @foreach($steps as $number => $label)
                    @php $state = $test['ok'] || $number < $test['step'] ? 'ผ่าน' : ($number === $test['step'] ? 'ไม่ผ่าน' : 'ยังไม่ได้ตรวจ'); @endphp
                    <li>ขั้นที่ {{ $number }} {{ $label }}: <b>{{ $state }}</b>@if($state === 'ไม่ผ่าน' && $test['detail'] !== '') <span class="break-words">({{ $test['detail'] }})</span>@endif</li>
                @endforeach
            </ol>
            @if($test['ok'])
                <p class="mt-2">
                    @if($test['accounts'] === [])
                        เชื่อมต่อได้ครบทุกขั้น แต่ไม่พบบัญชี HOSxP ที่ใช้งานอยู่ของผู้ทดสอบ (เป็นเรื่องปกติถ้าใช้บัญชีสมมติของ UAT)
                    @else
                        พบบัญชี HOSxP: {{ implode(', ', array_column($test['accounts'], 'username')) }}
                    @endif
                </p>
            @endif
        </div>
    @endif

    <form method="POST" action="{{ route('admin.provider-id.update') }}" class="space-y-5" autocomplete="off" novalidate>
        @csrf

        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
            <input type="hidden" name="enabled" value="0">
            <label class="flex items-start gap-3 cursor-pointer">
                <input type="checkbox" name="enabled" value="1" class="mt-1 h-4 w-4 accent-indigo-600" @checked(old('enabled', $switchedOn ? '1' : '0') === '1')>
                <span class="text-sm text-slate-700"><b class="text-slate-800">แสดงปุ่ม “เข้าสู่ระบบด้วย Provider ID” ในหน้าเข้าสู่ระบบ</b>
                    <span class="block text-xs text-slate-500 mt-0.5">ต้องกรอกชุดใช้งานจริง (PROD) ให้ครบก่อน แนะนำให้กดทดสอบให้ผ่านก่อนเปิดใช้</span></span>
            </label>
            @error('enabled') <p class="text-red-600 text-xs mt-2">{{ $message }}</p> @enderror
        </div>

        @if($errors->any())
            <p class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">ยังไม่ได้บันทึก กรุณากรอกรหัสลับอีกครั้ง เพราะระบบล้างช่องรหัสลับทุกครั้งที่บันทึกไม่ผ่าน</p>
        @endif

        @foreach($environments as $environment => $saved)
            <fieldset class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                <legend class="sr-only">{{ $titles[$environment][0] }}</legend>
                <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
                    <div class="min-w-0 flex-1">
                        <h2 class="font-semibold text-slate-800">{{ $titles[$environment][0] }}
                            <span class="ml-1 rounded-full px-2 py-0.5 text-xs font-medium {{ $saved['missing'] === [] ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-slate-100 text-slate-600 ring-1 ring-slate-200' }}">{{ $saved['missing'] === [] ? 'กรอกครบแล้ว' : 'ยังไม่ครบ' }}</span>
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">{{ $titles[$environment][1] }}</p>
                        @if($saved['redirect_uri'] !== '' && $saved['missing'] !== [])
                            <p class="text-xs text-amber-700 mt-1">ยังขาด {{ implode(', ', $saved['missing']) }}</p>
                        @endif
                    </div>
                    @if($saved['missing'] === [])
                        <button type="submit" form="test-{{ $environment }}" class="px-3 py-1.5 rounded-md border border-indigo-200 text-indigo-700 text-sm font-medium hover:bg-indigo-50 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">ทดสอบ</button>
                    @endif
                </div>

                <div class="space-y-4">
                    <div>
                        <label for="{{ $environment }}-redirect" class="block text-sm font-medium text-slate-700 mb-1">Redirect URI (ต้องตรงกับที่ลงทะเบียนทุกตัวอักษร)</label>
                        <input id="{{ $environment }}-redirect" name="{{ $environment }}[redirect_uri]" type="url" maxlength="500" class="{{ $input }} font-mono"
                               value="{{ old($environment.'.redirect_uri', $saved['redirect_uri'] !== '' ? $saved['redirect_uri'] : $defaultRedirect) }}">
                        @error($environment.'.redirect_uri') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        @foreach(\Illuminate\Support\Arr::except(\App\Services\ProviderIdSettings::LABELS, 'redirect_uri') as $field => $label)
                            @php $secret = array_key_exists('has_'.$field, $saved); @endphp
                            <div>
                                <label for="{{ $environment }}-{{ $field }}" class="block text-sm font-medium text-slate-700 mb-1">{{ $label }}</label>
                                <input id="{{ $environment }}-{{ $field }}" name="{{ $environment }}[{{ $field }}]" maxlength="500" class="{{ $input }}"
                                       @if($secret) type="password" autocomplete="new-password" placeholder="{{ $saved['has_'.$field] ? '•••••••• (เว้นว่าง = ใช้ค่าเดิม)' : '' }}"
                                       @else type="text" value="{{ old($environment.'.'.$field, $saved[$field]) }}" @endif>
                                @error($environment.'.'.$field) <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                </div>
            </fieldset>
        @endforeach

        <p class="text-xs text-slate-500">รหัสลับเก็บแบบเข้ารหัสและไม่แสดงกลับมา เครื่องแม่ข่ายต้องออก HTTPS ไปที่ moph.id.th และ provider.id.th ได้</p>
        <div class="flex justify-end">
            <button type="submit" class="px-4 py-2 rounded-md bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">บันทึก</button>
        </div>
    </form>

    @foreach(array_keys($environments) as $environment)
        <form id="test-{{ $environment }}" method="POST" action="{{ route('admin.provider-id.test') }}" class="hidden">
            @csrf
            <input type="hidden" name="environment" value="{{ $environment }}">
        </form>
    @endforeach
</div>
@endsection
