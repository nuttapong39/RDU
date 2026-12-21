@use('App\Support\OverviewChart')
@use('App\Support\KpiLink')
{{-- Every KPI short of its target, failures first, then furthest from the target. Omitted when there is none. --}}
@if($attention->isNotEmpty())
    <section data-attention id="attention-list" class="ov-card" aria-labelledby="ov-attn-title">
        <div class="ov-card-h">
            <span class="ov-tile fail"><span class="msi" aria-hidden="true">priority_high</span></span>
            <h2 id="ov-attn-title">ต้องดูก่อน</h2><span class="ov-badge">{{ $attention->count() }}</span>
        </div>
        @foreach($attention as $a)
            @php $ind = $a['indicator']; @endphp
            <a href="{{ KpiLink::to($ind->code) }}" data-attention-item class="ov-li" title="{{ $ind->name }} — {{ $statusMeta[$a['status']]['label'] }}">
                <span class="ov-tile sm {{ $a['status'] }}"><span class="msi" aria-hidden="true">{{ $statusMeta[$a['status']]['icon'] }}</span></span>
                <div class="tx">
                    <b><span style="font-family:var(--font-mono)">{{ $ind->code }}</span> · {{ $ind->shortName() }}</b>
                    <span>{{ OverviewChart::gapText((float) $a['percentage'], (float) $ind->target_value, $ind->target_direction) }} · เป้า {{ $ind->targetLabel() }}</span>
                    @if($a['small_sample'])<span class="ov-small">เคสน้อย · n={{ $a['denominator'] }}</span>@endif
                </div>
                <div class="pct ov-tone-{{ $a['status'] }}">{{ $a['percentage'] }}%<small>n={{ number_format($a['denominator']) }}</small></div>
            </a>
        @endforeach
    </section>
@endif
