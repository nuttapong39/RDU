@use('App\Support\OverviewChart')
{{-- Monthly trend of one KPI (chosen in the select), drawn as SVG — each KPI has its own pane, only one shown. --}}
<section class="ov-card" aria-labelledby="ov-trend-title">
    <div class="ov-card-h">
        <span class="ov-tile"><span class="msi msi-o" aria-hidden="true">monitoring</span></span>
        <h2 id="ov-trend-title">แนวโน้มรายเดือน</h2>
        <span class="ov-grow"></span>
        @if($withSeries->isNotEmpty())
            <label for="ov-trend-kpi" class="sr-only">เลือกตัวชี้วัด</label>
            <select id="ov-trend-kpi" class="ov-sel" style="width:auto;max-width:280px">
                @foreach($withSeries as $item)
                    <option value="{{ $item['indicator']->code }}" @selected($item['indicator']->code === $trendFirst)>{{ $item['indicator']->code }} · {{ $item['indicator']->shortName() }}</option>
                @endforeach
            </select>
        @endif
    </div>

    @forelse($withSeries as $item)
        @php
            $ind    = $item['indicator'];
            $chart  = OverviewChart::trend($trends[$ind->code], (float) $ind->target_value);
            $hasCum = $chart['line'] !== null;
        @endphp
        <div data-trend-pane="{{ $ind->code }}" class="ov-trend-svg" @if($ind->code !== $trendFirst) hidden @endif>
            <div class="ov-legend">
                <span><i style="background:#5b34a8"></i>ผลรายเดือน (%)</span>
                @if($hasCum)<span><i class="ln" style="background:#c99a2e"></i>สะสมในปีงบ</span>@endif
                <span><i class="dash"></i>เป้าหมาย</span>
            </div>
            <div class="ov-chart">
                <svg viewBox="0 0 {{ $chart['width'] }} {{ $chart['height'] }}" role="img" aria-label="แนวโน้มรายเดือนของ {{ $ind->code }} เทียบเป้า {{ $ind->targetLabel() }}">
                    @foreach($chart['grid'] as $g)
                        <line x1="{{ $chart['left'] }}" x2="{{ $chart['right'] }}" y1="{{ round($g['y'], 1) }}" y2="{{ round($g['y'], 1) }}" stroke="#ece8f7"/>
                        <text x="{{ $chart['left'] - 6 }}" y="{{ round($g['y'] + 4, 1) }}" text-anchor="end" font-size="11" fill="#8b87a3">{{ $g['label'] }}</text>
                    @endforeach
                    @foreach($chart['months'] as $m)
                        <text x="{{ round($m['x'], 1) }}" y="{{ $chart['height'] - 9 }}" text-anchor="middle" font-size="11.5" fill="{{ $m['hasData'] ? '#4b4766' : '#c2bfd6' }}">{{ $m['label'] }}</text>
                    @endforeach
                    @foreach($chart['bars'] as $b)
                        <rect x="{{ round($b['x'], 1) }}" y="{{ round($b['y'], 1) }}" width="{{ round($b['width'], 1) }}" height="{{ round($b['height'], 1) }}" rx="6" fill="#5b34a8">
                            <title>{{ $b['label'] }}: {{ $b['pct'] }}% ({{ number_format($b['num']) }}/{{ number_format($b['den']) }} {{ $ind->countUnit()['name'] }})</title>
                        </rect>
                        <text x="{{ round($b['x'] + $b['width'] / 2, 1) }}" y="{{ round($b['y'] - 5, 1) }}" text-anchor="middle" font-size="11" font-weight="700" fill="#4c2a9c">{{ $b['pct'] }}</text>
                    @endforeach
                    <line x1="{{ $chart['left'] }}" x2="{{ $chart['right'] }}" y1="{{ round($chart['targetY'], 1) }}" y2="{{ round($chart['targetY'], 1) }}" stroke="#4b4766" stroke-width="1.6" stroke-dasharray="6 5"/>
                    <text x="{{ $chart['right'] }}" y="{{ round($chart['targetY'] - 5, 1) }}" text-anchor="end" font-size="11.5" font-weight="700" fill="#4b4766">เป้า {{ $ind->targetLabel() }}</text>
                    @if($hasCum)
                        <polyline fill="none" stroke="#c99a2e" stroke-width="2.5" points="{{ collect($chart['line'])->map(fn ($p) => round($p['x'], 1).','.round($p['y'], 1))->implode(' ') }}"/>
                        @foreach($chart['line'] as $p)
                            <circle cx="{{ round($p['x'], 1) }}" cy="{{ round($p['y'], 1) }}" r="4.5" fill="#fff" stroke="#c99a2e" stroke-width="2.5"><title>สะสมถึง {{ $p['label'] }}: {{ $p['pct'] }}%</title></circle>
                        @endforeach
                    @endif
                </svg>
            </div>
            <p class="ov-cap mt-1.5">
                {{ $ind->shortName() }} —
                <span class="ov-pill {{ $item['status'] }}"><span class="msi" aria-hidden="true">{{ $statusMeta[$item['status']]['icon'] ?? 'help' }}</span>{{ $statusMeta[$item['status']]['label'] ?? '' }}</span>
                @if($item['percentage'] !== null) · {{ $periodLabel }} {{ $item['percentage'] }}% ({{ number_format($item['numerator']) }}/{{ number_format($item['denominator']) }} {{ $ind->countUnit()['name'] }}) @endif
                @unless($hasCum) · ตัวชี้วัดนี้นับเป็นผู้ป่วย จึงไม่มีเส้นสะสม @endunless
            </p>
        </div>
    @empty
        <div class="ov-empty">ยังไม่มีตัวชี้วัดที่มีตัวเลขรายเดือน</div>
    @endforelse
</section>
