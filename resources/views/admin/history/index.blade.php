@extends('layouts.dashboard')

@section('title', 'ประวัติการแก้ไข')

@php
    $input = 'w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $months = \App\Services\RduCalculationService::thaiMonthsShort();
    $when = function ($at) use ($months, $timezone) {
        $d = $at->copy()->setTimezone($timezone);

        return $d->day.' '.$months[$d->month].' '.($d->year + 543).' '.$d->format('H:i:s');
    };
    $filtered = collect($filters)->filter()->isNotEmpty();
@endphp

@section('content')
<div class="max-w-5xl">
    <h1 class="text-xl font-bold text-slate-800 mb-1">ประวัติการแก้ไข</h1>
    <p class="text-sm text-slate-600 mb-5">
        ใครเปลี่ยนอะไรในระบบเมื่อไร ดูได้อย่างเดียว แก้หรือลบรายการไม่ได้ ไม่มีรหัสผ่าน กุญแจ หรือชื่อผู้ป่วยในรายการ เวลาเป็นเวลาไทย
    </p>

    <form method="GET" action="{{ route('admin.history.index') }}" class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4 mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 items-end" data-history-filters>
        <label class="block text-xs font-medium text-slate-600" for="h-topic">เรื่อง
            <select id="h-topic" name="topic" class="{{ $input }} mt-1">
                <option value="">ทุกเรื่อง</option>
                @foreach(\App\Support\AuditTrail::TOPICS as $key => [$label])
                    <option value="{{ $key }}" @selected($filters['topic'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="block text-xs font-medium text-slate-600" for="h-user">ผู้ใช้
            <select id="h-user" name="user" class="{{ $input }} mt-1">
                <option value="">ทุกคน</option>
                <option value="system" @selected($filters['user'] === 'system')>ระบบ (ไม่มีผู้ใช้)</option>
                @foreach($users as $user)
                    <option value="{{ $user->id }}" @selected((string) $filters['user'] === (string) $user->id)>{{ $user->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="block text-xs font-medium text-slate-600" for="h-from">ตั้งแต่วันที่
            <input id="h-from" type="date" name="from" value="{{ $filters['from'] }}" class="{{ $input }} mt-1">
        </label>
        <label class="block text-xs font-medium text-slate-600" for="h-to">ถึงวันที่
            <input id="h-to" type="date" name="to" value="{{ $filters['to'] }}" class="{{ $input }} mt-1">
        </label>
        <div class="flex gap-2">
            <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 cursor-pointer">แสดงผล</button>
            @if($filtered)<a href="{{ route('admin.history.index') }}" class="px-4 py-2 rounded-lg border border-slate-300 text-sm font-semibold text-slate-700 hover:bg-slate-50">ล้าง</a>@endif
        </div>
        @foreach(['topic', 'user', 'from', 'to'] as $field)@error($field)<p class="text-red-600 text-xs sm:col-span-2 lg:col-span-5">{{ $message }}</p>@enderror @endforeach
    </form>

    <div class="bg-white rounded-2xl shadow-sm border border-slate-200">
        <p class="px-4 py-3 text-xs text-slate-500 border-b border-slate-100" data-history-count>
            {{ number_format($logs->total()) }} รายการ@if($filtered) ตามตัวกรอง@endif
        </p>
        <ul class="divide-y divide-slate-100" data-history-list>
            @forelse($logs as $log)
                <li class="px-4 py-3" data-history-row>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="text-xs text-slate-500 tabular-nums">{{ $when($log->created_at) }}</span>
                        <span class="ov-small">{{ \App\Support\AuditTrail::topicLabel($log->action) }}</span>
                        <span class="text-sm font-semibold text-slate-800">{{ \App\Support\AuditTrail::actionLabel($log->action) }}</span>
                    </div>
                    <p class="text-xs text-slate-600 mt-1">
                        โดย <b>{{ $log->user?->name ?? 'ไม่ทราบผู้ใช้ (ระบบ)' }}</b>
                        @if($log->subject)· {{ $log->subject }}@endif
                        @if($log->ip_address)<span class="text-slate-400">· {{ $log->ip_address }}</span>@endif
                    </p>
                    @php $details = \App\Support\AuditTrail::details($log->old_value, $log->new_value); @endphp
                    @if($details)
                        <ul class="mt-1.5 rounded-lg bg-slate-50 border border-slate-100 px-3 py-2 text-xs text-slate-600 font-mono space-y-0.5 break-words">
                            @foreach($details as $line)<li>{{ $line }}</li>@endforeach
                        </ul>
                    @endif
                </li>
            @empty
                <li class="px-4 py-8 text-center text-sm text-slate-500" data-history-empty>ยังไม่มีรายการ{{ $filtered ? 'ตามตัวกรองนี้' : '' }}</li>
            @endforelse
        </ul>
    </div>

    <div class="mt-4">{{ $logs->links() }}</div>
</div>
@endsection
