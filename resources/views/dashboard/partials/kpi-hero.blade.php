{{-- Hero of a KPI page (docs/mockups/kpi-hero.html): what the KPI is, the result of the period being viewed, and the
     period filter. A picture appears when public/images/kpi/{CODE}.svg or .png exists. --}}
@php
    $art    = collect(['svg', 'png'])->map(fn ($ext) => "images/kpi/{$ind->code}.{$ext}")->first(fn ($file) => is_file(public_path($file)));
    $period = $quarter ? 'ไตรมาส '.$quarter : ($month > 0 ? ($monthOptions[$month] ?? '') : 'ทั้งปี');
    // An HDC figure is always the whole year, whatever period is chosen.
    if ($fromHdc) {
        $period = 'ทั้งปี (ข้อมูล HDC)';
    }
@endphp
<section class="ov-hero kpi-hero mb-4" aria-labelledby="kpi-title">
    <div class="l">
        <div class="ov-eyebrow">
            <span class="cat-badge {{ $meta['catBadge'] }} px-3 py-1">{{ $ind->code }}</span>
            <span>หมวด{{ $meta['label'] }} · เป้าหมาย <b class="kpi-target">{{ $ind->targetLabel() }}</b></span>
        </div>
        <h1 id="kpi-title">{{ $ind->name }}</h1>
        {{-- Without a description, say what is counted over what. --}}
        @php
            $about = $ind->description ?: ($ind->numerator_desc && $ind->denominator_desc ? $ind->numerator_desc.' ต่อ'.$ind->denominator_desc : null);
        @endphp
        @if($about)
            <p class="text-sm text-slate-600">{{ $about }}</p>
        @endif

        <div class="kpi-result" data-kpi-result>
            <span class="kpi-num tabular-nums {{ $pctColor }}">{{ $pct !== null ? $pct : 'N/A' }}@if($pct !== null)<small>%</small>@endif</span>
            <span class="status-badge {{ $statusMeta['chip'] }} text-sm"><span class="msi text-[1rem]" aria-hidden="true">{{ $statusMeta['icon'] }}</span> {{ $statusMeta['label'] }}</span>
            <span class="text-xs text-slate-600 tabular-nums">{{ number_format($item['numerator']) }} / {{ number_format($item['denominator']) }} {{ $unit['counter'] }} · ปีงบ {{ $year }} {{ $period }}</span>
        </div>

        <div class="kpi-actions">
            <button type="button" id="countingMethodBtn" class="kpi-btn" aria-haspopup="dialog" aria-controls="countingMethodModal">
                <span class="msi text-[1.2rem]" aria-hidden="true">menu_book</span>
                <span>วิธีนับ</span>
            </button>
            <button type="button" id="hdcCompareBtn" class="kpi-btn kpi-btn-hdc" title="เทียบข้อมูลกับ HDC" aria-haspopup="dialog" aria-controls="hdcModal">
                <img src="{{ asset('images/hdc-logo.png') }}" alt="" width="69" height="28">
                <span>เทียบ HDC</span>
            </button>
        </div>
    </div>

    @if($art)
        <div class="art kpi-art" aria-hidden="true"><span><img src="{{ asset($art) }}" alt="" width="160" height="160"></span></div>
    @endif

    <form method="GET" action="{{ route('dashboard.kpi', $ind->code) }}" class="r">
        <label for="filter-year" class="ov-cap">ปีงบประมาณ</label>
        <select id="filter-year" name="year" class="ov-sel" onchange="this.form.submit()">
            @foreach($yearOptions as $y)
                <option value="{{ $y }}" @selected($y === $year)>ปีงบ {{ $y }}</option>
            @endforeach
        </select>
        {{-- A quarter and a month exclude each other: choosing one clears the other. --}}
        <label for="filter-quarter" class="ov-cap">ไตรมาส</label>
        <select id="filter-quarter" name="quarter" class="ov-sel" onchange="this.form.month.value = 0; this.form.submit()">
            <option value="" @selected(! $quarter)>ทั้งปี</option>
            @foreach([1, 2, 3, 4] as $q)
                <option value="{{ $q }}" @selected($quarter === $q)>ไตรมาส {{ $q }}</option>
            @endforeach
        </select>
        <label for="filter-month" class="ov-cap">หรือเลือกเดือน</label>
        <select id="filter-month" name="month" class="ov-sel" onchange="this.form.quarter.value = ''; this.form.submit()">
            <option value="0" @selected(! $quarter && $month === 0)>ทั้งปี</option>
            @foreach($monthOptions as $num => $name)
                <option value="{{ $num }}" @selected(! $quarter && $num === $month)>{{ $name }}</option>
            @endforeach
        </select>
        {{-- The lists reload the page by themselves; this button only exists when JavaScript is off --}}
        <noscript><button type="submit" class="ov-btn">แสดงผล</button></noscript>
        <p class="ov-cap">{{ $fromHdc ? 'ตัวเลขหลักจาก HDC (ยังไม่มี query HOSxP)' : 'คำนวณจาก HOSxP · โหมด Read-Only' }}</p>
    </form>
</section>
