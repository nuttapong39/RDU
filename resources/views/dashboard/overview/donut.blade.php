@use('App\Support\OverviewChart')
{{-- How many KPIs are in each status (counts KPIs, not visits; never averaged). --}}
@php
    $dR    = 60.0;
    $segs  = OverviewChart::donut(['pass' => $summary['pass'], 'warning' => $summary['warning'], 'fail' => $summary['fail'], 'na' => $summary['na']], $dR);
    $dTot  = $judged + $summary['na'];
@endphp
<section class="ov-card" aria-labelledby="ov-donut-title">
    <div class="ov-card-h"><span class="ov-tile"><span class="msi msi-o" aria-hidden="true">donut_large</span></span><h2 id="ov-donut-title">สัดส่วนสถานะ</h2></div>
    <div class="ov-donut">
        <svg viewBox="0 0 168 168" width="168" height="168" role="img" aria-label="สัดส่วนสถานะของตัวชี้วัด {{ $dTot }} ตัว">
            <circle cx="84" cy="84" r="{{ $dR }}" fill="none" stroke="#f5f2ff" stroke-width="26"/>
            @foreach($segs as $seg)
                <circle cx="84" cy="84" r="{{ $dR }}" fill="none" stroke="{{ $statusMeta[$seg['key']]['color'] }}" stroke-width="26"
                        stroke-dasharray="{{ round(max(0, $seg['length'] - 3), 2) }} {{ round($seg['circumference'] - max(0, $seg['length'] - 3), 2) }}"
                        stroke-dashoffset="{{ round(-$seg['offset'], 2) }}" transform="rotate(-90 84 84)"><title>{{ $statusMeta[$seg['key']]['label'] }}: {{ $seg['value'] }}</title></circle>
            @endforeach
            <text x="84" y="88" text-anchor="middle" font-size="36" font-weight="700" fill="#1e1b3a">{{ $dTot }}</text>
            <text x="84" y="106" text-anchor="middle" font-size="12" fill="#8b87a3">ตัวชี้วัด</text>
        </svg>
        <ul>
            @foreach(['pass', 'warning', 'fail', 'na'] as $s)
                <li><i style="background:{{ $statusMeta[$s]['color'] }}"></i>{{ $statusMeta[$s]['label'] }}<b>{{ $summary[$s] }}</b><span class="p">{{ $dTot > 0 ? number_format($summary[$s] * 100 / $dTot, 1) : '0.0' }}%</span></li>
            @endforeach
        </ul>
    </div>
</section>
