@extends('layouts.admin')

@section('title', 'ตัวช่วยติดตั้ง')

@section('content')
<div class="max-w-2xl">
    <h1 class="text-xl font-bold text-slate-800">ตัวช่วยติดตั้ง</h1>
    <p class="text-slate-500 mt-1 mb-6 text-sm">ทำตามลำดับ กลับมาทำต่อได้ทุกเมื่อ ปิดตัวช่วยติดตั้งได้แม้ชุดรหัสยายังไม่ครบ</p>

    @error('finish')
        <div class="mb-5 p-4 bg-red-50 border border-red-200 text-red-800 rounded-lg text-sm" role="alert">{{ $message }}</div>
    @enderror

    <ol class="space-y-3">
        @foreach($steps as $step)
            <li class="bg-white rounded-xl border border-slate-200 shadow-sm p-4 flex items-start gap-4 {{ $step['enabled'] ? '' : 'opacity-60' }}">
                <span class="flex-shrink-0 w-8 h-8 rounded-full grid place-items-center text-sm font-bold
                    {{ $step['done'] ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-600' }}"
                      aria-hidden="true">{{ $step['done'] ? '✓' : $step['n'] }}</span>
                <div class="min-w-0 flex-1">
                    <h2 class="font-semibold text-slate-900 text-sm">
                        ขั้นที่ {{ $step['n'] }} · {{ $step['title'] }}
                        @if($step['done'])<span class="ml-1 text-xs font-medium text-green-700">เสร็จแล้ว</span>@endif
                    </h2>
                    <p class="text-xs text-slate-500 mt-0.5">{{ $step['note'] }}</p>
                    @if(! empty($step['extra']) && $step['enabled'])
                        <a href="{{ $step['extra']['href'] }}" class="inline-block mt-1 text-xs font-medium text-indigo-700 hover:text-indigo-900 underline underline-offset-2 cursor-pointer">{{ $step['extra']['label'] }}</a>
                    @endif
                </div>
                @if($step['enabled'])
                    <a href="{{ $step['href'] }}" class="flex-shrink-0 text-sm font-medium text-indigo-700 hover:text-indigo-900 underline underline-offset-2 cursor-pointer">
                        {{ $step['done'] ? 'แก้ไข' : 'ทำขั้นนี้' }}
                    </a>
                @else
                    <span class="flex-shrink-0 text-xs text-slate-500">{{ $step['n'] <= 3 ? 'ต้องเชื่อมฐานข้อมูลก่อน' : 'ต้องเข้าสู่ระบบในชื่อผู้ดูแลก่อน' }}</span>
                @endif
            </li>
        @endforeach

        <li class="bg-white rounded-xl border border-slate-200 shadow-sm p-4 {{ $signedInAdmin ? '' : 'opacity-60' }}">
            <h2 class="font-semibold text-slate-900 text-sm">ขั้นที่ 6 · เสร็จสิ้น</h2>
            <p class="text-xs text-slate-500 mt-0.5 mb-3">
                ปิดตัวช่วยติดตั้ง หน้านี้จะหายไปถาวร (เปิดใหม่ได้ด้วยคำสั่ง <code class="font-mono">php artisan rdu:setup-reopen</code> บนเครื่องเซิร์ฟเวอร์)
            </p>
            <form method="POST" action="{{ route('setup.finish') }}">
                @csrf
                <button type="submit" @disabled(! $signedInAdmin)
                        class="rounded-md bg-indigo-700 text-white text-sm font-semibold px-4 py-2 hover:bg-indigo-800 disabled:bg-slate-300 disabled:cursor-not-allowed cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    ตั้งค่าเสร็จแล้ว เริ่มใช้งาน
                </button>
                @unless($signedInAdmin)
                    <span class="ml-2 text-xs text-slate-500">ต้องทำขั้นที่ 3 และเข้าสู่ระบบในชื่อผู้ดูแลก่อน</span>
                @endunless
            </form>
        </li>
    </ol>
</div>
@endsection
