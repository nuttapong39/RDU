@use('App\Support\OverviewChart')
@use('App\Support\KpiLink')
@use('App\Support\TargetGap')
{{-- Every KPI short of its target, failures first, then furthest from the target: how many cases to change, and how it moved last month. Omitted when there is none. --}}
@if($attention->isNotEmpty())
    <section data-attention id="attention-list" class="ov-card" aria-labelledby="ov-attn-title">
        <div class="ov-card-h">
            <span class="ov-tile fail"><span class="msi" aria-hidden="true">priority_high</span></span>
            <h2 id="ov-attn-title">ต้องดูก่อน</h2><span class="ov-badge">{{ $attention->count() }}</span>
            <a href="{{ route('cases.index', KpiLink::period(request()->query())) }}" class="ml-auto text-xs font-semibold text-violet-700 hover:underline" data-attention-cases>ดูรายชื่อเคส →</a>
        </div>
        @foreach($attention as $a)
            @php
                $ind    = $a['indicator'];
                $need   = TargetGap::of((int) $a['numerator'], (int) $a['denominator'], (float) $ind->target_value, $ind->target_direction);
                $change = OverviewChart::monthChange($trends[$ind->code] ?? null, $ind->target_direction);
            @endphp
            <a href="{{ KpiLink::to($ind->code) }}" data-attention-item class="ov-li" title="{{ $ind->name }} — {{ $statusMeta[$a['status']]['label'] }}">
                <span class="ov-tile sm {{ $a['status'] }}"><span class="msi" aria-hidden="true">{{ $statusMeta[$a['status']]['icon'] }}</span></span>
                <div class="tx">
                    <b><span style="font-family:var(--font-mono)">{{ $ind->code }}</span> · {{ $ind->shortName() }}</b>
                    @if($need && ! $need['passes'])
                        <span class="todo">ต้อง{{ $ind->target_direction === 'lower' ? 'ลด' : 'เพิ่ม' }}อีก <b style="display:inline">{{ number_format($need['change']) }} {{ $ind->countUnit()['name'] }}</b> จึงจะผ่าน · เป้า {{ $ind->targetLabel() }}</span>
                    @else
                        <span>{{ OverviewChart::gapText((float) $a['percentage'], (float) $ind->target_value, $ind->target_direction) }} · เป้า {{ $ind->targetLabel() }}</span>
                    @endif
                    @if($a['small_sample'])<span class="ov-small">เคสน้อย · n={{ $a['denominator'] }}</span>@endif
                </div>
                <div class="pct ov-tone-{{ $a['status'] }}">{{ $a['percentage'] }}%
                    @if($change)
                        <span class="mv {{ $change['good'] ? 'good' : 'bad' }}" title="{{ $change['label'] }} เทียบกับเดือนก่อนหน้าที่มีผล">
                            @if($change['points'] == 0)เท่าเดือนก่อน@else<span class="msi" aria-hidden="true">{{ $change['good'] === ($ind->target_direction === 'lower') ? 'arrow_downward' : 'arrow_upward' }}</span>{{ $change['points'] }} จุด {{ $change['good'] ? 'ดีขึ้น' : 'แย่ลง' }}@endif
                        </span>
                    @endif
                    <small>n={{ number_format($a['denominator']) }}</small>
                </div>
            </a>
        @endforeach
    </section>
@endif
