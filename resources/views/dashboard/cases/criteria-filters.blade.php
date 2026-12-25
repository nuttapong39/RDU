{{-- The counts of each result, which are also the filter, and the disease group. Both live in the address, so paging and the period keep them. --}}
@php
    $address = fn (array $change) => route('cases.show', array_filter(
        ['code' => $indicator->code] + request()->only('year', 'month', 'quarter') + $change + ['criteria' => $criteria['result'], 'group' => $criteria['group']],
        fn ($v) => $v !== null
    ));
    $always = ['not_met', 'borderline', 'insufficient', 'meets'];
    $icons  = ['not_met' => 'x-circle', 'borderline' => 'minus-circle', 'insufficient' => 'question-mark-circle', 'meets' => 'check-circle'];
@endphp
<section class="ov-card cr-filters" aria-label="ผลประเมินตามเกณฑ์" data-criteria-filters>
    <div class="cr-filters-h">
        <h2>ผลประเมินตามเกณฑ์</h2>
        @if($criteria['approvedOn'])
            <span class="cr-note">รับรองเกณฑ์ {{ $criteria['approvedOn'] }}</span>
        @else
            <span class="cr-draft">เกณฑ์ฉบับร่าง</span>
        @endif
        <p class="cr-note">ข้อเสนอของระบบจากข้อความที่บันทึก ใช้คัดว่าควรดูเคสไหนก่อน ไม่ใช่คำตัดสินของแพทย์</p>
    </div>

    @if($criteria['failed'])
        <p class="cr-flag cr-flag-warning" role="status">@include('dashboard.cases.heroicon', ['name' => 'exclamation-triangle'])<span>อ่านบันทึกของแพทย์จาก HOSxP ไม่ได้ จึงยังประเมินตามเกณฑ์ไม่ได้ รายการเคสยังครบและบันทึกผลการทบทวนได้ตามปกติ</span></p>
    @elseif($criteria['unreadable'])
        <p class="cr-flag cr-flag-warning" role="status">@include('dashboard.cases.heroicon', ['name' => 'exclamation-triangle'])<span>อ่านไม่ได้บางส่วน: {{ implode(', ', $criteria['unreadable']) }} ข้อที่เกี่ยวข้องจึงถือว่าไม่ได้บันทึก</span></p>
    @endif

    <nav class="cr-counts" aria-label="กรองตามผลประเมิน">
        <a href="{{ $address(['criteria' => null]) }}" class="cr-count" @if($criteria['result'] === null) aria-current="true" @endif><b>{{ number_format(array_sum($criteria['counts'])) }}</b><span>ทุกผล</span></a>
        @foreach(\App\Criteria\Assessment::LABELS as $key => $label)
            @if(in_array($key, $always, true) || $criteria['counts'][$key] > 0)
                <a href="{{ $address(['criteria' => $key]) }}" class="cr-count cr-count-{{ $key }}" data-criteria-filter="{{ $key }}" @if($criteria['result'] === $key) aria-current="true" @endif>
                    <b>{{ number_format($criteria['counts'][$key]) }}</b><span>@include('dashboard.cases.heroicon', ['name' => $icons[$key] ?? 'minus-circle']){{ $label }}</span>
                </a>
            @endif
        @endforeach
    </nav>

    @if($criteria['groups'])
        <form method="get" action="{{ route('cases.show', $indicator->code) }}" class="cr-group-filter">
            @foreach(array_filter(request()->only('year', 'month', 'quarter') + ['criteria' => $criteria['result']], 'is_scalar') as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <label for="criteria-group">กลุ่มโรค</label>
            <select id="criteria-group" name="group" class="ov-sel" onchange="this.form.submit()">
                <option value="">ทุกกลุ่มโรค</option>
                @foreach($criteria['groups'] as $key => $n)
                    <option value="{{ $key }}" @selected($criteria['group'] === $key)>{{ \App\Criteria\Respiratory\RespiratoryCriteria::GROUPS[$key][0] }} ({{ $n }})</option>
                @endforeach
            </select>
            <noscript><button class="ov-btn">กรอง</button></noscript>
        </form>
    @endif
</section>
