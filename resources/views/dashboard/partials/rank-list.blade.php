{{-- A ranked breakdown as bars: the five biggest, the rest summed up, and the full list on request.
     $rows: [label, count, rate?, total?] already sorted, biggest first. $noun: what a row is (แผนก, สิทธิ์). --}}
@php
    $all  = collect($rows)->values();
    $top  = $all->take(5);
    $rest = $all->slice(5)->values();
    $max  = max(1, $all->max('count') ?? 1);
    $restRate = $rest->isNotEmpty() && isset($rest[0]['total'])
        ? \App\Services\RduCalculationService::percentage($rest->sum('count'), $rest->sum('total'))
        : null;
@endphp
<div class="rank-list">
    @foreach($top as $row)
        @include('dashboard.partials.rank-row', ['row' => $row, 'max' => $max])
    @endforeach
    @if($rest->isNotEmpty())
        @include('dashboard.partials.rank-row', ['max' => $max, 'muted' => true, 'row' => ['label' => 'อื่นๆ ('.$rest->count().' '.$noun.')', 'count' => $rest->sum('count'), 'rate' => $restRate]])
    @endif
</div>
@if($rest->isNotEmpty())
    <details class="rank-more">
        <summary>ดูทั้งหมด {{ $all->count() }} {{ $noun }}</summary>
        <div class="rank-list mt-2">
            @foreach($rest as $row)
                @include('dashboard.partials.rank-row', ['row' => $row, 'max' => $max])
            @endforeach
        </div>
    </details>
@endif
