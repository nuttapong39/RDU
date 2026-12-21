@extends('layouts.dashboard')

@section('title', 'ภาพรวม '.$kpiData->where('status', '!=', 'not_configured')->count().' ตัวชี้วัด RDU')

@section('content')

@use('App\Support\OverviewChart')

@php
    // Colour is reserved for status (pass/warning/fail/na) — the rest of the page is violet chrome.
    $statusMeta = [
        'pass'    => ['label' => 'ผ่านเกณฑ์',    'icon' => 'check_circle',      'color' => '#059669'],
        'warning' => ['label' => 'ใกล้เป้าหมาย', 'icon' => 'error',             'color' => '#d97706'],
        'fail'    => ['label' => 'ไม่ผ่านเกณฑ์', 'icon' => 'cancel',            'color' => '#dc2626'],
        'na'      => ['label' => 'ไม่มีข้อมูล',   'icon' => 'do_not_disturb_on', 'color' => '#94a3b8'],
        // Not a verdict: shown beside the counts, never inside them (CONTEXT.md: ยังไม่ตั้งค่า).
        'not_configured' => ['label' => 'ยังไม่ตั้งค่า', 'icon' => 'settings_suggest', 'color' => '#cbd5e1'],
    ];
    $catIcons = [
        'Antibiotic' => 'medication', 'DrugQuality' => 'prescriptions',
        'PatientSafety' => 'health_and_safety', 'ChronicDisease' => 'bloodtype',
    ];

    $notConfigured = $summary['not_configured'] ?? 0;
    $judged        = $summary['pass'] + $summary['warning'] + $summary['fail'];   // KPIs that have a verdict
    $passRate      = $judged > 0 ? (int) round($summary['pass'] * 100 / $judged) : 0;
    $smallCount    = $kpiData->where('small_sample', true)->count();
    $periodLabel   = $quarter ? 'ไตรมาส '.$quarter : ($month === 0 ? 'ทั้งปี' : 'เดือน'.$monthOptions[$month]);

    // KPIs that have monthly figures (configured and counted from HOSxP) — the trend chart and heatmap use these.
    $withSeries  = $kpiData->filter(fn ($i) => ($trends[$i['indicator']->code] ?? null) !== null);
    $trendFirst  = $attention->first()['indicator']->code ?? $withSeries->first()['indicator']->code ?? null;
@endphp

<div id="ov-root">
    @include('dashboard.overview.hero')

    <div class="ov-notice mb-3">
        <span class="msi" aria-hidden="true">hourglass_top</span>
        <span>
            @if($attention->isNotEmpty())
                ปีงบ {{ $year }} ({{ $periodLabel }}): <b>{{ $attention->count() }} ตัวชี้วัด</b>ยังไม่ถึงเป้า (ไม่ผ่าน {{ $summary['fail'] }} · ใกล้เป้า {{ $summary['warning'] }})
            @elseif($judged > 0)
                ปีงบ {{ $year }} ({{ $periodLabel }}): ทุกตัวชี้วัดที่มีข้อมูลถึงเป้าหมายแล้ว
            @else
                ปีงบ {{ $year }} ({{ $periodLabel }}): ยังไม่มีตัวชี้วัดที่มีผลให้ตัดสิน
            @endif
            @if($smallCount > 0) · <b>{{ $smallCount }} ตัวชี้วัด</b>เคสน้อย (n &lt; {{ $smallSampleMin }}) ร้อยละแกว่งได้มาก @endif
            @if($notConfigured > 0) <span data-not-configured-count>· <b>{{ $notConfigured }} ตัวชี้วัด</b>ยังไม่ตั้งค่ารหัสยา (<a href="{{ route('drug-code-sets.index') }}" class="underline">ตั้งค่า</a>)</span> @endif
        </span>
    </div>

    @include('dashboard.overview.counts')

    <div class="ov-grid {{ $attention->isNotEmpty() ? 'ov-row-b' : '' }} mb-4" style="align-items:start">
        @include('dashboard.overview.attention')
        @include('dashboard.overview.trend')
    </div>

    @include('dashboard.overview.table')
</div>

@push('scripts')
    @include('dashboard.overview.script')
@endpush

@endsection
