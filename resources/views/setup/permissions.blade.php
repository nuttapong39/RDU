@extends('layouts.admin')

@section('title', 'ตรวจสิทธิ์ตาราง HOSxP')

@section('content')
<div class="max-w-3xl">
    <a href="{{ route('setup.index') }}" class="text-sm text-indigo-700 hover:text-indigo-900 underline underline-offset-2">← กลับตัวช่วยติดตั้ง</a>
    <h1 class="text-xl font-bold text-slate-800 mt-3">ตรวจสิทธิ์ตาราง HOSxP</h1>
    <p class="text-slate-500 mt-1 mb-5 text-sm">ตัวชี้วัดอ่านตารางเหล่านี้ ถ้าผู้ใช้ฐานข้อมูลอ่านตารางใดไม่ได้ ตัวชี้วัดที่เกี่ยวข้องจะไม่มีตัวเลข</p>

    @unless($looksHosxp)
        <div class="mb-5 p-4 bg-red-50 border border-red-200 text-red-800 rounded-lg text-sm" role="alert">
            <p class="font-semibold">ไม่ใช่ฐานข้อมูล HOSxP</p>
            <p>ไม่พบตาราง <code class="font-mono">ovst</code> หรือ <code class="font-mono">patient</code> ตรวจชื่อฐานข้อมูลและ schema ที่ขั้นที่ 1 อีกครั้ง
               (ระบบรองรับเฉพาะ HOSxP ที่ใช้ PostgreSQL)</p>
        </div>
    @endunless

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-slate-600 text-left">
                <tr><th class="px-4 py-2 font-medium">ตาราง</th><th class="px-4 py-2 font-medium">ใช้กับ</th><th class="px-4 py-2 font-medium">สถานะ</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($access as $row)
                    <tr>
                        <td class="px-4 py-2 font-mono text-xs">{{ $row['table'] }}</td>
                        <td class="px-4 py-2 text-slate-600">{{ $row['scope'] }}</td>
                        <td class="px-4 py-2">
                            @switch($row['status'])
                                @case('ok') <span class="text-green-700 font-medium">✓ อ่านได้</span> @break
                                @case('denied') <span class="text-red-700 font-medium">✗ ไม่มีสิทธิ์อ่าน</span> @break
                                @case('missing') <span class="text-amber-700 font-medium">? ไม่พบตาราง</span> @break
                                @default <span class="text-slate-600 font-medium">ตรวจไม่ได้</span>
                            @endswitch
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if($grantSql !== '')
        <div class="mt-5 bg-white rounded-xl border border-slate-200 shadow-sm p-4">
            <h2 class="font-semibold text-slate-900 text-sm mb-1">ส่งคำสั่งนี้ให้ผู้ดูแลฐานข้อมูล HOSxP</h2>
            <p class="text-xs text-slate-500 mb-2">ให้สิทธิ์ SELECT อย่างเดียวเฉพาะตารางที่ยังอ่านไม่ได้ ({{ $missingCount }} ตาราง) แล้วกดตรวจอีกครั้ง</p>
            <pre class="bg-slate-50 border border-slate-200 rounded p-3 font-mono text-xs overflow-x-auto select-all">{{ $grantSql }}</pre>
        </div>
    @else
        <p class="mt-5 text-sm text-green-700 font-medium">อ่านได้ครบทุกตาราง</p>
    @endif

    <div class="mt-5 flex gap-3">
        <a href="{{ route('setup.permissions') }}" class="rounded-md border border-slate-300 bg-white text-sm font-medium px-4 py-2 hover:bg-slate-50 cursor-pointer">ตรวจอีกครั้ง</a>
        <a href="{{ route('setup.index') }}" class="rounded-md bg-indigo-700 text-white text-sm font-semibold px-4 py-2 hover:bg-indigo-800 cursor-pointer">
            {{ $missingCount > 0 ? 'ข้ามไปก่อน' : 'ถัดไป' }}
        </a>
    </div>
</div>
@endsection
