{{-- Hero: project name, where the data comes from, the period filter. No greeting: it used the server's UTC hour. --}}
<section class="ov-hero mb-4" aria-labelledby="hero-title">
    <div class="l">
        @if($facility['configured'])
            <div class="ov-eyebrow"><b><span class="msi" aria-hidden="true">local_hospital</span>{{ $facility['name'] }}</b></div>
        @endif
        <h1 id="hero-title">RDU Dashboard</h1>
        <p class="text-sm text-slate-600">การใช้ยาอย่างสมเหตุสมผล (Rational Drug Use)</p>
        <div class="ov-meta">
            <span><span class="msi" aria-hidden="true">event</span> ปีงบประมาณ {{ $year }} (ต.ค. {{ $year - 1 }} – ก.ย. {{ $year }})</span>
            <span><span class="msi" aria-hidden="true">date_range</span> ช่วงที่ดู: {{ $periodLabel }}</span>
            <span><span class="msi" aria-hidden="true">database</span> ข้อมูลจาก HOSxP · อัปเดตทุก 1 ชั่วโมง</span>
        </div>
        <div class="ov-chips">
            @if($attention->isNotEmpty())
                <a class="ov-chip" href="#attention-list"><span class="msi" aria-hidden="true">hourglass_top</span>ต้องดูก่อน <span class="ov-badge">{{ $attention->count() }}</span></a>
            @endif
            <a class="ov-chip" href="{{ route('dashboard.counting-methods') }}"><span class="msi" aria-hidden="true">menu_book</span>วิธีนับ</a>
            <a class="ov-chip" href="{{ route('drug-code-sets.index') }}"><span class="msi" aria-hidden="true">medication</span>ตั้งค่ารหัสยา</a>
        </div>
    </div>

    <div class="art" aria-hidden="true">
        <svg viewBox="0 0 330 200" role="img" aria-label="ภาพประกอบ: ขวดยา แคปซูล และกราฟตัวชี้วัด">
            <ellipse cx="165" cy="178" rx="150" ry="14" fill="#e7defc"/><ellipse cx="165" cy="176" rx="118" ry="9" fill="#d7c8fa"/>
            <g transform="translate(26 36)"><rect width="104" height="124" rx="14" fill="#fff" stroke="#d7c8fa" stroke-width="2"/><rect x="34" y="-8" width="36" height="18" rx="6" fill="#8b5cf6"/>
                <rect x="14" y="24" width="76" height="8" rx="4" fill="#ede9fe"/><rect x="14" y="42" width="52" height="8" rx="4" fill="#ede9fe"/>
                <rect x="16" y="86" width="16" height="26" rx="4" fill="#c4b5fd"/><rect x="40" y="70" width="16" height="42" rx="4" fill="#8b5cf6"/><rect x="64" y="56" width="16" height="56" rx="4" fill="#5b34a8"/></g>
            <g transform="translate(150 66)"><rect width="62" height="104" rx="12" fill="#fff" stroke="#d7c8fa" stroke-width="2"/><rect x="6" y="-14" width="50" height="22" rx="7" fill="#7c3aed"/>
                <rect x="10" y="30" width="42" height="40" rx="8" fill="#f5f2ff"/><path d="M31 38v24M19 50h24" stroke="#7c3aed" stroke-width="6" stroke-linecap="round"/></g>
            <g transform="rotate(-28 250 140)"><rect x="214" y="126" width="64" height="28" rx="14" fill="#fff" stroke="#c4b5fd" stroke-width="2"/><path d="M246 126h18a14 14 0 0 1 0 28h-18z" fill="#f59e0b" opacity=".85"/></g>
            <g transform="rotate(18 270 96)"><rect x="244" y="84" width="54" height="24" rx="12" fill="#fff" stroke="#c4b5fd" stroke-width="2"/><path d="M271 84h15a12 12 0 0 1 0 24h-15z" fill="#10b981" opacity=".85"/></g>
            <circle cx="222" cy="62" r="24" fill="#10b981" stroke="#fff" stroke-width="5"/><path d="M211 62l8 8 15-16" fill="none" stroke="#fff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
            <g fill="#c4b5fd"><circle cx="40" cy="22" r="4"/><circle cx="300" cy="30" r="5"/><circle cx="196" cy="14" r="3"/></g>
        </svg>
    </div>

    <form method="GET" action="{{ route('dashboard') }}" class="r">
        <label for="filter-year" class="sr-only">ปีงบประมาณ</label>
        <select id="filter-year" name="year" class="ov-sel">
            @foreach($yearOptions as $y)
                <option value="{{ $y }}" @selected($y === $year)>ปีงบ {{ $y }}</option>
            @endforeach
        </select>
        {{-- A quarter and a month exclude each other: choosing one clears the other. --}}
        <label for="filter-quarter" class="sr-only">ไตรมาส</label>
        <select id="filter-quarter" name="quarter" class="ov-sel" onchange="this.form.month.value = 0">
            <option value="" @selected(! $quarter)>ไม่เลือกไตรมาส</option>
            @foreach([1, 2, 3, 4] as $q)
                <option value="{{ $q }}" @selected($quarter === $q)>ไตรมาส {{ $q }}</option>
            @endforeach
        </select>
        <div class="row">
            <label for="filter-month" class="sr-only">เดือน</label>
            <select id="filter-month" name="month" class="ov-sel" style="flex:1" onchange="this.form.quarter.value = ''">
                <option value="0" @selected(! $quarter && $month === 0)>ทั้งปี</option>
                @foreach($monthOptions as $num => $name)
                    <option value="{{ $num }}" @selected(! $quarter && $num === $month)>{{ $name }}</option>
                @endforeach
            </select>
            <button type="submit" class="ov-btn"><span class="msi" aria-hidden="true">check</span>แสดงผล</button>
        </div>
    </form>
</section>
