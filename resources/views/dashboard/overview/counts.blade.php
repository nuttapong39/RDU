{{-- The four verdicts as buttons: each counts KPIs (never visits) and filters the table below. Not-configured KPIs are no verdict; they are named in the notice above. --}}
<div class="ov-counts mb-4" role="group" aria-label="กรองตามสถานะ">
    @foreach(['fail', 'warning', 'pass', 'na'] as $s)
        <button type="button" class="ov-count" data-ov-status="{{ $s }}" aria-pressed="false">
            <span class="ov-tile {{ $s }}"><span class="msi msi-o" aria-hidden="true">{{ $statusMeta[$s]['icon'] }}</span></span>
            <span><b data-status-count="{{ $s }}">{{ $summary[$s] }}</b><span class="l">{{ $statusMeta[$s]['label'] }}</span></span>
        </button>
    @endforeach
</div>
