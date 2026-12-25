{{-- What the criteria say of one case: an icon and a word, never colour alone. @var \App\Criteria\Assessment $a --}}
@php
    [$tone, $icon] = match ($a->result) {
        'not_met'      => ['fail', 'x-circle'],
        'borderline'   => ['warning', 'minus-circle'],
        'insufficient' => ['na cr-open', 'question-mark-circle'],
        'meets'        => ['pass', 'check-circle'],
        default        => ['na', 'minus-circle'],
    };
@endphp
<span class="ov-pill cr-pill {{ $tone }}" data-criteria-result="{{ $a->result }}">@include('dashboard.cases.heroicon', ['name' => $icon]){{ $a->label() }}</span>
