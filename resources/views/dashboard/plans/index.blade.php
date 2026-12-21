@extends('layouts.dashboard')

@section('title', 'แผนแก้ไขและติดตาม')

@section('content')
@php
    $canEdit  = Gate::allows('review-cases');
    $statuses = \App\Models\ImprovementPlan::STATUSES;
    $results  = \App\Models\CaseReview::RESULTS;
    $label    = ['pass' => 'ผ่านเกณฑ์', 'warning' => 'ใกล้เป้าหมาย', 'fail' => 'ไม่ผ่านเกณฑ์', 'na' => 'ไม่มีข้อมูล', 'not_configured' => 'ยังไม่ตั้งค่า'];
@endphp
<div class="mb-5">
    <h1 class="text-xl font-bold text-slate-800 leading-tight">แผนแก้ไขและติดตาม</h1>
    <p class="text-slate-500 text-sm mt-1 max-w-3xl">สิ่งที่ที่ประชุม PCT ตัดสินใจทำกับตัวชี้วัดที่ยังไม่ถึงเป้า แผนที่เลยกำหนดแล้วอยู่ด้านบน · ผลของตัวชี้วัดคือปีงบ {{ $year }} ทั้งปี · แผนไม่มีการลบ ใช้สถานะ "ยกเลิก" แทน</p>
</div>

@if($canEdit)
    <form method="POST" action="{{ route('plans.store') }}" data-plan-form class="ov-card mb-5 grid gap-3 md:grid-cols-2">
        @csrf
        <h2 class="md:col-span-2 font-bold text-slate-800">เพิ่มแผนแก้ไข</h2>
        <label class="block text-sm font-medium">ตัวชี้วัด
            <select name="kpi_code" class="ov-sel mt-1" required>
                @foreach($indicators as $ind)<option value="{{ $ind->code }}" @selected(old('kpi_code') === $ind->code)>{{ $ind->code }} · {{ $ind->shortName() }}</option>@endforeach
            </select></label>
        <label class="block text-sm font-medium">ผู้รับผิดชอบ
            <input name="owner" value="{{ old('owner') }}" maxlength="120" required class="ov-sel mt-1" style="background-image:none"></label>
        <label class="block text-sm font-medium md:col-span-2">ปัญหาที่พบ
            <textarea name="problem" rows="2" maxlength="2000" required class="ov-sel mt-1" style="background-image:none">{{ old('problem') }}</textarea></label>
        <label class="block text-sm font-medium md:col-span-2">แนวทางแก้
            <textarea name="action" rows="2" maxlength="2000" required class="ov-sel mt-1" style="background-image:none">{{ old('action') }}</textarea></label>
        <label class="block text-sm font-medium">กำหนดเสร็จ
            <input type="date" name="due_date" value="{{ old('due_date') }}" class="ov-sel mt-1" style="background-image:none"></label>
        <div class="flex items-end"><button type="submit" class="ov-btn" style="background:#6d3fd0;color:#fff;border-color:#6d3fd0">บันทึกแผน</button></div>
    </form>
@else
    <p class="text-xs text-slate-500 mb-4">ผู้ที่ผู้ดูแลระบบให้สิทธิ์เท่านั้นที่เพิ่มหรือแก้แผนได้</p>
@endif

<div class="space-y-3" data-plans>
    @forelse($plans as $plan)
        @php $ind = $indicators->firstWhere('code', $plan->kpi_code); $now = $current->get($plan->kpi_code); $v = $verdicts->get($plan->kpi_code); @endphp
        <article class="ov-card {{ $plan->isOverdue() ? 'border-red-300' : '' }}" data-plan="{{ $plan->id }}">
            <div class="flex flex-wrap items-center gap-2 mb-2">
                <span class="font-mono text-xs font-bold bg-violet-100 text-violet-900 rounded px-2 py-0.5">{{ $plan->kpi_code }}</span>
                <span class="text-sm font-semibold text-slate-800">{{ $ind?->shortName() }}</span>
                <span class="ov-pill {{ $plan->status === 'done' ? 'pass' : ($plan->status === 'cancelled' ? 'na' : 'warning') }}">{{ $statuses[$plan->status] }}</span>
                @if($plan->isOverdue())<span class="ov-pill fail">เลยกำหนด</span>@endif
                @php $change = $changes->get($plan->kpi_code); @endphp
                @if($now)<span class="ml-auto text-xs text-slate-500">ตอนนี้ {{ $now['percentage'] !== null ? $now['percentage'].'%' : '—' }} · {{ $label[$now['status']] ?? '' }}
                    @if($change)· <span class="font-semibold {{ $change['good'] ? 'text-emerald-700' : 'text-red-700' }}" data-plan-change>{{ $change['points'] == 0 ? 'เท่าเดือนก่อน' : $change['points'].' จุด '.($change['good'] ? 'ดีขึ้น' : 'แย่ลง').'จากเดือนก่อน' }}</span>@endif</span>@endif
            </div>
            <dl class="grid gap-x-6 gap-y-1 text-sm md:grid-cols-2">
                <div><dt class="text-xs text-slate-500">ปัญหาที่พบ</dt><dd>{{ $plan->problem }}</dd></div>
                <div><dt class="text-xs text-slate-500">แนวทางแก้</dt><dd>{{ $plan->action }}</dd></div>
                <div><dt class="text-xs text-slate-500">ผู้รับผิดชอบ</dt><dd>{{ $plan->owner }}</dd></div>
                <div><dt class="text-xs text-slate-500">กำหนดเสร็จ</dt><dd>@if($plan->due_date){{ $plan->due_date->format('d/m/').($plan->due_date->year + 543) }}@else—@endif</dd></div>
            </dl>
            @if($v)
                <p class="text-xs text-slate-500 mt-2">ผลการทบทวนเคสของตัวชี้วัดนี้:
                    @foreach($results as $key => $text){{ $text }} {{ (int) ($v->firstWhere('result', $key)?->n ?? 0) }}@unless($loop->last) · @endunless @endforeach</p>
            @endif
            @if($canEdit)
                <form method="POST" action="{{ route('plans.update', $plan) }}" class="mt-3 flex items-center gap-2">
                    @csrf @method('PUT')
                    <label class="sr-only" for="st-{{ $plan->id }}">สถานะ</label>
                    <select id="st-{{ $plan->id }}" name="status" class="ov-sel" style="width:auto">
                        @foreach($statuses as $key => $text)<option value="{{ $key }}" @selected($plan->status === $key)>{{ $text }}</option>@endforeach
                    </select>
                    <button type="submit" class="ov-btn">เปลี่ยนสถานะ</button>
                </form>
            @endif
        </article>
    @empty
        <div class="ov-empty">ยังไม่มีแผนแก้ไข</div>
    @endforelse
</div>
@endsection
