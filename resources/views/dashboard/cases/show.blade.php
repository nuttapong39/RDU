@extends('layouts.dashboard')

@section('title', 'เคสที่ต้องทบทวน '.$indicator->code)

@section('content')
@php
    $period = $quarter ? 'ไตรมาส '.$quarter : ($month === 0 ? 'ทั้งปี' : \App\Services\RduCalculationService::thaiMonths()[$month]);
    $drug   = $indicator->drugGroup();
    $unit   = $indicator->countUnit();
    $canReview = Gate::allows('review-cases');
    $results = \App\Models\CaseReview::RESULTS;
@endphp

<div class="mb-4">
    <a href="{{ route('cases.index', request()->only('year', 'month', 'quarter')) }}" class="inline-flex items-center gap-1.5 text-sm text-indigo-600 hover:text-indigo-800 mb-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded">
        <span class="msi text-[1rem]" aria-hidden="true">arrow_back</span>เลือกตัวชี้วัดอื่น
    </a>
    <h1 class="text-xl font-bold text-slate-800 leading-tight"><span class="font-mono text-violet-900">{{ $indicator->code }}</span> · {{ $indicator->shortName() }}</h1>
    <p class="text-slate-500 text-sm mt-1">
        ปีงบ {{ $year }} ({{ $period }}) ·
        @if($available)
            {{ $wantsDrug ? $drug['received'] : $drug['not_received'] }}: <b>{{ number_format($total) }}</b> {{ $unit['name'] }}
            · <a href="{{ \App\Support\KpiLink::to($indicator->code) }}" class="underline">ดูตัวเลขของตัวชี้วัด</a>
        @endif
    </p>
    <p class="text-xs text-slate-500 mt-1">เห็นเฉพาะ HN และวันที่ ไม่แสดงชื่อผู้ป่วย · ชื่อแพทย์แสดงเป็นรหัส กดที่รหัสเพื่อดูชื่อจริง · การเปิดรายการนี้ถูกบันทึกว่าใครเปิด ผลการทบทวนไม่เปลี่ยนตัวเลขของตัวชี้วัด</p>
</div>

@unless($available)
    <div class="ov-empty">ตัวชี้วัดนี้ยังไม่มีข้อมูลรายเคส (ยังไม่ตั้งค่ารหัสยา หรือยังอ่านจาก HDC)</div>
@else
    <div class="flex flex-wrap gap-2 mb-3 text-sm">
        @foreach($results as $key => $text)
            <span class="ov-pill na" data-tally="{{ $key }}">{{ $text }} {{ (int) ($tally[$key] ?? 0) }}</span>
        @endforeach
        <span class="ov-pill na">ยังไม่ทบทวน {{ $total - (int) $tally->sum() }}</span>
    </div>

    @if($criteria)
        @include('dashboard.cases.criteria-filters')
    @endif

    <div class="ov-card" style="padding:0">
        <div class="ov-hscroll">
            <table class="w-full text-sm" data-case-table>
                <thead>
                    <tr class="text-left text-xs text-slate-500 border-b border-slate-200">
                        <th class="px-3 py-2">HN</th><th class="px-3 py-2">วันที่</th>@if($criteria)<th class="px-3 py-2">ผลประเมินตามเกณฑ์</th>@endif<th class="px-3 py-2">โรค</th><th class="px-3 py-2">ยา</th><th class="px-3 py-2">แพทย์</th>
                        <th class="px-3 py-2">ผลการทบทวน</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($cases as $case)
                    @php $review = $reviews->get($case['key']); @endphp
                    <tr class="border-b border-slate-100 align-top {{ $case['inpatient'] ? '' : 'cursor-pointer hover:bg-violet-50/60' }}" data-case="{{ $case['key'] }}">
                        <td class="px-3 py-2 font-mono">
                            @if($case['inpatient'])
                                {{ $case['hn'] }}
                            @else
                                <button type="button" class="inline-flex items-center gap-1 rounded text-indigo-700 underline decoration-dotted underline-offset-2 hover:text-indigo-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                        data-case-open data-url="{{ route('cases.detail', ['code' => $indicator->code, 'key' => $case['key']] + request()->only('year', 'month', 'quarter')) }}"
                                        aria-label="ดูรายละเอียดเคส HN {{ $case['hn'] }}">
                                    <span class="msi text-[1rem]" aria-hidden="true">open_in_new</span>{{ $case['hn'] }}
                                </button>
                            @endif
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap">{{ $case['date'] }}@if($case['inpatient']) <span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600" title="ผู้ป่วยในยังไม่มีหน้ารายละเอียด">ผู้ป่วยใน</span>@endif</td>
                        @if($criteria)
                            <td class="px-3 py-2 min-w-[11rem]">
                                @include('dashboard.cases.criteria-pill', ['a' => $criteria['results'][$case['key']]])
                                <div class="mt-1 text-xs text-slate-600">{{ $criteria['results'][$case['key']]->summary }}</div>
                            </td>
                        @endif
                        <td class="px-3 py-2 font-mono text-xs">{{ implode(', ', $case['dx']) }}</td>
                        <td class="px-3 py-2">{{ implode(', ', $case['drugs']) ?: '—' }}</td>
                        <td class="px-3 py-2">
                            @if($case['doctor'])
                                <span class="doctor-alias cursor-pointer select-none font-medium text-slate-700 hover:text-indigo-600"
                                      data-code="{{ $case['doctor'] }}" data-real="{{ $case['doctor_real'] }}" title="{{ $case['doctor_real'] }}"
                                      onclick="this.textContent = this.textContent.trim() === this.dataset.code ? this.dataset.real : this.dataset.code">{{ $case['doctor'] }}</span>
                            @else — @endif
                        </td>
                        <td class="px-3 py-2 min-w-[14rem]">
                            @if($canReview)
                                <div data-review-form data-case="{{ $case['key'] }}" class="flex flex-col gap-1">
                                    <select class="ov-sel" aria-label="ผลการทบทวนของ HN {{ $case['hn'] }}" data-review-result>
                                        @unless($review)<option value="" selected disabled>เลือกผล…</option>@endunless
                                        @foreach($results as $key => $text)<option value="{{ $key }}" @selected($review?->result === $key)>{{ $text }}</option>@endforeach
                                    </select>
                                    <input type="text" maxlength="1000" class="ov-sel" style="background-image:none;padding-right:14px" placeholder="หมายเหตุ (ห้ามใส่ชื่อผู้ป่วย)" value="{{ $review?->note }}" data-review-note aria-label="หมายเหตุ">
                                    <span class="text-xs text-slate-500" data-review-state aria-live="polite"></span>
                                </div>
                            @elseif($review)
                                <span class="ov-pill {{ $review->result === 'reasonable' ? 'pass' : 'fail' }}">{{ $results[$review->result] }}</span>
                                @if($review->note)<div class="text-xs text-slate-500 mt-1">{{ $review->note }}</div>@endif
                            @else
                                <span class="text-xs text-slate-400">ยังไม่ทบทวน</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $criteria ? 7 : 6 }}" class="px-3 py-8 text-center text-slate-500">{{ $total > 0 ? 'ไม่มีเคสตามตัวกรองนี้' : 'ไม่มีเคสในช่วงนี้' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-4">{{ $cases->links() }}</div>

    <dialog data-case-dialog data-next-page="{{ $cases->nextPageUrl() }}" data-prev-page="{{ $cases->previousPageUrl() }}"
            class="cd-dialog m-auto w-[min(60rem,96vw)] max-h-[92vh] overflow-hidden rounded-2xl border border-violet-100 p-0 shadow-2xl"
            aria-label="รายละเอียดเคส">
        <div class="flex max-h-[92vh] flex-col">
            <div class="cd-bar">
                <div class="cd-nav">
                    <button type="button" class="cd-btn cd-btn-ghost" data-case-prev><span class="msi" aria-hidden="true">chevron_left</span>ก่อนหน้า</button>
                    <span class="cd-pos"><b data-case-position aria-live="polite"></b><span class="hidden sm:inline"> ในหน้านี้</span></span>
                    <button type="button" class="cd-btn cd-btn-primary" data-case-next>ถัดไป<span class="msi" aria-hidden="true">chevron_right</span></button>
                    <a href="#" class="hidden text-sm font-semibold text-violet-700 underline" data-case-page-link></a>
                </div>
                <button type="button" class="cd-x" data-case-close aria-label="ปิด (Esc)"><span class="msi" aria-hidden="true">close</span></button>
            </div>
            <div class="cd-body" data-case-body></div>
            <div class="cd-foot" data-case-foot-slot></div>
        </div>
    </dialog>

    @push('scripts')
    <script>
    (function () {
        var url = @json(route('cases.review', $indicator->code));
        var period = @json(['year' => $year, 'month' => $month, 'quarter' => $quarter]);
        var token = document.querySelector('meta[name="csrf-token"]').content;
        var dialog = document.querySelector('[data-case-dialog]');

        // Recording a verdict: the same form sits in the table row and in the window, and saves the same way.
        function bindReview(root) {
            root.querySelectorAll('[data-review-form]').forEach(function (box) {
                if (box.dataset.bound) { return; }
                box.dataset.bound = '1';
                var sel = box.querySelector('[data-review-result]'), note = box.querySelector('[data-review-note]'), state = box.querySelector('[data-review-state]');
                function save() {
                    if (!sel.value) { return; }
                    state.textContent = 'กำลังบันทึก…';
                    fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                        body: JSON.stringify(Object.assign({ case_key: box.dataset.case, result: sel.value, note: note.value }, period))
                    }).then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
                      .then(function (saved) {
                          state.textContent = 'บันทึกแล้ว';
                          showVerdict(box.dataset.case, saved);
                          // keep the other copy of the form (table row / window) showing the same verdict
                          document.querySelectorAll('[data-review-form][data-case="' + box.dataset.case + '"]').forEach(function (other) {
                              if (other === box) { return; }
                              var s = other.querySelector('[data-review-result]'), n = other.querySelector('[data-review-note]');
                              s.querySelectorAll('option[disabled]').forEach(function (o) { o.remove(); });
                              s.value = sel.value; n.value = note.value;
                          });
                      })
                      .catch(function () { state.textContent = 'บันทึกไม่สำเร็จ ลองใหม่อีกครั้ง'; });
                }
                sel.addEventListener('change', save);
                note.addEventListener('change', save);
            });
        }
        bindReview(document);

        // After a save inside the window, the "ผลการทบทวน" card shows the verdict just recorded, not the old one.
        function showVerdict(caseKey, saved) {
            var card = dialog && dialog.querySelector('[data-case-detail][data-case-key="' + caseKey + '"] [data-verdict]');
            if (!card || !saved) { return; }
            var p = document.createElement('p'), pill = document.createElement('span'), who = document.createElement('span');
            p.setAttribute('data-earlier-review', '');
            pill.className = 'ov-pill ' + (saved.result === 'reasonable' ? 'pass' : 'fail');
            pill.textContent = saved.label;
            p.appendChild(pill);
            if (saved.note) { p.appendChild(document.createTextNode(' · ' + saved.note)); }
            who.className = 'block text-xs text-slate-500 mt-1';
            who.textContent = 'โดย ' + saved.by + ' · ' + saved.at;
            p.appendChild(who);
            card.replaceChildren(p);
        }

        // The window of one case: press the row (or its HN), step through the page with the buttons, Esc closes.
        var body = dialog.querySelector('[data-case-body]');
        var prev = dialog.querySelector('[data-case-prev]'), next = dialog.querySelector('[data-case-next]');
        var pos = dialog.querySelector('[data-case-position]'), pageLink = dialog.querySelector('[data-case-page-link]');
        var foot = dialog.querySelector('[data-case-foot-slot]');
        var rows = Array.prototype.filter.call(document.querySelectorAll('tr[data-case]'), function (tr) { return tr.querySelector('[data-case-open]'); });
        var current = -1, ticket = 0, lastOpener = null;

        // Long CC/HPI/PE text shows four lines and a "ดูเพิ่ม" button when there is more.
        function clampLongText(root) {
            root.querySelectorAll('[data-clamp]').forEach(function (el) {
                if (el.dataset.clamp) { el.style.webkitLineClamp = el.dataset.clamp; }
                el.classList.add('cd-clamp');
                if (el.scrollHeight <= el.clientHeight + 1) { el.classList.remove('cd-clamp'); return; }
                var more = document.createElement('button');
                more.type = 'button'; more.className = 'cd-more'; more.textContent = 'ดูเพิ่ม';
                more.addEventListener('click', function () {
                    var open = el.classList.toggle('cd-clamp');
                    more.textContent = open ? 'ดูเพิ่ม' : 'ย่อ';
                });
                el.insertAdjacentElement('afterend', more);
            });
        }

        function show(i) {
            current = i;
            var mine = ++ticket;
            var button = rows[i].querySelector('[data-case-open]');
            body.innerHTML = '<p class="flex items-center justify-center gap-2 py-10 text-slate-500"><span class="msi msi-spin" aria-hidden="true">progress_activity</span>กำลังโหลดข้อมูลจาก HOSxP…</p>';
            foot.replaceChildren();
            pos.textContent = (i + 1) + ' / ' + rows.length;
            prev.disabled = i === 0;
            next.disabled = i === rows.length - 1;
            var pageUrl = i === rows.length - 1 ? dialog.dataset.nextPage : (i === 0 ? dialog.dataset.prevPage : '');
            pageLink.classList.toggle('hidden', !pageUrl);
            pageLink.href = pageUrl || '#';
            pageLink.textContent = i === rows.length - 1 ? 'ไปหน้าถัดไป' : 'ไปหน้าก่อนหน้า';
            if (!dialog.open) { dialog.showModal(); }
            // a button that was just disabled (the last case) must not keep the focus, or the arrow keys stop working
            if (document.activeElement && document.activeElement.disabled) { (prev.disabled ? next : prev).focus(); }
            fetch(button.dataset.url, { headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.text(); })
                .then(function (html) {
                    if (mine !== ticket) { return; }
                    // an expired session answers 200 with the login page: only a case window counts as an answer
                    if (html.indexOf('data-case-detail') === -1) { throw new Error('not a case'); }
                    render(html);
                })
                .catch(function () { if (mine === ticket) { body.innerHTML = '<p class="py-8 text-center text-red-700">เปิดรายละเอียดไม่สำเร็จ ลองใหม่อีกครั้ง (ถ้าค้างอยู่ ลองเข้าสู่ระบบใหม่)</p>'; } });
        }

        function render(html) {
            body.innerHTML = html; body.scrollTop = 0;
            // the verdict form is pinned under the window, so it is in reach without scrolling
            var pinned = body.querySelector('[data-case-foot]');
            if (pinned) { foot.replaceChildren.apply(foot, Array.prototype.slice.call(pinned.childNodes)); pinned.remove(); bindReview(foot); }
            clampLongText(body);
            body.classList.remove('cd-fade-in'); void body.offsetWidth; body.classList.add('cd-fade-in');
        }

        rows.forEach(function (tr, i) {
            tr.addEventListener('click', function (e) {
                // the verdict controls and the doctor's code work as before; anything else on the row opens the window
                if (e.target.closest('select, input, textarea, a, .doctor-alias, [data-review-form]')) { return; }
                lastOpener = tr.querySelector('[data-case-open]');
                show(i);
            });
        });
        prev.addEventListener('click', function () { if (current > 0) { show(current - 1); } });
        next.addEventListener('click', function () { if (current < rows.length - 1) { show(current + 1); } });
        dialog.querySelector('[data-case-close]').addEventListener('click', function () { dialog.close(); });
        dialog.addEventListener('click', function (e) { if (e.target === dialog) { dialog.close(); } });   // the dimmed area outside the window
        // closing returns the focus to the row of the case being shown (not the one first opened)
        dialog.addEventListener('close', function () {
            ticket++;
            var back = current >= 0 ? rows[current].querySelector('[data-case-open]') : lastOpener;
            if (back) { back.focus(); }
        });
        dialog.addEventListener('keydown', function (e) {
            if (e.target.closest('input, select, textarea')) { return; }
            if (e.key === 'ArrowLeft' && current > 0) { show(current - 1); }
            if (e.key === 'ArrowRight' && current < rows.length - 1) { show(current + 1); }
        });
    })();
    </script>
    @endpush
@endunless
@endsection
