@extends('layouts.dashboard')

@section('title', 'เคสที่ต้องทบทวน '.$indicator->code)

@section('content')
@php
    $period = $quarter ? 'ไตรมาส '.$quarter : ($month === 0 ? 'ทั้งปี' : 'เดือน '.$month);
    $drug   = $indicator->drugGroup();
    $unit   = $indicator->countUnit();
    $canReview = Gate::allows('review-cases');
    $results = \App\Models\CaseReview::RESULTS;
@endphp

<div class="mb-4">
    <a href="{{ route('cases.index', request()->only('year', 'month', 'quarter')) }}" class="inline-flex items-center gap-1.5 text-sm text-indigo-600 hover:text-indigo-800 mb-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded">
        <span class="msi text-[1rem]" aria-hidden="true">arrow_back</span>เลือกตัวชี้วัดอื่น
    </a>
    <h1 class="text-xl font-bold text-slate-800 leading-tight"><span class="font-mono text-violet-900">{{ $indicator->code }}</span> · {{ $indicator->shortName() }}</h1>
    <p class="text-slate-500 text-sm mt-1">
        ปีงบ {{ $year }} ({{ $period }}) ·
        @if($available)
            {{ $wantsDrug ? $drug['received'] : $drug['not_received'] }}: <b>{{ number_format($total) }}</b> {{ $unit['name'] }}
            · <a href="{{ route('dashboard.kpi', ['code' => $indicator->code] + request()->only('year', 'month', 'quarter')) }}" class="underline">ดูตัวเลขของตัวชี้วัด</a>
        @endif
    </p>
    <p class="text-xs text-slate-500 mt-1">เห็นเฉพาะ HN และวันที่ ไม่แสดงชื่อผู้ป่วย · ชื่อแพทย์แสดงเป็นรหัส กดที่รหัสเพื่อดูชื่อจริง · การเปิดรายการนี้ถูกบันทึกว่าใครเปิด ผลการทบทวนไม่เปลี่ยนตัวเลขของตัวชี้วัด</p>
</div>

@unless($available)
    <div class="ov-empty">ตัวชี้วัดนี้ยังไม่มีข้อมูลรายเคส (ยังไม่ตั้งค่ารหัสยา หรือยังอ่านจาก HDC)</div>
@else
    <div class="flex flex-wrap gap-2 mb-3 text-sm">
        @foreach($results as $key => $text)
            <span class="ov-pill na" data-tally="{{ $key }}">{{ $text }} {{ (int) ($tally[$key] ?? 0) }}</span>
        @endforeach
        <span class="ov-pill na">ยังไม่ทบทวน {{ $total - (int) $tally->sum() }}</span>
    </div>

    <div class="ov-card" style="padding:0">
        <div class="ov-hscroll">
            <table class="w-full text-sm" data-case-table>
                <thead>
                    <tr class="text-left text-xs text-slate-500 border-b border-slate-200">
                        <th class="px-3 py-2">HN</th><th class="px-3 py-2">วันที่</th><th class="px-3 py-2">โรค</th><th class="px-3 py-2">ยา</th><th class="px-3 py-2">แพทย์</th>
                        <th class="px-3 py-2">ผลการทบทวน</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($cases as $case)
                    @php $review = $reviews->get($case['key']); @endphp
                    <tr class="border-b border-slate-100 align-top" data-case="{{ $case['key'] }}">
                        <td class="px-3 py-2 font-mono">{{ $case['hn'] }}</td>
                        <td class="px-3 py-2 whitespace-nowrap">{{ $case['date'] }}</td>
                        <td class="px-3 py-2 font-mono text-xs">{{ implode(', ', $case['dx']) }}</td>
                        <td class="px-3 py-2">{{ implode(', ', $case['drugs']) ?: '—' }}</td>
                        <td class="px-3 py-2">
                            @if($case['doctor'])
                                <span class="doctor-alias cursor-pointer select-none font-medium text-slate-700 hover:text-indigo-600"
                                      data-code="{{ $case['doctor'] }}" data-real="{{ $case['doctor_real'] }}" title="{{ $case['doctor_real'] }}"
                                      onclick="this.textContent = this.textContent.trim() === this.dataset.code ? this.dataset.real : this.dataset.code">{{ $case['doctor'] }}</span>
                            @else — @endif
                        </td>
                        <td class="px-3 py-2 min-w-[14rem]">
                            @if($canReview)
                                <div data-review-form data-case="{{ $case['key'] }}" class="flex flex-col gap-1">
                                    <select class="ov-sel" aria-label="ผลการทบทวนของ HN {{ $case['hn'] }}" data-review-result>
                                        @unless($review)<option value="" selected disabled>เลือกผล…</option>@endunless
                                        @foreach($results as $key => $text)<option value="{{ $key }}" @selected($review?->result === $key)>{{ $text }}</option>@endforeach
                                    </select>
                                    <input type="text" maxlength="1000" class="ov-sel" style="background-image:none;padding-right:14px" placeholder="หมายเหตุ (ถ้ามี)" value="{{ $review?->note }}" data-review-note aria-label="หมายเหตุ">
                                    <span class="text-xs text-slate-500" data-review-state aria-live="polite"></span>
                                </div>
                            @elseif($review)
                                <span class="ov-pill {{ $review->result === 'reasonable' ? 'pass' : 'fail' }}">{{ $results[$review->result] }}</span>
                                @if($review->note)<div class="text-xs text-slate-500 mt-1">{{ $review->note }}</div>@endif
                            @else
                                <span class="text-xs text-slate-400">ยังไม่ทบทวน</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-3 py-8 text-center text-slate-500">ไม่มีเคสในช่วงนี้</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-4">{{ $cases->links() }}</div>

    @if($canReview)
        @push('scripts')
        <script>
        (function () {
            var url = @json(route('cases.review', $indicator->code));
            var period = @json(['year' => $year, 'month' => $month, 'quarter' => $quarter]);
            var token = document.querySelector('meta[name="csrf-token"]').content;
            document.querySelectorAll('[data-review-form]').forEach(function (box) {
                var sel = box.querySelector('[data-review-result]'), note = box.querySelector('[data-review-note]'), state = box.querySelector('[data-review-state]');
                function save() {
                    if (!sel.value) { return; }
                    state.textContent = 'กำลังบันทึก…';
                    fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                        body: JSON.stringify(Object.assign({ case_key: box.dataset.case, result: sel.value, note: note.value }, period))
                    }).then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
                      .then(function () { state.textContent = 'บันทึกแล้ว'; })
                      .catch(function () { state.textContent = 'บันทึกไม่สำเร็จ ลองใหม่อีกครั้ง'; });
                }
                sel.addEventListener('change', save);
                note.addEventListener('change', save);
            });
        })();
        </script>
        @endpush
    @endif
@endunless
@endsection
