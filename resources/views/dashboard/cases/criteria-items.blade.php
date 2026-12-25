{{-- The items one disease group was judged on, each with the words it was read from. @var \App\Criteria\Assessment $a --}}
@php
    $states = [
        'yes'     => ['check-circle', 'ใช่'],
        'no'      => ['x-circle', 'ไม่ใช่'],
        'unclear' => ['question-mark-circle', 'ไม่ชัด'],
        'missing' => ['question-mark-circle', 'ไม่ได้บันทึก'],
        'fact'    => ['minus-circle', ''],
    ];
@endphp
@if($a->findings)
    <ul class="cr-items">
        @foreach($a->findings as $f)
            <li class="cr-item cr-{{ $f->state }}">
                @include('dashboard.cases.heroicon', ['name' => $states[$f->state][0]])
                <b>{{ $f->label }}</b>
                <span class="cr-pts">{{ $states[$f->state][1] }}@if($f->points !== null) <i>{{ $f->points }}</i>@endif</span>
                <span class="cr-ev">@if($f->evidence !== null){{ $f->evidence }}@elseif($f->state === 'missing')<em>ไม่พบในบันทึก</em>@endif</span>
            </li>
        @endforeach
    </ul>
@endif
@if($a->rule)<p class="cr-rule"><b>เกณฑ์:</b> {{ $a->rule }}</p>@endif
