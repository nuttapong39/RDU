@extends('layouts.admin')

@section('title', 'เลือกผู้ดูแลระบบ')

@section('content')
<div class="max-w-2xl">
    <a href="{{ route('setup.index') }}" class="text-sm text-indigo-700 hover:text-indigo-900 underline underline-offset-2">← กลับตัวช่วยติดตั้ง</a>
    <h1 class="text-xl font-bold text-slate-800 mt-3">เลือกผู้ดูแลระบบ</h1>
    <p class="text-slate-500 mt-1 mb-5 text-sm">
        ผู้ดูแลระบบดูแลการเชื่อมต่อฐานข้อมูล ข้อมูลสถานบริการ และให้สิทธิ์ผู้อื่นแก้ชุดรหัสยา เข้าสู่ระบบด้วยบัญชี HOSxP ของตนเอง
    </p>

    <form method="POST" action="{{ route('setup.admins.save') }}" class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 space-y-5" novalidate>
        @csrf

        <div>
            <label for="officer-search" class="block text-sm font-medium text-slate-700 mb-1">ค้นหาเจ้าหน้าที่ (ชื่อหรือชื่อผู้ใช้ HOSxP)</label>
            <input id="officer-search" type="search" autocomplete="off" placeholder="พิมพ์ตั้งแต่ 2 ตัวอักษร"
                   class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
            <p id="officer-error" class="hidden mt-2 text-sm text-red-700" role="alert"></p>
            <ul id="officer-results" class="mt-2 divide-y divide-slate-100 rounded-md border border-slate-200 hidden text-sm" role="listbox" aria-label="ผลการค้นหา"></ul>
        </div>

        <div>
            <h2 class="text-sm font-medium text-slate-700 mb-1">ผู้ดูแลระบบที่เลือก <span class="text-slate-400 font-normal">(คนแรกในรายการต้องยืนยันตัวตน)</span></h2>
            <ul id="chosen" class="rounded-md border border-slate-200 divide-y divide-slate-100 text-sm"></ul>
            <p id="chosen-empty" class="rounded-md border border-dashed border-slate-300 bg-slate-50 px-3 py-3 text-sm text-slate-500">
                ยังไม่ได้เลือก — พิมพ์ชื่อในช่องค้นหาด้านบน แล้ว<strong>คลิกชื่อ</strong>ที่ขึ้นมา (ช่องนี้พิมพ์เองไม่ได้)
            </p>
            @error('admins') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
            @foreach($errors->get('admins.*') as $messages)
                @foreach($messages as $message)<p class="text-red-600 text-xs mt-1">{{ $message }}</p>@endforeach
            @endforeach
        </div>

        <div>
            <label for="password" class="block text-sm font-medium text-slate-700 mb-1">รหัสผ่าน HOSxP ของผู้ดูแลระบบคนแรก</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required
                   class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 @error('password') border-red-400 @enderror">
            @error('password') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
            <p class="text-xs text-slate-500 mt-1">ใช้ยืนยันว่าเข้าสู่ระบบได้จริงก่อนบันทึก (ระบบไม่เก็บรหัสผ่านนี้)</p>
        </div>

        <button type="submit" class="rounded-md bg-indigo-700 text-white text-sm font-semibold px-4 py-2 hover:bg-indigo-800 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500">
            บันทึกและเข้าสู่ระบบ
        </button>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const search  = document.getElementById('officer-search');
    const results = document.getElementById('officer-results');
    const chosen  = document.getElementById('chosen');
    const empty   = document.getElementById('chosen-empty');
    const errorEl = document.getElementById('officer-error');
    const refresh = () => empty.classList.toggle('hidden', chosen.children.length > 0);
    const initial = @json(old('admins', $current->pluck('username')->all()));
    const names   = @json($current->pluck('name', 'username'));
    const url     = @json(route('setup.officers'));
    let timer = null;

    function text(el, value) { el.textContent = value; return el; }

    function addChosen(username, name) {
        if ([...chosen.querySelectorAll('input')].some(i => i.value.toLowerCase() === username.toLowerCase())) return;
        const li = document.createElement('li');
        li.className = 'flex items-center gap-2 px-3 py-2';
        const input = Object.assign(document.createElement('input'), { type: 'hidden', name: 'admins[]', value: username });
        const label = text(document.createElement('span'), (name ? name + ' · ' : '') + username);
        label.className = 'flex-1 min-w-0 truncate';
        const remove = text(document.createElement('button'), 'เอาออก');
        remove.type = 'button';
        remove.className = 'text-xs text-red-700 underline cursor-pointer';
        remove.addEventListener('click', () => { li.remove(); refresh(); });
        li.append(input, label, remove);
        chosen.append(li);
        refresh();
    }

    initial.forEach(u => addChosen(u, names[u] || ''));

    search.addEventListener('input', () => {
        clearTimeout(timer);
        const q = search.value.trim();
        errorEl.classList.add('hidden');
        if (q.length < 2) { results.classList.add('hidden'); return; }
        timer = setTimeout(async () => {
            // Say something while waiting, and give up after 20 s: a HOSxP server that cannot be reached must not look like "no result".
            results.replaceChildren();
            const wait = text(document.createElement('li'), 'กำลังค้นหา…');
            wait.className = 'px-3 py-2 text-slate-500';
            results.append(wait);
            results.classList.remove('hidden');
            const stop = new AbortController();
            const giveUp = setTimeout(() => stop.abort(), 20000);
            let res;
            try {
                res = await fetch(url + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' }, signal: stop.signal });
            } catch (e) {
                results.classList.add('hidden');
                errorEl.textContent = e.name === 'AbortError'
                    ? 'ไม่มีการตอบกลับภายใน 20 วินาที — เครื่องนี้อาจติดต่อเซิร์ฟเวอร์ HOSxP ไม่ได้ ตรวจที่อยู่/พอร์ตและไฟร์วอลล์ที่ขั้นที่ 1'
                    : 'ติดต่อระบบนี้ไม่ได้ ลองโหลดหน้าใหม่';
                errorEl.classList.remove('hidden');
                return;
            } finally {
                clearTimeout(giveUp);
            }
            const body = await res.json().catch(() => ({}));
            if (!res.ok) {
                results.classList.add('hidden');
                errorEl.textContent = body.error || 'ค้นหาไม่ได้ (รหัส ' + res.status + ') — ตรวจการเชื่อมต่อที่ขั้นที่ 1';
                errorEl.classList.remove('hidden');
                return;
            }
            const rows = body;
            results.replaceChildren();
            results.classList.remove('hidden');
            if (rows.length === 0) { const li = text(document.createElement('li'), 'ไม่พบเจ้าหน้าที่'); li.className = 'px-3 py-2 text-slate-500'; results.append(li); return; }
            rows.forEach(r => {
                const li = document.createElement('li');
                const btn = text(document.createElement('button'), (r.name ? r.name + ' · ' : '') + r.username);
                btn.type = 'button';
                btn.className = 'w-full text-left px-3 py-2 hover:bg-indigo-50 cursor-pointer';
                btn.addEventListener('click', () => { addChosen(r.username, r.name); results.classList.add('hidden'); search.value = ''; search.focus(); });
                li.append(btn);
                results.append(li);
            });
        }, 250);
    });
})();
</script>
@endpush
