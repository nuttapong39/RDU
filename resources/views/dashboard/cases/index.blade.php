@use('App\Support\KpiLink')
@extends('layouts.dashboard')

@section('title', 'เคสที่ต้องทบทวน')

@section('content')
@php
    $label = ['pass' => 'ผ่านเกณฑ์', 'warning' => 'ใกล้เป้าหมาย', 'fail' => 'ไม่ผ่านเกณฑ์', 'na' => 'ไม่มีข้อมูล', 'not_configured' => 'ยังไม่ตั้งค่า'];
    $period = $quarter ? 'ไตรมาส '.$quarter : ($month === 0 ? 'ทั้งปี' : $monthOptions[$month]);
@endphp
<div class="mb-5">
    <h1 class="text-xl font-bold text-slate-800 leading-tight">เคสที่ต้องทบทวน</h1>
    <p class="text-slate-500 text-sm mt-1 max-w-3xl">
        เลือกตัวชี้วัดเพื่อดูรายชื่อเคสที่ทำให้ตัวเลขไม่ถึงเป้า ใช้ทบทวนในที่ประชุม PCT ตัวชี้วัดที่ยังไม่ถึงเป้าอยู่ด้านบน
        · ปีงบ {{ $year }} ({{ $period }})
    </p>
</div>

<form method="GET" action="{{ route('cases.index') }}" class="flex flex-wrap items-center gap-2 mb-4" data-case-period>
    <label for="cp-year" class="sr-only">ปีงบประมาณ</label>
    <select id="cp-year" name="year" class="ov-sel" style="width:auto">
        @foreach($yearOptions as $y)<option value="{{ $y }}" @selected($y === $year)>ปีงบ {{ $y }}</option>@endforeach
    </select>
    {{-- A quarter and a month exclude each other: choosing one clears the other. --}}
    <label for="cp-quarter" class="sr-only">ไตรมาส</label>
    <select id="cp-quarter" name="quarter" class="ov-sel" style="width:auto" onchange="this.form.month.value = 0">
        <option value="" @selected(! $quarter)>ไม่เลือกไตรมาส</option>
        @foreach([1, 2, 3, 4] as $q)<option value="{{ $q }}" @selected($quarter === $q)>ไตรมาส {{ $q }}</option>@endforeach
    </select>
    <label for="cp-month" class="sr-only">เดือน</label>
    <select id="cp-month" name="month" class="ov-sel" style="width:auto" onchange="this.form.quarter.value = ''">
        <option value="0" @selected(! $quarter && $month === 0)>ทั้งปี</option>
        @foreach($monthOptions as $num => $name)<option value="{{ $num }}" @selected(! $quarter && $num === $month)>{{ $name }}</option>@endforeach
    </select>
    <button type="submit" class="ov-btn">แสดงผล</button>
</form>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" data-case-kpis>
    @foreach($items as $item)
        @php $ind = $item['indicator']; $can = $item['status'] !== 'not_configured' && $ind->hasHosxpQuery(); @endphp
        <a href="{{ KpiLink::cases($ind->code, ['year' => $year, 'month' => $month, 'quarter' => $quarter]) }}"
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
