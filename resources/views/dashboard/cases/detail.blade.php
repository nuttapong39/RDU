{{-- The window of one case (docs/plans/case-detail-modal.md): a fragment read from HOSxP when it is opened, shown inside the <dialog> of the case list. --}}
@php
    $patient = $visit['patient'] ?? null;
    $drugGroup = $indicator->drugGroup();
    $results = \App\Models\CaseReview::RESULTS;
    $unreadable = fn (string $what) => '<p class="text-sm text-slate-500 italic" data-unreadable>อ่านข้อมูลส่วนนี้ไม่ได้ ('.e($what).') — ตรวจสิทธิ์ SELECT ของบัญชีที่ระบบใช้อ่าน HOSxP</p>';
    $num = fn ($v) => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
    $exam = is_array($visit['exam'] ?? null) ? $visit['exam'] : null;
    // [label, value, icon] — a vital sign that was not taken is simply not listed
    $vitals = ! $exam ? [] : array_values(array_filter([
        ['BP',      isset($exam['bps']) ? $num($exam['bps']).'/'.(isset($exam['bpd']) ? $num($exam['bpd']) : '–').' mmHg' : null, 'blood_pressure'],
        ['ชีพจร',   isset($exam['pulse']) ? $exam['pulse'].' /นาที' : null, 'ecg_heart'],
        ['RR',      isset($exam['rr']) ? $exam['rr'].' /นาที' : null, 'air'],
        ['อุณหภูมิ', isset($exam['temperature']) ? $exam['temperature'].' °C' : null, 'thermostat'],
        ['SpO₂',    isset($exam['spo2']) ? $exam['spo2'].' %' : null, 'spo2'],
        ['น้ำหนัก', isset($exam['bw']) ? $exam['bw'].' กก.' : null, 'monitor_weight'],
        ['ส่วนสูง', isset($exam['height']) ? $exam['height'].' ซม.' : null, 'height'],
        ['BMI',     isset($exam['bmi']) ? $exam['bmi'] : null, 'accessibility_new'],
    ], fn ($v) => $v[1] !== null));
    $head = fn (string $icon, string $title) => '<h4 class="cd-h"><span class="msi kpi-ico" aria-hidden="true">'.$icon.'</span><span>'.e($title).'</span></h4>';
@endphp

<div data-case-detail data-case-key="{{ $case['key'] }}" class="text-sm text-slate-700">
@if($visit === [])
    <div class="flex flex-col items-center gap-2 py-8 text-center text-slate-500">
        @include('dashboard.cases.patient-art', ['class' => 'h-28 w-auto opacity-90'])
        <p>ไม่พบข้อมูล visit นี้ใน HOSxP</p>
    </div>
@else
    {{-- who --}}
    <section aria-label="ผู้ป่วย" class="cd-hero">
        <span class="msi cd-avatar" aria-hidden="true">person</span>
        <div class="min-w-0 flex-1">
            @if($patient)
                <h3 class="cd-name" data-patient-name>{{ $patient['name'] ?: '—' }}</h3>
            @else
                {!! $unreadable('ข้อมูลผู้ป่วย') !!}
            @endif
            <div class="cd-chips">
                @if($patient)
                    <span class="cd-chip"><span class="msi" aria-hidden="true">badge</span>HN <span class="font-mono font-semibold">{{ $patient['hn'] }}</span></span>
                    @if($patient['age'] || $patient['sex'])
                        <span class="cd-chip"><span class="msi" aria-hidden="true">wc</span>{{ trim(($patient['age'] ?? '').' · '.($patient['sex'] ?? ''), ' ·') }}</span>
                    @endif
                    <span class="cd-chip"><span class="msi" aria-hidden="true">event</span>มารับบริการ {{ $patient['visit_date'] }}</span>
                    @if($patient['pttype'])<span class="cd-chip"><span class="msi" aria-hidden="true">health_and_safety</span>สิทธิ {{ $patient['pttype'] }}</span>@endif
                    @if($patient['department'])<span class="cd-chip"><span class="msi" aria-hidden="true">meeting_room</span>{{ $patient['department'] }}</span>@endif
                @else
                    <span class="cd-chip"><span class="msi" aria-hidden="true">badge</span>HN <span class="font-mono font-semibold">{{ $case['hn'] }}</span></span>
                    <span class="cd-chip"><span class="msi" aria-hidden="true">event</span>{{ $case['date'] }}</span>
                @endif
                    <span class="cd-chip"><span class="msi" aria-hidden="true">stethoscope</span>
                        @if($case['doctor'])
                            <span class="doctor-alias cursor-pointer select-none font-semibold text-slate-700 hover:text-violet-700" title="กดเพื่อดูชื่อจริง"
                                  data-code="{{ $case['doctor'] }}" data-real="{{ $case['doctor_real'] }}"
                                  onclick="this.textContent = this.textContent.trim() === this.dataset.code ? this.dataset.real : this.dataset.code">{{ $case['doctor'] }}</span>
                        @else แพทย์ — @endif
                    </span>
            </div>
            <p class="cd-why">
                <span class="msi" aria-hidden="true">flag</span>
                เป็นเคสนี้เพราะ{{ $wantsDrug ? $drugGroup['received'] : $drugGroup['not_received'] }}
                @if($case['egfr']) · eGFR ล่าสุด <b>{{ $case['egfr']['value'] }}</b>@if($case['egfr']['date']) ({{ $case['egfr']['date'] }})@endif @endif
            </p>
        </div>
        <div class="cd-art">@include('dashboard.cases.patient-art', ['class' => 'h-full w-full'])</div>
    </section>

    {{-- allergy: a warning when there is one, said plainly when there is none --}}
    @if(is_array($visit['allergies'] ?? null))
        @if($visit['allergies'] === [])
            <p class="cd-ok" data-no-allergy><span class="msi" aria-hidden="true">verified_user</span>ไม่มีประวัติแพ้ยา</p>
        @else
            <div class="cd-allergy" data-allergy role="alert">
                <span class="msi" aria-hidden="true">warning</span>
                <div>
                    <b>ประวัติแพ้ยา</b>
                    <ul class="mt-0.5 list-disc pl-5">
                        @foreach($visit['allergies'] as $a)
                            <li>{{ $a['agent'] }}@if($a['symptom']) — {{ $a['symptom'] }}@endif</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif
    @else
        <div class="mt-3">{!! $unreadable('ประวัติแพ้ยา') !!}</div>
    @endif

    @if($assessment)
        @include('dashboard.cases.criteria', ['a' => $assessment, 'approvedOn' => $approvedOn])
    @endif

    {{-- diagnoses --}}
    <section aria-label="โรค" class="cd-card">
        {!! $head('diagnosis', 'โรค (ICD-10)') !!}
        @if(is_array($visit['diagnoses'] ?? null))
            <ul class="space-y-1">
                @forelse($visit['diagnoses'] as $dx)
                    <li class="cd-dx">
                        <span class="cd-code">{{ $dx['code'] }}</span>
                        <span class="min-w-0 flex-1">{{ $dx['name'] ?: '—' }}</span>
                        @if($dx['principal']) <span class="cd-tag" data-principal><span class="msi" aria-hidden="true">star</span>โรคหลัก</span>@endif
                    </li>
                @empty
                    <li class="text-slate-500">ไม่มีการวินิจฉัยใน visit นี้</li>
                @endforelse
            </ul>
        @else
            {!! $unreadable('โรค') !!}
        @endif
    </section>

    {{-- drugs --}}
    <section aria-label="ยา" class="cd-card">
        <h4 class="cd-h">
            <span class="msi kpi-ico" aria-hidden="true">medication</span>
            <span>ยาที่ได้รับใน visit นี้</span>
            @if(is_array($visit['drugs'] ?? null))<span class="ov-pill na">{{ count($visit['drugs']) }} รายการ</span>@endif
        </h4>
        @if(is_array($visit['drugs'] ?? null))
            <div class="ov-hscroll">
                <table class="cd-drugs">
                    <thead><tr><th>ยา</th><th>จำนวน</th><th>วิธีใช้</th></tr></thead>
                    <tbody>
                    @forelse($visit['drugs'] as $drug)
                        <tr class="{{ $drug['highlight'] ? 'cd-case-drug' : '' }}" @if($drug['highlight']) data-drug-highlight @endif>
                            <td>
                                {{ $drug['name'] }}@if($drug['strength']) {{ $drug['strength'] }}@endif
                                @if($drug['highlight'])<span class="cd-tag cd-tag-strong"><span class="msi" aria-hidden="true">stars</span>ยาที่เป็นเคส</span>@endif
                            </td>
                            <td class="whitespace-nowrap">{{ $drug['qty'] }} {{ $drug['units'] }}</td>
                            <td>{{ $drug['usage'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-slate-500">ไม่ได้รับยาใน visit นี้</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        @else
            {!! $unreadable('ยา') !!}
        @endif
    </section>

    {{-- what was found: the PE is the reason a case is reviewed, so it is the card that stands out --}}
    <section aria-label="การตรวจร่างกาย" class="cd-card cd-pe" data-exam-pe>
        <h4 class="cd-h">
            <span class="msi kpi-ico" aria-hidden="true">monitor_heart</span>
            <span>การตรวจร่างกาย (PE)</span>
            <span class="cd-tag cd-tag-strong"><span class="msi" aria-hidden="true">fact_check</span>ใช้ประกอบการทบทวน</span>
        </h4>
        @if($exam)
            <p class="cd-pe-text" data-clamp="10">{{ $exam['pe'] ?? '—' }}</p>
            @if($vitals)
                <div class="cd-vitals">
                    @foreach($vitals as [$label, $value, $icon])
                        <div class="cd-vital"><span class="msi" aria-hidden="true">{{ $icon }}</span><span class="cd-vital-k">{{ $label }}</span><b>{{ $value }}</b></div>
                    @endforeach
                </div>
            @endif
        @else
            {!! $unreadable('การตรวจร่างกาย สัญญาณชีพ และ PMH') !!}
        @endif
    </section>

    {{-- what they came with --}}
    <section aria-label="อาการ" class="cd-card">
        {!! $head('clinical_notes', 'อาการและประวัติ') !!}
        @if(is_array($visit['history'] ?? null))
            <dl class="grid gap-2 md:grid-cols-3">
                <div><dt class="cd-k">CC · อาการสำคัญ</dt><dd class="cd-text" data-clamp>{{ $visit['history']['cc'] ?? '—' }}</dd></div>
                <div><dt class="cd-k">HPI · ประวัติปัจจุบัน</dt><dd class="cd-text" data-clamp>{{ $visit['history']['hpi'] ?? '—' }}</dd></div>
                @if($exam)
                    <div><dt class="cd-k">PMH · โรคประจำตัว</dt><dd class="cd-text" data-clamp>{{ $exam['pmh'] ?? '—' }}</dd></div>
                @endif
            </dl>
        @else
            {!! $unreadable('CC/HPI') !!}
        @endif
    </section>

    {{-- the verdict so far; the form for a new one is pinned under the window by the page script --}}
    <section aria-label="ผลการทบทวน" class="cd-card" data-detail-review>
        {!! $head('fact_check', 'ผลการทบทวน') !!}
        <div data-verdict>
        @if($review)
            <p data-earlier-review>
                <span class="ov-pill {{ $review->result === 'reasonable' ? 'pass' : 'fail' }}">{{ $results[$review->result] }}</span>
                @if($review->note) · {{ $review->note }}@endif
                <span class="block text-xs text-slate-500 mt-1">โดย {{ $review->user?->name ?? '—' }} · {{ $review->updated_at?->timezone('Asia/Bangkok')->format('Y-m-d H:i') }}</span>
            </p>
        @else
            <p class="text-slate-500">ยังไม่ทบทวน</p>
        @endif
        </div>
    </section>

    @if($canReview)
        <div data-case-foot>
            <div data-review-form data-case="{{ $case['key'] }}" class="grid gap-1.5 sm:grid-cols-[12rem_minmax(0,1fr)]">
                <select class="ov-sel" aria-label="ผลการทบทวน" data-review-result>
                    @unless($review)<option value="" selected disabled>เลือกผล…</option>@endunless
                    @foreach($results as $key => $text)<option value="{{ $key }}" @selected($review?->result === $key)>{{ $text }}</option>@endforeach
                </select>
                <input type="text" maxlength="1000" class="ov-sel" style="background-image:none;padding-right:14px" placeholder="หมายเหตุ (ห้ามใส่ชื่อผู้ป่วย)" value="{{ $review?->note }}" data-review-note aria-label="หมายเหตุ">
                <span class="text-xs text-slate-500 sm:col-span-2" data-review-state aria-live="polite"></span>
            </div>
        </div>
    @endif
@endif
</div>
