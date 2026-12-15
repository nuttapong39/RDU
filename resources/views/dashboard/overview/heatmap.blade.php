{{-- Result % of every KPI in every month of the fiscal year; the cell colour is the status of that month. --}}
<section class="ov-card" aria-labelledby="ov-hm-title">
    <div class="ov-card-h">
        <span class="ov-tile"><span class="msi msi-o" aria-hidden="true">grid_view</span></span>
        <h2 id="ov-hm-title">สถานะรายเดือนของทุกตัวชี้วัด</h2><span class="ov-sub">(ผลรายเดือน %)</span>
    </div>
    <div class="ov-hscroll">
        <div class="ov-hm" role="group" aria-label="ผลรายเดือนของแต่ละตัวชี้วัดในปีงบ {{ $year }}">
            <div></div>
            @foreach($fiscalMonths as $label)<div class="ch">{{ $label }}</div>@endforeach

            @foreach($categories as $catKey => $catLabel)
                @continue(! $kpiByCategory->has($catKey))
                <div class="ov-hm-grp" data-cat="{{ $catKey }}">{{ $catLabel }}</div>
                @foreach($kpiByCategory[$catKey] as $item)
                    @php
                        $ind    = $item['indicator'];
                        $series = $trends[$ind->code] ?? null;
                    @endphp
                    <div class="ov-hm-row" data-cat="{{ $ind->category }}" data-status="{{ $item['status'] }}" data-dir="{{ $ind->target_direction }}" data-small="{{ ($item['small_sample'] ?? false) ? '1' : '0' }}">
                        <div class="rh"><span class="code">{{ $ind->code }}</span></div>
                        @foreach($fiscalMonths as $i => $label)
                            @php $p = $series[$i] ?? null; @endphp
                            @if($p !== null && $p['pct'] !== null)
                                <div class="c {{ $p['status'] }}" title="{{ $ind->code }} · {{ $label }}: {{ $p['pct'] }}% ({{ number_format($p['num']) }}/{{ number_format($p['den']) }} {{ $ind->countUnit()['name'] }}) — {{ $statusMeta[$p['status']]['label'] }}">{{ $p['pct'] }}</div>
                            @elseif($p !== null && $p['started'])
                                <div class="c na" title="{{ $ind->code }} · {{ $label }}: ไม่มีข้อมูล">–</div>
                            @elseif($p === null)
                                <div class="c not_configured" title="{{ $ind->code }}: {{ $item['status'] === 'not_configured' ? 'ยังไม่ตั้งค่ารหัสยา' : 'ไม่มีตัวเลขรายเดือน' }}">–</div>
                            @else
                                <div class="c future" aria-hidden="true"></div>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            @endforeach
        </div>
    </div>
    <div class="ov-empty mt-3" id="ov-hm-empty" hidden>ไม่พบตัวชี้วัดตามตัวกรองที่เลือก</div>
    <div class="ov-legend mt-3">
        <span><i style="background:#a7f3d0"></i>ผ่านเกณฑ์</span><span><i style="background:#fde68a"></i>ใกล้เป้าหมาย</span>
        <span><i style="background:#fca5a5"></i>ไม่ผ่านเกณฑ์</span><span><i style="background:#f1f5f9;border:1px dashed #cbd5e1"></i>ไม่มีข้อมูล</span>
    </div>
</section>
