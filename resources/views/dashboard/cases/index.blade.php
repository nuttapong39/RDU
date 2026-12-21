@use('App\Support\KpiLink')
@extends('layouts.dashboard')

@section('title', 'เคสที่ต้องทบทวน')

@section('content')
@php
    $label = ['pass' => 'ผ่านเกณฑ์', 'warning' => 'ใกล้เป้าหมาย', 'fail' => 'ไม่ผ่านเกณฑ์', 'na' => 'ไม่มีข้อมูล', 'not_configured' => 'ยังไม่ตั้งค่า'];
    $period = $quarter ? 'ไตรมาส '.$quarter : ($month === 0 ? 'ทั้งปี' : 'เดือน '.($month));
@endphp
<div class="mb-5">
    <h1 class="text-xl font-bold text-slate-800 leading-tight">เคสที่ต้องทบทวน</h1>
    <p class="text-slate-500 text-sm mt-1 max-w-3xl">
        เลือกตัวชี้วัดเพื่อดูรายชื่อเคสที่ทำให้ตัวเลขไม่ถึงเป้า ใช้ทบทวนในที่ประชุม PCT ตัวชี้วัดที่ยังไม่ถึงเป้าอยู่ด้านบน
        · ปีงบ {{ $year }} ({{ $period }})
    </p>
</div>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" data-case-kpis>
    @foreach($items as $item)
        @php $ind = $item['indicator']; $can = $item['status'] !== 'not_configured' && $ind->hasHosxpQuery(); @endphp
        <a href="{{ route('cases.show', ['code' => $ind->code] + request()->only('year', 'month', 'quarter')) }}"
           class="ov-card block hover:border-violet-300 transition-colors {{ $can ? '' : 'opacity-60' }}">
            <div class="flex items-center gap-2 mb-1">
                <span class="font-mono text-xs font-bold bg-violet-100 text-violet-900 rounded px-2 py-0.5">{{ $ind->code }}</span>
                <span class="ov-pill {{ $item['status'] }}">{{ $label[$item['status']] ?? '' }}</span>
                @if($item['percentage'] !== null)<span class="ml-auto font-bold tabular-nums">{{ $item['percentage'] }}%</span>@endif
            </div>
            <div class="text-sm font-semibold text-slate-800 leading-snug">{{ $ind->shortName() }}</div>
            <div class="text-xs text-slate-500 mt-1">
                @if(! $can)ยังไม่มีข้อมูลรายเคส@else{{ number_format($item['numerator']) }} / {{ number_format($item['denominator']) }} {{ $ind->countUnit()['name'] }} · เป้า {{ $ind->targetLabel() }}@endif
            </div>
        </a>
    @endforeach
</div>
@endsection
