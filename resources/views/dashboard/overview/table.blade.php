@use('App\Support\OverviewChart')
@use('App\Support\KpiLink')
{{-- Every KPI as one row. A row is a single link (data-kpi-card) to the KPI page; the filters and tabs hide rows in the browser. --}}
<section class="ov-card mb-4" aria-labelledby="ov-table-title">
    <div class="ov-card-h">
        <span class="ov-tile"><span class="msi msi-o" aria-hidden="true">layers</span></span>
        <h2 id="ov-table-title">วิเคราะห์ทุกตัวชี้วัด</h2>
        <span class="ov-sub" id="ov-table-count">({{ $kpiData->count() }} ตัวชี้วัด · {{ $periodLabel }})</span>
    </div>

    <div class="ov-seg mb-2.5" role="group" aria-label="หมวดตัวชี้วัด">
        <button type="button" data-ov-tab="all" aria-pressed="true">ทั้งหมด</button>
        @foreach($categories as $catKey => $catLabel)
            @if($kpiByCategory->has($catKey))<button type="button" data-ov-tab="{{ $catKey }}" aria-pressed="false">{{ $catLabel }}</button>@endif
        @endforeach
    </div>

    <div class="ov-hscroll">
        <div class="ov-tbl-head" aria-hidden="true">
            <span>รหัส</span><span>ตัวชี้วัด</span><span>ผลเทียบเป้า</span><span style="text-align:right">ผล</span><span style="text-align:right">เป้า</span><span style="text-align:right">ตัวตั้ง / ตัวหาร</span><span>แนวโน้ม</span><span>สถานะ</span>
        </div>

        @foreach($kpiData as $item)
            @php
                $ind    = $item['indicator'];
                $pct    = $item['percentage'];
                $status = $item['status'];
                $unit   = $ind->countUnit();
                $series = $trends[$ind->code] ?? null;
                $spark  = $series ? OverviewChart::sparkline($series, (float) $ind->target_value) : null;
                $attrs  = 'data-cat="'.e($ind->category).'" data-status="'.e($status).'" data-dir="'.e($ind->target_direction).'" data-small="'.(($item['small_sample'] ?? false) ? '1' : '0').'"';
            @endphp

            @if($status === 'not_configured')
                <a href="{{ KpiLink::to($ind->code) }}" data-kpi-card="{{ $ind->code }}" data-not-configured class="ov-row" {!! $attrs !!}>
                    <span><span class="code">{{ $ind->code }}</span></span>
                    <span class="min-w-0"><span class="ov-clamp2 font-semibold text-sm" title="{{ $ind->name }}">{{ $ind->shortName() }}</span></span>
                    <span class="text-sm text-slate-500">ยังไม่ได้ตั้งค่ารหัสยาของตัวชี้วัดนี้</span>
                    <span class="num ov-muted">—</span>
                    <span class="num ov-muted text-sm">{{ $ind->targetLabel() }}</span>
                    <span class="num ov-muted text-sm">—</span>
                    <span></span>
                    <span><span class="ov-pill not_configured"><span class="msi" aria-hidden="true">settings_suggest</span>ยังไม่ตั้งค่า</span></span>
                </a>
                @continue
            @endif

            <a href="{{ KpiLink::to($ind->code) }}" data-kpi-card="{{ $ind->code }}" class="ov-row" {!! $attrs !!}>
                <span><span class="code">{{ $ind->code }}</span></span>
                <span class="min-w-0">
                    <span class="ov-clamp2 font-semibold text-sm" title="{{ $ind->name }}">{{ $ind->shortName() }}</span>
                    @if($item['small_sample'])
                        <span class="ov-small" title="ตัวหารน้อยกว่า {{ $smallSampleMin }} — ร้อยละแกว่งได้มากจากเคสเดียว">เคสน้อย · n={{ $item['denominator'] }}</span>
                    @endif
                    @if(($item['source'] ?? 'hosxp') === 'hdc')
                        @if($item['hdc_error'] ?? false)
                            <span class="ov-small" style="background:#fef3c7;color:#b45309" title="ยังไม่มี query HOSxP และดึงข้อมูลจาก HDC ไม่ได้ในขณะนี้">HDC ไม่ตอบสนอง</span>
                        @else
                            <span class="ov-small" style="background:rgb(56 133 92 / .1);color:#2c6a49" title="ยังไม่มี query HOSxP — แสดงยอดรวมทั้งปีงบจาก HDC (ข้อมูลส่วนกลาง)">HDC · ทั้งปี</span>
                        @endif
                    @endif
                </span>
                <span>
                    <div class="ov-bar {{ $status }}">
                        @if($pct !== null)
                            <i style="width: {{ min($pct, 100) }}%" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="ผลลัพธ์ {{ $pct }}%"></i>
                        @endif
                        <b data-target-tick style="left: {{ min((float) $ind->target_value, 100) }}%" aria-hidden="true"></b>
                    </div>
                    <div class="ov-cap mt-1">{{ OverviewChart::gapText($pct, (float) $ind->target_value, $ind->target_direction) }}</div>
                </span>
                <span class="num font-bold">{{ $pct !== null ? $pct.'%' : '—' }}</span>
                <span class="num ov-muted text-sm">{{ $ind->targetLabel() }}</span>
                <span class="num ov-muted text-sm">{{ number_format($item['numerator']) }} / {{ number_format($item['denominator']) }} {{ $unit['name'] }}</span>
                <span aria-hidden="true">
                    @if($spark)
                        <svg viewBox="0 0 110 34" width="110" height="34">
                            <line x1="0" x2="110" y1="{{ round($spark['targetY'], 1) }}" y2="{{ round($spark['targetY'], 1) }}" stroke="#b3adc9" stroke-dasharray="3 3"/>
                            <polyline fill="none" stroke="#6d3fd0" stroke-width="2" stroke-linejoin="round" points="{{ collect($spark['points'])->map(fn ($p) => round($p['x'], 1).','.round($p['y'], 1))->implode(' ') }}"/>
                            <circle cx="{{ round($spark['last']['x'], 1) }}" cy="{{ round($spark['last']['y'], 1) }}" r="3.4" fill="{{ $statusMeta[$status]['color'] ?? '#94a3b8' }}" stroke="#fff" stroke-width="1.5"/>
                        </svg>
                    @endif
                </span>
                <span><span class="ov-pill {{ $status }}"><span class="msi" aria-hidden="true">{{ $statusMeta[$status]['icon'] }}</span>{{ $statusMeta[$status]['label'] }}</span></span>
            </a>
        @endforeach
    </div>

    <div class="ov-empty mt-3" id="ov-table-empty" hidden>ไม่พบตัวชี้วัดตามตัวกรองที่เลือก</div>
    <p class="ov-cap mt-2.5">แท่งเทียบเป้า: เส้นดำ = ค่าเป้าหมาย · สีแสดงสถานะ · กดแถวเพื่อเปิดหน้าตัวชี้วัด</p>
</section>
