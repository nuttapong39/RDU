@use('App\Support\OverviewChart')
{{-- Ten figures at a glance. The four status counts carry data-status-count; each counts KPIs, never visits. --}}
<section class="ov-card ov-strip mb-4" aria-label="สรุปตัวชี้วัด">
    <div><span class="ov-tile"><span class="msi msi-o" aria-hidden="true">monitoring</span></span>
        <div><div class="k">ตัวชี้วัดทั้งหมด</div><div class="v">{{ $kpiData->count() }}<small>ตัว</small></div><div class="s">{{ $kpiByCategory->count() }} หมวด</div></div></div>
    <div><span class="ov-tile pass"><span class="msi msi-o" aria-hidden="true">check_circle</span></span>
        <div><div class="k">ผ่านเกณฑ์</div><div class="v"><span data-status-count="pass">{{ $summary['pass'] }}</span><small>ตัว</small></div><div class="s">ถึงเป้าหมายแล้ว</div></div></div>
    <div><span class="ov-tile warning"><span class="msi msi-o" aria-hidden="true">error</span></span>
        <div><div class="k">ใกล้เป้าหมาย</div><div class="v"><span data-status-count="warning">{{ $summary['warning'] }}</span><small>ตัว</small></div><div class="s">ห่างเป้าไม่เกิน 5 จุด</div></div></div>
    <div><span class="ov-tile fail"><span class="msi msi-o" aria-hidden="true">cancel</span></span>
        <div><div class="k">ไม่ผ่านเกณฑ์</div><div class="v"><span data-status-count="fail">{{ $summary['fail'] }}</span><small>ตัว</small></div><div class="s">ห่างเป้าเกิน 5 จุด</div></div></div>
    <div><span class="ov-tile na"><span class="msi msi-o" aria-hidden="true">do_not_disturb_on</span></span>
        <div><div class="k">ไม่มีข้อมูล</div><div class="v"><span data-status-count="na">{{ $summary['na'] }}</span><small>ตัว</small></div><div class="s">ยังไม่มีวิสิตในช่วงนี้</div></div></div>

    <div><span class="ov-tile"><span class="msi msi-o" aria-hidden="true">percent</span></span>
        <div><div class="k">ผ่านเกณฑ์ (ของที่มีผล)</div><div class="v">{{ $passRate }}<small>%</small></div><div class="s">{{ $summary['pass'] }} จาก {{ $judged }} ตัว</div></div></div>
    <div><span class="ov-tile"><span class="msi msi-o" aria-hidden="true">data_alert</span></span>
        <div><div class="k">เคสน้อย (n &lt; {{ $smallSampleMin }})</div><div class="v">{{ $smallCount }}<small>ตัว</small></div><div class="s">ร้อยละแกว่งแรงจากเคสเดียว</div></div></div>
    <div @if($notConfigured > 0) data-not-configured-count @endif><span class="ov-tile"><span class="msi msi-o" aria-hidden="true">settings_suggest</span></span>
        <div><div class="k">ยังไม่ตั้งค่า</div><div class="v">{{ $notConfigured }}<small>ตัว</small></div>
            <div class="s">@if($notConfigured > 0)<a href="{{ route('drug-code-sets.index') }}" class="text-indigo-600 hover:underline">ตั้งค่ารหัสยา</a>@else ตั้งค่ารหัสยาครบแล้ว @endif</div></div></div>
    <div><span class="ov-tile"><span class="msi msi-o" aria-hidden="true">flag</span></span>
        <div><div class="k">ห่างเป้ามากสุด</div>
            @if($worst)
                <div class="v">{{ $worst['indicator']->code }}</div>
                <div class="s">{{ OverviewChart::gapText((float) $worst['percentage'], (float) $worst['indicator']->target_value, $worst['indicator']->target_direction) }}</div>
            @else
                <div class="v">—</div><div class="s">ไม่มีตัวชี้วัดที่ห่างเป้า</div>
            @endif</div></div>
    <div><span class="ov-tile"><span class="msi msi-o" aria-hidden="true">date_range</span></span>
        <div><div class="k">เดือนล่าสุดที่มีข้อมูล</div>
            @if($latestMonth !== null)
                <div class="v">{{ $fiscalMonths[$latestMonth] }}</div><div class="s">{{ $latestMonth + 1 }} เดือนในปีงบ</div>
            @else
                <div class="v">—</div><div class="s">ยังไม่มีข้อมูลในปีงบนี้</div>
            @endif</div></div>
</section>
