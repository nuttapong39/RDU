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
            <span>รหัส</span><span>ตัวชี้วัด</span><span style="text-align:right">ผล</span><span style="text-align:right">เป้า</span>
            @foreach($fiscalMonths as $label)<span style="text-align:center">{{ $label }}</span>@endforeach
            <span>สถานะ</span>
        </div>

        @foreach($kpiData as $item)
            @php
                $ind    = $item['indicator'];
                $pct    = $item['percentage'];
                $status = $item['status'];
                $unit   = $ind->countUnit();
                $series = $trends[$ind->code] ?? null;
                $attrs  = 'data-cat="'.e($ind->category).'" data-status="'.e($status).'" data-dir="'.e($ind->target_direction).'" data-small="'.(($item['small_sample'] ?? false) ? '1' : '0').'"';
            @endphp

            <a href="{{ KpiLink::to($ind->code) }}" data-kpi-card="{{ $ind->code }}"@if($status === 'not_configured') data-not-configured @endif class="ov-row" {!! $attrs !!}>
                <span><span class="code">{{ $ind->code }}</span></span>
                <span class="min-w-0">
                    <span class="ov-clamp2 font-semibold text-sm" title="{{ $ind->name }}">{{ $ind->shortName() }}</span>
                    @if($status === 'not_configured')
                        <span class="text-xs text-slate-500">ยังไม่ได้ตั้งค่ารหัสยาของตัวชี้วัดนี้</span>
                    @endif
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
                <span class="num">
                    <b class="ov-tone-{{ $status }}">{{ $pct !== null ? $pct.'%' : '—' }}</b>
                    @if($status !== 'not_configured')
                        <span class="ov-cap block">{{ number_format($item['numerator']) }} / {{ number_format($item['denominator']) }} {{ $unit['name'] }}</span>
                    @endif
                </span>
                <span class="num ov-muted text-sm hide-s">{{ $ind->targetLabel() }}</span>

                @foreach($fiscalMonths as $i => $label)
                    @php $p = $series[$i] ?? null; @endphp
                    @if($p !== null && $p['pct'] !== null)
                        <span class="ov-mc {{ $p['status'] }}" title="{{ $ind->code }} · {{ $label }}: {{ $p['pct'] }}% ({{ number_format($p['num']) }}/{{ number_format($p['den']) }} {{ $unit['name'] }}) — {{ $statusMeta[$p['status']]['label'] }}">{{ $p['pct'] }}</span>
                    @elseif($p !== null && $p['started'])
                        <span class="ov-mc na" title="{{ $ind->code }} · {{ $label }}: ไม่มีข้อมูล">–</span>
                    @elseif($p === null)
                        <span class="ov-mc not_configured" title="{{ $ind->code }}: {{ $status === 'not_configured' ? 'ยังไม่ตั้งค่ารหัสยา' : 'ไม่มีตัวเลขรายเดือน' }}">–</span>
                    @else
                        <span class="ov-mc future" aria-hidden="true"></span>
                    @endif
                @endforeach

                <span class="wide"><span class="ov-pill {{ $status }}"><span class="msi" aria-hidden="true">{{ $statusMeta[$status]['icon'] }}</span>{{ $statusMeta[$status]['label'] }}</span></span>
            </a>
        @endforeach
    </div>

    <div class="ov-empty mt-3" id="ov-table-empty" hidden>ไม่พบตัวชี้วัดตามตัวกรองที่เลือก</div>
    <p class="ov-cap mt-2.5">ช่องรายเดือนมีสีตามสถานะของเดือนนั้น · กดแถวเพื่อเปิดหน้าตัวชี้วัด</p>
</section>
