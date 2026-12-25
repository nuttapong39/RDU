{{--
    The criteria card of a case window (docs/plans/kpi04-criteria-assessment.md, layout A): what the system proposes, and the
    words it was read from. @var \App\Criteria\Assessment $a  @var ?string $approvedOn
--}}
@php $groups = \App\Criteria\Respiratory\RespiratoryCriteria::GROUPS; @endphp
<section aria-label="ผลประเมินตามเกณฑ์" class="cr-card" data-criteria-card>
    <div class="cr-side">
        @if($a->group)
            <div class="cr-hero">@include('dashboard.cases.criteria-art', ['group' => $a->group])</div>
            <b class="cr-group">{{ $groups[$a->group][0] }}</b>
        @endif
        @if($a->score)<span class="cr-score">{{ $a->summary }}</span>@endif
        @include('dashboard.cases.criteria-pill', ['a' => $a])
        @if($approvedOn)
            <span class="cr-note">รับรองเกณฑ์ {{ $approvedOn }}</span>
        @else
            <span class="cr-draft">เกณฑ์ฉบับร่าง</span>
        @endif
    </div>
    <div class="cr-main">
        <h4 class="cd-h"><span>ผลประเมินตามเกณฑ์</span></h4>
        <p class="cr-reason">{{ $a->reason }}</p>
        @include('dashboard.cases.criteria-items', ['a' => $a])

        @if($a->flags)
            <ul class="cr-flags">
                @foreach($a->flags as $flag)
                    <li class="cr-flag cr-flag-{{ $flag['kind'] }}">
                        @include('dashboard.cases.heroicon', ['name' => ['warning' => 'exclamation-triangle', 'risk' => 'shield-exclamation', 'no_risk' => 'check-circle', 'info' => 'clock'][$flag['kind']]])
                        <span>{{ $flag['text'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif

        @foreach($a->others as $other)
            <details class="cr-other" data-criteria-other>
                <summary>{{ $groups[$other->group][0] }} — {{ $other->label() }}: {{ $other->summary }}</summary>
                <p class="cr-reason">{{ $other->reason }}</p>
                @include('dashboard.cases.criteria-items', ['a' => $other])
            </details>
        @endforeach

        <p class="cr-note">ระบบอ่านจากข้อความที่พิมพ์ใน HOSxP เพื่อช่วยคัดเคส อาจอ่านผิดได้ และไม่ใช่คำตัดสินของแพทย์ · ผลการทบทวนเป็นของผู้ทบทวน</p>
    </div>
</section>
