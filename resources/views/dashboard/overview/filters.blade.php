{{-- Filters the KPI table and the heatmap below (in the browser; nothing is reloaded). The cards above them keep showing every KPI. --}}
<section class="ov-card mb-3" style="padding:12px 18px" aria-label="ตัวกรองตารางและแผนที่สี">
    <div class="ov-filters">
        <div class="lbl"><span class="msi msi-o" aria-hidden="true">filter_alt</span>กรองตารางและ heatmap</div>
        <label class="sr-only" for="ov-f-cat">หมวดตัวชี้วัด</label>
        <select class="ov-sel" id="ov-f-cat">
            <option value="">ทุกหมวดตัวชี้วัด</option>
            @foreach($categories as $catKey => $catLabel)
                @if($kpiByCategory->has($catKey))<option value="{{ $catKey }}">{{ $catLabel }}</option>@endif
            @endforeach
        </select>
        <label class="sr-only" for="ov-f-st">สถานะ</label>
        <select class="ov-sel" id="ov-f-st">
            <option value="">ทุกสถานะ</option>
            @foreach(['fail', 'warning', 'pass', 'na', 'not_configured'] as $s)
                <option value="{{ $s }}">{{ $statusMeta[$s]['label'] }}</option>
            @endforeach
        </select>
        <label class="sr-only" for="ov-f-dir">ทิศทางเป้าหมาย</label>
        <select class="ov-sel" id="ov-f-dir">
            <option value="">ทุกทิศทางเป้า</option>
            <option value="lower">ยิ่งต่ำยิ่งดี</option>
            <option value="higher">ยิ่งสูงยิ่งดี</option>
        </select>
        <label class="sr-only" for="ov-f-small">ขนาดตัวอย่าง</label>
        <select class="ov-sel" id="ov-f-small">
            <option value="">ทุกขนาดตัวอย่าง</option>
            <option value="1">เคสน้อย (n &lt; {{ $smallSampleMin }})</option>
            <option value="0">ตัวหารเพียงพอ</option>
        </select>
    </div>
</section>
